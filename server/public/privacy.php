<?php
declare(strict_types=1);

// Privacy policy page for Google Play (Play Console asks for its web address).
// It's a starting point written to match what the app and this server actually do:
// read it, change anything that doesn't fit your business, and have it checked if you can.

require __DIR__ . '/paths.php';

$support = Settings::str('support_email');
$contact = $support !== '' ? '<a href="mailto:' . Util::h($support) . '">' . Util::h($support) . '</a>' : 'the email address shown on our Google Play page';
Page::start('Privacy policy · Best AI Translator');
?>
<h1>Privacy policy</h1>
<p class="muted">Best AI Translator · last updated <?= Util::h(gmdate('j F Y', filemtime(__FILE__) ?: time())) ?></p>
<div class="card">
<h3>What the app does</h3>
<p>Best AI Translator translates text on your screen and speech you choose to translate. It only looks at the screen
or listens while you are using it: after you tap the bubble, while ● Live is on, or while 🎧 Audio is on.</p>

<h3>What we receive and why</h3>
<p><b>Your Google account's email address and name</b>, when you sign in, to keep your token balance and purchases
with your account. We never see your Google password.</p>
<p><b>Screenshots of the area you select, sound clips, and text to read aloud</b>, only when you use "Best AI".
They are sent through our server to OpenAI to make the translation or voice, and are <b>not stored</b> by our
server. OpenAI processes them under its API data terms (by default, OpenAI does not use API data to train its
models).</p>
<p><b>Usage numbers</b> (how many tokens each request used, date and time) to keep your balance correct and
prevent abuse. <b>Purchase records</b> from Google Play (order number, pack, date) to add tokens and handle
refunds. Payment details are handled by Google; we never see them.</p>
<p><b>Reports</b>: if you tap "Report" on a translation, the original text and translation you report are sent to
us so we can review them.</p>

<h3>Options that don't use our server</h3>
<p>"On this phone" translates on your device; nothing is sent anywhere. If you add your own Gemini or OpenAI key,
the app talks to Google or OpenAI directly with your key; we don't receive that content. Your keys stay on your phone.</p>

<h3>Sharing</h3>
<p>We don't sell your data and don't use it for advertising. We share it only with the services needed to run the
app: OpenAI (translation and voice), Google (sign-in and payments), and our web host.</p>

<h3>Security</h3>
<p>All connections use encryption (HTTPS). Sign-in tokens are stored only as one-way codes. Access to our admin
tools is protected with a password and a second step.</p>

<h3>Keeping and deleting</h3>
<p>We keep your account until you delete it. Delete it in the app (Account → ⋮ → Delete account) or on
<a href="delete-account.php">this page</a>. Purchase records are kept without your name or email as required for
tax and refunds.</p>

<h3>Children</h3>
<p>The app is not directed at children under 13.</p>

<h3>Contact</h3>
<p>Questions or requests: <?= $contact ?>.</p>
</div>
<?php
Page::end();
