<?php
declare(strict_types=1);

/** Token balances. Every change is written to the ledger, inside one transaction. */
final class Wallet
{
    /** Adds (or with a negative number, removes) tokens. Returns the new balance. */
    public static function add(int $userId, int $tokens, string $kind, string $detail): int
    {
        return Db::tx(static function () use ($userId, $tokens, $kind, $detail): int {
            $balance = (int) Db::value('SELECT tokens FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $new = max(0, $balance + $tokens);
            $change = $new - $balance;
            Db::run('UPDATE users SET tokens = ?, total_bought = total_bought + ? WHERE id = ?',
                [$new, $kind === 'purchase' ? $tokens : ($kind === 'refund' ? $tokens : 0), $userId]);
            Db::insert('INSERT INTO ledger (user_id, kind, tokens, balance_after, detail, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$userId, $kind, $change, $new, Util::cleanText($detail, 255), Db::now()]);
            return $new;
        });
    }

    /**
     * Takes the tokens one request used. The balance never goes below zero: when the last request
     * costs a little more than what was left, the difference is written off (and noted).
     */
    public static function charge(int $userId, int $tokens, int $costMicro, string $what, string $detail = ''): int
    {
        $tokens = max(0, $tokens);
        return Db::tx(static function () use ($userId, $tokens, $costMicro, $what, $detail): int {
            $balance = (int) Db::value('SELECT tokens FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $new = max(0, $balance - $tokens);
            $taken = $balance - $new;
            if ($taken < $tokens) {
                $detail = trim($detail . ' (' . ($tokens - $taken) . ' not covered)');
            }
            Db::run('UPDATE users SET tokens = ?, total_used = total_used + ?, total_cost_micro = total_cost_micro + ? '
                . 'WHERE id = ?', [$new, $tokens, $costMicro, $userId]);
            Db::insert('INSERT INTO ledger (user_id, kind, tokens, balance_after, cost_micro, what, detail, created_at) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$userId, 'use', -$taken, $new, $costMicro, $what, Util::cleanText($detail, 255), Db::now()]);
            Db::run('INSERT INTO usage_daily (day, user_id, requests, tokens, cost_micro) VALUES (?, ?, 1, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE requests = requests + 1, tokens = tokens + ?, cost_micro = cost_micro + ?',
                [gmdate('Y-m-d'), $userId, $tokens, $costMicro, $tokens, $costMicro]);
            return $new;
        });
    }

    /**
     * Checks, before calling OpenAI, that this user may: not paused, not blocked, enough tokens,
     * under the daily limits. Throws ApiError with a message for the app otherwise.
     */
    public static function checkCanSpend(array $user): void
    {
        if (Settings::on('maintenance')) {
            throw new ApiError(503, 'maintenance', Settings::str('maintenance_message'), 300);
        }
        if ($user['status'] !== 'active') {
            throw new ApiError(403, 'blocked', 'This account is blocked. Contact support if you think this is a mistake.');
        }
        if ((int) $user['tokens'] < max(1, Settings::int('min_tokens_to_start'))) {
            throw new ApiError(402, 'no_tokens', 'You\'ve used all your tokens. Open Best AI Translator and tap '
                . '"Buy tokens" to keep translating.');
        }
        $userCap = Settings::int('user_daily_tokens');
        if ($userCap > 0) {
            $used = (int) Db::value('SELECT tokens FROM usage_daily WHERE day = ? AND user_id = ?',
                [gmdate('Y-m-d'), $user['id']]);
            if ($used >= $userCap) {
                throw new ApiError(429, 'daily_limit', 'You reached today\'s limit. It resets at midnight (UTC).',
                    self::secondsToMidnight());
            }
        }
        $capUsd = Settings::num('daily_cost_cap_usd');
        if ($capUsd > 0 && self::spentTodayMicro() >= $capUsd * 1_000_000) {
            Log::warn('Daily spending limit reached; paid AI paused until midnight UTC.');
            throw new ApiError(503, 'busy', 'Best AI is very busy today. Please try again later.',
                self::secondsToMidnight());
        }
    }

    /** Your total OpenAI cost today (UTC), in millionths of a dollar. */
    public static function spentTodayMicro(): int
    {
        return (int) (Db::value('SELECT COALESCE(SUM(cost_micro), 0) FROM usage_daily WHERE day = ?',
            [gmdate('Y-m-d')]) ?? 0);
    }

    private static function secondsToMidnight(): int
    {
        return 86400 - (time() % 86400);
    }
}
