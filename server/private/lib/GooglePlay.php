<?php
declare(strict_types=1);

/**
 * Google Play: checks purchases, marks them used ("consumed") so they can be bought again, and
 * finds refunds. Signs in to Google with the service account key file from config.php.
 */
final class GooglePlay
{
    private static function api(): string
    {
        return rtrim(Config::str('play_api_base') ?: 'https://androidpublisher.googleapis.com/androidpublisher/v3', '/')
            . '/applications/' . rawurlencode(Config::str('play_package_name'));
    }

    /** The purchase as Google sees it (ProductPurchaseV2), or throws. */
    public static function purchase(string $purchaseToken): array
    {
        [$status, $data] = self::call('GET', '/purchases/productsv2/tokens/' . rawurlencode($purchaseToken));
        if ($status === 404 || $status === 400 || $status === 410) {
            throw new ApiError(400, 'bad_purchase', 'Google Play doesn\'t know this purchase.');
        }
        if ($status !== 200) {
            Log::warn("Google Play purchase check failed ($status): " . substr(json_encode($data), 0, 300));
            throw new ApiError(502, 'play_unavailable', 'Couldn\'t check the purchase with Google Play right now. '
                . 'Your payment is safe: it will be added automatically next time you open the app.', 60);
        }
        return $data;
    }

    /** Marks a purchase as used up, so the same pack can be bought again (this also acknowledges it). */
    public static function consume(string $productId, string $purchaseToken): bool
    {
        [$status] = self::call('POST', '/purchases/products/' . rawurlencode($productId) . '/tokens/'
            . rawurlencode($purchaseToken) . ':consume');
        return $status >= 200 && $status < 300;
    }

    /**
     * Purchases refunded or cancelled since $sinceMs (milliseconds).
     *
     * @return array<array{purchaseToken: string, orderId: string, voidedTimeMillis: string}>
     */
    public static function voided(int $sinceMs): array
    {
        $all = [];
        $page = '';
        for ($i = 0; $i < 20; $i++) {
            $query = ['startTime' => (string) $sinceMs, 'type' => '0', 'maxResults' => '1000'];
            if ($page !== '') {
                $query['token'] = $page;
            }
            [$status, $data] = self::call('GET', '/purchases/voidedpurchases?' . http_build_query($query));
            if ($status !== 200) {
                throw new RuntimeException('Google Play refused the refund check (' . $status . '): '
                    . substr((string) ($data['error']['message'] ?? ''), 0, 200));
            }
            foreach ($data['voidedPurchases'] ?? [] as $item) {
                $all[] = $item;
            }
            $page = (string) ($data['tokenPagination']['nextPageToken'] ?? '');
            if ($page === '') {
                break;
            }
        }
        return $all;
    }

    /** Checks the service account works (admin panel). */
    public static function check(): string
    {
        try {
            self::voided((time() - 3600) * 1000);
            return '✓ Google Play answered: purchases can be checked.';
        } catch (Throwable $e) {
            return '✗ ' . $e->getMessage();
        }
    }

    // ------------------------------------------------------------------------------------------

    private static function call(string $method, string $path): array
    {
        $curl = curl_init(self::api() . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::accessToken(), 'Content-Length: 0'],
        ]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, '');
        }
        $reply = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $data = is_string($reply) && $reply !== '' ? json_decode($reply, true) : [];
        return [$status, is_array($data) ? $data : []];
    }

    /** A short-lived Google access token, made with the service account's private key. */
    private static function accessToken(): string
    {
        $cached = json_decode((string) Settings::hidden('play_access_token'), true);
        if (is_array($cached) && ($cached['exp'] ?? 0) > time() + 120 && !empty($cached['token'])) {
            return (string) $cached['token'];
        }
        $file = (string) Config::get('play_service_account_file', '');
        $account = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($account) || empty($account['client_email']) || empty($account['private_key'])) {
            throw new RuntimeException('The Google service account file is missing or not valid (see config.php).');
        }
        $tokenUri = (string) ($account['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $now = time();
        $header = Util::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = Util::b64url(json_encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/androidpublisher',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $signature = '';
        if (!openssl_sign("$header.$claims", $signature, (string) $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Couldn\'t use the service account\'s private key.');
        }
        $curl = curl_init($tokenUri);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "$header.$claims." . Util::b64url($signature),
            ]),
        ]);
        $reply = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $data = is_string($reply) ? json_decode($reply, true) : null;
        if ($status !== 200 || empty($data['access_token'])) {
            throw new RuntimeException('Google refused the service account (' . $status . '): '
                . substr((string) ($data['error_description'] ?? $data['error'] ?? ''), 0, 200));
        }
        Settings::setHidden('play_access_token', json_encode([
            'token' => $data['access_token'],
            'exp' => $now + (int) ($data['expires_in'] ?? 3600),
        ]));
        return (string) $data['access_token'];
    }
}
