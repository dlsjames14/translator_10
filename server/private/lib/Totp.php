<?php
declare(strict_types=1);

/** 6-digit codes from an authenticator app (Google Authenticator, Microsoft Authenticator…), RFC 6238. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    /**
     * Checks a code (this 30-second step or the one before/after, for clock drift).
     * Returns the step it matched (to refuse reusing it), or null.
     */
    public static function verify(string $secret, string $code, int $lastUsedStep = 0): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $key = self::unbase32($secret);
        $now = intdiv(time(), 30);
        foreach ([0, -1, 1] as $offset) {
            $step = $now + $offset;
            if ($step > $lastUsedStep && hash_equals(self::code($key, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    public static function code(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    public static function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/' . rawurlencode('Best AI Translator:' . $account) . '?secret=' . $secret
            . '&issuer=' . rawurlencode('Best AI Translator') . '&digits=6&period=30';
    }

    public static function base32(string $raw): string
    {
        $bits = '';
        foreach (str_split($raw) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function unbase32(string $text): string
    {
        $text = strtoupper(preg_replace('/[\s=]+/', '', $text) ?? '');
        $bits = '';
        foreach (str_split($text) as $char) {
            $index = strpos(self::ALPHABET, $char);
            if ($index === false) {
                return '';
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
