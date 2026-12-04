<?php
declare(strict_types=1);

// One-time setup: creates the first admin account. It needs the setup_key from private/config.php
// and stops working as soon as an admin exists. Delete this file afterwards.

require __DIR__ . '/paths.php';

Util::requireHttps();

if ((int) Db::value('SELECT COUNT(*) FROM admins') > 0) {
    http_response_code(404);
    exit('Not found');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $key = (string) ($_POST['setup_key'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (!RateLimit::hit('setup|' . Util::clientIp(), 10, 3600)) {
        $error = 'Too many tries. Wait an hour.';
    } elseif (Config::missing('setup_key') || strlen(Config::str('setup_key')) < 12) {
        $error = 'First set a setup_key (12+ characters) in private/config.php.';
    } elseif (!hash_equals(Config::str('setup_key'), $key)) {
        $error = 'The setup key doesn\'t match the one in private/config.php.';
    } elseif (!preg_match('/^[A-Za-z0-9._\-]{3,64}$/', $username)) {
        $error = 'Username: 3–64 letters, numbers, dots or dashes.';
    } elseif ($password !== (string) ($_POST['password2'] ?? '')) {
        $error = 'The two passwords don\'t match.';
    } elseif (($problem = Admin::passwordProblem($password, $username)) !== null) {
        $error = $problem;
    } else {
        Db::insert('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)',
            [$username, Admin::hash($password), Db::now()]);
        Admin::log(null, 'setup', "First admin $username created");
        Page::start('Admin created');
        echo '<h1>✓ Admin account created</h1><div class="card"><p><b>Now delete setup.php</b> from the public folder.</p>'
            . '<p>Then open the <a href="admin/">admin panel</a> and sign in. The first time, it helps you link an '
            . 'authenticator app (Google Authenticator) for the 6-digit codes.</p></div>';
        Page::end();
        exit;
    }
}

Page::start('Set up Best AI Translator');
echo '<h1>Create the admin account</h1>';
if ($error !== '') {
    echo '<div class="flash badf">' . Util::h($error) . '</div>';
}
echo '<div class="card"><form method="post">'
    . '<label for="k">Setup key (the setup_key from private/config.php)</label>'
    . '<input id="k" type="password" name="setup_key" required autocomplete="off">'
    . '<label for="u">Choose a username</label><input id="u" name="username" required autocomplete="username">'
    . '<label for="p">Choose a password (12+ characters)</label>'
    . '<input id="p" type="password" name="password" required autocomplete="new-password">'
    . '<label for="p2">Password again</label><input id="p2" type="password" name="password2" required autocomplete="new-password">'
    . '<p><button>Create admin</button></p></form></div>';
Page::end();
