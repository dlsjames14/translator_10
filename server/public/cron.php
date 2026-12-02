<?php
declare(strict_types=1);

// For hosts that can only run a daily task by calling a web address: cron.php?key=<cron_key from config.php>.
// Turned off while cron_key is empty.

require __DIR__ . '/paths.php';

$key = Config::str('cron_key');
if (strlen($key) < 16 || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit('Not found');
}
header('Content-Type: text/plain; charset=utf-8');
define('BAT_CRON_WEB', true);
require BAT_PRIVATE . '/cron/refunds.php';
