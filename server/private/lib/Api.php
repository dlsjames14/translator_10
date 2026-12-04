<?php
declare(strict_types=1);

/** Plumbing for api.php: JSON in, JSON out, who's asking. */
final class Api
{
    public static function start(): void
    {
        define('BAT_API', true);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if (!Util::isHttps() && Config::get('allow_http') !== true) {
            self::fail(new ApiError(403, 'https_required', 'Please use https.'));
        }
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function fail(ApiError $error): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            if ($error->retryAfter > 0) {
                header('Retry-After: ' . $error->retryAfter);
            }
        }
        self::json(['error' => [
            'code' => $error->errorCode,
            'message' => $error->getMessage(),
            'retry_after' => $error->retryAfter,
        ]], $error->status);
    }

    public static function requireMethod(string $method): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
            throw new ApiError(405, 'method', 'Use ' . $method . '.');
        }
    }

    /** The JSON body (an object), at most $maxBytes long. */
    public static function body(int $maxBytes): array
    {
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > $maxBytes) {
            throw new ApiError(413, 'too_large', 'This request is too large. Try selecting a smaller area.');
        }
        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($raw === false || strlen($raw) > $maxBytes) {
            throw new ApiError(413, 'too_large', 'This request is too large. Try selecting a smaller area.');
        }
        $data = json_decode($raw, true, 32);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new ApiError(400, 'bad_request', 'The request couldn\'t be read.');
        }
        return $data;
    }

    /** The app's sign-in token from the request headers ('' if none). */
    public static function token(): string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $name) {
            $value = (string) ($_SERVER[$name] ?? '');
            if (stripos($value, 'Bearer ') === 0) {
                return trim(substr($value, 7));
            }
        }
        // Some shared hosts drop the Authorization header, so the app sends this one too.
        return trim((string) ($_SERVER['HTTP_X_APP_TOKEN'] ?? ''));
    }

    /** The signed-in user, or a "signed out" error. */
    public static function user(): array
    {
        $token = self::token();
        $user = $token === '' ? null : Users::fromToken($token);
        if ($user === null) {
            throw new ApiError(401, 'signed_out', 'Please sign in again in Best AI Translator.');
        }
        $version = (int) ($_SERVER['HTTP_X_APP_VERSION'] ?? 0);
        if ($version > 0 && $version !== (int) $user['app_version']) {
            Db::run('UPDATE users SET app_version = ? WHERE id = ?', [$version, $user['id']]);
        }
        return $user;
    }

    /** Old app versions are asked to update (min version set in the admin panel). */
    public static function checkVersion(): void
    {
        $min = Settings::int('min_version_code');
        $version = (int) ($_SERVER['HTTP_X_APP_VERSION'] ?? 0);
        if ($min > 0 && $version > 0 && $version < $min) {
            throw new ApiError(426, 'update_required', 'Please update Best AI Translator in Google Play to keep translating.');
        }
    }

    public static function limit(string $bucket, int $perMinute): void
    {
        if (!RateLimit::hit($bucket, $perMinute, 60)) {
            throw new ApiError(429, 'too_fast', 'Too many requests. Please wait a few seconds.', 10);
        }
    }
}
