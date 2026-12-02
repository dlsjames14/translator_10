<?php
declare(strict_types=1);

/** Calls to OpenAI with your key. The key never leaves this server. */
final class OpenAi
{
    public const VOICES = ['marin', 'cedar', 'coral', 'sage', 'shimmer', 'ballad', 'verse', 'alloy', 'ash', 'echo'];
    private const PCM_BYTES_PER_SECOND = 48000;   // 24 kHz, 16-bit, mono

    private static function base(): string
    {
        return rtrim(Config::str('openai_base_url') ?: 'https://api.openai.com/v1', '/');
    }

    private static function key(): string
    {
        if (Config::missing('openai_api_key')) {
            Log::warn('openai_api_key is missing in config.php');
            throw new ApiError(503, 'ai_unavailable', 'Best AI isn\'t set up yet. Please try again later.', 600);
        }
        return Config::str('openai_api_key');
    }

    // ------------------------------------------------------------------------------------------
    // Translation (Chat Completions)

    /** @return array{content: string, usage: array} */
    public static function chat(array $messages, bool $json): array
    {
        $fastReasoning = Settings::hidden('no_reasoning_effort') !== Settings::str('chat_model');
        $jsonFormat = $json;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $body = [
                'model' => Settings::str('chat_model'),
                'messages' => $messages,
                'max_completion_tokens' => max(200, Settings::int('chat_max_output')),
            ];
            if ($fastReasoning) {
                $body['reasoning_effort'] = 'none';
            }
            if ($jsonFormat) {
                $body['response_format'] = ['type' => 'json_object'];
            }
            [$status, $reply] = self::postJson('/chat/completions', $body, 120);
            if ($status === 400) {
                $lower = strtolower($reply);
                if ($fastReasoning && str_contains($lower, 'reasoning')) {
                    $fastReasoning = false;   // this model doesn't take it: leave it out from now on
                    Settings::setHidden('no_reasoning_effort', Settings::str('chat_model'));
                    continue;
                }
                if ($jsonFormat && str_contains($lower, 'response_format')) {
                    $jsonFormat = false;
                    continue;
                }
            }
            if ($status !== 200) {
                throw self::error($status, $reply, 'translation');
            }
            $data = json_decode($reply, true);
            $message = $data['choices'][0]['message'] ?? null;
            if (!is_array($message)) {
                throw new ApiError(502, 'ai_error', 'The AI sent an answer that couldn\'t be read. Please try again.');
            }
            $content = (string) ($message['content'] ?? '');
            if (trim($content) === '') {
                $content = (string) ($message['refusal'] ?? '');
            }
            return ['content' => $content, 'usage' => is_array($data['usage'] ?? null) ? $data['usage'] : []];
        }
        throw new ApiError(502, 'ai_error', 'The AI couldn\'t handle this request.');
    }

    // ------------------------------------------------------------------------------------------
    // Speech to text

    public static function transcribe(string $wav, string $prompt): string
    {
        $fields = [
            'model' => Settings::str('transcribe_model'),
            'response_format' => 'json',
            'file' => new CURLStringFile($wav, 'speech.wav', 'audio/wav'),
        ];
        if ($prompt !== '') {
            $fields['prompt'] = $prompt;
        }
        $curl = self::curl('/audio/transcriptions', 60);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
        [$status, $reply] = self::exec($curl);
        if ($status !== 200) {
            throw self::error($status, $reply, 'speech-to-text');
        }
        $data = json_decode($reply, true);
        return trim((string) ($data['text'] ?? ''));
    }

    // ------------------------------------------------------------------------------------------
    // Text to speech: raw 24 kHz audio, handed to $onAudio as it arrives

    /**
     * Reads the text aloud with the speech model.
     *
     * @param callable(string): bool $onAudio gets audio bytes; returns false to stop (the app left)
     * @return float|null seconds of audio, or null if the speech model can't do it (use realtime)
     */
    public static function speech(string $text, string $voice, string $instructions, callable $onAudio): ?float
    {
        $curl = self::curl('/audio/speech', 120);
        $body = json_encode([
            'model' => Settings::str('speech_model'),
            'voice' => $voice,
            'input' => $text,
            'instructions' => $instructions,
            'response_format' => 'pcm',
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $status = 0;
        $errorBody = '';
        $bytes = 0;
        $carry = '';
        $stopped = false;
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::key(), 'Content-Type: application/json'],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
                    $status = (int) $match[1];
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $data) use (&$status, &$errorBody, &$bytes,
                &$carry, &$stopped, $onAudio): int {
                if ($status !== 200) {
                    $errorBody .= substr($data, 0, max(0, 20000 - strlen($errorBody)));
                    return strlen($data);
                }
                $buffer = $carry . $data;
                $even = strlen($buffer) - (strlen($buffer) % 2);   // whole 16-bit samples only
                $carry = substr($buffer, $even);
                if ($even > 0) {
                    $bytes += $even;
                    if ($onAudio(substr($buffer, 0, $even)) === false) {
                        $stopped = true;
                        return 0;   // stops the download: the app isn't listening any more
                    }
                }
                return strlen($data);
            },
        ]);
        curl_exec($curl);
        $errno = curl_errno($curl);
        curl_close($curl);
        if ($stopped) {
            return $bytes / self::PCM_BYTES_PER_SECOND;
        }
        if ($status === 200 && $errno === 0) {
            if ($bytes === 0) {
                throw new ApiError(502, 'ai_error', 'The voice didn\'t send any audio.');
            }
            return $bytes / self::PCM_BYTES_PER_SECOND;
        }
        if ($status === 200 && $bytes > 0) {
            return $bytes / self::PCM_BYTES_PER_SECOND;   // dropped near the end: what was read is enough
        }
        if ($status === 0) {
            throw new ApiError(502, 'ai_error', 'Couldn\'t reach the voice service. Please try again.');
        }
        $lower = strtolower($errorBody);
        $aboutModel = str_contains($lower, 'model_not_found') || str_contains($lower, 'does not exist')
            || str_contains($lower, 'deprecated') || str_contains($lower, 'shut down') || str_contains($lower, 'no longer');
        if ($status === 404 || $status === 410 || ($status === 400 && $aboutModel)) {
            Settings::setHidden('speech_gone', gmdate('Y-m-d'));
            Log::warn('The speech model (' . Settings::str('speech_model') . ') is gone; using the realtime model.');
            return null;
        }
        if ($status === 400 || $status === 422) {
            return null;   // something the speech model can't do: the realtime model reads it instead
        }
        throw self::error($status, $errorBody, 'voice');
    }

    /** True when the speech model should be used (not the realtime one). */
    public static function useSpeechModel(): bool
    {
        $method = Settings::str('voice_method');
        if ($method === 'realtime') {
            return false;
        }
        if ($method === 'speech') {
            return true;
        }
        $ends = strtotime(Settings::str('speech_ends') . ' 00:00:00 UTC');
        $gone = Settings::hidden('speech_gone');
        // A shutdown seen more than a day ago is final; a fresh one may have been a hiccup.
        if ($gone !== null && strtotime($gone . ' UTC') < time() - 86400 * 2) {
            return false;
        }
        return $ends === false || time() < $ends;
    }

    /**
     * Reads the text aloud with the realtime model (over a WebSocket).
     *
     * @return array{seconds: float, usage: array}
     */
    public static function realtime(string $text, string $voice, string $instructions, callable $onAudio): array
    {
        $reasoning = Settings::hidden('realtime_no_reasoning') === null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $result = self::realtimeOnce($text, $voice, $instructions, $onAudio, $reasoning);
            if ($result !== null) {
                return $result;
            }
            $reasoning = false;   // OpenAI refused the "think less" setting: set up without it
            Settings::setHidden('realtime_no_reasoning', '1');
        }
        throw new ApiError(502, 'ai_error', 'The voice service couldn\'t read this.');
    }

    private static function realtimeOnce(string $text, string $voice, string $instructions, callable $onAudio,
                                         bool $reasoning): ?array
    {
        $base = Config::str('openai_realtime_url') ?: 'wss://api.openai.com/v1/realtime';
        $url = $base . '?model=' . rawurlencode(Settings::str('realtime_model'));
        try {
            $socket = WebSocketClient::connect($url, ['Authorization: Bearer ' . self::key()], 15);
        } catch (RuntimeException $e) {
            if ($e->getCode() > 0) {
                throw self::error($e->getCode(), $e->getMessage(), 'voice');
            }
            Log::warn('Realtime voice: ' . $e->getMessage());
            throw new ApiError(502, 'ai_error', 'Couldn\'t reach the voice service. Please try again.');
        }
        try {
            $session = [
                'type' => 'realtime',
                'instructions' => $instructions,
                'output_modalities' => ['audio'],
                'audio' => ['output' => ['format' => ['type' => 'audio/pcm', 'rate' => 24000], 'voice' => $voice]],
            ];
            if ($reasoning) {
                $session['reasoning'] = ['effort' => 'minimal'];
            }
            $socket->sendText(json_encode(['type' => 'session.update', 'session' => $session], JSON_UNESCAPED_UNICODE));
            $socket->sendText(json_encode(['type' => 'response.create', 'response' => [
                'conversation' => 'none',
                'output_modalities' => ['audio'],
                'input' => [['type' => 'message', 'role' => 'user',
                    'content' => [['type' => 'input_text', 'text' => $text]]]],
            ]], JSON_UNESCAPED_UNICODE));
            $bytes = 0;
            $responseId = '';
            while (true) {
                $raw = $socket->receive(30);
                if ($raw === null) {
                    if ($bytes > 0) {
                        return ['seconds' => $bytes / self::PCM_BYTES_PER_SECOND, 'usage' => []];
                    }
                    throw new ApiError(502, 'ai_error', 'The voice service closed the connection.');
                }
                $event = json_decode($raw, true);
                if (!is_array($event)) {
                    continue;
                }
                switch ($event['type'] ?? '') {
                    case 'response.created':
                        $responseId = (string) ($event['response']['id'] ?? '');
                        break;
                    case 'response.output_audio.delta':
                    case 'response.audio.delta':
                        if ($responseId !== '' && ($event['response_id'] ?? $responseId) !== $responseId) {
                            break;
                        }
                        $pcm = base64_decode((string) ($event['delta'] ?? ''), true);
                        if ($pcm !== false && $pcm !== '') {
                            $bytes += strlen($pcm);
                            if ($onAudio($pcm) === false) {
                                // The app stopped listening. Charge what was made (no usage yet: estimate).
                                return ['seconds' => $bytes / self::PCM_BYTES_PER_SECOND, 'usage' => [
                                    'input_tokens' => (int) ceil(strlen($text) / 3),
                                    'output_token_details' => ['audio_tokens' => (int) ceil($bytes / self::PCM_BYTES_PER_SECOND * 20)],
                                ]];
                            }
                        }
                        break;
                    case 'response.done':
                        $response = $event['response'] ?? [];
                        if ($responseId !== '' && ($response['id'] ?? $responseId) !== $responseId) {
                            break;
                        }
                        if ($bytes === 0) {
                            throw new ApiError(502, 'ai_error', 'The voice didn\'t send any audio.');
                        }
                        return ['seconds' => $bytes / self::PCM_BYTES_PER_SECOND,
                            'usage' => is_array($response['usage'] ?? null) ? $response['usage'] : []];
                    case 'error':
                        $error = $event['error'] ?? [];
                        $about = strtolower(($error['param'] ?? '') . ' ' . ($error['message'] ?? ''));
                        if ($reasoning && $bytes === 0 && str_contains($about, 'reasoning')) {
                            return null;   // try again without the reasoning setting
                        }
                        $code = strtolower(($error['code'] ?? '') . ' ' . ($error['type'] ?? ''));
                        Log::warn('Realtime voice error: ' . ($error['code'] ?? '') . ' ' . ($error['message'] ?? ''));
                        if (str_contains($code, 'rate_limit')) {
                            throw new ApiError(429, 'busy', 'The voice is busy. Please try again in a moment.', 20);
                        }
                        throw new ApiError(502, 'ai_error', 'The voice service reported a problem.');
                    default:
                        break;
                }
            }
        } catch (RuntimeException $e) {
            Log::warn('Realtime voice: ' . $e->getMessage());
            throw new ApiError(502, 'ai_error', 'The voice service stopped answering. Please try again.');
        } finally {
            $socket->close();
        }
    }

    // ------------------------------------------------------------------------------------------
    // Checks (admin panel)

    /** Checks the key works and the models exist. Returns lines of text. */
    public static function check(): array
    {
        $lines = [];
        foreach (['chat_model', 'transcribe_model', 'speech_model', 'realtime_model'] as $name) {
            $model = Settings::str($name);
            $curl = self::curl('/models/' . rawurlencode($model), 20);
            curl_setopt($curl, CURLOPT_HTTPGET, true);
            [$status, $reply] = self::exec($curl);
            $lines[] = match (true) {
                $status === 200 => "✓ $model is available.",
                $status === 401 => "✗ OpenAI didn't accept the key in config.php.",
                $status === 404 => "✗ $model wasn't found (shut down, or not on your account).",
                $status === 0 => "✗ Couldn't reach OpenAI from this server.",
                default => "✗ $model: OpenAI answered $status.",
            };
            if ($status === 401 || $status === 0) {
                break;
            }
        }
        return $lines;
    }

    // ------------------------------------------------------------------------------------------
    // Plumbing

    private static function curl(string $path, int $timeout)
    {
        $curl = curl_init(self::base() . $path);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::key()],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($curl, CURLOPT_PROTOCOLS_STR, str_starts_with(self::base(), 'http://') ? 'http,https' : 'https');
        }
        return $curl;
    }

    private static function postJson(string $path, array $body, int $timeout): array
    {
        $curl = self::curl($path, $timeout);
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::key(), 'Content-Type: application/json'],
        ]);
        return self::exec($curl);
    }

    private static function exec($curl): array
    {
        $reply = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($curl);
        curl_close($curl);
        if ($reply === false || $errno !== 0) {
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                throw new ApiError(504, 'timeout', 'The AI took too long to answer. Please try again.');
            }
            return [0, ''];
        }
        return [$status, (string) $reply];
    }

    /** Turns an OpenAI error into a message for the app (and a log line for you, when it's your side). */
    private static function error(int $status, string $body, string $what): ApiError
    {
        $data = json_decode($body, true);
        $code = strtolower((string) (($data['error']['code'] ?? '') . ' ' . ($data['error']['type'] ?? '')));
        $message = (string) ($data['error']['message'] ?? '');
        switch (true) {
            case $status === 0:
                return new ApiError(502, 'ai_error', 'Couldn\'t reach the AI. Please try again.');
            case $status === 401 || $status === 403:
                Log::warn("OpenAI refused the server's key for $what ($status): $message");
                Settings::setHidden('last_openai_problem', gmdate('Y-m-d H:i') . " OpenAI refused the key ($what).");
                return new ApiError(503, 'ai_unavailable', 'Best AI is temporarily unavailable. Please try again later.', 600);
            case $status === 404:
                Log::warn("OpenAI model not found for $what: $message");
                Settings::setHidden('last_openai_problem', gmdate('Y-m-d H:i') . " Model for $what not found: $message");
                return new ApiError(503, 'ai_unavailable', 'Best AI is temporarily unavailable. Please try again later.', 600);
            case $status === 429 && str_contains($code, 'insufficient_quota'):
                Log::warn('Your OpenAI account is out of credit.');
                Settings::setHidden('last_openai_problem', gmdate('Y-m-d H:i') . ' Your OpenAI account is out of credit.');
                return new ApiError(503, 'ai_unavailable', 'Best AI is temporarily unavailable. Please try again later.', 600);
            case $status === 429:
                return new ApiError(429, 'busy', 'The AI is busy right now. Please try again in a few seconds.', 10);
            case $status >= 500:
                return new ApiError(502, 'ai_error', 'The AI service had a problem. Please try again in a moment.', 5);
            case $status === 400 && str_contains(strtolower($message), 'image'):
                return new ApiError(400, 'bad_image', 'The AI couldn\'t read this picture. Try selecting the area again.');
            default:
                Log::warn("OpenAI $what error $status: $message");
                return new ApiError(502, 'ai_error', 'The AI couldn\'t handle this request.');
        }
    }
}
