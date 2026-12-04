<?php
declare(strict_types=1);

/** The values in private/config.php. */
final class Config
{
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing private/config.php. Copy config.sample.php to config.php and fill it in.');
        }
        $values = require $file;
        if (!is_array($values)) {
            http_response_code(500);
            exit('private/config.php must return an array.');
        }
        self::$values = $values;
        if (strlen(self::secret()) < 32 || str_contains((string) ($values['app_secret'] ?? ''), 'CHANGE-ME')) {
            http_response_code(500);
            exit('Set a long random app_secret in private/config.php first.');
        }
    }

    /** For tests. */
    public static function set(array $values): void
    {
        self::$values = $values;
    }

    public static function get(string $name, mixed $default = null): mixed
    {
        return self::$values[$name] ?? $default;
    }

    public static function str(string $name): string
    {
        $value = self::$values[$name] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    public static function baseUrl(): string
    {
        return rtrim(self::str('base_url'), '/');
    }

    /** True when a value is still the placeholder from config.sample.php. */
    public static function missing(string $name): bool
    {
        $value = self::str($name);
        return $value === '' || str_contains($value, 'CHANGE-ME');
    }

    /** 32 bytes derived from app_secret, for keyed hashes and encryption. */
    public static function secret(): string
    {
        $raw = (string) (self::$values['app_secret'] ?? '');
        return $raw === '' ? '' : hash('sha256', 'bat-secret|' . $raw, true);
    }
}
