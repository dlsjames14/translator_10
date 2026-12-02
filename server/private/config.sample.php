<?php
// Best AI Translator server settings.
// Copy this file to config.php (in this same "private" folder) and fill it in.
// config.php holds your secrets: never put it in the public web folder, never commit it to GitHub.
// Everything else (prices, free tokens, limits, switches) is changed in the admin panel.

return [
    // Your MySQL database (from your hosting control panel).
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'bestai',
        'user' => 'bestai',
        'pass' => 'CHANGE-ME',
    ],

    // The web address of the "public" folder, with https:// and without a slash at the end.
    // Example: 'https://bestaitranslator.com' or 'https://example.com/translator'
    'base_url' => 'https://example.com/translator',

    // Your OpenAI secret key (platform.openai.com → API keys). Only the server ever sees it.
    'openai_api_key' => 'sk-CHANGE-ME',

    // Google sign-in (Google Cloud Console → APIs & Services → Credentials → OAuth client ID,
    // type "Web application"). Authorized redirect URI: <base_url>/auth.php
    'google_client_id' => 'CHANGE-ME.apps.googleusercontent.com',
    'google_client_secret' => 'CHANGE-ME',

    // Google Play: the app's package name, and the service account key file (JSON) that lets this
    // server check purchases. Keep the JSON file in this private folder.
    'play_package_name' => 'app.screentranslator',
    'play_service_account_file' => __DIR__ . '/google-service-account.json',

    // A long random secret. Make one with:  php -r "echo base64_encode(random_bytes(32));"
    // or any password generator (44+ characters). Don't change it later: it protects stored data.
    'app_secret' => 'CHANGE-ME',

    // A phrase you choose, typed once on setup.php to create your admin account.
    'setup_key' => 'CHANGE-ME',

    // Optional: only these IP addresses may open the admin panel (e.g. ['203.0.113.7']). Empty = any.
    'admin_allowed_ips' => [],

    // Optional: a secret for running the refund check from a web address (cron.php?key=...),
    // for hosts that can't run PHP scripts on a schedule. Leave empty to turn that address off.
    'cron_key' => '',

    // Only for testing on your own computer without HTTPS. Keep false on the real server.
    'allow_http' => false,
];
