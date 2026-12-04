<?php
declare(strict_types=1);

/**
 * Turns what OpenAI reports for a request into your cost and the tokens the user pays.
 *
 * Costs are in millionths of a US dollar ("micro"). A price of $X per 1M tokens means each token
 * costs X micro, so cost = tokens × price. The user pays cost ÷ (your cost of one token), rounded
 * up: with the defaults, one token the AI reads = 1 token, one token it writes = 5 tokens.
 */
final class Pricing
{
    public static function tokensFor(float $costMicro): int
    {
        if ($costMicro <= 0) {
            return 0;
        }
        $value = Settings::num('token_value_usd');   // US$ per 1M tokens = micro per token
        if ($value <= 0) {
            $value = 0.10;
        }
        return max(1, (int) ceil($costMicro / $value - 1e-9));
    }

    /** Chat Completions "usage". */
    public static function chatCost(array $usage): float
    {
        $prompt = (int) ($usage['prompt_tokens'] ?? 0);
        $cached = (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
        $cached = min($cached, $prompt);
        $output = (int) ($usage['completion_tokens'] ?? 0);
        return ($prompt - $cached) * Settings::num('chat_in_usd')
            + $cached * Settings::num('chat_cached_usd')
            + $output * Settings::num('chat_out_usd');
    }

    public static function transcribeCost(float $seconds): float
    {
        return max(1.0, $seconds) / 60 * Settings::num('transcribe_usd_min') * 1_000_000;
    }

    public static function speechCost(float $seconds): float
    {
        return $seconds / 60 * Settings::num('speech_usd_min') * 1_000_000;
    }

    /** Realtime "response.done" usage (we only send text, and get audio, sometimes text, back). */
    public static function realtimeCost(array $usage): float
    {
        $in = (int) ($usage['input_tokens'] ?? 0);
        $outDetails = $usage['output_token_details'] ?? [];
        $outAudio = (int) ($outDetails['audio_tokens'] ?? 0);
        $outText = (int) ($outDetails['text_tokens'] ?? max(0, (int) ($usage['output_tokens'] ?? 0) - $outAudio));
        return $in * Settings::num('realtime_text_in_usd')
            + $outText * Settings::num('realtime_text_out_usd')
            + $outAudio * Settings::num('realtime_audio_out_usd');
    }

    /** Play Console price that earns "markup ×" your cost, before and after Google's fee. */
    public static function suggestedPrice(int $tokens): array
    {
        $cost = $tokens / 1_000_000 * Settings::num('token_value_usd');
        $markup = Settings::num('markup');
        $fee = min(99.0, Settings::num('google_fee_percent')) / 100;
        return [
            'cost' => $cost,
            'before_fee' => $cost * $markup,
            'after_fee' => $cost * $markup / (1 - $fee),
        ];
    }

    /** How many times your cost a pack really earns after Google's fee. */
    public static function multiple(int $tokens, int $priceMicro): float
    {
        $cost = $tokens / 1_000_000 * Settings::num('token_value_usd');
        $fee = min(99.0, Settings::num('google_fee_percent')) / 100;
        return $cost > 0 ? ($priceMicro / 1_000_000) * (1 - $fee) / $cost : 0.0;
    }
}
