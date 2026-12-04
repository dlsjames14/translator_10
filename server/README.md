# Best AI Translator — server and admin panel

The app's paid "Best AI" option talks to this server. It keeps your OpenAI key (the app never sees it),
signs people in with Google, keeps each person's token balance, checks Google Play payments, and gives
you an admin panel. Plain PHP + MySQL, no Composer, no frameworks.

## What's in this folder

| Folder | Goes where | What it is |
|---|---|---|
| `public/` | your website (e.g. `public_html/translator/` or a subdomain's folder) | the pages: `api.php` (the app), `auth.php` (Google sign-in), `admin/` (admin panel), `privacy.php`, `delete-account.php`, `setup.php` (once), `cron.php` |
| `private/` | **outside** the website folder, next to `public_html` | the code (`lib/`), your secrets (`config.php`), logs, admin sessions |
| `schema.sql` | import once | the database tables |

`public/paths.php` finds `private/` automatically when it's next to the public folder, or next to
`public_html` when the public files are in a subfolder of `public_html`. Otherwise edit the path in it.

## Costs and tokens (how the money works)

- **1 token = what one token of text the AI reads costs you** (default US$0.10 per million, the input price
  of `gpt-6-luna`). Everything pricier counts as more tokens, in proportion to OpenAI's prices: one token
  the AI writes = 5 tokens, a minute of speech-to-text = 45,000, a minute of natural voice ≈ 150,000
  (240,000 after 6 Jan 2027, when the voice moves to the realtime model). So every token costs you the
  same, whatever it was used for.
- You sell tokens at **10× your cost** (Settings → markup). Google keeps its fee (15% for most developers)
  on top. The Token packs page shows the Play Console price that gives 10× before and after the fee,
  and how many times your cost each pack really earns.
- Typical use: a screen translation ≈ 2,000–3,500 tokens; ● Live ≈ 2,500 per screen check (up to 20–40 a
  minute while text keeps changing); natural voice ≈ 150,000 a minute. **50,000 free tokens ≈ 15–25
  screen translations, about a minute of Live, or ~20 seconds of natural voice.** Change it in Settings.
- Safety limits (Settings): a daily spending cap for all users together (default US$20), a daily token
  cap per user, and per-minute limits. When the cap is hit, paid AI pauses until midnight UTC.

## Setup, step by step

### 1. Hosting
PHP **8.1+** with the `curl`, `openssl`, `sodium`, `mbstring`, `pdo_mysql` extensions (standard on most
hosts), MySQL 5.7+ / MariaDB 10.3+, and **HTTPS** (free Let's Encrypt certificate in most control panels).
Recommended: `post_max_size` 16M (screenshots are sent as images). If your host can, also allow PHP
scripts to run 2 minutes (`max_execution_time` 120) for long natural-voice readings.

### 2. Upload and database
1. Create a MySQL database and user in your control panel.
2. Import `schema.sql` (phpMyAdmin → your database → Import).
3. Upload `private/` next to `public_html` (not inside it) and the contents of `public/` to the folder your
   site address points to.

### 3. `private/config.php`
Copy `private/config.sample.php` to `private/config.php` and fill it in:
- database name, user, password;
- `base_url`: the web address of the public folder, e.g. `https://example.com/translator`;
- `openai_api_key`: platform.openai.com → API keys (add credit under Billing);
- `app_secret`: a long random value (a password generator, 44+ characters). Never change it later;
- `setup_key`: any phrase you choose (used once in the next step);
- the Google values from steps 5 and 7 (you can come back for them).

### 4. Your admin account
Open `https://your-site/…/setup.php`, type the setup key, choose a username and a 12+ character password.
**Delete `setup.php`** afterwards. Open `…/admin/`: the first sign-in links Google Authenticator (or any
authenticator app) for the 6-digit codes; every sign-in after that asks for the password and a code.

### 5. Google sign-in (Google Cloud Console, free)
1. console.cloud.google.com → create a project ("Best AI Translator").
2. APIs & Services → **OAuth consent screen**: External, app name, support email, your website's domain;
   scopes: email, profile, openid. Publish it (In production) when you launch.
3. APIs & Services → **Credentials** → Create credentials → OAuth client ID → type **Web application**.
   Authorized redirect URI: `https://your-site/…/auth.php` (the admin panel's Checks page shows the exact
   address). Copy the client ID and client secret into `config.php`.

### 6. Tell the app where the server is
Send me the `base_url`: it goes into the app (`Account.SERVER_URL`) in the next build. Until then, the
testing copy can use it right away: main screen → Help & tips → **Server address (testing copies only)**.

### 7. Google Play
1. Play Console → create the app (package name `app.screentranslator`, or a new one — decide before the
   first upload; it can never change).
2. **Monetize → Products → One-time products**: create one product per pack with the same ids as the
   admin panel's Token packs page (`tokens_1m`, `tokens_5m`, `tokens_20m` to start), set prices, activate.
3. **Purchases checking**: Google Cloud Console (same project) → enable **Google Play Android Developer
   API** → IAM → Service accounts → create one → Keys → Add key → JSON. Upload the JSON file into
   `private/` as `google-service-account.json`. Play Console → Users and permissions → Invite the service
   account's email with the permissions "View financial data" and "Manage orders and subscriptions".
   (It can take up to a day before Google accepts it; the admin panel's Checks → Test Google Play tells you.)
4. **Testing purchases**: Play Console → Settings → License testing → add your Gmail. Purchases by testers
   are free and marked "(test)" in the admin panel. Purchases only work in a copy installed from Google
   Play (internal testing track is fine).
5. Store listing needs: the **privacy policy** address `https://your-site/…/privacy.php` (read it and adjust
   it first), the **account deletion** address `https://your-site/…/delete-account.php`, the Data safety form
   (email and name for the account; screenshots/audio sent for translation, not stored; purchase history),
   and the foreground service declarations (screen capture and microphone: "the user starts translation
   of their screen / audio"; a short video helps).
6. New personal Play developer accounts must run a **closed test** with a group of testers for 14 days
   before they can publish to everyone — start early. (Check Play Console for the current rule.)

### 8. Daily refund check
Control panel → Cron jobs → once a day: `php /home/YOU/private/cron/refunds.php`
(or, if your host only calls web addresses: set `cron_key` in config.php and call
`https://your-site/…/cron.php?key=THAT-KEY`). Refunded purchases get their tokens taken back.

## Security, in short
- The OpenAI key, Google secrets and service account file live only in `private/`, outside the website.
- Sign-in tokens and one-time codes are stored only as keyed hashes; Google account ids only as hashes.
- Sign-in uses the app's own secret (PKCE): a stolen return link is useless.
- Every purchase is checked with Google, must belong to the signed-in account, and is credited once.
- Admin panel: password (Argon2id) + authenticator code, lockout after 5 wrong passwords, 30-minute idle
  logout, a check on every form (CSRF), strict security headers, and a log of every change
  (Admins & log). Optionally allow only your IP addresses (`admin_allowed_ips`).
- All database queries use placeholders; all page output is escaped; request sizes are limited.
- Nothing translated is stored: only token counts. Errors go to `private/logs/error.log` without keys.

## Testing locally
`tests/server/` in the repository has fake OpenAI and Google servers and end-to-end tests
(sign-in, translation, audio, voice, purchases, refunds, limits, the admin panel, account deletion).
