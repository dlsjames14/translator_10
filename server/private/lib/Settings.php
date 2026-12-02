<?php
declare(strict_types=1);

/**
 * Everything you can change in the admin panel without touching code: free tokens, prices,
 * limits, switches. Each setting has a default, so the server works before you change anything.
 */
final class Settings
{
    /**
     * name => [group, label, type, default, help]. Types: int, num (decimal), text, bool, long (text area).
     * Prices are US$ as OpenAI lists them.
     */
    public const DEFS = [
        // ---- Tokens and money
        'free_tokens' => ['Tokens & money', 'Free tokens for each new Google account', 'int', 50000,
            'Given once per Google account, the first time it signs in.'],
        'token_value_usd' => ['Tokens & money', 'Your cost for 1 million tokens (US$)', 'num', 0.10,
            'What 1,000,000 tokens cost you at OpenAI. Default = the translation model\'s input price, so one '
            . 'token the AI reads = 1 token. Pricier parts (the words it writes, voice) count as more tokens, '
            . 'in proportion to what OpenAI charges you.'],
        'markup' => ['Tokens & money', 'Selling price: × your cost', 'num', 10,
            'Used to suggest Play Console prices for the packs (10 = users pay 10× what the tokens cost you).'],
        'google_fee_percent' => ['Tokens & money', 'Google Play fee (%)', 'num', 15,
            'Google keeps this share of each sale (15% for most developers\' first US$1M a year).'],
        'min_tokens_to_start' => ['Tokens & money', 'Minimum tokens needed to start a request', 'int', 500,
            'Below this, the app asks the user to buy tokens.'],
        'low_tokens_warning' => ['Tokens & money', 'Warn the user when fewer tokens are left than', 'int', 10000, ''],

        // ---- Translation model
        'chat_model' => ['AI models & prices', 'Translation model (OpenAI)', 'text', 'gpt-6-luna',
            'Used for screen translation, Live, summaries and translating speech.'],
        'chat_in_usd' => ['AI models & prices', 'Translation model: input, US$ per 1M tokens', 'num', 0.10, ''],
        'chat_cached_usd' => ['AI models & prices', 'Translation model: cached input, US$ per 1M tokens', 'num', 0.01, ''],
        'chat_out_usd' => ['AI models & prices', 'Translation model: output, US$ per 1M tokens', 'num', 0.50, ''],
        'chat_max_output' => ['AI models & prices', 'Longest answer (output tokens)', 'int', 4000, ''],
        'transcribe_model' => ['AI models & prices', 'Speech-to-text model', 'text', 'gpt-transcribe',
            'Used by 🎧 Audio translation.'],
        'transcribe_usd_min' => ['AI models & prices', 'Speech-to-text: US$ per minute of audio', 'num', 0.0045, ''],

        // ---- Voice
        'voice_enabled' => ['Natural voice', 'Natural voice for signed-in users', 'bool', 1, ''],
        'voice_method' => ['Natural voice', 'How the voice is made', 'text', 'auto',
            'auto = the speech model until OpenAI shuts it down (6 Jan 2027), then the realtime model. '
            . 'Or type speech or realtime.'],
        'speech_model' => ['Natural voice', 'Speech model', 'text', 'gpt-4o-mini-tts', ''],
        'speech_usd_min' => ['Natural voice', 'Speech model: US$ per minute of speech', 'num', 0.015, ''],
        'speech_ends' => ['Natural voice', 'Speech model shutdown date (UTC)', 'text', '2027-01-06',
            'From this date "auto" uses the realtime model.'],
        'realtime_model' => ['Natural voice', 'Realtime voice model', 'text', 'gpt-realtime-2.1-mini', ''],
        'realtime_text_in_usd' => ['Natural voice', 'Realtime: text input, US$ per 1M tokens', 'num', 0.60, ''],
        'realtime_text_out_usd' => ['Natural voice', 'Realtime: text output, US$ per 1M tokens', 'num', 2.40, ''],
        'realtime_audio_out_usd' => ['Natural voice', 'Realtime: audio output, US$ per 1M tokens', 'num', 20.0, ''],

        // ---- Limits that protect your OpenAI bill
        'daily_cost_cap_usd' => ['Safety limits', 'Stop all paid AI for the day after spending (US$)', 'num', 20,
            'Your total OpenAI cost per day (UTC). 0 = no limit. Protects you from surprises.'],
        'user_daily_tokens' => ['Safety limits', 'Most tokens one user may use per day', 'int', 3000000,
            '0 = no limit.'],
        'user_requests_per_min' => ['Safety limits', 'Most translation requests per user per minute', 'int', 40, ''],
        'user_voice_per_min' => ['Safety limits', 'Most voice requests per user per minute', 'int', 40, ''],
        'signins_per_hour_ip' => ['Safety limits', 'Most sign-ins per hour from one internet address', 'int', 20, ''],

        // ---- App control
        'maintenance' => ['App control', 'Maintenance mode (paid AI paused for everyone)', 'bool', 0, ''],
        'maintenance_message' => ['App control', 'Maintenance message', 'text',
            'Best AI is being updated. Please try again in a few minutes.', ''],
        'announcement' => ['App control', 'Message shown on the app\'s main screen', 'long', '',
            'Leave empty for none.'],
        'new_signups' => ['App control', 'Allow new users to sign up', 'bool', 1, ''],
        'min_version_code' => ['App control', 'Oldest app version allowed (versionCode)', 'int', 0,
            'Older apps are asked to update. 0 = any.'],
        'allow_on_device' => ['App control', 'Show "On this phone" (free on-device AI)', 'bool', 1, ''],
        'allow_own_gemini' => ['App control', 'Show "Gemini with your own key"', 'bool', 1, ''],
        'allow_own_openai' => ['App control', 'Show "ChatGPT with your own key"', 'bool', 1, ''],
        'support_email' => ['App control', 'Support email shown in the app and the privacy page', 'text', '', ''],
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Db::all('SELECT name, value FROM settings') as $row) {
                self::$cache[$row['name']] = $row['value'];
            }
        }
        $values = [];
        foreach (self::DEFS as $name => $def) {
            $values[$name] = self::convert($def[2], self::$cache[$name] ?? $def[3]);
        }
        return $values;
    }

    public static function get(string $name): mixed
    {
        if (!isset(self::DEFS[$name])) {
            throw new InvalidArgumentException("Unknown setting $name");
        }
        return self::all()[$name];
    }

    public static function int(string $name): int
    {
        return (int) self::get($name);
    }

    public static function num(string $name): float
    {
        return (float) self::get($name);
    }

    public static function str(string $name): string
    {
        return (string) self::get($name);
    }

    public static function on(string $name): bool
    {
        return (bool) self::get($name);
    }

    /** Checks and stores a value typed in the admin panel. Returns an error message or null. */
    public static function save(string $name, string $raw): ?string
    {
        if (!isset(self::DEFS[$name])) {
            return 'Unknown setting.';
        }
        [, $label, $type] = self::DEFS[$name];
        $raw = trim($raw);
        switch ($type) {
            case 'int':
                if (!preg_match('/^\d{1,15}$/', str_replace([',', '_', ' '], '', $raw))) {
                    return "$label: enter a whole number (0 or more).";
                }
                $raw = (string) (int) str_replace([',', '_', ' '], '', $raw);
                break;
            case 'num':
                if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 1e9) {
                    return "$label: enter a number (0 or more).";
                }
                $raw = (string) (float) $raw;
                break;
            case 'bool':
                $raw = in_array($raw, ['1', 'on', 'true', 'yes'], true) ? '1' : '0';
                break;
            case 'text':
                $raw = Util::cleanText(str_replace(["\r", "\n"], ' ', $raw), 300);
                if ($name === 'voice_method' && !in_array($raw, ['auto', 'speech', 'realtime'], true)) {
                    return 'How the voice is made: type auto, speech or realtime.';
                }
                if (str_ends_with($name, '_model') && !preg_match('/^[A-Za-z0-9._:\-]{1,80}$/', $raw)) {
                    return "$label: letters, numbers, dots and dashes only.";
                }
                if ($name === 'speech_ends' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                    return "$label: use the form 2027-01-06.";
                }
                if ($name === 'support_email' && $raw !== '' && !filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                    return "$label: that isn't an email address.";
                }
                break;
            default:
                $raw = Util::cleanText($raw, 2000);
        }
        Db::run('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?',
            [$name, $raw, $raw]);
        self::$cache = null;
        return null;
    }

    /** Values that aren't settings (e.g. a cached Google access token), kept in the same table. */
    public static function hidden(string $name): ?string
    {
        $value = Db::value('SELECT value FROM settings WHERE name = ?', ['_' . $name]);
        return $value === null ? null : (string) $value;
    }

    public static function setHidden(string $name, string $value): void
    {
        Db::run('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?',
            ['_' . $name, $value, $value]);
    }

    private static function convert(string $type, mixed $value): mixed
    {
        return match ($type) {
            'int' => (int) $value,
            'num' => (float) $value,
            'bool' => (bool) (int) $value,
            default => (string) $value,
        };
    }
}
