<?php
declare(strict_types=1);

// Daily task: takes back the tokens of refunded Google Play purchases.
// Hosting control panel → Cron jobs → once a day:
//     php /home/YOU/private/cron/refunds.php
// (Or, if your host can only call a web address: set cron_key in config.php and call
//  https://your-site/cron.php?key=THAT-KEY once a day.)

if (PHP_SAPI !== 'cli' && !defined('BAT_CRON_WEB')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/bootstrap.php';

try {
    $count = Purchases::processRefunds();
    echo gmdate('Y-m-d H:i') . " refund check done: $count refunded\n";
} catch (Throwable $e) {
    Log::error($e);
    echo 'Refund check failed: ' . $e->getMessage() . "\n";
    exit(1);
}
// Tidy up old rows the app no longer needs.
Db::run('DELETE FROM auth_steps WHERE expires_at < ?', [Db::now()]);
Db::run('DELETE FROM rate_limits WHERE until_ts < ?', [time()]);
Db::run('DELETE FROM sessions WHERE expires_at < ?', [Db::now()]);
