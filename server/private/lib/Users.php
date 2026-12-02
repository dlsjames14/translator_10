<?php
declare(strict_types=1);

/** App users (Google accounts), their sign-ins and the one-time free tokens. */
final class Users
{
    private const SESSION_DAYS = 180;

    /** Google's account id is never stored; only this keyed hash of it. */
    public static function googleHash(string $sub): string
    {
        return hash_hmac('sha256', 'google|' . $sub, Config::secret());
    }

    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /**
     * The user for a Google account, created on first sign-in (with the free tokens, once per account
     * ever). Throws ApiError when sign-ups are closed or the account is blocked.
     */
    public static function signIn(string $sub, string $email, string $name): array
    {
        $hash = self::googleHash($sub);
        $email = Util::cleanText($email, 255);
        $name = Util::cleanText($name, 255);
        return Db::tx(static function () use ($hash, $email, $name): array {
            $user = Db::one('SELECT * FROM users WHERE google_hash = ? FOR UPDATE', [$hash]);
            if ($user !== null) {
                Db::run('UPDATE users SET email = ?, name = ?, last_seen_at = ? WHERE id = ?',
                    [$email, $name, Db::now(), $user['id']]);
                if ($user['status'] !== 'active') {
                    throw new ApiError(403, 'blocked', 'This account is blocked. Contact support if you think '
                        . 'this is a mistake.');
                }
                return self::find((int) $user['id']);
            }
            if (!Settings::on('new_signups')) {
                throw new ApiError(403, 'signups_closed', 'New sign-ups are paused right now. Please try again later.');
            }
            $id = Db::insert('INSERT INTO users (google_hash, account_ref, email, name, tokens, created_at, last_seen_at) '
                . 'VALUES (?, ?, ?, ?, 0, ?, ?)', [$hash, bin2hex(random_bytes(16)), $email, $name, Db::now(), Db::now()]);
            $free = Settings::int('free_tokens');
            if ($free > 0) {
                // INSERT IGNORE + row count: even two sign-ins at the same moment can't both get the gift.
                $granted = Db::run('INSERT IGNORE INTO free_gifts (google_hash, tokens, granted_at) VALUES (?, ?, ?)',
                    [$hash, $free, Db::now()])->rowCount();
                if ($granted === 1) {
                    Wallet::add($id, $free, 'free', 'Free tokens for new users');
                }
            }
            return self::find($id);
        });
    }

    /** A new sign-in for the app. Returns the token (shown once; only its hash is stored). */
    public static function createSession(int $userId, string $device): string
    {
        $token = 'bat_' . Util::randomToken(32);
        Db::insert('INSERT INTO sessions (user_id, token_hash, device, created_at, last_used_at, expires_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?)', [$userId, Util::hashToken($token), Util::cleanText($device, 120),
            Db::now(), Db::now(), Db::at(time() + self::SESSION_DAYS * 86400)]);
        // Keep at most 10 sign-ins per user (oldest go first).
        $old = Db::all('SELECT id FROM sessions WHERE user_id = ? ORDER BY id DESC LIMIT 100 OFFSET 10', [$userId]);
        foreach ($old as $row) {
            Db::run('DELETE FROM sessions WHERE id = ?', [$row['id']]);
        }
        return $token;
    }

    /** The signed-in user for an app token, or null. */
    public static function fromToken(string $token): ?array
    {
        if (!preg_match('/^bat_[A-Za-z0-9_\-]{43}$/', $token)) {
            return null;
        }
        $row = Db::one('SELECT s.id AS session_id, s.last_used_at AS session_used, u.* FROM sessions s '
            . 'JOIN users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.expires_at > ?',
            [Util::hashToken($token), Db::now()]);
        if ($row === null) {
            return null;
        }
        if (strtotime((string) $row['session_used'] . ' UTC') < time() - 600) {
            Db::run('UPDATE sessions SET last_used_at = ? WHERE id = ?', [Db::now(), $row['session_id']]);
            Db::run('UPDATE users SET last_seen_at = ? WHERE id = ?', [Db::now(), $row['id']]);
        }
        return $row;
    }

    public static function endSession(int $sessionId): void
    {
        Db::run('DELETE FROM sessions WHERE id = ?', [$sessionId]);
    }

    public static function endAllSessions(int $userId): void
    {
        Db::run('DELETE FROM sessions WHERE user_id = ?', [$userId]);
    }

    /**
     * Deletes an account and its personal data. Purchase and balance records stay (without the
     * person) because shops must keep sales records; the free-gift hash stays so the gift isn't
     * given twice.
     */
    public static function delete(int $userId): void
    {
        Db::tx(static function () use ($userId): void {
            Db::run('UPDATE purchases SET user_id = NULL WHERE user_id = ?', [$userId]);
            Db::run('UPDATE ledger SET user_id = NULL WHERE user_id = ?', [$userId]);
            Db::run('UPDATE reports SET user_id = NULL WHERE user_id = ?', [$userId]);
            Db::run('DELETE FROM usage_daily WHERE user_id = ?', [$userId]);
            Db::run('DELETE FROM sessions WHERE user_id = ?', [$userId]);
            Db::run('DELETE FROM users WHERE id = ?', [$userId]);
        });
    }

    /** What the app shows about the account. */
    public static function publicView(array $user): array
    {
        return [
            'email' => $user['email'],
            'name' => $user['name'],
            'tokens' => (int) $user['tokens'],
            'account_ref' => $user['account_ref'],
            'low' => (int) $user['tokens'] < Settings::int('low_tokens_warning'),
        ];
    }
}
