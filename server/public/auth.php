<?php
declare(strict_types=1);

// "Sign in with Google", in the phone's browser.
//
//  1. The app opens  auth.php?start=app&challenge=…  (the challenge is a hash of a secret only the app knows)
//  2. This page sends the browser to Google; Google sends it back here with a code.
//  3. This page checks the code with Google and hands the app a one-time code (valid 5 minutes).
//  4. The app swaps that code + its secret for a sign-in token (api.php?a=exchange).
// A copied link is useless to anyone else: without the app's secret the code can't be swapped.

require __DIR__ . '/paths.php';

Util::requireHttps();

$cookie = Util::isHttps() ? '__Host-bat_state' : 'bat_state';

try {
    if (isset($_GET['start'])) {
        startSignIn((string) $_GET['start'], (string) ($_GET['challenge'] ?? ''), $cookie);
    } elseif (isset($_GET['error'])) {
        message('Sign-in cancelled', 'You can close this page and go back to Best AI Translator.');
    } elseif (isset($_GET['code'], $_GET['state'])) {
        finishSignIn((string) $_GET['code'], (string) $_GET['state'], $cookie);
    } else {
        header('Location: ./');
    }
} catch (ApiError $e) {
    message('Couldn\'t sign in', $e->getMessage());
} catch (RuntimeException $e) {
    message('Couldn\'t sign in', $e->getMessage());
}

function startSignIn(string $purpose, string $challenge, string $cookie): void
{
    if (!in_array($purpose, ['app', 'delete'], true)) {
        throw new RuntimeException('This link isn\'t valid.');
    }
    if ($purpose === 'app' && !preg_match('/^[A-Za-z0-9_\-]{43}$/', $challenge)) {
        throw new RuntimeException('Please start the sign-in from the Best AI Translator app.');
    }
    if (Config::missing('google_client_id') || Config::missing('google_client_secret')) {
        throw new RuntimeException('Google sign-in isn\'t set up on the server yet.');
    }
    if (!RateLimit::hit('signin|' . Util::clientIp(), max(1, Settings::int('signins_per_hour_ip')), 3600)) {
        throw new RuntimeException('Too many sign-ins from this network. Please try again in an hour.');
    }
    $state = GoogleAuth::remember('state', $purpose, $purpose === 'app' ? $challenge : '', null, 900);
    // The same value in a cookie: the answer from Google must come back to this same browser.
    setcookie($cookie, $state, ['expires' => time() + 900, 'path' => '/', 'secure' => Util::isHttps(),
        'httponly' => true, 'samesite' => 'Lax']);
    Util::securityHeaders();
    header('Cache-Control: no-store');
    header('Location: ' . GoogleAuth::authUrl($state));
}

function finishSignIn(string $code, string $state, string $cookie): void
{
    $saved = (string) ($_COOKIE[$cookie] ?? '');
    setcookie($cookie, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => Util::isHttps(),
        'httponly' => true, 'samesite' => 'Lax']);
    if ($saved === '' || !hash_equals($saved, $state)) {
        throw new RuntimeException('This sign-in was started in another browser or expired. Please start again from the app.');
    }
    $step = GoogleAuth::takeBack('state', $state);
    if ($step === null) {
        throw new RuntimeException('This sign-in expired. Please start again from the app.');
    }
    $google = GoogleAuth::exchange(substr($code, 0, 2048));

    if ($step['purpose'] === 'delete') {
        // Deleting from the website: find the account, then ask to confirm.
        $user = Db::one('SELECT * FROM users WHERE google_hash = ?', [Users::googleHash($google['sub'])]);
        if ($user === null) {
            message('No account', 'There is no Best AI Translator account for ' . $google['email'] . '. Nothing to delete.');
            return;
        }
        $confirm = GoogleAuth::remember('delete', 'delete', '', (int) $user['id'], 900);
        Page::start('Delete your account');
        echo '<h1>Delete your account?</h1><div class="card"><p>Account: <b>' . Util::h($user['email']) . '</b><br>'
            . 'Tokens left: <b>' . Util::formatTokens((int) $user['tokens']) . '</b></p>'
            . '<p>This deletes your account and its personal data and signs you out on all phones. Tokens you have '
            . 'left are lost and can\'t be refunded. This can\'t be undone.</p>'
            . '<form method="post" action="delete-account.php"><input type="hidden" name="confirm_token" value="'
            . Util::h($confirm) . '"><label><input type="checkbox" name="sure" value="1" required> Yes, delete my account</label>'
            . '<p><button class="danger">Delete my account</button></p></form></div>';
        Page::end();
        return;
    }

    $user = Users::signIn($google['sub'], $google['email'], $google['name']);
    $appCode = GoogleAuth::remember('code', 'app', (string) $step['challenge'], (int) $user['id'], 300);
    $package = Config::str('play_package_name') ?: 'app.screentranslator';
    $intent = 'intent://signin?code=' . rawurlencode($appCode) . '#Intent;scheme=bestaitranslator;package='
        . $package . ';end';
    $plain = 'bestaitranslator://signin?code=' . rawurlencode($appCode);

    Page::start('Signed in');
    echo '<h1>✓ Signed in</h1><div class="card"><p>Signed in as <b>' . Util::h($user['email']) . '</b>.</p>'
        . '<p><a class="btn big" id="back" href="' . Util::h($intent) . '">Return to Best AI Translator</a></p>'
        . '<p class="small muted">If nothing happens, <a href="' . Util::h($plain) . '">tap here</a>. This link works once, '
        . 'for 5 minutes, and only in the app that started the sign-in.</p></div>';
    echo Page::script('setTimeout(function(){location.href=document.getElementById("back").href;},300);');
    Page::end();
}

function message(string $title, string $text): void
{
    Page::start($title);
    echo '<h1>' . Util::h($title) . '</h1><div class="card"><p>' . Util::h($text) . '</p></div>';
    Page::end();
}
