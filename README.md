# Best AI Translator (Android)

*(Formerly Screen Translator. Version 3.0 adds **Best AI**: translation with no key to set up, paid with
tokens; a server with an admin panel in [`server/`](server/README.md); and a "How to use" guide in the app.)*

A floating bubble that translates any text on your phone screen. Tap the bubble, drag a box over
the text you want (or tap once for the whole screen), and the translation pops up on top of
whatever app you're using. The default target language is English; you can change it to any
language.

**Live mode** keeps translating on its own: pick an area (or the whole screen) once, and anything
new that appears there, such as chat messages, notices or subtitles, is translated automatically
and added to a floating panel. Text that was already translated isn't repeated.

## Choose a translation engine

All of them translate with context and meaning, not word by word. Pick one in the app.

| Engine | Cost | Internet | Setup |
| --- | --- | --- | --- |
| **Best AI** (recommended) | Tokens: free ones for new accounts, then packs bought in the app (Google Play) | Needed | Sign in with Google |
| **On-device AI** (Google Gemma 4) | Free | Not needed after setup | One-time download of 2.6 GB. Best on phones with 8 GB+ memory. |
| **Gemini** (Google) | Free tier with daily limits | Needed | Free API key from aistudio.google.com |
| **ChatGPT** (OpenAI) | Paid per use (fractions of a cent) | Needed | API key with credit from platform.openai.com |

How the on-device AI works: the phone reads the text on the screen with Google's built-in text
recognition (ML Kit), then the Gemma 4 model translates it on the phone, seeing all the text on
the screen at once so it can follow meaning, tone and slang. Nothing is sent anywhere.

- It reads **Korean, English and other Latin-alphabet languages** (Tagalog, Spanish, Vietnamese
  and so on). For Japanese, Chinese or other scripts, use Gemini or ChatGPT.
- The first translation after starting the bubble takes a few seconds while the AI loads.
- On a recent flagship it usually translates a screenful in a few seconds; mid-range phones are
  slower.

---

## Best AI, tokens and the admin panel (3.0)

- **Best AI** runs OpenAI's translation model through your own server, so users need no key. New users
  sign in with Google (in the browser) and get free tokens (50,000 by default); after that they buy token
  packs in the app with Google Play. Every request takes tokens worth exactly what it cost at OpenAI;
  packs are priced at 10× that. Natural voice ("Best AI voice") and 🎧 Audio work the same way.
- **The server and admin panel** are in [`server/`](server/README.md) (PHP + MySQL), with a step-by-step
  setup guide: hosting, Google sign-in, OpenAI key, Google Play products and purchase checks, refunds.
  From the admin panel you change free tokens, prices and limits, see users, sales and costs, add or remove
  tokens, block users, switch features on and off (also the free on-device AI and own-key options), post a
  message on the app's main screen, and read reports.
- **How to use**: a short illustrated guide opens after the setup guide, and any time from 📖 How to use.
- **Reporting**: ⚑ on a translation card (Google Play requires apps with AI to let people flag output).
- **Account**: balance, Buy tokens, Restore purchases, Sign out and Delete account on the main screen.
- Testing copies (built here) can point at any server: Help & tips → Server address.

## 1. Build the APK in the cloud (no Android Studio needed)

1. Create a free account at **github.com**, then click **New repository** (name it e.g.
   `screen-translator`). Public is fine: no keys are stored in the code.
