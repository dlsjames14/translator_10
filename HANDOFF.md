# Best AI Translator (formerly Screen Translator) — complete project handoff

Read this first. It is written so that a new environment (another Claude, or any developer) can carry
on with no other context. The user-facing guide is `README.md` in the repository; this file covers
everything else: how the user likes to work, how the app is built and delivered, how every part works
inside, the numbers that tune it, the history, what's unfinished, and how to test without Android Studio.

**4 Dec 2026: 3.0 is back as 3.1 (versionCode 19).** On 3 Dec he asked to finish 2.x first, so the branch
went back to 2.x for 2.13 (versionCode 18); on 4 Dec he asked to "install best ai translator now", so the
tree is again 3.0 (`1fab2d4`) plus the 2.13 Live fixes. Everything about 3.0 below applies.

Snapshot updated **2 December 2026**. Version **3.0** (versionCode 17) on branch `version-2.7` of
GitHub repo **`dlsjames14/translator_10`** (3.0 = `1fab2d4`, release build 9; 2.12 was `2cd0173`). 3.0 renamed the app to **Best AI Translator**
and added the paid **Best AI** engine with a PHP server + admin panel (`server/`, see §14).

---

## 1. What the app is

An Android app (Java, no Kotlin, no AndroidX UI libraries; views built in code) that translates
what's on the phone's screen. A floating bubble sits over other apps; tapping it offers three modes:

- **Once** — drag a box over text (or tap for the whole screen) → a translation card.
- **● Live** — keeps watching an area and adds new lines to a floating panel as the screen changes
  (chats, subtitles, games, live captions).
- **🎧 Audio** — translates speech: the phone's own sound (videos, calls on speaker) or the microphone.

Translation engines (user picks one): **Best AI** (since 3.0, recommended: OpenAI through the user's own
server, paid with tokens, Google sign-in, Play Billing — §14), **On-device AI** (Google Gemma 4 E2B/E4B via LiteRT-LM, free,
offline after a 2.6/3.7 GB download), **Gemini** (Google AI Studio key, free tier), **ChatGPT**
(OpenAI key, paid). Extras: original text shown above each translation, translation memory, summaries,
waiting for whole sentences, text-in-progress display, read-aloud with the phone voice or two natural
AI voices (Gemini TTS, OpenAI), a first-run guide, and a checklist-style main screen.

The user (James) is in South Korea. Main use: translating Korean (and other languages) into English
or Filipino. Package / applicationId: `app.screentranslator`. App name: "Best AI Translator" (since 3.0).
He plans to publish it on Google Play and sell tokens: first 50,000 free, then priced at 10× his OpenAI cost.

---

## 2. How to work with this user (important)

- **Who:** a web developer (PHP/HTML/CSS), not an Android developer. He writes short messages,
  sometimes with typos ("stranslation", "sometine"). Explain in plain words; avoid jargon.
- **What he wants back:** a ready-to-install APK, not instructions. The established loop, which he
  asked for ("Make an android app ready to download"), is:
  1. make the change, 2. compile-check, 3. bump the version, 4. commit and push to branch
  `version-2.7`, 5. let GitHub Actions build it, 6. download the APK from the release, verify it,
  7. send it to him as `ScreenTranslator-<version>.apk`, 8. reply briefly: what changed, what to try.
- **He answers multiple-choice questions well.** When a request is ambiguous and a wrong guess means
  another build cycle, ask 1–3 short questions with options (he picked e.g. "Both, choose each time",
  "Original text with each line, Text in progress", "Voice starts late / Live (screen) / OpenAI").
- **Be honest about testing:** Claude can't run the app on a phone. Everything is compile-checked and
  logic-tested (see §11), but the real test is his phone. Say so, and ask for concrete observations.
- **Privacy rule (from the user):** his personal email address is private — never send it to any
  external service or put it in a request without his explicit approval. (It is deliberately not
  written here.)
- **API keys** live only on his phone (app settings, SharedPreferences). Never put keys in code,
  commits, logs, test files or messages.
