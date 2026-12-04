<?php
declare(strict_types=1);

/** Writes problems to private/logs/error.log (never keys, tokens or translated text). */
final class Log
{
    public static function error(Throwable $e): void
    {
        self::write('error', get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':'
            . $e->getLine());
    }

    public static function warn(string $message): void
    {
        self::write('warn', $message);
    }

    private static function write(string $level, string $message): void
    {
        // Never let a secret reach the log, even inside an error message.
        $message = preg_replace('/(sk-[A-Za-z0-9_\-]{6})[A-Za-z0-9_\-]+/', '$1…', $message) ?? $message;
        $message = preg_replace('/(Bearer\s+)\S+/i', '$1…', $message) ?? $message;
        $message = str_replace(["\r", "\n"], ' ', $message);
        $dir = BAT_PRIVATE . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $file = $dir . '/error.log';
        if (is_file($file) && filesize($file) > 5_000_000) {
            @rename($file, $file . '.old');
        }
        @file_put_contents($file, gmdate('Y-m-d H:i:s') . " [$level] " . mb_substr($message, 0, 1000) . "\n",
            FILE_APPEND | LOCK_EX);
    }
}
