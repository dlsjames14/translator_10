<?php
declare(strict_types=1);

// Account deletion from the web (Google Play asks for a web link where people can delete their
// account, besides the button inside the app).

require __DIR__ . '/paths.php';

Util::requireHttps();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $step = GoogleAuth::takeBack('delete', (string) ($_POST['confirm_token'] ?? ''));
    Page::start('Delete your account');
    if ($step === null || ($_POST['sure'] ?? '') !== '1' || $step['user_id'] === null) {
        echo '<h1>Link expired</h1><div class="card"><p>Please start again.</p><p><a class="btn" href="delete-account.php">'
            . 'Start again</a></p></div>';
    } else {
        Users::delete((int) $step['user_id']);
        echo '<h1>Your account was deleted</h1><div class="card"><p>Your account and its personal data were deleted, '
            . 'and you were signed out on all phones. You can uninstall the app.</p></div>';
    }
    Page::end();
    exit;
}

$support = Settings::str('support_email');
Page::start('Delete your Best AI Translator account');
echo '<h1>Delete your Best AI Translator account</h1><div class="card">'
    . '<p><b>In the app:</b> open Best AI Translator → Account → ⋮ → <b>Delete account</b>.</p>'
    . '<p><b>Here:</b> sign in with the same Google account, then confirm.</p>'
    . '<p><a class="btn big" href="auth.php?start=delete">Sign in with Google to delete</a></p>'
    . '<h3>What is deleted</h3><p class="small">Your account, email address, name, token balance, sign-ins, usage '
    . 'history and your reports\' link to you. Within 30 days it is also gone from backups.</p>'
    . '<h3>What is kept</h3><p class="small">Records of purchases (date, pack, order number, amount) without your '
    . 'name or email, because sales records must be kept for tax and refunds; and a one-way code of your Google '
    . 'account so the free tokens aren\'t given twice. Tokens you have left are lost and can\'t be refunded.</p>'
    . ($support !== '' ? '<p class="small">Questions: <a href="mailto:' . Util::h($support) . '">' . Util::h($support) . '</a></p>' : '')
    . '</div>';
Page::end();
