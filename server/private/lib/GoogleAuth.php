<?php
declare(strict_types=1);

/**
 * "Sign in with Google" in the browser (OAuth 2.0 authorization code flow). The answer comes
 * straight from Google to this server over HTTPS with your client secret, so it can be trusted.
 */
final class GoogleAuth
{
    public static function redirectUri(): string
    {
        return Config::baseUrl() . '/auth.php';
    }

    public static function authUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => Config::str('google_client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
            'access_type' => 'online',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Swaps the code Google gave the browser for the person's account details.
     *
     * @return array{sub: string, email: string, name: string}
     */
    public static function exchange(string $code): array
    {
        $tokenUrl = Config::str('google_token_url') ?: 'https://oauth2.googleapis.com/token';
        $curl = curl_init($tokenUrl);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => Config::str('google_client_id'),
                'client_secret' => Config::str('google_client_secret'),
                'redirect_uri' => self::redirectUri(),
                'grant_type' => 'authorization_code',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $reply = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $data = is_string($reply) ? json_decode($reply, true) : null;
        if ($status !== 200 || !is_array($data) || empty($data['id_token'])) {
            Log::warn('Google sign-in: token exchange failed (' . $status . ') ' . substr((string) ($data['error'] ?? ''), 0, 100));
            throw new RuntimeException('Google didn\'t confirm the sign-in. Please try again.');
        }
        $parts = explode('.', (string) $data['id_token']);
        $claims = count($parts) === 3 ? json_decode(Util::b64urlDecode($parts[1]), true) : null;
        if (!is_array($claims)) {
            throw new RuntimeException('Google sent an answer that couldn\'t be read.');
        }
        $issuerOk = in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true);
        $audienceOk = ($claims['aud'] ?? '') === Config::str('google_client_id');
        $fresh = (int) ($claims['exp'] ?? 0) > time() - 60;
        if (!$issuerOk || !$audienceOk || !$fresh || empty($claims['sub'])) {
            throw new RuntimeException('Google\'s answer didn\'t check out. Please try again.');
        }
        if (($claims['email_verified'] ?? false) !== true && ($claims['email_verified'] ?? '') !== 'true') {
            throw new RuntimeException('Please use a Google account with a confirmed email address.');
        }
        return [
            'sub' => (string) $claims['sub'],
            'email' => (string) ($claims['email'] ?? ''),
            'name' => (string) ($claims['name'] ?? ''),
        ];
    }

    // ------------------------------------------------------------------------------------------
    // One-time values for the sign-in steps

    /** Remembers a value for a few minutes (a "state" for Google, or a one-time code for the app). */
    public static function remember(string $kind, string $purpose, string $challenge, ?int $userId, int $seconds): string
    {
        $value = Util::randomToken(32);
        Db::run('DELETE FROM auth_steps WHERE expires_at < ?', [Db::now()]);
        Db::run('INSERT INTO auth_steps (id_hash, kind, purpose, challenge, user_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
            [Util::hashToken($kind . '|' . $value), $kind, $purpose, $challenge, $userId, Db::at(time() + $seconds)]);
        return $value;
    }

    /** Looks up and deletes a remembered value (each works once). */
    public static function takeBack(string $kind, string $value): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_\-]{43}$/', $value)) {
            return null;
        }
        $hash = Util::hashToken($kind . '|' . $value);
        return Db::tx(static function () use ($hash, $kind): ?array {
            $row = Db::one('SELECT * FROM auth_steps WHERE id_hash = ? AND kind = ? FOR UPDATE', [$hash, $kind]);
            if ($row === null) {
                return null;
            }
            Db::run('DELETE FROM auth_steps WHERE id_hash = ?', [$hash]);
            return strtotime($row['expires_at'] . ' UTC') >= time() ? $row : null;
        });
    }
}
