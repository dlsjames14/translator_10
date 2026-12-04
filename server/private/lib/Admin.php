<?php
declare(strict_types=1);

/**
 * Admin panel security: password + 6-digit code from an authenticator app, locked after repeated
 * wrong tries, sessions that end after 30 idle minutes, a check on every form (CSRF), and a log
 * of every change.
 */
final class Admin
{
    private const IDLE_SECONDS = 1800;
    private const MAX_SECONDS = 12 * 3600;
    private const MAX_FAILS = 5;
    private const LOCK_MINUTES = 15;

    public static function startSession(): void
    {
        Util::requireHttps();
        $allowed = Config::get('admin_allowed_ips', []);
        if (is_array($allowed) && $allowed !== [] && !in_array(Util::clientIp(), $allowed, true)) {
            http_response_code(404);
            exit('Not found');
        }
        $dir = BAT_PRIVATE . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);   // not the shared server folder other sites can read
        }
        $secure = Util::isHttps();
        session_name($secure ? '__Host-bat_admin' : 'bat_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true,
            'samesite' => 'Strict']);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::MAX_SECONDS);
        session_start();
        $now = time();
        if (isset($_SESSION['admin_id'])) {
            $idle = $now - (int) ($_SESSION['last'] ?? 0);
            $age = $now - (int) ($_SESSION['started'] ?? 0);
            $agent = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($idle > self::IDLE_SECONDS || $age > self::MAX_SECONDS || ($_SESSION['agent'] ?? '') !== $agent) {
                self::clear();
            }
        }
        $_SESSION['last'] = $now;
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = Util::randomToken(32);
        }
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . Util::h($_SESSION['csrf'] ?? '') . '">';
    }

    /** Every form sends the session's secret back; a page on another site can't know it. */
    public static function checkCsrf(): void
    {
        $sent = (string) ($_POST['csrf'] ?? '');
        if ($sent === '' || !hash_equals((string) ($_SESSION['csrf'] ?? ''), $sent)) {
            http_response_code(400);
            exit('This form expired. Go back, reload the page and try again.');
        }
    }

    /** The signed-in admin (password and code both checked), or null. */
    public static function current(): ?array
    {
        if (($_SESSION['stage'] ?? '') !== 'in' || empty($_SESSION['admin_id'])) {
            return null;
        }
        return Db::one('SELECT id, username, last_login_at, last_login_ip FROM admins WHERE id = ?',
            [(int) $_SESSION['admin_id']]);
    }

    /** Step 1: the password. Returns an error message, or null when the next step is the code. */
    public static function checkPassword(string $username, string $password): ?string
    {
        $ip = Util::clientIp();
        if (!RateLimit::hit('admin-login|' . $ip, 20, 900)) {
            return 'Too many tries from this network. Wait 15 minutes.';
        }
        $admin = Db::one('SELECT * FROM admins WHERE username = ?', [mb_substr($username, 0, 64)]);
        if ($admin === null) {
            self::hash($password);   // takes as long as checking a real password, so timing reveals nothing
            return 'Wrong username or password.';
        }
        if ($admin['locked_until'] !== null && strtotime($admin['locked_until'] . ' UTC') > time()) {
            return 'Too many wrong tries. This account is locked for ' . self::LOCK_MINUTES . ' minutes.';
        }
        if (!password_verify($password, (string) $admin['password_hash'])) {
            $fails = (int) $admin['failed_logins'] + 1;
            Db::run('UPDATE admins SET failed_logins = ?, locked_until = ? WHERE id = ?', [
                $fails >= self::MAX_FAILS ? 0 : $fails,
                $fails >= self::MAX_FAILS ? Db::at(time() + self::LOCK_MINUTES * 60) : null,
                $admin['id']]);
            self::log((int) $admin['id'], 'login_failed', 'Wrong password');
            return 'Wrong username or password.';
        }
        if (password_needs_rehash((string) $admin['password_hash'], self::algorithm())) {
            Db::run('UPDATE admins SET password_hash = ? WHERE id = ?', [self::hash($password), $admin['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['stage'] = $admin['totp_secret'] === '' ? 'setup' : 'code';
        $_SESSION['started'] = time();
        $_SESSION['agent'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $_SESSION['csrf'] = Util::randomToken(32);
        return null;
    }

    /** Step 2: the 6-digit code. */
    public static function checkCode(string $code): ?string
    {
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        $admin = Db::one('SELECT * FROM admins WHERE id = ?', [$id]);
        if ($admin === null || ($_SESSION['stage'] ?? '') !== 'code') {
            self::clear();
            return 'Please sign in again.';
        }
        if (!RateLimit::hit('admin-code|' . $id, 6, 300)) {
            self::clear();
            return 'Too many wrong codes. Sign in again in 5 minutes.';
        }
        $secret = Crypto::decrypt((string) $admin['totp_secret']);
        $step = $secret === null ? null : Totp::verify($secret, $code, (int) $admin['totp_last_step']);
        if ($step === null) {
            self::log($id, 'login_failed', 'Wrong code');
            return 'That code isn\'t right. Check the time on your phone, and use the newest code.';
        }
        self::finishLogin($admin, $step);
        return null;
    }

    /** First sign-in: link an authenticator app. */
    public static function finishSetup(string $secret, string $code): ?string
    {
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        $admin = Db::one('SELECT * FROM admins WHERE id = ?', [$id]);
        if ($admin === null || ($_SESSION['stage'] ?? '') !== 'setup') {
            self::clear();
            return 'Please sign in again.';
        }
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            return 'That code isn\'t right. Make sure you added the key exactly, then type the newest code.';
        }
        Db::run('UPDATE admins SET totp_secret = ? WHERE id = ?', [Crypto::encrypt($secret), $id]);
        self::log($id, '2fa_setup', 'Authenticator app linked');
        self::finishLogin($admin, $step);
        return null;
    }

    private static function finishLogin(array $admin, int $step): void
    {
        session_regenerate_id(true);
        $_SESSION['stage'] = 'in';
        $_SESSION['csrf'] = Util::randomToken(32);
        unset($_SESSION['setup_secret']);
        Db::run('UPDATE admins SET totp_last_step = ?, failed_logins = 0, locked_until = NULL, last_login_at = ?, '
            . 'last_login_ip = ? WHERE id = ?', [$step, Db::now(), Util::clientIp(), $admin['id']]);
        self::log((int) $admin['id'], 'login', 'Signed in');
    }

    public static function clear(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    private static function algorithm(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    /** Rules for admin passwords. Returns an error message or null. */
    public static function passwordProblem(string $password, string $username): ?string
    {
        if (mb_strlen($password) < 12) {
            return 'Use at least 12 characters.';
        }
        if (stripos($password, $username) !== false && $username !== '') {
            return 'Don\'t include the username in the password.';
        }
        if (in_array(strtolower($password), ['password1234', '123456789012', 'qwertyuiop12', 'admin1234567'], true)) {
            return 'That password is too easy to guess.';
        }
        return null;
    }

    public static function log(?int $adminId, string $action, string $detail = ''): void
    {
        Db::insert('INSERT INTO admin_log (admin_id, action, detail, ip, created_at) VALUES (?, ?, ?, ?, ?)',
            [$adminId, $action, Util::cleanText($detail, 500), Util::clientIp(), Db::now()]);
    }
}
