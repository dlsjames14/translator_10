# Best AI Translator (formerly Screen Translator) — notes for an AI assistant

Android app (Java, package `app.screentranslator`) that translates the phone screen and speech, plus its
PHP server and admin panel in `server/` (paid "Best AI" tokens, Google sign-in, Google Play purchases).
**Read `HANDOFF.md` first**: it has the full history, architecture, settings, models and open items.

Rules that matter most:
- The user is a web developer, not an Android developer: explain in plain words, keep replies short,
  and deliver a ready-to-install APK, not instructions.
- Workflow per change: edit → compile-check with the test kit (`run-tests.sh`) → bump `versionCode` /
  `versionName` in `app/build.gradle.kts` → commit → push to branch **`version-2.7`** (never `main`) →
  GitHub Actions builds and publishes release tag `apk` (asset `BestAiTranslator.apk`) → download,
  verify, send `BestAiTranslator-<version>.apk` to the user. Server changes: run `tests/server/run.sh`, send him the
  changed files / a zip of `server/` (he uploads them to his hosting himself).
- Local Gradle builds don't work in the cloud sandbox (Google Maven is blocked): build via Actions.
- Never change `app/debug.keystore` (updates must keep the same signature).
- API keys stay on the phone only; never in code, commits or logs. Never send the user's personal
  email to any external service without his explicit approval.
- Claude can't test on a phone: say what was checked and what he should try.
- **3.0 is back (3.1, 4 Dec):** he asked to "install best ai translator now". The tree is 3.0 (`1fab2d4`) +
  the 2.13 Live fixes. App asset is `BestAiTranslator.apk` again; send `BestAiTranslator-<version>.apk`.
  Server: `https://translator.cstoneonline.com` (his cPanel shared hosting, LiteSpeed, many other sites on the
  same account; domain on Cloudflare, DNS only). Built into `Account.SERVER_URL` since 3.2.
  versionCodes: 3.0 = 17, 2.13 = 18, 3.1 = 19, 3.2 = 20.
