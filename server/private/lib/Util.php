<?php
declare(strict_types=1);

/** Small helpers used everywhere. */
final class Util
{
    /** A random value that can't be guessed, safe in URLs. */
    public static function randomToken(int $bytes = 32): string
    {
        return self::b64url(random_bytes($bytes));
    }

    public static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad > 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($value, true);
        return $raw === false ? '' : $raw;
    }

    /** How secrets (session tokens, codes) are stored: only this hash, never the value. */
    public static function hashToken(string $token): string
    {
        return hash_hmac('sha256', $token, Config::secret());
    }

    /** The visitor's IP address. Behind Cloudflare or a proxy, set trusted_ip_header in config.php. */
    public static function clientIp(): string
    {
        $header = Config::str('trusted_ip_header');   // e.g. HTTP_CF_CONNECTING_IP
        if ($header !== '' && !empty($_SERVER[$header])) {
            $ip = trim(explode(',', (string) $_SERVER[$header])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        // Common on shared hosting and behind Cloudflare.
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            && Config::str('trusted_ip_header') !== '';
    }

    /** Refuses plain http (passwords and tokens must never travel unencrypted). */
    public static function requireHttps(): void
    {
        if (self::isHttps() || Config::get('allow_http') === true || PHP_SAPI === 'cli') {
            return;
        }
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Please use https://');
    }

    /** Headers that stop the pages from being framed, sniffed or cached. */
    public static function securityHeaders(string $nonce = ''): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
        $script = $nonce === '' ? "'none'" : "'nonce-$nonce'";
        $style = $nonce === '' ? "'unsafe-inline'" : "'nonce-$nonce'";
        header("Content-Security-Policy: default-src 'none'; script-src $script; style-src $style; style-src-attr 'unsafe-inline'; img-src 'self' data:; "
            . "form-action 'self' https://accounts.google.com; frame-ancestors 'none'; base-uri 'none'");
    }

    public static function h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Removes control characters (except new lines and tabs) and cuts to a length. */
    public static function cleanText(mixed $value, int $max): string
    {
        if (!is_string($value)) {
            return '';
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return mb_substr($value, 0, $max);
    }

    public static function formatTokens(int|float $tokens): string
    {
        return number_format((float) $tokens, 0, '.', ',');
    }

    public static function usd(int|float $micro, int $decimals = 2): string
    {
        $value = $micro / 1_000_000;
        return ($value < 0 ? '-$' : '$') . number_format(abs($value), $decimals, '.', ',');
    }
}
