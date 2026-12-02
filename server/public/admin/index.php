<?php
declare(strict_types=1);

// Best AI Translator — admin panel.
// Sign-in: username + password, then a 6-digit code from an authenticator app.

require dirname(__DIR__) . '/paths.php';

Admin::startSession();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    Admin::checkCsrf();
}

// ---------------------------------------------------------------------------------------------
// Signing in

$stage = $_SESSION['stage'] ?? '';
if ($stage !== 'in') {
    signInFlow($stage, $method);
    exit;
}
$admin = Admin::current();
if ($admin === null) {
    Admin::clear();
    go('dashboard');
}

// ---------------------------------------------------------------------------------------------
// Changes (every form posts here, then the page reloads: no double submits)

if ($method === 'POST') {
    handleAction((string) ($_POST['do'] ?? ''), $admin);
}

$page = (string) ($_GET['p'] ?? 'dashboard');
$pages = [
    'dashboard' => 'Dashboard', 'users' => 'Users', 'packs' => 'Token packs', 'settings' => 'Settings',
    'purchases' => 'Purchases', 'usage' => 'Usage', 'reports' => 'Reports', 'security' => 'Admins & log',
    'tools' => 'Checks',
];
if (!isset($pages[$page]) && $page !== 'user') {
    $page = 'dashboard';
}

Page::start(($pages[$page] ?? 'User') . ' · Best AI admin', true);
echo '<div class="row" style="justify-content:space-between"><h1>Best AI Translator</h1>'
    . '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="logout">'
    . '<span class="muted small">' . h($admin['username']) . '</span> <button class="light">Sign out</button></form></div>';
echo '<nav class="top">';
foreach ($pages as $key => $label) {
    $badge = '';
    if ($key === 'reports') {
        $new = (int) Db::value("SELECT COUNT(*) FROM reports WHERE status = 'new'");
        $badge = $new > 0 ? " ($new)" : '';
    }
    echo '<a href="?p=' . $key . '" class="' . ($key === $page || ($page === 'user' && $key === 'users') ? 'on' : '') . '">'
        . h($label . $badge) . '</a>';
}
echo '</nav>';
if (!empty($_SESSION['flash'])) {
    [$message, $good] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    echo '<div class="flash ' . ($good ? 'good' : 'badf') . '">' . nl2br(h($message)) . '</div>';
}

match ($page) {
    'users' => pageUsers(),
    'user' => pageUser((int) ($_GET['id'] ?? 0)),
    'packs' => pagePacks(),
    'settings' => pageSettings(),
    'purchases' => pagePurchases(),
    'usage' => pageUsage(),
    'reports' => pageReports(),
    'security' => pageSecurity($admin),
    'tools' => pageTools(),
    default => pageDashboard(),
};
Page::end();

// =============================================================================================
// Helpers

function h(mixed $value): string
{
    return Util::h((string) $value);
}

function n(mixed $value): string
{
    return Util::formatTokens((int) $value);
}

function go(string $page, array $query = []): never
{
    header('Location: ?' . http_build_query(['p' => $page] + $query));
    exit;
}

function flash(string $message, bool $good = true): void
{
    $_SESSION['flash'] = [$message, $good];
}

function postForm(string $action, string $inner, string $button, string $class = '', array $hidden = []): string
{
    $fields = Admin::csrfField() . '<input type="hidden" name="do" value="' . h($action) . '">';
    foreach ($hidden as $name => $value) {
        $fields .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }
    return '<form method="post">' . $fields . $inner . '<p><button class="' . h($class) . '">' . h($button)
        . '</button></p></form>';
}

function ago(?string $time): string
{
    if ($time === null || $time === '') {
        return '—';
    }
    $seconds = time() - (int) strtotime($time . ' UTC');
    return match (true) {
        $seconds < 120 => 'just now',
        $seconds < 7200 => intdiv($seconds, 60) . ' min ago',
        $seconds < 172800 => intdiv($seconds, 3600) . ' h ago',
        default => intdiv($seconds, 86400) . ' days ago',
    };
}

// =============================================================================================
// Sign-in screens