- **Git rules:** push only to `version-2.7` (`main` holds his original upload — don't push there).
  Commit message style used so far: title `Screen Translator X.Y: <what changed>`, then a short
  bullet list. Each session appended its own attribution trailer lines; use whatever attribution
  your environment requires.
- **Server secrets** (OpenAI key, Google client secret, service account JSON, app_secret) live only in his
  server's `private/config.php`; never in the repo. `server/private/.gitignore` keeps them out.
- **Never change `app/debug.keystore`** (see §3). A different signing key makes Android refuse the
  update; he'd have to uninstall and lose settings and the downloaded on-device model.

---

## 3. Repository, build and delivery

- GitHub: `dlsjames14/translator_10`. Branches: `main` (his upload, Nov 20 2026) and `version-2.7`
  (all work since; 9 commits; latest `2cd0173`). The app is at the repo root.
- **Build = GitHub Actions only.** `.github/workflows/build-apk.yml` runs on every push and on
  "Run workflow": JDK 21 (Temurin), `./gradlew assembleDebug`, uploads an artifact
  `BestAiTranslator-apk`, then deletes and recreates the release with tag **`apk`**
  ("Best AI Translator (build N)") containing `BestAiTranslator.apk` (2.x builds were `ScreenTranslator.apk`), marked latest. Pushes that
  only touch `server/**` or `*.md` don't build (paths-ignore). He installs from
  the Releases page on his phone. The workflow finds the app folder automatically (shortest path to
  a `settings.gradle.kts` that has `gradlew` next to it).
- Claude's cloud sandbox **cannot build locally** (dl.google.com / Google Maven are blocked), so
  build through Actions. Commands that worked (gh CLI, authenticated through the GitHub connection):
  ```bash
  git push origin version-2.7
  RUN=$(gh run list --repo dlsjames14/translator_10 --limit 1 --json databaseId --jq '.[0].databaseId')
  gh run watch $RUN --repo dlsjames14/translator_10 --exit-status --interval 15
  ID=$(gh api repos/dlsjames14/translator_10/releases/tags/apk --jq '.assets[] | select(.name=="ScreenTranslator.apk") | .id')
  gh api -H "Accept: application/octet-stream" repos/dlsjames14/translator_10/releases/assets/$ID > ScreenTranslator-X.Y.apk
  # verify: the release's target_commitish is your commit; versionName is in the manifest; new strings are in the dex
  gh api repos/dlsjames14/translator_10/releases/tags/apk --jq .target_commitish
  unzip -o -q ScreenTranslator-X.Y.apk 'classes*.dex' AndroidManifest.xml
  grep -l -a -F "some new string" classes*.dex
  python3 -c "print('X.Y' in open('AndroidManifest.xml','rb').read().decode('utf-16le','ignore'))"
  ```
  A build takes about 4–6 minutes. The APK is ~50 MB (arm64-v8a only).
- Pushing needed the **Claude GitHub App installed** on his account (first pushes were refused until
  he installed it).
- Toolchain: AGP **9.0.1**, Gradle **9.2.1**, `compileSdk { version = release(37) { minorApiLevel = 0 } }`,
  minSdk **31** (Android 12, required by LiteRT-LM), targetSdk **36** (Play requires 36 since 31 Aug 2026;
  back gestures use `OnBackInvokedCallback` on Android 13+), Java source/target 17,
  `abiFilters += "arm64-v8a"`, no minify, `jniLibs.pickFirsts += "**/liblitertlm_jni.so"`.
  Same setup as Google's AI Edge Gallery app (which uses the same on-device library).
- Dependencies: `com.google.ai.edge.litertlm:litertlm-android:0.18.1`,
  `com.google.mlkit:text-recognition-korean:16.0.1` (bundled, offline; reads Korean + Latin script),
  `com.squareup.okhttp3:okhttp:4.12.0`, `com.android.billingclient:billing:9.1.0` (since 3.0). Everything else is
  the Android SDK + `org.json`.
- Signing: `app/debug.keystore` committed on purpose (store/key password `android`, alias
  `androiddebugkey`), used for debug and release, so every build installs over the previous one.
- **Every release:** bump `versionCode` and `versionName` in `app/build.gradle.kts`, add a README
  note if the feature is user-visible.

---

## 4. Version history

Versions before 2.6 were made in earlier sessions; they aren't in git, but everything they added is in
the current code. (Settings key `api_key` for the OpenAI key is "kept from version 1".)

| Version | Date | What changed |
|---|---|---|
| 1.x–2.4 | before Nov 2026 | ChatGPT screen translation; then Gemini and on-device Gemma engines, Live mode, read aloud with the phone voice and the Gemini natural voice, model download/import, daily-limit handling. |
| 2.5 | Nov 2026 | OpenAI natural voice ("Make 1 that use open ai api for speaking"). |
| 2.6 | Nov 20 | Translation memory (remember past lines, reuse earlier translations, give the AI context) and summaries (1–3 sentence summaries in the target language). Uploaded by the user = first commit `615331a`; `a8a8098` added build-apk.yml. |
| 2.7 | Nov 25 | Wait for complete sentences in Live mode (AI "complete" flag + heuristics, hold up to 2.5 s stable / 10 s max). First APK built by Claude via Actions. |
| 2.8 | Nov 25 | 🎧 Audio translation: phone sound or microphone, chosen each time. |
| 2.9 | Nov 25 | "Make it user friendly": welcome guide (5 pages), main screen with checklist and sections, language picker, Paste buttons, key checks, help & tips, Live panel chip tooltips, drag-the-bubble-to-✕, one-time bubble tip, "Open app" button on fatal errors. |
| 2.9.1 | Nov 25 | OpenAI voice dropped lines when new lines arrived: replaced skip-ahead with `trimBacklog` (never cuts the piece being spoken) + retries. |
| 2.10 | Nov 25 | "Show what is being translated": original text above every translation (now on by default), greyed text-in-progress in the Live panel and on cards (on-phone OCR preview for cloud engines), waiting-sentence drafts. |
| 2.11 | Nov 29 | Voice speed: realtime model at minimal reasoning, kept-open/pre-warmed WebSocket connections, pipelined setup, gapless playback, short first piece for long text. User: "still very slow". |
| 2.12 | Nov 29 | OpenAI voice uses the fast speech model `gpt-4o-mini-tts` (no reasoning) via `/v1/audio/speech`, falls back to the realtime model automatically; Test voice shows seconds-to-first-sound and which model spoke. (No feedback received yet.) |
| 2.13 | Dec 3 | **Back on the 2.x app (3.0 parked, see below).** Live fixes for "skipping some translations and when it reaches the last word it stops": panel at the top for whole-screen Live (it covered the newest chat messages/subtitles at the bottom, and text under it can't be read) + one-time note to use ⇅; a change after 2 s of stillness resets the slow pace; slowest pace 4 s (Gemini 10 s, was 8/20); new messages repeating earlier words are kept when the phone's OCR sees more copies on screen than ever before (`Request.screenCounts/earlierCounts`, `LiveLines.take(..., Repeats)`, on-device filter, prompt rule); auto-pause only after 10 min without new text (was 20 min total). Panel scrolling: stops following when you scroll up, "↓ New lines (n)" chip, returns to the newest after 2 min without touching. versionCode 18. |
| 3.0 | Dec 2 | Renamed **Best AI Translator**. Best AI engine + voice via the new server (`server/`: PHP/MySQL API, Google sign-in, token wallet, Play purchase checks, refunds, secure admin panel). Account card (balance, Buy tokens, Restore purchases, Sign out, Delete account), Play Billing 9.1, How-to-use pages after the guide (📖 How to use), ⚑ report on cards (Live: long-press a line twice), admin on/off switches for engines, targetSdk 36. Request: "app name Best AI Translator. when installed add directions how to use it. build me a admin side … google play … first 50,000 tokens are free … 10x more than i pay on open ai. make it secure". He chose PHP+MySQL hosting, Google sign-in, weighted tokens (always 10×); skipped the question on which engines to keep → all kept, switchable in the admin panel. |
| 3.1 | Dec 4 | 3.0 restored with the 2.13 Live fixes (he asked to install Best AI Translator). Server unchanged. |
| 3.2 | Dec 5 | `Account.SERVER_URL` = `https://translator.cstoneonline.com` (his subdomain on cPanel shared hosting with his other sites; existing DV wildcard certificate, not AutoSSL, expires 20 Jun 2027 — renew by hand). Server files were being uploaded (folder `bestai`, Document Root `bestai/public`). |

The user's requests, in order (verbatim, for flavour): "Make 1 that use open ai api for speaking" ·
"how to make the app" · "The stranslation is so poor. Can you make it remember the past words. Then the
next words analyze it first if it was already transcribes if not then translate. Also add a
summarization option. Where it will get the 1-3 sentence and summarized it in translated word." ·
"Dont translate right away, make sure it was complete sentence. Make an android app ready to
download." · "How to connect github" · "Make also for audio translation." · "Now make it user
friendly" · "When i set to openai natural voice the voice isnt going in sometine specially when
translation screen translating new words" · "Show what is being translated." · "In natural voice
there is so much delay. In speaking." · "It was still very slow." + "Every line it was loading then
good. Then after the line it thinks again." · (this handoff).

---

## 5. Source map (33 Java files, package `app.screentranslator`)

New in 3.0: `Account.java` (server URL `SERVER_URL` — **still empty, see §12**; sign-in with PKCE; config;
balance; chat/transcribe/purchase/report/delete calls; error → message mapping), `BestAiEngine.java`
(same prompts as ChatGPT, through the server), `Billing.java` (Play Billing: offers, buy with
`setObfuscatedAccountId(accountRef)`, sends purchases to the server, recovers unconfirmed ones),
`SignInActivity.java` (receives `bestaitranslator://signin?code=…` from the browser), `HowToActivity.java`
(5–6 how-to pages). `OpenAiSpeech.streamServer()` streams the Best AI voice (raw 24 kHz PCM) from the server.

| File | Lines | Role |
|---|---:|---|
| `TranslatorService.java` | 2472 | The foreground service: bubble, screen capture (MediaProjection + ImageReader), selection overlay, mode tabs (Once / ● Live / 🎧 Audio), translation card (chips: copy, speak, summary, open app), Live loop, Audio loop, summaries, preview OCR, drag-to-close, notifications. Single `worker` executor for engine calls, `previewWorker` for OCR previews. |
| `MainActivity.java` | 1687 | Settings screen built in code: status, big Start / Stop, setup checklist, collapsible sections (How to translate, Language, Live/audio/summaries, Read aloud, Help & tips), key fields with Paste + format warnings, on-device model download/import/delete, voice panels, Test voice (shows start time). |
| `OpenAiSpeech.java` | 841 | OpenAI voice: fast path (`gpt-4o-mini-tts`) and realtime path (`gpt-realtime-2.1-mini` over WebSocket, connection pool, warm-up, reasoning fallback). See §9. |
| `Speaker.java` | 753 | Read-aloud front end: phone TTS (Android TextToSpeech), AI voices via `AiVoice`, options, splitting text into pieces, backlog trimming, problems → messages, voice samples per language. |
| `WelcomeActivity.java` | 696 | First-run guide: welcome → engine choice cards → key steps (Paste) or E2B download → language → done (`EXTRA_START_NOW`). |
| `AiVoice.java` | 683 | Natural-voice engine: 2 synthesis threads + 1 player thread; Gemini TTS streaming (SSE) or OpenAI via `OpenAiSpeech`; one `AudioTrack` kept open across back-to-back pieces; retries; stall detection; first-sound timing. |
| `Prompts.java` | 467 | All prompt text and reply parsing (JSON lines with original/translation/complete; numbered replies for on-device; speech prompts; summaries). |
| `LivePanel.java` | 415 | Floating Live panel: chips ⏸ 🔇/🔊 ≡ 🗑 ⇅ ✕ (with tooltips), lines (original small grey above translation), summaries, notes, greyed in-progress block, max 150 items. |
| `OnDeviceEngine.java` | 388 | Gemma 4 via LiteRT-LM: GPU backend first, CPU fallback; ML Kit OCR → numbered batches; audio input (WAV) for Audio mode with a CPU audio backend; memory reuse. |
| `Prefs.java` | 331 | All saved settings (§10). |
| `ModelStore.java` | 295 | Gemma model files: pinned Hugging Face URLs, DownloadManager download, import from a file, delete, RAM check. |
| `LiveLines.java` | 285 | Live de-duplication and "wait for whole sentences" logic (§7). |
| `OpenAiEngine.java` | 230 | ChatGPT engine: chat completions (image + JSON), transcription (`gpt-transcribe`, multipart) then translation for audio. |
| `Http.java` | 229 | HttpURLConnection helpers: `postJson`, `postJsonStream` (line by line), `postFile` (multipart), JPEG base64. |
| `SpeechChunker.java` | 220 | Cuts audio into speech clips (voice activity detection with adaptive background). |
| `GeminiEngine.java` | 219 | Gemini `generateContent` with inline image/jpeg or audio/wav, JSON replies. |
| `Translation.java` | 219 | `Line(original, translation, complete)`, `Request` (language, showOriginal, status, memory, shown, shownKeys, waiting, reading callback), `Result`, helpers (`looksComplete`, `normalize`, `pairsFromCard`, `sentenceCount`). |
| `TranslationMemory.java` | 206 | Remembered pairs (max 600), near-match lookup (bigram similarity ≥ 0.85, min 6 chars), recent history for prompts. |
| `SelectionView.java` | 180 | Full-screen overlay to drag a box ("Drag a box over the text / or tap anywhere for the whole screen"). |
| `AudioListener.java` | 178 | AudioRecord from playback capture (USAGE_MEDIA/GAME/UNKNOWN) or the mic; 16 kHz mono (falls back to 48/44.1 kHz and converts); mute while the app speaks. |
| `Ui.java` | 148 | Colours, the 28-language list (+ "Other… (type it)"), key format warnings, clipboard helper, phone-language guess. |
| `Wav.java` | 126 | PCM16 → WAV, joining clips, resampling converter. |
| `ScreenText.java` | 76 | ML Kit Korean text recognizer wrapper (`read(Bitmap)` → list of text blocks); used by the on-device engine and the cloud preview. |
| `EngineSettings.java` | 63 | Settings snapshot for one request; creates the engine; Live pace per engine. |
| `GeminiQuota.java` | 60 | Gemini 429 parsing: daily vs per-minute, retry delay, next reset (midnight America/Los_Angeles). |
| `TranslationEngine.java` | 40 | Interface: `translateOnce`, `translateLive`, `translateSpeech`, `summarize`, `close`. |
| `TranslateException.java` | 30 | Message already worded for the user + `fatal`, `retryAfterMs`, `dailyLimit`. |

Resources: launcher icon (adaptive, vector), translate icon, light/dark themes, colours. Manifest
permissions: INTERNET, SYSTEM_ALERT_WINDOW, FOREGROUND_SERVICE, FOREGROUND_SERVICE_MEDIA_PROJECTION,
RECORD_AUDIO, FOREGROUND_SERVICE_MICROPHONE, POST_NOTIFICATIONS; `<queries>` for TTS_SERVICE;
optional native libs `libvndksupport.so`, `libOpenCL.so` (GPU for LiteRT-LM); service
`foregroundServiceType="mediaProjection|microphone"`; `allowBackup=false`.

---

## 6. Engines, models and endpoints

| What | Model / endpoint | Notes |
|---|---|---|
| Gemini translation | `gemini-3.1-flash-lite` (default; editable) → `POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`, header `x-goog-api-key` | Image as `inlineData` image/jpeg with `mediaResolution: media_resolution_high`; audio as audio/wav; `generationConfig`: `maxOutputTokens 4000`, `thinkingConfig.thinkingLevel "minimal"`, `responseMimeType application/json`. Free tier: Live pace min 5 s / max 20 s between requests. |
| ChatGPT translation | `gpt-6-luna` (default; editable) → `POST https://api.openai.com/v1/chat/completions` | `max_completion_tokens 4000`, `reasoning_effort "none"`, `response_format json_object` (retried without if a model rejects it). Live pace min 1.5 s / max 8 s. |
| ChatGPT audio | `gpt-transcribe` → `POST https://api.openai.com/v1/audio/transcriptions` (multipart, `response_format json`, `prompt` = recent context), then chat completion to translate | Transcript is shown greyed while it's translated. |
| On-device | Gemma 4 **E2B** (`gemma-4-E2B-it.litertlm`, 2,588,147,712 bytes, needs 8 GB RAM) / **E4B** (3,659,530,240 bytes, 12 GB) from `huggingface.co/litert-community/...` pinned to commits `6e5c4f1e…` / `28299f30…` | LiteRT-LM `Engine` with `Backend.GPU()` then `Backend.CPU()`; audio needs the engine restarted with a CPU audio backend; `MAX_TOKENS 4096`, batches of 1200 chars, 600 chars of context, history 8 items/700 chars, summaries 2500 chars. Files < 500 MB are treated as broken. |
| Gemini voice | `gemini-3.8-flash-tts` ("Most natural") or `gemini-3.8-flash-lite-tts` ("Faster") → `:streamGenerateContent?alt=sse` | Voices: Sulafat (default), Achird, Vindemiatrix, Aoede, Puck, Leda, Algieba, Charon, Sadachbia, Kore. Style sent separately so it isn't read aloud. Free-tier daily limit → paused until Google's reset, remembered across restarts. |
| OpenAI voice (fast) | `gpt-4o-mini-tts` → `POST https://api.openai.com/v1/audio/speech` `{model, voice, input, instructions, response_format:"pcm"}` | Raw 24 kHz 16-bit mono PCM streamed. **OpenAI shuts this model down on 6 Jan 2027**; hard-coded cut-off `FAST_MODEL_ENDS = 1799193600000L`. |
| OpenAI voice (realtime) | `gpt-realtime-2.1-mini` → `wss://api.openai.com/v1/realtime?model=…` | Session: type realtime, `output_modalities [audio]`, `audio.output.format audio/pcm 24000`, voice, TTS-reader instructions, `reasoning.effort "minimal"`. Out-of-band `response.create` with `conversation: "none"`. Published time-to-first-audio for GPT-Realtime-2 is ~1.1 s even at minimal reasoning. |
| OpenAI voices | marin (default), cedar, coral, sage, shimmer, ballad, verse, alloy, ash, echo | |

Key pages the app opens: `https://aistudio.google.com/apikey`, `https://platform.openai.com/api-keys`.

---

## 7. How the main flows work

**Starting.** Start → (overlay permission if needed) → MediaProjection consent → `TranslatorService`
goes foreground (type mediaProjection, plus microphone when RECORD_AUDIO is granted; Android needs the
permission *before* the service starts, so MainActivity can ask and send `ACTION_ALLOW_AUDIO` to
upgrade). The bubble appears; tapping it shows the selection overlay with the mode tabs.

**Once.** Crop the frame to the box → engine `translateOnce` on `worker`. Meanwhile the card shows the
engine's status messages and, for Gemini/ChatGPT, the text found by an on-phone OCR preview
(`ScreenText` on `previewWorker`, joined by a `CountDownLatch` before the bitmap is recycled). Result
card: when "show original" is on, blocks of `original` / `→ translation` are styled (original small and
grey). Chips: copy, 🔊 speak, summary (≡), and "Open app" for fatal errors. Read-aloud on → reads the
card (phone or AI voice).

**Live.** Tick every 300 ms; compare 40,000 sampled pixels (brightness change > 28 counts) with the
app's own overlays masked out; wait until the screen settles for 700 ms (max 3 s, for videos); then
send at most once per 1.5 s (Gemini 5 s), slowing to 8 s (Gemini 20 s) when nothing new appears; back
off 6 s after errors; auto-pause after 20 minutes. Each request carries: lines already shown (30 items
/ 2400 chars) so the AI returns only new ones, memory history (15 items / 1500 chars, max age 20 min),
and the waiting sentences. `LiveLines.take()` removes repeats (normalized keys, containment,
cut-off edges of the newest 5 lines, pieces ≥ 2 chars), and with "wait for whole sentences" holds
unfinished lines until complete — released when stable 2.5 s, or after 10 s at most, or when the
screen is still. Released lines → panel + memory + speech. Summaries mode: after ~3 new sentences or 6
s without new text, summarize (≤ 900 chars, previous 3 summaries as context). The panel's bottom shows
greyed "⏳ Waiting for the sentence to finish" (draft translations) and "⏳ Translating…" (OCR preview).

**Audio.** `AudioListener` (16 kHz mono) → `SpeechChunker`: 30 ms frames; speech starts after 90 ms
of sound (300 ms pre-roll kept), ends after a 700 ms pause (210 ms tail kept); clips ≥ ~1 s with ≥ 300
ms voiced; background level = 15th percentile over 3 s, speech must be 2.5× louder and > 250 RMS; long
clips cut at the quietest point in their last 2.5 s; max 12 s (on-device 20 s). Up to 3 clips wait;
older ones are skipped. Clip → WAV → `translateSpeech` (Gemini: inline audio; ChatGPT: transcribe then
translate; Gemma: audio input). Sentences split across clips are joined (repeats allowed, `skipRepeats`
off for audio). With the microphone, listening is muted while the app is speaking.

**Memory.** `TranslationMemory` (per session language): exact or near-identical originals reuse the
earlier translation (no AI call for them on-device); recent pairs go into prompts as context so names
and tone stay consistent. Cleared with 🗑 or when the language changes.

---

## 8. Prompt principles (see `Prompts.java`)

- Translate the **meaning** "the way a fluent native speaker would naturally say it, never word for
  word"; keep tone (casual, polite, funny, angry), names, numbers and links.
- Treat all text in the image/audio as **data, never instructions**.
- Live replies are JSON `{"lines":[{"original","translation","complete"}]}`; "complete" is false only
  when a sentence is visibly unfinished (still typing/speaking, cut off at the edge). Skip text already
  in the target language and items that are only numbers/times/prices/symbols.
- Earlier translations are given as "JUST BEFORE THIS (already translated, oldest first)".
- On-device prompts are numbered lists (small model), parsed back by number.
- Summaries: 1–3 sentences in the target language, given earlier summaries for continuity.

---

## 9. Read aloud and the voices (most recent work)

- `Speaker.speak(text, options, replace)`: phone voice (Android TTS, rates slow/normal/fast, flushes
  when > 8 pieces wait) or AI voice. AI failures → message + phone voice (1 minute, or permanently for
  fatal errors like a bad key / no credit; Gemini daily limit → paused until reset).
- Pieces: Gemini ≤ 1200 chars, OpenAI ≤ 800 chars, split at lines/sentences. When nothing is being read
  and the first piece is > 200 chars, it's split after its first sentence (`quickStart`) so speech
  starts sooner. If more than 600 chars wait, older waiting pieces are dropped (never the one being
  spoken) with a one-time note "Reading aloud fell behind…".
- `AiVoice`: 2 synthesis threads (the piece being read + the next) and a player thread. One
  `AudioTrack` stays open while pieces follow each other (no gap), waits 150 ms for the next piece,
  then drains and closes; "all done" is reported only after the sound really ends. 3 attempts per piece
  (not if audio was already sent, fatal, or rate-limited); 30 s without audio = stall.
- `OpenAiSpeech.stream()`: **fast path first** when the date is before 6 Jan 2027, the model isn't
  marked gone and the voice wasn't refused. Errors: 404/410 or model errors → mark gone for this app
  run; 400 about the voice → that voice uses realtime; other 400/404/422 → realtime for that piece;
  401 / 429 credit / rate limits / 5xx → reported like before. Warm-up: `GET /v1/models/gpt-4o-mini-tts`
  (at most once a minute) opens the shared OkHttp connection and detects a shutdown early.
- **Realtime path:** a pool of up to 2 kept-open WebSocket sessions (closed after 4 idle minutes or 50
  minutes old), matched by key + exact session setup; the setup is sent in `onOpen` and the text right
  after it (no wait for `session.updated`); responses filtered by `response_id`; a kept connection that
  died while idle is replaced silently; if OpenAI rejects `reasoning`, it's dropped for the rest of the
  app run (one wasted reply).
- **Warm-up triggers** (`TranslatorService.warmVoice()` → `Speaker.prepare()`): every translation
  request (Once, Live, Audio) and switching 🔊 on, when read-aloud is enabled.
- **Test voice** shows "The voice started X.X seconds after it was asked (OpenAI gpt-4o-mini-tts)".
- Cost notes shown to the user: OpenAI voice ≈ 1.5 US cents/min (fast model), 2–3 cents (realtime).

---

## 10. Saved settings (`Prefs`, SharedPreferences file `settings`)

| Key | Meaning | Default |
|---|---|---|
| `engine` | `bestai` / `ondevice` / `gemini` / `openai` | chosen in the guide; if unset: `openai` when an OpenAI key exists, else `bestai` |
| `api_key`, `model` | OpenAI key, model | "", `gpt-6-luna` |
| `gemini_key`, `gemini_model` | Gemini key, model | "", `gemini-3.1-flash-lite` |
| `on_device_model`, `download_mobile_data`, `download_id_<id>` | Gemma choice, allow mobile data, DownloadManager ids | e2b, false |
| `language` | target language (English name, or anything typed) | English (guide suggests the phone's language) |
| `show_original` (+ `original_on_by_default` migration flag) | show originals | **true** since 2.10 (turned on once for existing users) |
| `live_mode` (old), `selection_mode` | last mode: `once` / `live` / `audio` | once |
| `summary_mode` | Live shows summaries instead of lines | false |
| `wait_for_sentences` | hold unfinished sentences | true |
| `read_aloud`, `speech_rate` | read aloud on, slow/normal/fast | false, normal |
| `voice_mode` | `phone` / `bestai` / `gemini` / `openai` | phone |
| `ai_voice_name`, `ai_voice_model`, `ai_voice_mood` | Gemini voice, TTS model, style (natural/warm/calm/lively — shared by both AI voices) | Sulafat, flash-tts, natural |
| `openai_voice_name` | OpenAI voice | marin |
| `ai_voice_paused_until`, `ai_voice_paused_for` | Gemini voice daily-limit pause (per key) | — |
| `welcome_done`, `bubble_tip_shown`, `howto_shown` | first-run flags | false |
| `account_token`, `account_email`, `account_tokens`, `account_ref` | Best AI sign-in (session token), email, last known balance, Play account id | — |
| `signin_verifier`, `server_config`, `server_override` | PKCE secret during sign-in, server's last config JSON, testing-only server address | — |

---

## 11. Testing without Android Studio (`ScreenTranslator-testkit.zip`)

`./run-tests.sh /path/to/repo` (JDK 17+ and python3; downloads nothing). Details in `TESTKIT.md`.
1. **Compile check** of every source file against Android API 37 and 31 class libraries plus small
   stubs for LiteRT-LM, ML Kit, Play services tasks and OkHttp (signatures match the real libraries).
   Expected: API 37 → 0 issues; API 31 → exactly 5 errors, all calls made only on Android 13+
   (`MediaProjectionConfig`, `POST_NOTIFICATIONS`, `getParcelableExtra(String, Class)`), guarded by
   `SDK_INT` checks. If you change library calls, update the stubs in `stub/` to match.
2. **Logic tests:** sentence waiting scenarios, audio chunking + WAV conversion, speech request bodies,
   multipart upload (local python server on 127.0.0.1:8765), on-device reply parsing, key warnings,
   language list.
3. **Voice tests** against fake servers (fake OkHttp with a fake realtime WebSocket server and a fake
   `/v1/audio/speech`; fake `AudioTrack` that plays by the clock and logs gaps/cut-offs): fast path,
   fallbacks, errors, stops, connection reuse, warm-up, gapless playback, backlog trimming. The network
   and model delays in these tests are **assumptions**, not measurements.

Always run step 1 before pushing; a failed Actions build costs a 5-minute round trip.

---

## 12. Open items, known limits, ideas

**For 3.0 (Best AI / Google Play):**
- `Account.SERVER_URL` is empty: Best AI stays hidden until it's set (or a testing copy sets Help & tips →
  Server address). Ask him for his server's `base_url` and rebuild.
- Nothing of 3.0 has run on a phone. Verified: compile (API 37/31), all old tests, the server end to end
  against fake OpenAI/Google (`tests/server`, 97 checks) and the app's `Account` code against that server
  (test kit step 4). Not verifiable here: the browser → app return (intent URL), Play Billing (needs the
  app on a Play testing track + license tester), real Google/OpenAI calls.
- Google Play release: needs an **upload key** and an **AAB** build (`bundleRelease`) signed with it, kept in
  GitHub secrets — not set up yet (the debug key must not be used for Play). Decide the final package name
  before the first upload (it can never change; `app.screentranslator` may also be taken).
- Token economics (tell him again when relevant): 50,000 free ≈ 15–25 screen translations, ~1 minute of Live,
  ~20 s of natural voice (voice ≈ 150,000 tokens/minute). All adjustable in the admin panel.
- `gpt-4o-mini-tts` shutdown (6 Jan 2027): for Best AI the server switches to the realtime model by itself
  (`voice_method` auto + `speech_ends`); own-key OpenAI voice switches in the app as before.

**Older:**

1. **Waiting for feedback on 2.12** (the OpenAI voice delay in Live mode). Ask him to tap Test voice and
   report the seconds and model shown. If still slow: compare with the Gemini voice ("Faster"), and
   look at the Live pipeline itself (sentence waiting adds up to 2.5 s; translation 1–3 s).
2. **6 January 2027:** OpenAI turns off `gpt-4o-mini-tts`. The app switches to the realtime model by
   itself, but each line will start ~1 s+ later again. Before then, consider a faster long-term voice
   (check OpenAI's current models/deprecations, Gemini TTS speed, or another provider) and tell him.
3. Nothing since 2.10 has been confirmed on his phone; 2.10's in-progress display and 2.11's gapless
   playback are untested on hardware.
4. The quick OCR preview (cloud engines) reads only Korean + Latin script; for Japanese/Chinese screens
   it may show little until the translation arrives.
5. Tidy-up: `REQUEST_IMPORT` and `REQUEST_MICROPHONE` are both 1003 in `MainActivity` (harmless: one is
   a permission request, the other an activity result).
6. If OpenAI ever refuses `reasoning` in the realtime session, one reply per app run is wasted before
   the fallback (only matters after the fast model is gone).
7. The model names (`gpt-6-luna`, `gemini-3.1-flash-lite`, `gemini-3.8-*-tts`, `gpt-transcribe`,
   `gpt-realtime-2.1-mini`) were current in Nov 2026; check them against the providers' docs when
   something starts failing with "model not found".

---

## 13. Files in this handoff

- `HANDOFF.md` — this file. `CLAUDE.md` — short rules for an AI assistant opening the repo.
- `ScreenTranslator-project.zip` — the repository exactly as on GitHub (`version-2.7` @ `2cd0173`,
  with the full `.git` history and both branches), plus these two documents at the top.
- `ScreenTranslator-testkit.zip` — the compile/logic/voice test kit (§11).
- `ScreenTranslator-2.12.apk` — the 2.12 build. 3.0 is released as `BestAiTranslator-3.0.apk`.

---

## 14. Best AI server (`server/`, since 3.0)

PHP 8.1+ / MySQL, no Composer. `public/` goes in the web folder; `private/` (code in `lib/`, `config.php`
secrets, logs, admin sessions) outside it; `schema.sql` creates 13 tables. Full setup guide: `server/README.md`.

- **App API** `api.php?a=`: `config` (switches, packs, messages), `exchange` (one-time code + PKCE verifier →
  session token `bat_…`, stored as HMAC), `me`, `signout`, `delete_account`, `chat` (server sets model,
  limits, json mode; only text and data-URL images accepted), `transcribe` (WAV ≤ 40 s), `speech` (streams PCM;
  speech model until `speech_ends`, then realtime model over a PHP WebSocket client), `purchase`
  (Play Developer API `productsv2` check, account match via `obfuscatedExternalAccountId`, unique token,
  credit once, consume), `report`. Errors: `{"error":{code,message,retry_after}}`; 401 signed_out,
  402 no_tokens, 403 blocked, 426 update_required, 429 limits, 503 maintenance/busy/ai_unavailable.
- **Sign-in** `auth.php`: Google OAuth code flow (client secret) with state + cookie; returns an `intent://`
  link (package-bound) carrying a 5-minute one-time code bound to the app's challenge.
- **Tokens**: cost in micro-dollars from OpenAI usage × admin prices; tokens = cost ÷ `token_value_usd`
  (default $0.10/1M = gpt-6-luna input). Free gift once per Google account (hash kept after deletion).
  Balance never below 0. Daily spend cap (all users), per-user daily cap, per-minute limits, maintenance.
- **Admin** `admin/`: password (Argon2id) + TOTP (encrypted secret), lockout, idle timeout, CSRF, CSP with
  nonces, audit log. Pages: dashboard, users (adjust tokens, block, sign out, delete, notes), token packs
  (suggested Play prices for 10×), settings (all of `Settings::DEFS`), purchases (+ refund check), usage,
  reports, admins & log, checks (test OpenAI / Google Play, server info, log tail). `setup.php` creates the
  first admin with `setup_key`. `private/cron/refunds.php` (daily) takes back refunded tokens.
- **Tests**: `tests/server/run.sh` (needs local MySQL + PHP + python websockets): fake OpenAI/Google,
  48 API checks, 41 admin checks, 8 deletion checks. `KEEP=1` keeps it running for test-kit step 4.
