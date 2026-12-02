<?php
declare(strict_types=1);

// Loaded first by every page in the public folder. The code and the secrets live here, outside
// the web folder, so nobody can download them.

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('Best AI Translator needs PHP 8.1 or newer.');
}

define('BAT_PRIVATE', __DIR__);
define('BAT_VERSION', '1.0');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^[A-Za-z]+$/', $class) === 1) {
        $file = __DIR__ . '/lib/' . $class . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    Log::error($e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (defined('BAT_API')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['error' => ['code' => 'server_error',
            'message' => 'The server had a problem. Please try again in a moment.']]);
    } else {
        echo 'The server had a problem. It was written to the error log (private/logs).';
    }
});

Config::load(__DIR__ . '/config.php');