function signInFlow(string $stage, string $method): void
{
    if ((int) Db::value('SELECT COUNT(*) FROM admins') === 0) {
        Page::start('Admin');
        echo '<h1>No admin account yet</h1><p>Open <a href="../setup.php">setup.php</a> to create the first one.</p>';
        Page::end();
        return;
    }
    $error = null;
    if ($method === 'POST') {
        $do = (string) ($_POST['do'] ?? '');
        if ($do === 'login') {
            $error = Admin::checkPassword(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''));
        } elseif ($do === 'code') {
            $error = Admin::checkCode((string) ($_POST['code'] ?? ''));
        } elseif ($do === 'setup') {
            $error = Admin::finishSetup((string) ($_SESSION['setup_secret'] ?? ''), (string) ($_POST['code'] ?? ''));
        } elseif ($do === 'cancel') {
            Admin::clear();
        }
        if ($error === null) {
            go('dashboard');
        }
        $stage = $_SESSION['stage'] ?? '';
    }
    Page::start('Sign in · Best AI admin');
    echo '<h1>Best AI Translator</h1><p class="muted">Admin panel</p>';
    if ($error !== null) {
        echo '<div class="flash badf">' . h($error) . '</div>';
    }
    echo '<div class="card">';
    if ($stage === 'code') {
        echo '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="code">'
            . '<label for="code">6-digit code from your authenticator app</label>'
            . '<input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus required>'
            . '<p><button>Continue</button></p></form>';
        echo cancelForm();
    } elseif ($stage === 'setup') {
        if (empty($_SESSION['setup_secret'])) {
            $_SESSION['setup_secret'] = Totp::newSecret();
        }
        $secret = (string) $_SESSION['setup_secret'];
        $username = (string) Db::value('SELECT username FROM admins WHERE id = ?', [(int) $_SESSION['admin_id']]);
        echo '<h3>Protect the admin panel with a second step</h3>'
            . '<p>Install <b>Google Authenticator</b> (or Microsoft Authenticator) on your phone. Tap <b>+</b> → '
            . '<b>Enter a setup key</b>, then type:</p>'
            . '<p>Account: <code>Best AI Translator</code><br>Key: <code>' . h(trim(chunk_split($secret, 4, ' '))) . '</code><br>'
            . 'Type of key: Time based</p>'
            . '<p class="small"><a href="' . h(Totp::uri($secret, $username)) . '">Or tap here on the phone that has the app</a></p>'
            . '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="setup">'
            . '<label for="code">Then type the 6-digit code it shows</label>'
            . '<input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>'
            . '<p><button>Turn on and continue</button></p></form>'
            . '<p class="help">Keep the key somewhere safe (e.g. a password manager): if you lose your phone, '
            . 'another admin can reset it, or you can reset it in the database.</p>';
        echo cancelForm();
    } else {
        echo '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="login">'
            . '<label for="u">Username</label><input id="u" name="username" autocomplete="username" required autofocus>'
            . '<label for="pw">Password</label><input id="pw" type="password" name="password" autocomplete="current-password" required>'
            . '<p><button>Sign in</button></p></form>';
    }
    echo '</div>';
    Page::end();
}

function cancelForm(): string
{
    return '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="cancel">'
        . '<button class="light">Cancel</button></form>';
}

// =============================================================================================
// Actions