2. Unzip `ScreenTranslator-repo.zip` and open the folder it creates. On the new repository page,
   click **uploading an existing file**, drag in **everything inside** that folder (`app`, `gradle`,
   `gradlew`, `README.md` and the rest), then click **Commit changes**.
   - The `.github` folder holds the build instructions. Its name starts with a dot, so many computers
     hide it and it may not upload. If you don't see `.github` in the repository's file list, add it
     by hand: click **Add file → Create new file**, type the name `.github/workflows/build-apk.yml`
     exactly (the slashes create the folders), paste in the build file from
     [the end of this README](#the-build-file) (use the copy button on the box), and commit.
   - It's fine if the app ends up inside a folder: the build finds it automatically.
3. Open the **Actions** tab. A run called **Build APK** starts by itself (if not, click
   **Build APK → Run workflow**). The first build takes about 5 to 8 minutes.
4. When it shows a green check, go back to the repository's main page and open **Releases**
   (right-hand side). The newest release contains **BestAiTranslator.apk**.

Every time you change a file and commit, a fresh APK is built and the release is replaced.

**Prefer Android Studio?** Open this folder in Android Studio, wait for it to sync, then use
**Build → Build App Bundle(s) / APK(s) → Build APK(s)**, or plug in your phone and press **Run**.

## 2. Install it on your phone

The app needs **Android 12 or newer**.

1. On the phone, open the Releases page and tap **BestAiTranslator.apk** to download it.
2. Open the downloaded file. Android will ask you to allow installs from your browser: allow it.
3. If Play Protect warns that the app is from an unknown developer, tap **Install anyway**
   (it's your own app, built from this code).

## 3. Set up your engine

The first time you open the app, a short **setup guide** walks you through it: what the app does,
choosing an engine (Gemini is recommended for most people), getting the key with a **Paste** button
(or downloading the on-device AI), and choosing your language from a list. You can open it again
under **Help & tips → Show the setup guide again**.

The main screen has the **Start** button at the top, a checklist of anything still missing (each
with a button that fixes it), and folding sections: **How to translate**, **Language**,
**Live, audio & summaries**, **Read aloud** and **Help & tips**. Model names and other technical
options are under **Advanced**.

If you'd rather set it up by hand:

**On-device AI**

1. Open Screen Translator and choose **On-device AI (Gemma 4)**.
2. Leave **Gemma 4 E2B** selected (choose E4B only if your phone has 12 GB of memory or more).
3. Connect to Wi-Fi and tap **Download**. Android downloads the model in the background and shows
   its progress in the notifications; you can leave the app. When it's done, the app shows
   "✓ … ready".

If the download fails because the site asks you to sign in, download the `.litertlm` file in a
browser from the model page shown in the error message, then tap **Use a model file from this
phone** and pick it.

**Gemini**

1. In Screen Translator, choose **Gemini (Google)** and tap **Get a free key**. Google AI Studio
   opens: sign in with a Google account, tap **Create API key**, then **Copy**.
2. Come back and tap **Paste**. The app shows "✓ Key added" (or a warning if the key looks wrong).

The free tier allows a limited number of requests per minute and per day, and Google may use
free-tier requests to improve its products. Live mode automatically checks less often with Gemini
(at most every 5 seconds) to stay within the per-minute limit.

**ChatGPT**

1. Go to **platform.openai.com**, add a little credit under **Settings → Billing**, then create a key
   under **API keys**. API usage is billed separately from a ChatGPT Plus subscription.
2. In Screen Translator, choose **ChatGPT (OpenAI)**, copy the key and tap **Paste**.

## 4. Use it

1. In the app, check the **Translate into** language, then tap **Start translator bubble**.
   - Turn on **Allow display over other apps**, then go back.
   - Allow the screen capture prompt (it may say "Start now" or "Share screen").
2. Open any app. Tap the round bubble, then:
   - **drag a box** over the text you want translated, or
   - **tap anywhere** to translate everything on the screen.
3. The translation card appears. Tap **Copy** to copy it, **✕** to close it, or tap the bubble
   again for the next one. Drag the bubble to move it out of the way.
4. To turn it off: tap **Stop** in the app, in the notification, or on the screen-sharing chip in
   the status bar.

You can switch engines in the app at any time, even while the bubble is on; the next translation
uses the new choice.

**Live mode**

1. Tap the bubble, then switch the tab at the bottom from **Translate once** to **● Live**
   (the app remembers your choice).
2. Drag a box over the area to watch, for example the message list of a chat, or tap anywhere to
   watch the whole screen.
3. A panel opens and the bubble turns red. Whenever new text appears in the area, it's translated
   and added to the bottom of the panel shortly after the screen stops moving. Text that's already
   in your language is skipped.
4. Panel buttons: **⏸ Pause / ▶ Resume**, **🔊** (read new lines aloud), **≡** (short summaries
   instead of every line), **🗑** (clears the panel and starts fresh; text still on screen won't
   repeat), **⇅** (moves the panel to the other end of the screen), **✕** (stops Live). Tap a line to
   hear it, long-press to copy it.
5. Tap the bubble again to pick a different area, or to switch back to Translate once.

**Whole sentences, not pieces**

Live captions, subtitles and chat replies often appear a few words at a time. With **Live: wait until
a sentence is finished before translating it** (on by default), Live mode doesn't translate a sentence
while it's still growing:

- The AI says whether each sentence on screen is finished. (The on-device AI looks for a full stop,
  question mark, or a Korean or Japanese sentence ending.)
- An unfinished sentence waits, and the panel says *Waiting for the sentence to finish…*. When more
  words appear, the longer version replaces it; the AI is reminded of it, so if the next subtitle
  continues it, both parts are translated together as one sentence.
- It's translated as soon as it ends. Text without a full stop (a label, a title) appears once it
  stops changing for 2.5 seconds. A very long sentence appears after 10 seconds at most, and text
  that disappears before it ends is still shown, so nothing is lost.

Turn the option off in the app for the fastest, word-by-word translations.

How Live mode stays light:

- It only checks when the watched area actually changes, and waits until the screen stops scrolling
  (or up to 3 seconds for things that never stop moving, like videos).
- With the on-device AI, the phone first reads the text and only runs the AI when there's text it
  hasn't translated yet.
- When changes keep turning out to have no new text (an animation, say), it checks less often (at most
  every 4 seconds, 10 with Gemini) until new text shows up. A change after a still moment (a new message,
  a new subtitle) is checked right away.
- The panel and bubble are greyed out of the screenshot, so the app never re-translates itself. Text
  under the panel can't be read: for the whole screen the panel sits at the top, because new chat
  messages and subtitles appear at the bottom. Tap ⇅ to move it.
- The same words sent again as a new message (a second "ok") are translated again; old messages you
  scroll back to aren't.
- It pauses itself after 10 minutes without new text. Tap ▶ to continue.

The panel follows the newest lines. Scroll up to read earlier ones and it stays there (tap **↓ New
lines** to jump back); after 2 minutes without touching it, it goes back to the newest lines by itself.

With ChatGPT, Live mode costs a few cents an hour for normal use; video with constant motion costs
more. The on-device AI is free but uses battery while it works.

**🎧 Audio: translate what's being said**

1. Tap the bubble and choose the **🎧 Audio** tab (next to Once and ● Live).
2. Choose what to listen to:
   - **📱 Sound on this phone**: videos, YouTube, livestreams, voice messages, even without subtitles.
   - **🎙 Microphone**: people talking near you (a conversation, a class, an announcement).
3. The first time, Android asks whether Screen Translator may record audio. The app opens for this;
   tap **Allow**, then go back and choose 🎧 Audio again. (You can also tap **Allow listening** under
   **Audio translation** in the app.)
4. The panel opens and translations appear a sentence at a time, a moment after they're spoken.
   The same panel buttons work as in Live mode: **⏸** (stops listening), **🔊** (read the
   translations aloud), **≡** (short summaries), **🗑**, **⇅**, **✕**.

How it works: the app cuts the sound into short clips at the natural pauses between sentences and
sends each clip to the engine you chose. **Gemini** listens to the clip itself. **ChatGPT** uses
OpenAI's speech-to-text model (`gpt-transcribe`, about $0.0045 a minute) and then translates the text.
The **on-device AI** (Gemma 4) listens on the phone, without internet, in a few seconds per sentence.
Earlier sentences are given as context, and a sentence cut off at the end of a clip is joined with the
rest from the next clip (**whole sentences**, as in Live mode).

Good to know:
- Phone calls can't be translated: Android doesn't let apps record them. Some apps also block
  recording of their sound; they stay silent here.
- With the microphone and 🔊 on, use headphones; the app ignores the microphone while it's speaking.
- With Gemini, each clip is one request, so the free daily limit is used faster than in Live mode.

**Seeing what's being translated**

- Every translation shows its **original text** (small and grey) above it, in the Live panel and on
  the translation card. Turn this off under **Language → Also show the original text**.
- While the AI is working, the bottom of the Live panel shows the words it's translating, greyed,
  under **⏳ Translating…**, and the card shows them under its progress message. With Gemini and
  ChatGPT, the app reads the text on the phone first (a fraction of a second) so it can show it
  straight away. In 🎧 Audio with ChatGPT, the words that were heard appear as soon as they're
  written down.
- A sentence that's still being typed or spoken appears greyed under **⏳ Waiting for the sentence to
  finish**, with a draft translation, until it's complete.

**Memory: translations that follow the conversation**

While the bubble is on, the app remembers everything it translated (original and translation). Each
time it looks at the screen it works in two steps:

1. **Check first.** Every piece of text is compared with what was already translated. Text that's
   already on the Live panel is left out, even if it moved, is partly cut off or reads slightly
   differently. With the on-device AI, text that was translated before gets its earlier translation
   straight away, without running the AI again.
2. **Then translate only what's new**, with the earlier lines given to the AI as context. So a
   chat, a video's subtitles or a story is translated as one continuous conversation: names, terms
   and tone stay the same, a sentence that continues from the previous subtitle makes sense, and
   "he", "she" or a missing subject is understood from what came before.

Translate once uses the memory too (for context). The memory stays on the phone, is forgotten when the
bubble is turned off or the target language changes, and **🗑** in the Live panel clears it (handy when
you switch to a different video or chat). Older text (more than 20 minutes) isn't used as context.

**Summaries**

Tick **Show a short summary instead of the full translation** in the app (or tap **≡** in the Live
panel) to get the gist in 1–3 sentences, in your language:

- **Translate once:** the card shows the summary; tap **Full** for the complete translation. Without
  the setting, tap **Summary** on any card to get one.
- **Live:** instead of every line, a summary appears after about three new sentences (or when the
  text pauses for a few seconds). Each summary knows the earlier ones, so they read as a running
  story. Tap a summary to hear it; long-press to copy it together with the lines it covers. If a
  summary can't be made, the lines themselves are shown, so nothing is lost.

Each summary is one more AI request (with Gemini, it counts toward the free limit).

**Read aloud**

Translations can be read out loud, with one of three voices (choose under **Read aloud → Voice**):

- **Phone voice:** your phone's built-in voice. Free and works offline once the language is
  installed, but it sounds like a machine.
- **Natural AI voice (Gemini):** Google's Gemini speech AI reads like a real person, with emotion
  that fits the words: warm when friendly, excited when exciting, gentle when sad. It needs internet
  and the same free Gemini key used by the Gemini translation engine (paste it in the box that
  appears). Choose:
  - **Voice:** 10 voices, e.g. Sulafat (warm), Achird (friendly), Vindemiatrix (gentle), Puck (upbeat).
  - **Speaking style:** Natural (follows the feeling of the words), Warm and friendly, Calm and
    gentle, or Lively and upbeat.
  - **Quality:** Most natural (Gemini 3.8 Flash TTS) or Faster (Gemini 3.8 Flash-Lite TTS).

  The audio streams in while Google is still creating it, so speaking usually starts a second or two
  after the translation appears. If it still feels slow, choose **Faster** under Quality.

  Gemini's free tier allows only a limited number of readings per minute and **per day** (Google
  shows your exact limits in AI Studio; even the first paid tier allows only 100 per day). Each
  reading uses one request, so Live mode with automatic reading uses the allowance fastest. When the
  daily limit is reached, the app says so under **Test voice** and the phone voice reads instead
  until the limit starts over at midnight Pacific time (5 PM Korea time in winter, 4 PM in summer).
  If the internet drops or the per-minute limit is hit, the phone voice fills in for a minute.
  Google may use free-tier requests to improve its products.
- **Natural AI voice (ChatGPT / OpenAI):** OpenAI's speech AI reads like a real person, with emotion
  that fits the words. Until January 6, 2027 it uses OpenAI's fast speech model (`gpt-4o-mini-tts`),
  which starts speaking each line in a fraction of a second; after OpenAI turns that model off, the
  app switches by itself to OpenAI's newer `gpt-realtime-2.1-mini`, which thinks briefly before every
  line and so starts about a second later. (It also switches for a voice the fast model doesn't offer.) It needs internet and an OpenAI API key **with
  credit** (the same key the ChatGPT translation engine uses; paste it in the box that appears).
  There's no daily limit, but it's paid per use: roughly **1.5 US cents per minute of speech** with
  the fast model, **2–3 cents** with the newer one (a short translation costs a fraction of a cent). Choose:
  - **Voice:** Marin or Cedar (OpenAI's most natural voices), or Coral, Sage, Shimmer, Ballad, Verse,
    Alloy, Ash, Echo.
  - **Speaking style:** the same four styles as the Gemini voice.

  The newer realtime model is told to act as a
  reader, so it reads the translation word for word instead of answering it. If the key is wrong, the
  credit runs out or the internet drops, the app says so and the phone voice reads instead.

  To start speaking quickly, the connection to OpenAI is kept open between lines (and closed after a
  few minutes without speech), and while a translation is still being made the app already opens
  it, so the voice is ready when the translation arrives. The realtime model is also asked to think
  as little as possible (it only reads).

  **Test voice** shows how many seconds the voice took to start, and which model spoke.

Both natural voices: lines that come one after another play straight through without a pause, and
when a long text is read (e.g. a whole card), the first sentence is sent on its own so it can be
spoken while the rest is made.

How to use it:

- Tap **🔊** on a translation card to hear it (tap **⏹** to stop). In the Live panel, tap any line
  to hear it.
- To hear every translation automatically, tick **Read every translation aloud automatically** in
  the app, or tap **🔇** in the Live panel (it turns into **🔊**). In Live mode, new lines are read one
  after another; if they arrive faster than they can be read, it skips ahead to the newest ones.
- Other sound, like a video, is turned down while a translation is read.
- **Voice speed** (Slow, Normal, Fast) works with every voice. **Test voice** plays a sample in your
  target language with the voice you chose. If the phone voice has no voice for that language, the
  app offers to open the voice settings, where you can download one for free.

**Settings**

- **Also show the original text**: shows each original line above its translation, which is handy
  when you're learning a language.

## Good to know

- **Turning the bubble off:** drag it onto the **✕ Turn off** that appears at the bottom of the
  screen, or tap Stop in the app or the notification.
- **Small buttons:** long-press any button on the bubble's panels to see what it does.
- **When something needs fixing** (a missing key, for example), the translation card shows an
  **Open app** button that takes you straight there.
- **"Allow display over other apps" is greyed out?** Android does this for apps installed from a
  file. Open Settings → Apps → Screen Translator, tap ⋮ → **Allow restricted settings**, then turn
  the switch on.

- **Privacy:** with the on-device AI, nothing leaves the phone. With Gemini or ChatGPT, only the
  area you select is sent, and only when a translation runs. Keys are stored only on your phone.
- While the bubble is on, Android shows a screen-sharing indicator. That's expected. Turn the bubble
  off when you don't need it, to save battery.
- Apps that block screenshots (banking apps, some video apps) appear black, so they can't be
  translated.
- After restarting your phone, open the app and tap Start again; Android requires fresh permission
  for screen capture each time.

**Troubleshooting**

| Message or problem | Fix |
| --- | --- |
| Translations sound stiff or wrong | The engine matters most. ChatGPT and Gemini translate better than the on-device AI, and on-device Gemma 4 E4B is better than E2B. With Gemini, the default model (gemini-3.1-flash-lite) is fast; for better quality, type **gemini-3.8-flash** as the Gemini model (its free daily limit may be lower: check aistudio.google.com). In Live mode, let the panel run: each new line is translated with the earlier ones as context. |
| "The on-device AI isn't downloaded yet" | Open the app, choose On-device AI and tap Download. |
| "Waiting for Wi-Fi" | Connect to Wi-Fi, or tick "Allow download over mobile data" and tap Download again. |
| On-device translation is slow, or the app closes | Close other apps, use Gemma 4 E2B rather than E4B, or switch to Gemini. |
| Some on-device text isn't translated | It reads Korean and Latin-alphabet text only; use Gemini or ChatGPT for other scripts. |
| "Google didn't accept your Gemini API key" | Create a new key at aistudio.google.com/apikey and paste it again. |
| "You've used today's free Gemini allowance" | Wait until tomorrow, or switch to the on-device AI. |
| "OpenAI didn't accept your API key" | Paste the key again (no spaces). Create a new key if needed. |
| "Your OpenAI account is out of credit" | Add credit under Settings → Billing on platform.openai.com. |
| The natural AI voice stopped and the phone voice reads instead | Google's free daily limit for the AI voice is used up. The app shows when it starts over (under Test voice); until then the phone voice reads. Using the AI voice less in Live mode makes the allowance last longer. |
| "OpenAI voice: Your OpenAI account is out of credit" | The OpenAI voice is paid per use. Add credit under Settings → Billing on platform.openai.com, then tap **Test voice**. |
| "Reading aloud fell behind the new lines, so some older ones were skipped" | In Live mode, new lines came faster than they can be spoken. The voice always finishes the sentence it's reading and then continues with the newest lines. To hear everything, pause Live (⏸) now and then, or turn on ≡ summaries (shorter to read). |
| "OpenAI voice: …" another message, and the phone voice reads | Check the key and the internet connection, then tap **Test voice** to try the OpenAI voice again. |
| Nothing is read aloud, or "no … voice installed" | In the app, tap **Test voice**, then **Install voices**, and download the language. If there's no voice app at all, install **Speech Services by Google** from the Play Store. |
| "Display over other apps" switch is greyed out | Settings → Apps → Screen Translator → ⋮ (top right) → **Allow restricted settings**, then try again. |
| The Actions run fails | Open the failed run, click the red step, and read the last lines of the log. |

## For developers

Java, minimum Android 12 (API 31), target API 35, built with Android Gradle Plugin 9.0.1 and
Gradle 9.2.1 on JDK 21 (the same setup as Google's AI Edge Gallery; LiteRT-LM's classes need a
Java 21 compiler to read them). Libraries: LiteRT-LM 0.18.1 (runs Gemma
on the phone), ML Kit Korean text recognition 16.0.1 (bundled, works offline) and OkHttp 4.12.0
(the WebSocket connection for the OpenAI voice). The APK includes
arm64 code only.

| File | What it does |
| --- | --- |
| `WelcomeActivity.java` | The first-run setup guide (engine, key with Paste, model download, language). |
| `MainActivity.java` | Settings screen: engine choice, keys, model download, and the permission steps. |
| `TranslatorService.java` | Foreground service: screen capture, bubble, selection layer, result card, and Live mode (change detection, pacing, de-duplication). |
| `TranslationEngine.java` | The interface every engine implements (Translate once and Live). |
| `OnDeviceEngine.java` | ML Kit text recognition, then Gemma 4 via LiteRT-LM, translating numbered items with the rest of the screen as context. |
| `GeminiEngine.java` / `OpenAiEngine.java` | Send the screenshot to Gemini or ChatGPT, which read and translate it in one request. |
| `ModelStore.java` | Downloads, imports, checks and deletes the on-device model files. |
| `Prompts.java` | All instructions given to the AI, and the code that reads its answers. |
| `LivePanel.java`, `SelectionView.java` | The Live panel and the drag-a-box layer. |
| `Speaker.java` | Reads translations aloud: the phone voice (Android text-to-speech, voice picked from the language name) or the AI voice, with automatic fallback; turns other sound down while speaking. |
| `AiVoice.java` | The natural AI voice: streams Gemini 3.8 TTS audio (or OpenAI's, below) and plays it as it arrives (style sent separately so it isn't read aloud); the next piece is generated while the current one plays, into one audio output kept open while pieces follow each other. |
| `OpenAiSpeech.java` | The OpenAI voice: first the Speech API (`gpt-4o-mini-tts`, streamed raw 24 kHz PCM over a kept-alive OkHttp connection, until its January 6, 2027 shutdown or if it refuses the voice), otherwise Realtime API WebSocket sessions (`gpt-realtime-2.1-mini`, set up as a text-to-speech reader with minimal reasoning), kept open and reused between pieces (up to 2, closed after 4 idle minutes or 50 minutes of age) and opened ahead of time while translating; streams 24 kHz PCM audio back to `AiVoice`. |
| `ScreenText.java` | Reads the text in a screenshot on the phone (ML Kit): for the on-device engine, and to show text in progress with Gemini and ChatGPT. |
| `AudioListener.java`, `SpeechChunker.java`, `Wav.java` | Audio translation: records the phone's sound (playback capture) or the microphone, converts it to 16 kHz mono, and cuts it into clips of speech at the pauses. |
| `LiveLines.java` | Live mode's list of what's shown, and of unfinished sentences waiting to end (whole sentences, not pieces). |
| `TranslationMemory.java` | Remembers what was translated (original → translation): reused for text seen before, given to the AI as context, and used to leave out text that's already shown. |
| `Prefs.java`, `EngineSettings.java` | Saved settings, and the snapshot each translation uses. |

To change how translations and summaries are worded, edit `Prompts.java`. Live mode's timing and sensitivity are
the `LIVE_*` constants at the top of `TranslatorService.java`, and each engine's Live pace is in
`EngineSettings.java`.

Gemma 4 is released by Google under the Apache License 2.0. The translate icon is from Google's
Material Icons (Apache License 2.0).

## The build file

This is the content of `.github/workflows/build-apk.yml`. Copy it from here if the `.github` folder
didn't upload (see step 1 above).

```yaml
# Builds the Android app in the cloud every time you push (or when you press
# "Run workflow" on the Actions tab), then publishes BestAiTranslator.apk on
# the repository's Releases page so you can download it straight to your phone.
# (Changes only inside the server folder don't need a new app build.)
# The app can be at the top of the repository or inside any folder: it's found automatically.
name: Build APK

on:
  push:
    paths-ignore:
      - "server/**"
      - "**.md"
  workflow_dispatch:

permissions:
  contents: write

jobs:
  build:
    runs-on: ubuntu-latest
    steps:
      - name: Get the code
        uses: actions/checkout@v7

      - name: Find the app folder
        run: |
          settings=$(find . -name settings.gradle.kts -not -path './.git/*' | awk '{ print length, $0 }' | sort -n | head -n 1 | cut -d' ' -f2-)
          if [ -z "$settings" ]; then
            echo "::error::Couldn't find the app in this repository (no settings.gradle.kts file)."
            exit 1
          fi
          dir=$(dirname "$settings")
          if [ ! -f "$dir/gradlew" ]; then
            echo "::error::Found the app in $dir, but the gradlew file is missing there."
            exit 1
          fi
          echo "APP_DIR=$dir" >> "$GITHUB_ENV"
          echo "Building the app in: $dir"

      - name: Set up Java 21
        uses: actions/setup-java@v6
        with:
          distribution: temurin
          java-version: "21"   # the on-device AI library needs Java 21 to build

      - name: Build the APK
        run: |
          cd "$APP_DIR"
          chmod +x gradlew
          ./gradlew assembleDebug --no-daemon --stacktrace
          cp app/build/outputs/apk/debug/app-debug.apk "$GITHUB_WORKSPACE/BestAiTranslator.apk"

      - name: Keep a copy with this run
        uses: actions/upload-artifact@v7
        with:
          name: BestAiTranslator-apk
          path: BestAiTranslator.apk

      - name: Publish on the Releases page
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          gh release delete apk --repo "${{ github.repository }}" --yes --cleanup-tag || true
          gh release create apk BestAiTranslator.apk \
            --repo "${{ github.repository }}" \
            --target "${{ github.sha }}" \
            --title "Best AI Translator (build ${{ github.run_number }})" \
            --notes "Open this page on your Android phone, tap BestAiTranslator.apk to download it, then open the file to install." \
            --latest
```
