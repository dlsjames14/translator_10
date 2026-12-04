<?php
declare(strict_types=1);

/** "At most N times per period" counters, kept in the database. */
final class RateLimit
{
    /** Counts one more use. Returns false when the limit for this period is already reached. */
    public static function hit(string $bucket, int $limit, int $periodSeconds): bool
    {
        if ($limit <= 0) {
            return true;
        }
        $now = time();
        $until = intdiv($now, $periodSeconds) * $periodSeconds + $periodSeconds;
        $key = substr(hash('sha256', $bucket), 0, 40) . '|' . $until;
        Db::run('INSERT INTO rate_limits (bucket, hits, until_ts) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$key, $until]);
        $hits = (int) Db::value('SELECT hits FROM rate_limits WHERE bucket = ?', [$key]);
        if (random_int(1, 200) === 1) {
            Db::run('DELETE FROM rate_limits WHERE until_ts < ?', [$now]);
        }
        return $hits <= $limit;
    }

    /** How many uses were counted in the current period (without counting one more). */
    public static function count(string $bucket, int $periodSeconds): int
    {
        $until = intdiv(time(), $periodSeconds) * $periodSeconds + $periodSeconds;
        $key = substr(hash('sha256', $bucket), 0, 40) . '|' . $until;
        return (int) (Db::value('SELECT hits FROM rate_limits WHERE bucket = ?', [$key]) ?? 0);
    }

    public static function clear(string $bucket, int $periodSeconds): void
    {
        $until = intdiv(time(), $periodSeconds) * $periodSeconds + $periodSeconds;
        $key = substr(hash('sha256', $bucket), 0, 40) . '|' . $until;
        Db::run('DELETE FROM rate_limits WHERE bucket = ?', [$key]);
    }
}