function handleAction(string $do, array $admin): never
{
    $me = (int) $admin['id'];
    $userId = (int) ($_POST['user_id'] ?? 0);
    switch ($do) {
        case 'logout':
            Admin::log($me, 'logout');
            Admin::clear();
            go('dashboard');

        case 'user_adjust':
            $amount = (int) str_replace([',', ' ', '_'], '', (string) ($_POST['amount'] ?? '0'));
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($amount === 0 || abs($amount) > 1_000_000_000 || $reason === '' || Users::find($userId) === null) {
                flash('Enter a number of tokens (use - to take away) and a reason.', false);
                go('user', ['id' => $userId]);
            }
            $balance = Wallet::add($userId, $amount, 'admin', 'Admin ' . $admin['username'] . ': ' . $reason);
            Admin::log($me, 'tokens', "User $userId: " . ($amount > 0 ? '+' : '') . $amount . " ($reason)");
            flash(($amount > 0 ? 'Added ' : 'Took away ') . n(abs($amount)) . ' tokens. New balance: ' . n($balance) . '.');
            go('user', ['id' => $userId]);

        case 'user_block':
        case 'user_unblock':
            $status = $do === 'user_block' ? 'blocked' : 'active';
            Db::run('UPDATE users SET status = ? WHERE id = ?', [$status, $userId]);
            if ($status === 'blocked') {
                Users::endAllSessions($userId);
            }
            Admin::log($me, $do, "User $userId");
            flash($status === 'blocked' ? 'Blocked and signed out.' : 'Unblocked.');
            go('user', ['id' => $userId]);

        case 'user_signout':
            Users::endAllSessions($userId);
            Admin::log($me, 'user_signout', "User $userId");
            flash('Signed out on all phones.');
            go('user', ['id' => $userId]);

        case 'user_note':
            Db::run('UPDATE users SET note = ? WHERE id = ?', [Util::cleanText($_POST['note'] ?? '', 500), $userId]);
            flash('Note saved.');
            go('user', ['id' => $userId]);

        case 'user_delete':
            if (($_POST['confirm'] ?? '') !== 'DELETE') {
                flash('Type DELETE to confirm.', false);
                go('user', ['id' => $userId]);
            }
            Users::delete($userId);
            Admin::log($me, 'user_delete', "User $userId");
            flash('Account deleted.');
            go('users');

        case 'pack_save':
            $id = (int) ($_POST['id'] ?? 0);
            $productId = trim((string) ($_POST['product_id'] ?? ''));
            $title = Util::cleanText(trim((string) ($_POST['title'] ?? '')), 100);
            $tokens = (int) str_replace([',', ' ', '_'], '', (string) ($_POST['tokens'] ?? '0'));
            $price = (string) ($_POST['price'] ?? '0');
            if (!preg_match('/^[a-z0-9][a-z0-9._]{0,99}$/', $productId) || $title === '' || $tokens <= 0
                || !is_numeric($price) || (float) $price < 0) {
                flash('Product id: lowercase letters, numbers, dots and underscores (as in Play Console). '
                    . 'Title, tokens and price are needed.', false);
                go('packs');
            }
            $values = [$productId, $title, $tokens, (int) round((float) $price * 1_000_000),
                isset($_POST['active']) ? 1 : 0, (int) ($_POST['sort'] ?? 0)];
            try {
                if ($id > 0) {
                    Db::run('UPDATE packs SET product_id = ?, title = ?, tokens = ?, price_micro = ?, active = ?, sort = ? '
                        . 'WHERE id = ?', [...$values, $id]);
                } else {
                    Db::insert('INSERT INTO packs (product_id, title, tokens, price_micro, active, sort) VALUES (?, ?, ?, ?, ?, ?)',
                        $values);
                }
            } catch (PDOException) {
                flash('Another pack already uses that product id.', false);
                go('packs');
            }
            Admin::log($me, 'pack_save', "$productId: $tokens tokens, $$price, " . ($values[4] ? 'on' : 'off'));
            flash('Pack saved.');
            go('packs');

        case 'pack_delete':
            $pack = Db::one('SELECT * FROM packs WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            if ($pack !== null) {
                Db::run('DELETE FROM packs WHERE id = ?', [$pack['id']]);
                Admin::log($me, 'pack_delete', $pack['product_id']);
            }
            flash('Pack deleted. (Purchases of it already made keep their tokens.)');
            go('packs');

        case 'settings_save':
            $errors = [];
            $changed = [];
            $before = Settings::all();
            foreach (Settings::DEFS as $name => $def) {
                if (!array_key_exists($name, $_POST) && $def[2] !== 'bool') {
                    continue;
                }
                $raw = $def[2] === 'bool' ? (isset($_POST[$name]) ? '1' : '0') : (string) $_POST[$name];
                $error = Settings::save($name, $raw);
                if ($error !== null) {
                    $errors[] = $error;
                } elseif ((string) Settings::get($name) !== (string) $before[$name]) {
                    $changed[] = $name . ' = ' . mb_substr((string) Settings::get($name), 0, 60);
                }
            }
            if ($changed !== []) {
                Admin::log($me, 'settings', implode('; ', $changed));
            }
            flash($errors === [] ? ($changed === [] ? 'Nothing changed.' : 'Saved: ' . implode(', ', $changed))
                : implode("\n", $errors), $errors === []);
            go('settings');

        case 'refunds_check':
            try {
                $count = Purchases::processRefunds();
                Admin::log($me, 'refunds_check', "$count refunded");
                flash($count === 0 ? 'No new refunds.' : "$count refunded purchase(s): their tokens were taken back.");
            } catch (Throwable $e) {
                flash('The refund check failed: ' . $e->getMessage(), false);
            }
            go('purchases');

        case 'report_reviewed':
            Db::run("UPDATE reports SET status = 'reviewed' WHERE id = ?", [(int) ($_POST['id'] ?? 0)]);
            go('reports');

        case 'report_delete':
            Db::run('DELETE FROM reports WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
            Admin::log($me, 'report_delete', 'Report ' . (int) ($_POST['id'] ?? 0));
            go('reports');

        case 'my_password':
            $row = Db::one('SELECT password_hash FROM admins WHERE id = ?', [$me]);
            $new = (string) ($_POST['new'] ?? '');
            if (!password_verify((string) ($_POST['current'] ?? ''), (string) $row['password_hash'])) {
                flash('The current password isn\'t right.', false);
            } elseif ($new !== (string) ($_POST['new2'] ?? '')) {
                flash('The two new passwords don\'t match.', false);
            } elseif (($problem = Admin::passwordProblem($new, $admin['username'])) !== null) {
                flash($problem, false);
            } else {
                Db::run('UPDATE admins SET password_hash = ? WHERE id = ?', [Admin::hash($new), $me]);
                Admin::log($me, 'password', 'Changed own password');
                flash('Password changed.');
            }
            go('security');

        case 'admin_add':
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._\-]{3,64}$/', $username)) {
                flash('Username: 3–64 letters, numbers, dots, dashes.', false);
            } elseif (($problem = Admin::passwordProblem($password, $username)) !== null) {
                flash($problem, false);
            } else {
                try {
                    Db::insert('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)',
                        [$username, Admin::hash($password), Db::now()]);
                    Admin::log($me, 'admin_add', $username);
                    flash("Admin $username added. They set up their authenticator app at their first sign-in.");
                } catch (PDOException) {
                    flash('That username is taken.', false);
                }
            }
            go('security');

        case 'admin_remove':
        case 'admin_reset2fa':
            $other = (int) ($_POST['id'] ?? 0);
            $row = Db::one('SELECT username FROM admins WHERE id = ?', [$other]);
            if ($other === $me || $row === null) {
                flash('You can\'t do that to your own account here.', false);
                go('security');
            }
            if ($do === 'admin_remove') {
                Db::run('DELETE FROM admins WHERE id = ?', [$other]);
                flash('Admin ' . $row['username'] . ' removed.');
            } else {
                Db::run("UPDATE admins SET totp_secret = '', totp_last_step = 0 WHERE id = ?", [$other]);
                flash('2-step codes reset for ' . $row['username'] . '. They link their app again at the next sign-in.');
            }
            Admin::log($me, $do, $row['username']);
            go('security');

        case 'test_openai':
            flash(implode("\n", OpenAi::check()));
            go('tools');

        case 'test_play':
            $result = GooglePlay::check();
            flash($result, str_starts_with($result, '✓'));
            go('tools');

        default:
            go('dashboard');
    }
}

// =============================================================================================
// Pages

function pageDashboard(): void
{
    $today = gmdate('Y-m-d');
    $users = (int) Db::value('SELECT COUNT(*) FROM users');
    $newToday = (int) Db::value('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$today . ' 00:00:00']);
    $active7 = (int) Db::value('SELECT COUNT(DISTINCT user_id) FROM usage_daily WHERE day >= ?',
        [gmdate('Y-m-d', time() - 6 * 86400)]);
    $usage = static fn(int $days) => Db::one('SELECT COALESCE(SUM(tokens),0) t, COALESCE(SUM(cost_micro),0) c, '
        . 'COALESCE(SUM(requests),0) r FROM usage_daily WHERE day >= ?', [gmdate('Y-m-d', time() - ($days - 1) * 86400)]);
    $u1 = $usage(1);
    $u30 = $usage(30);
    $sales = Db::one("SELECT COUNT(*) n, COALESCE(SUM(tokens),0) t, COALESCE(SUM(price_micro),0) p FROM purchases "
        . "WHERE status = 'credited' AND is_test = 0 AND created_at >= ?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    $fee = Settings::num('google_fee_percent') / 100;
    $net = (int) $sales['p'] * (1 - $fee);
    $cap = Settings::num('daily_cost_cap_usd');

    echo '<h2>Today (UTC)</h2><div class="grid">'
        . statBox(n($users), 'users in total') . statBox(n($newToday), 'new users today')
        . statBox(n($active7), 'used it in the last 7 days') . statBox(n($u1['r']), 'AI requests today')
        . statBox(n($u1['t']), 'tokens used today')
        . statBox(Util::usd((int) $u1['c']), 'your OpenAI cost today' . ($cap > 0 ? ' (limit $' . $cap . ')' : ''))
        . '</div>';
    echo '<h2>Last 30 days</h2><div class="grid">'
        . statBox(n($u30['t']), 'tokens used') . statBox(Util::usd((int) $u30['c']), 'your OpenAI cost')
        . statBox(n($sales['n']), 'packs sold') . statBox(Util::usd((int) $sales['p']), 'sales (pack prices)')
        . statBox(Util::usd($net), 'after Google\'s ' . rtrim(rtrim(number_format($fee * 100, 1), '0'), '.') . '%')
        . statBox(Util::usd($net - (int) $u30['c']), 'estimated profit')
        . '</div><p class="help">Sales use the prices you entered for each pack (Play Console shows the exact '
        . 'amounts, in each country\'s currency). Test purchases aren\'t counted.</p>';

    $warnings = [];
    foreach (['openai_api_key' => 'OpenAI key', 'google_client_id' => 'Google sign-in client id',
                 'google_client_secret' => 'Google sign-in client secret'] as $key => $label) {
        if (Config::missing($key)) {
            $warnings[] = "$label is missing in private/config.php.";
        }
    }
    if (!is_file((string) Config::get('play_service_account_file', ''))) {
        $warnings[] = 'The Google Play service account file isn\'t there yet (purchases can\'t be checked).';
    }
    if (Settings::on('maintenance')) {
        $warnings[] = 'Maintenance mode is ON: paid AI is paused for everyone (Settings).';
    }
    if ($cap > 0 && Wallet::spentTodayMicro() >= $cap * 1_000_000) {
        $warnings[] = 'Today\'s spending limit is reached: paid AI is paused until midnight UTC (Settings → Safety limits).';
    }
    $problem = Settings::hidden('last_openai_problem');
    if ($problem !== null && $problem !== '') {
        $warnings[] = 'Last OpenAI problem: ' . $problem . ' (Checks → Test OpenAI).';
    }
    if (is_file(dirname(__DIR__) . '/setup.php')) {
        $warnings[] = 'Delete setup.php from the public folder (it\'s only needed once).';
    }
    if ($warnings !== []) {
        echo '<h2>Needs attention</h2><div class="card">';
        foreach ($warnings as $warning) {
            echo '<p class="warn">⚠ ' . h($warning) . '</p>';
        }
        echo '</div>';
    }

    $days = Db::all('SELECT day, SUM(tokens) t, SUM(cost_micro) c, SUM(requests) r, COUNT(*) u FROM usage_daily '
        . 'WHERE day >= ? GROUP BY day ORDER BY day DESC', [gmdate('Y-m-d', time() - 13 * 86400)]);
    $max = max(1, ...array_map(static fn($d) => (int) $d['c'], $days ?: [['c' => 1]]));
    echo '<h2>OpenAI cost per day</h2><div class="scroll"><table><tr><th>Day</th><th>Users</th><th>Requests</th>'
        . '<th>Tokens</th><th>Cost</th><th style="width:40%"></th></tr>';
    foreach ($days as $d) {
        echo '<tr><td>' . h($d['day']) . '</td><td>' . n($d['u']) . '</td><td>' . n($d['r']) . '</td><td>' . n($d['t'])
            . '</td><td>' . Util::usd((int) $d['c'], 3) . '</td><td><div class="bar" style="width:'
            . round(100 * (int) $d['c'] / $max) . '%"></div></td></tr>';
    }
    echo '</table></div>';
}

function statBox(string $value, string $label): string
{
    return '<div class="stat"><b>' . h($value) . '</b><span>' . h($label) . '</span></div>';
}

function pageUsers(): void
{
    $q = trim((string) ($_GET['q'] ?? ''));
    echo '<form method="get" class="row"><input type="hidden" name="p" value="users">'
        . '<input name="q" value="' . h($q) . '" placeholder="Email or user number" style="max-width:320px">'
        . '<button>Search</button></form>';
    if ($q !== '' && ctype_digit($q)) {
        $rows = Db::all('SELECT * FROM users WHERE id = ?', [(int) $q]);
    } elseif ($q !== '') {
        $rows = Db::all('SELECT * FROM users WHERE email LIKE ? ORDER BY id DESC LIMIT 100',
            ['%' . addcslashes($q, '%_\\') . '%']);
    } else {
        $rows = Db::all('SELECT * FROM users ORDER BY COALESCE(last_seen_at, created_at) DESC LIMIT 100');
    }
    echo '<div class="scroll"><table><tr><th>#</th><th>Email</th><th>Tokens left</th><th>Used</th><th>Bought</th>'
        . '<th>Cost to you</th><th>Status</th><th>Last seen</th></tr>';
    foreach ($rows as $u) {
        echo '<tr><td><a href="?p=user&id=' . (int) $u['id'] . '">' . (int) $u['id'] . '</a></td>'
            . '<td><a href="?p=user&id=' . (int) $u['id'] . '">' . h($u['email']) . '</a></td>'
            . '<td>' . n($u['tokens']) . '</td><td>' . n($u['total_used']) . '</td><td>' . n($u['total_bought']) . '</td>'
            . '<td>' . Util::usd((int) $u['total_cost_micro'], 3) . '</td>'
            . '<td class="' . ($u['status'] === 'active' ? 'ok' : 'bad') . '">' . h($u['status']) . '</td>'
            . '<td>' . ago($u['last_seen_at']) . '</td></tr>';
    }
    echo '</table></div><p class="help">Showing up to 100.</p>';
}

function pageUser(int $id): void
{
    $u = Users::find($id);
    if ($u === null) {
        echo '<p>No such user.</p>';
        return;
    }
    $sessions = (int) Db::value('SELECT COUNT(*) FROM sessions WHERE user_id = ? AND expires_at > ?', [$id, Db::now()]);
    echo '<h2>User #' . $id . ' · ' . h($u['email']) . '</h2><div class="grid">'
        . statBox(n($u['tokens']), 'tokens left') . statBox(n($u['total_used']), 'tokens used')
        . statBox(n($u['total_bought']), 'tokens bought') . statBox(Util::usd((int) $u['total_cost_micro'], 3), 'cost to you')
        . statBox($u['status'], 'status') . statBox((string) $sessions, 'phones signed in')
        . '</div><p class="muted small">Name: ' . h($u['name']) . ' · Joined ' . h($u['created_at']) . ' UTC · Last seen '
        . ago($u['last_seen_at']) . ' · App version ' . (int) $u['app_version'] . ' · Play account id <code>'
        . h($u['account_ref']) . '</code></p>';

    echo '<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))"><div class="card">'
        . '<h3>Add or take away tokens</h3>'
        . postForm('user_adjust', '<label>Tokens (e.g. 100000, or -5000)</label><input name="amount" required>'
            . '<label>Reason (shown in the history)</label><input name="reason" maxlength="150" required>',
            'Apply', '', ['user_id' => $id])
        . '</div><div class="card"><h3>Account</h3>'
        . ($u['status'] === 'active'
            ? postForm('user_block', '<p class="help">Blocks all AI use and signs them out.</p>', 'Block', 'danger', ['user_id' => $id])
            : postForm('user_unblock', '', 'Unblock', '', ['user_id' => $id]))
        . postForm('user_signout', '', 'Sign out on all phones', 'light', ['user_id' => $id])
        . '</div><div class="card"><h3>Note (only you see it)</h3>'
        . postForm('user_note', '<textarea name="note" maxlength="500">' . h($u['note']) . '</textarea>', 'Save note',
            'light', ['user_id' => $id])
        . '</div><div class="card"><h3>Delete account</h3>'
        . postForm('user_delete', '<p class="help">Removes the account and its personal data. Sales records stay '
            . '(without the name). Type DELETE:</p><input name="confirm" autocomplete="off">', 'Delete account',
            'danger', ['user_id' => $id])
        . '</div></div>';

    $purchases = Db::all('SELECT * FROM purchases WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$id]);
    if ($purchases !== []) {
        echo '<h2>Purchases</h2>' . purchaseTable($purchases);
    }
    $ledger = Db::all('SELECT * FROM ledger WHERE user_id = ? ORDER BY id DESC LIMIT 150', [$id]);
    echo '<h2>Token history (newest first)</h2><div class="scroll"><table><tr><th>When (UTC)</th><th>What</th>'
        . '<th>Tokens</th><th>Balance</th><th>Cost to you</th><th>Detail</th></tr>';
    foreach ($ledger as $row) {
        echo '<tr><td>' . h($row['created_at']) . '</td><td>' . h($row['kind'] . ($row['what'] !== '' ? ' · ' . $row['what'] : ''))
            . '</td><td class="' . ((int) $row['tokens'] >= 0 ? 'ok' : '') . '">' . ((int) $row['tokens'] > 0 ? '+' : '')
            . n($row['tokens']) . '</td><td>' . n($row['balance_after']) . '</td><td>'
            . ((int) $row['cost_micro'] > 0 ? Util::usd((int) $row['cost_micro'], 5) : '') . '</td><td class="small">'
            . h($row['detail']) . '</td></tr>';
    }
    echo '</table></div>';
}

function purchaseTable(array $rows): string
{
    $html = '<div class="scroll"><table><tr><th>When (UTC)</th><th>User</th><th>Pack</th><th>Tokens</th><th>Price</th>'
        . '<th>Order</th><th>Status</th></tr>';
    foreach ($rows as $p) {
        $html .= '<tr><td>' . h($p['created_at']) . '</td><td>'
            . ($p['user_id'] !== null ? '<a href="?p=user&id=' . (int) $p['user_id'] . '">#' . (int) $p['user_id'] . '</a>' : 'deleted')
            . '</td><td>' . h($p['product_id']) . ((int) $p['quantity'] > 1 ? ' ×' . (int) $p['quantity'] : '') . '</td><td>'
            . n($p['tokens']) . '</td><td>' . Util::usd((int) $p['price_micro']) . '</td><td class="small">' . h($p['order_id'])
            . ' ' . h($p['region']) . '</td><td class="' . ($p['status'] === 'credited' ? 'ok' : 'bad') . '">'
            . h($p['status']) . ((int) $p['is_test'] ? ' (test)' : '') . ((int) $p['consumed'] ? '' : ' · not consumed yet')
            . '</td></tr>';
    }
    return $html . '</table></div>';
}

function pagePacks(): void
{
    $packs = Purchases::packs(false);
    $markup = Settings::num('markup');
    echo '<p>Each pack must also exist in <b>Play Console → your app → Monetize → Products → One-time products</b> '
        . 'with exactly the same <b>product id</b>, set to active. Set its price there; type the same US$ price here '
        . 'so the dashboard can show sales and profit.</p>';
    echo '<div class="scroll"><table><tr><th>Product id</th><th>Title</th><th>Tokens</th><th>Your cost</th>'
        . '<th>Price for ' . h((string) $markup) . '×</th><th>…after Google fee</th><th>Your price</th><th>You earn</th><th>Shown</th></tr>';
    foreach ($packs as $p) {
        $s = Pricing::suggestedPrice((int) $p['tokens']);
        $multiple = Pricing::multiple((int) $p['tokens'], (int) $p['price_micro']);
        echo '<tr><td><code>' . h($p['product_id']) . '</code></td><td>' . h($p['title']) . '</td><td>' . n($p['tokens'])
            . '</td><td>$' . number_format($s['cost'], 2) . '</td><td>$' . number_format($s['before_fee'], 2) . '</td><td>$'
            . number_format($s['after_fee'], 2) . '</td><td>' . Util::usd((int) $p['price_micro']) . '</td><td class="'
            . ($multiple >= $markup - 0.05 ? 'ok' : 'warn') . '">' . number_format($multiple, 1) . '× your cost</td><td>'
            . ((int) $p['active'] ? 'yes' : 'no') . '</td></tr>';
    }
    echo '</table></div><p class="help">"You earn" is after Google\'s fee. Green = at least ' . h((string) $markup)
        . '×. Your cost assumes ' . h((string) Settings::num('token_value_usd')) . ' US$ per million tokens (Settings).</p>';

    foreach ([...$packs, null] as $p) {
        $isNew = $p === null;
        echo '<div class="card"><h3>' . ($isNew ? 'Add a pack' : 'Edit ' . h($p['product_id'])) . '</h3>'
            . postForm('pack_save',
                '<div class="grid"><div><label>Product id (as in Play Console)</label><input name="product_id" value="'
                . h($p['product_id'] ?? '') . '" required></div><div><label>Title shown in the app</label><input name="title" value="'
                . h($p['title'] ?? '') . '" maxlength="100" required></div><div><label>Tokens</label><input name="tokens" value="'
                . h($p['tokens'] ?? '') . '" required></div><div><label>Price in US$ (as in Play Console)</label><input name="price" value="'
                . h($p === null ? '' : number_format((int) $p['price_micro'] / 1_000_000, 2, '.', '')) . '"></div>'
                . '<div><label>Order</label><input name="sort" value="' . h($p['sort'] ?? '0') . '"></div></div>'
                . '<label><input type="checkbox" name="active"' . ($isNew || (int) $p['active'] ? ' checked' : '')
                . '> Show in the app</label>',
                $isNew ? 'Add pack' : 'Save', '', ['id' => $p['id'] ?? 0]);
        if (!$isNew) {
            echo postForm('pack_delete', '', 'Delete this pack', 'light', ['id' => $p['id']]);
        }
        echo '</div>';
    }
}

function pageSettings(): void
{
    $values = Settings::all();
    echo '<form method="post">' . Admin::csrfField() . '<input type="hidden" name="do" value="settings_save">';
    $group = '';
    foreach (Settings::DEFS as $name => [$section, $label, $type, , $help]) {
        if ($section !== $group) {
            echo ($group === '' ? '' : '</div>') . '<h2>' . h($section) . '</h2><div class="card">';
            $group = $section;
        }
        $value = $values[$name];
        if ($type === 'bool') {
            echo '<label><input type="checkbox" name="' . h($name) . '"' . ($value ? ' checked' : '')
                . '> ' . h($label) . '</label>';
        } elseif ($type === 'long') {
            echo '<label for="' . h($name) . '">' . h($label) . '</label><textarea id="' . h($name) . '" name="' . h($name)
                . '" maxlength="2000">' . h($value) . '</textarea>';
        } else {
            echo '<label for="' . h($name) . '">' . h($label) . '</label><input id="' . h($name) . '" name="' . h($name)
                . '" value="' . h($type === 'num' ? rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.') : $value) . '">';
        }
        if ($help !== '') {
            echo '<div class="help">' . h($help) . '</div>';
        }
    }
    echo '</div><p><button>Save all settings</button></p></form>';
}

function pagePurchases(): void
{
    $checked = Settings::hidden('refunds_checked_at');
    echo '<div class="card">' . postForm('refunds_check', '<p>Refunds and charge-backs take the tokens back. This runs by '
        . 'itself every day if you set up the daily task (see the setup guide). Last check: '
        . h($checked ?? 'never') . ' UTC.</p>', 'Check refunds now') . '</div>';
    $rows = Db::all('SELECT * FROM purchases ORDER BY id DESC LIMIT 200');
    echo purchaseTable($rows);
}

function pageUsage(): void
{
    $since = gmdate('Y-m-d', time() - 29 * 86400);
    $byWhat = Db::all('SELECT what, COUNT(*) n, SUM(-tokens) t, SUM(cost_micro) c FROM ledger WHERE kind = ? '
        . 'AND created_at >= ? GROUP BY what ORDER BY c DESC', ['use', $since . ' 00:00:00']);
    echo '<h2>By feature, last 30 days</h2><div class="scroll"><table><tr><th>Feature</th><th>Requests</th>'
        . '<th>Tokens taken</th><th>Cost to you</th></tr>';
    foreach ($byWhat as $r) {
        echo '<tr><td>' . h($r['what']) . '</td><td>' . n($r['n']) . '</td><td>' . n($r['t']) . '</td><td>'
            . Util::usd((int) $r['c'], 3) . '</td></tr>';
    }
    echo '</table></div>';
    $top = Db::all('SELECT d.user_id, u.email, SUM(d.tokens) t, SUM(d.cost_micro) c, SUM(d.requests) r FROM usage_daily d '
        . 'LEFT JOIN users u ON u.id = d.user_id WHERE d.day >= ? GROUP BY d.user_id, u.email ORDER BY c DESC LIMIT 25', [$since]);
    echo '<h2>Top users, last 30 days</h2><div class="scroll"><table><tr><th>User</th><th>Requests</th><th>Tokens</th>'
        . '<th>Cost to you</th></tr>';
    foreach ($top as $r) {
        echo '<tr><td><a href="?p=user&id=' . (int) $r['user_id'] . '">' . h($r['email'] ?: '#' . $r['user_id']) . '</a></td><td>'
            . n($r['r']) . '</td><td>' . n($r['t']) . '</td><td>' . Util::usd((int) $r['c'], 3) . '</td></tr>';
    }
    echo '</table></div>';
}

function pageReports(): void
{
    echo '<p>Translations people flagged from inside the app. Google Play requires apps with AI to offer this; '
        . 'look at them now and then, and block abusive users if needed.</p>';
    $rows = Db::all('SELECT * FROM reports ORDER BY status = ? DESC, id DESC LIMIT 100', ['new']);
    foreach ($rows as $r) {
        echo '<div class="card"><p class="small muted">#' . (int) $r['id'] . ' · ' . h($r['created_at']) . ' UTC · '
            . ($r['user_id'] !== null ? '<a href="?p=user&id=' . (int) $r['user_id'] . '">user #' . (int) $r['user_id'] . '</a>' : 'not signed in')
            . ' · ' . h($r['engine']) . ' · <b class="' . ($r['status'] === 'new' ? 'warn' : 'ok') . '">' . h($r['status'])
            . '</b></p><p><b>Original:</b> ' . nl2br(h($r['original'])) . '</p><p><b>Translation:</b> '
            . nl2br(h($r['translation'])) . '</p>' . ($r['reason'] !== '' ? '<p><b>Reason:</b> ' . h($r['reason']) . '</p>' : '')
            . '<div class="row">' . ($r['status'] === 'new' ? postForm('report_reviewed', '', 'Mark as reviewed', '', ['id' => $r['id']]) : '')
            . postForm('report_delete', '', 'Delete', 'light', ['id' => $r['id']]) . '</div></div>';
    }
    if ($rows === []) {
        echo '<p class="muted">No reports.</p>';
    }
}

function pageSecurity(array $admin): void
{
    echo '<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))"><div class="card"><h3>Change your password</h3>'
        . postForm('my_password', '<label>Current password</label><input type="password" name="current" autocomplete="current-password" required>'
            . '<label>New password (12+ characters)</label><input type="password" name="new" autocomplete="new-password" required>'
            . '<label>New password again</label><input type="password" name="new2" autocomplete="new-password" required>', 'Change password')
        . '</div><div class="card"><h3>Add an admin</h3>'
        . postForm('admin_add', '<label>Username</label><input name="username" required>'
            . '<label>Password (12+ characters)</label><input type="password" name="password" autocomplete="new-password" required>',
            'Add admin')
        . '</div></div>';
    echo '<h2>Admins</h2><div class="scroll"><table><tr><th>Username</th><th>2-step codes</th><th>Last sign-in</th><th></th></tr>';
    foreach (Db::all('SELECT * FROM admins ORDER BY id') as $a) {
        $self = (int) $a['id'] === (int) $admin['id'];
        echo '<tr><td>' . h($a['username']) . ($self ? ' (you)' : '') . '</td><td>' . ($a['totp_secret'] !== '' ? 'on' : 'at next sign-in')
            . '</td><td>' . h($a['last_login_at'] ?? '—') . ' ' . h($a['last_login_ip']) . '</td><td>'
            . ($self ? '' : '<div class="row">' . postForm('admin_reset2fa', '', 'Reset 2-step', 'light', ['id' => $a['id']])
                . postForm('admin_remove', '', 'Remove', 'danger', ['id' => $a['id']]) . '</div>') . '</td></tr>';
    }
    echo '</table></div><h2>Activity log</h2><div class="scroll"><table><tr><th>When (UTC)</th><th>Admin</th><th>What</th><th>Detail</th><th>IP</th></tr>';
    $rows = Db::all('SELECT l.*, a.username FROM admin_log l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 200');
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['created_at']) . '</td><td>' . h($r['username'] ?? '—') . '</td><td>' . h($r['action']) . '</td><td class="small">'
            . h($r['detail']) . '</td><td class="small">' . h($r['ip']) . '</td></tr>';
    }
    echo '</table></div>';
}

function pageTools(): void
{
    echo '<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">'
        . '<div class="card"><h3>OpenAI</h3>' . postForm('test_openai', '<p class="help">Checks your key and that each model '
            . 'in Settings exists. Free.</p>', 'Test OpenAI') . '</div>'
        . '<div class="card"><h3>Google Play</h3>' . postForm('test_play', '<p class="help">Checks the service account can '
            . 'read purchases for ' . h(Config::str('play_package_name')) . '.</p>', 'Test Google Play') . '</div></div>';
    $checks = [
        'PHP version' => PHP_VERSION . (PHP_VERSION_ID >= 80100 ? ' ✓' : ' ✗ (8.1+ needed)'),
        'HTTPS' => Util::isHttps() ? '✓' : '✗ (needed on the real server)',
        'curl' => extension_loaded('curl') ? '✓' : '✗ needed',
        'openssl' => extension_loaded('openssl') ? '✓' : '✗ needed',
        'sodium' => extension_loaded('sodium') ? '✓' : '✗ needed',
        'mbstring' => extension_loaded('mbstring') ? '✓' : '✗ needed',
        'Largest upload (post_max_size)' => ini_get('post_max_size') . ' (12M or more recommended)',
        'Google sign-in address to add in Google Cloud' => GoogleAuth::redirectUri(),
        'App configuration address' => Config::baseUrl() . '/api.php?a=config',
        'Error log' => BAT_PRIVATE . '/logs/error.log',
    ];
    echo '<h2>This server</h2><div class="scroll"><table>';
    foreach ($checks as $label => $value) {
        echo '<tr><th>' . h($label) . '</th><td><code>' . h($value) . '</code></td></tr>';
    }
    echo '</table></div>';
    $log = BAT_PRIVATE . '/logs/error.log';
    if (is_file($log)) {
        $lines = array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -30);
        echo '<h2>Last log lines</h2><div class="card small"><code>' . nl2br(h(implode("\n", array_reverse($lines))))
            . '</code></div>';
    }
}
