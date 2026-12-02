package app.screentranslator;

import android.content.Context;
import android.content.SharedPreferences;

/** The app's settings. Stored privately on the phone only. */
final class Prefs {

    static final String ENGINE_ON_DEVICE = "ondevice";
    static final String ENGINE_GEMINI = "gemini";
    static final String ENGINE_OPENAI = "openai";
    static final String ENGINE_BEST = "bestai";      // Best AI: your tokens, through the Best AI server

    static final String VOICE_PHONE = "phone";
    static final String VOICE_AI = "gemini";        // natural Gemini voice (Google)
    static final String VOICE_OPENAI = "openai";    // natural ChatGPT voice (OpenAI)
    static final String VOICE_BEST = "bestai";      // natural voice through Best AI (uses tokens)

    static final String DEFAULT_OPENAI_MODEL = "gpt-6-luna";
    static final String DEFAULT_GEMINI_MODEL = "gemini-3.1-flash-lite";
    static final String DEFAULT_LANGUAGE = "English";

    private static final String FILE = "settings";
    private static final String KEY_ENGINE = "engine";
    private static final String KEY_OPENAI_KEY = "api_key";          // (name kept from version 1)
    private static final String KEY_OPENAI_MODEL = "model";
    private static final String KEY_GEMINI_KEY = "gemini_key";
    private static final String KEY_GEMINI_MODEL = "gemini_model";
    private static final String KEY_ON_DEVICE_MODEL = "on_device_model";
    private static final String KEY_MOBILE_DATA = "download_mobile_data";
    private static final String KEY_LANGUAGE = "language";
    private static final String KEY_SHOW_ORIGINAL = "show_original";
    private static final String KEY_LIVE_MODE = "live_mode";
    private static final String KEY_DOWNLOAD_PREFIX = "download_id_";
    private static final String KEY_READ_ALOUD = "read_aloud";
    private static final String KEY_SPEECH_RATE = "speech_rate";
    private static final String KEY_VOICE_MODE = "voice_mode";
    private static final String KEY_AI_VOICE_NAME = "ai_voice_name";
    private static final String KEY_AI_VOICE_MODEL = "ai_voice_model";
    private static final String KEY_AI_VOICE_MOOD = "ai_voice_mood";
    private static final String KEY_OPENAI_VOICE_NAME = "openai_voice_name";
    private static final String KEY_SUMMARY = "summary_mode";
    private static final String KEY_WAIT_SENTENCES = "wait_for_sentences";
    private static final String KEY_SELECTION_MODE = "selection_mode";
    private static final String KEY_WELCOME_DONE = "welcome_done";
    private static final String KEY_BUBBLE_TIP_SHOWN = "bubble_tip_shown";
    private static final String KEY_ORIGINAL_ON = "original_on_by_default";
    private static final String KEY_AI_PAUSED_UNTIL = "ai_voice_paused_until";
    private static final String KEY_AI_PAUSED_FOR = "ai_voice_paused_for";
    private static final String KEY_HOWTO_SHOWN = "howto_shown";
    private static final String KEY_ACCOUNT_TOKEN = "account_token";
    private static final String KEY_ACCOUNT_EMAIL = "account_email";
    private static final String KEY_ACCOUNT_TOKENS = "account_tokens";
    private static final String KEY_ACCOUNT_REF = "account_ref";
    private static final String KEY_SIGNIN_VERIFIER = "signin_verifier";
    private static final String KEY_SERVER_CONFIG = "server_config";
    private static final String KEY_SERVER_OVERRIDE = "server_override";

    private final SharedPreferences store;

    Prefs(Context context) {
        store = context.getSharedPreferences(FILE, Context.MODE_PRIVATE);
    }

    /** Which engine translates. Existing ChatGPT users keep ChatGPT; new users start with Best AI. */
    String engine() {
        String fallback = openAiKey().isEmpty() ? ENGINE_BEST : ENGINE_OPENAI;
        String value = store.getString(KEY_ENGINE, fallback);
        if (ENGINE_GEMINI.equals(value) || ENGINE_OPENAI.equals(value) || ENGINE_ON_DEVICE.equals(value)
                || ENGINE_BEST.equals(value)) {
            return value;
        }
        return ENGINE_BEST;
    }

    String openAiKey() {
        return store.getString(KEY_OPENAI_KEY, "").trim();
    }

    String openAiModel() {
        return orDefault(store.getString(KEY_OPENAI_MODEL, ""), DEFAULT_OPENAI_MODEL);
    }

    String geminiKey() {
        return store.getString(KEY_GEMINI_KEY, "").trim();
    }

    String geminiModel() {
        return orDefault(store.getString(KEY_GEMINI_MODEL, ""), DEFAULT_GEMINI_MODEL);
    }

    String onDeviceModel() {
        return ModelStore.byId(store.getString(KEY_ON_DEVICE_MODEL, ModelStore.E2B.id)).id;
    }

    boolean downloadOverMobileData() {
        return store.getBoolean(KEY_MOBILE_DATA, false);
    }

    String language() {
        return orDefault(store.getString(KEY_LANGUAGE, ""), DEFAULT_LANGUAGE);
    }

    /** Show the original text above each translation. On unless turned off (since version 2.10). */
    boolean showOriginal() {
        if (!store.getBoolean(KEY_ORIGINAL_ON, false)) {
            // Shown by default from 2.10 on, also for people who had it off before.
            store.edit().putBoolean(KEY_SHOW_ORIGINAL, true).putBoolean(KEY_ORIGINAL_ON, true).apply();
            return true;
        }
        return store.getBoolean(KEY_SHOW_ORIGINAL, true);
    }

    /** Which tab was last picked on the selection screen: "Translate once" or "Live". */
    boolean liveMode() {
        return store.getBoolean(KEY_LIVE_MODE, false);
    }

    void setLiveMode(boolean live) {
        store.edit().putBoolean(KEY_LIVE_MODE, live).apply();
    }

    static final String MODE_ONCE = "once";
    static final String MODE_LIVE = "live";
    static final String MODE_AUDIO = "audio";

    /** Which tab was last picked on the selection screen: MODE_ONCE, MODE_LIVE or MODE_AUDIO. */
    String selectionMode() {
        String value = store.getString(KEY_SELECTION_MODE, liveMode() ? MODE_LIVE : MODE_ONCE);
        if (MODE_LIVE.equals(value) || MODE_AUDIO.equals(value)) {
            return value;
        }
        return MODE_ONCE;
    }

    void setSelectionMode(String mode) {
        store.edit().putString(KEY_SELECTION_MODE, mode).putBoolean(KEY_LIVE_MODE, MODE_LIVE.equals(mode)).apply();
    }

    /**
     * Show a short summary (1–3 sentences, in the target language) instead of the full translation:
     * on the Translate-once card, and in the Live panel (one summary every few sentences).
     */
    boolean summaryMode() {
        return store.getBoolean(KEY_SUMMARY, false);
    }

    void setSummaryMode(boolean on) {
        store.edit().putBoolean(KEY_SUMMARY, on).apply();
    }

    /**
     * Live mode: don't translate a sentence while it's still being typed, spoken or revealed;
     * wait until it's finished (or stops changing). On unless turned off.
     */
    boolean waitForSentences() {
        return store.getBoolean(KEY_WAIT_SENTENCES, true);
    }

    void setWaitForSentences(boolean on) {
        store.edit().putBoolean(KEY_WAIT_SENTENCES, on).apply();
    }

    /** Read every new translation aloud automatically. */
    boolean readAloud() {
        return store.getBoolean(KEY_READ_ALOUD, false);
    }

    void setReadAloud(boolean on) {
        store.edit().putBoolean(KEY_READ_ALOUD, on).apply();
    }

    /** Speaker.RATE_SLOW, RATE_NORMAL or RATE_FAST. */
    String speechRate() {
        String value = store.getString(KEY_SPEECH_RATE, Speaker.RATE_NORMAL);
        if (Speaker.RATE_SLOW.equals(value) || Speaker.RATE_FAST.equals(value)) {
            return value;
        }
        return Speaker.RATE_NORMAL;
    }

    void setSpeechRate(String rate) {
        store.edit().putString(KEY_SPEECH_RATE, rate).apply();
    }

    /**
     * VOICE_PHONE (built-in voice), VOICE_AI (natural Gemini voice), VOICE_OPENAI (natural OpenAI
     * voice, own key) or VOICE_BEST (natural voice through Best AI, uses tokens).
     */
    String voiceMode() {
        String value = store.getString(KEY_VOICE_MODE, VOICE_PHONE);
        if (VOICE_AI.equals(value) || VOICE_OPENAI.equals(value) || VOICE_BEST.equals(value)) {
            return value;
        }
        return VOICE_PHONE;
    }

    void setVoiceMode(String mode) {
        store.edit().putString(KEY_VOICE_MODE, mode).apply();
    }

    String aiVoiceName() {
        String value = store.getString(KEY_AI_VOICE_NAME, "");
        for (String[] voice : Speaker.AI_VOICES) {
            if (voice[0].equals(value)) {
                return value;
            }
        }
        return Speaker.AI_VOICES[0][0];
    }

    void setAiVoiceName(String name) {
        store.edit().putString(KEY_AI_VOICE_NAME, name).apply();
    }

    String aiVoiceModel() {
        String value = store.getString(KEY_AI_VOICE_MODEL, Speaker.AI_MODEL_BEST);
        return Speaker.AI_MODEL_FAST.equals(value) ? Speaker.AI_MODEL_FAST : Speaker.AI_MODEL_BEST;
    }

    void setAiVoiceModel(String model) {
        store.edit().putString(KEY_AI_VOICE_MODEL, model).apply();
    }

    String aiVoiceMood() {
        String value = store.getString(KEY_AI_VOICE_MOOD, "");
        for (String[] mood : Speaker.AI_MOODS) {
            if (mood[0].equals(value)) {
                return value;
            }
        }
        return Speaker.AI_MOODS[0][0];
    }

    void setAiVoiceMood(String mood) {
        store.edit().putString(KEY_AI_VOICE_MOOD, mood).apply();
    }

    /** The OpenAI voice to read with (marin, cedar, …). */
    String openAiVoiceName() {
        String value = store.getString(KEY_OPENAI_VOICE_NAME, "");
        for (String[] voice : OpenAiSpeech.VOICES) {
            if (voice[0].equals(value)) {
                return value;
            }
        }
        return OpenAiSpeech.DEFAULT_VOICE;
    }

    void setOpenAiVoiceName(String name) {
        store.edit().putString(KEY_OPENAI_VOICE_NAME, name).apply();
    }

    /**
     * Until when (wall-clock ms) the AI voice rests because this key used up Google's daily limit;
     * 0 if it doesn't.
     */
    long aiVoicePausedUntil(String key) {
        if (!keyTag(key).equals(store.getString(KEY_AI_PAUSED_FOR, ""))) {
            return 0;
        }
        return store.getLong(KEY_AI_PAUSED_UNTIL, 0);
    }

    void setAiVoicePaused(String key, long untilMs) {
        store.edit().putString(KEY_AI_PAUSED_FOR, keyTag(key)).putLong(KEY_AI_PAUSED_UNTIL, untilMs).apply();
    }

    void clearAiVoicePause() {
        store.edit().remove(KEY_AI_PAUSED_FOR).remove(KEY_AI_PAUSED_UNTIL).apply();
    }

    /** Tells keys apart without storing the key a second time. */
    private static String keyTag(String key) {
        return key == null || key.isEmpty() ? "" : Integer.toHexString(key.trim().hashCode());
    }

    long downloadId(String modelId) {
        return store.getLong(KEY_DOWNLOAD_PREFIX + modelId, -1);
    }

    void setDownloadId(String modelId, long id) {
        store.edit().putLong(KEY_DOWNLOAD_PREFIX + modelId, id).apply();
    }

    void setEngine(String engine) {
        store.edit().putString(KEY_ENGINE, engine).apply();
    }

    void setOnDeviceModel(String modelId) {
        store.edit().putString(KEY_ON_DEVICE_MODEL, modelId).apply();
    }

    /**
     * True once the first-run guide was finished or skipped. People who already set the app up
     * (a key or a downloaded model) don't see it.
     */
    boolean welcomeDone() {
        return store.getBoolean(KEY_WELCOME_DONE, false);
    }

    void setWelcomeDone() {
        store.edit().putBoolean(KEY_WELCOME_DONE, true).apply();
    }

    /** The one-time tip about the bubble (tap it; drag it to ✕ to turn it off). */
    boolean bubbleTipShown() {
        return store.getBoolean(KEY_BUBBLE_TIP_SHOWN, false);
    }

    void setBubbleTipShown() {
        store.edit().putBoolean(KEY_BUBBLE_TIP_SHOWN, true).apply();
    }

    void setGeminiKey(String key) {
        store.edit().putString(KEY_GEMINI_KEY, key == null ? "" : key.trim()).apply();
    }

    void setOpenAiKey(String key) {
        store.edit().putString(KEY_OPENAI_KEY, key == null ? "" : key.trim()).apply();
    }

    void setLanguage(String language) {
        store.edit().putString(KEY_LANGUAGE, language == null ? "" : language.trim()).apply();
    }

    /** Saves everything typed on the settings screen. */
    void saveFields(String openAiKey, String openAiModel, String geminiKey, String geminiModel, String language,
                    boolean showOriginal, boolean mobileData) {
        store.edit()
                .putString(KEY_OPENAI_KEY, openAiKey.trim())
                .putString(KEY_OPENAI_MODEL, openAiModel.trim())
                .putString(KEY_GEMINI_KEY, geminiKey.trim())
                .putString(KEY_GEMINI_MODEL, geminiModel.trim())
                .putString(KEY_LANGUAGE, language.trim())
                .putBoolean(KEY_SHOW_ORIGINAL, showOriginal)
                .putBoolean(KEY_MOBILE_DATA, mobileData)
                .apply();
    }

    /** The how-to-use pages were seen (they open by themselves once, after the setup guide). */
    boolean howToShown() {
        return store.getBoolean(KEY_HOWTO_SHOWN, false);
    }

    void setHowToShown() {
        store.edit().putBoolean(KEY_HOWTO_SHOWN, true).apply();
    }

    // ----------------------------------------------------------------------------------------
    // Best AI account (signed in with Google). The sign-in token lets this phone use the account's
    // tokens; it stays in the app's private storage and is never shown.

    String accountToken() {
        return store.getString(KEY_ACCOUNT_TOKEN, "");
    }

    String accountEmail() {
        return store.getString(KEY_ACCOUNT_EMAIL, "");
    }

    /** Tokens left, as last heard from the server (-1 if not known yet). */
    long accountTokens() {
        return store.getLong(KEY_ACCOUNT_TOKENS, -1);
    }

    /** The account's id for Google Play purchases (not personal; made up by the server). */
    String accountRef() {
        return store.getString(KEY_ACCOUNT_REF, "");
    }

    boolean signedIn() {
        return !accountToken().isEmpty();
    }

    void setAccount(String token, String email, long tokens, String ref) {
        store.edit()
                .putString(KEY_ACCOUNT_TOKEN, token == null ? "" : token)
                .putString(KEY_ACCOUNT_EMAIL, email == null ? "" : email)
                .putLong(KEY_ACCOUNT_TOKENS, tokens)
                .putString(KEY_ACCOUNT_REF, ref == null ? "" : ref)
                .apply();
    }

    void setAccountTokens(long tokens) {
        store.edit().putLong(KEY_ACCOUNT_TOKENS, tokens).apply();
    }

    void clearAccount() {
        store.edit().remove(KEY_ACCOUNT_TOKEN).remove(KEY_ACCOUNT_EMAIL).remove(KEY_ACCOUNT_TOKENS)
                .remove(KEY_ACCOUNT_REF).apply();
    }

    /** The secret half of a sign-in in progress (its hash went to the browser). */
    String signInVerifier() {
        return store.getString(KEY_SIGNIN_VERIFIER, "");
    }

    void setSignInVerifier(String verifier) {
        store.edit().putString(KEY_SIGNIN_VERIFIER, verifier == null ? "" : verifier).apply();
    }

    /** The server's last settings (switches, packs, messages), as JSON. */
    String serverConfig() {
        return store.getString(KEY_SERVER_CONFIG, "");
    }

    void setServerConfig(String json) {
        store.edit().putString(KEY_SERVER_CONFIG, json == null ? "" : json).apply();
    }

    /** For testing builds only: another server address. */
    String serverOverride() {
        return store.getString(KEY_SERVER_OVERRIDE, "");
    }

    void setServerOverride(String url) {
        store.edit().putString(KEY_SERVER_OVERRIDE, url == null ? "" : url.trim()).apply();
    }

    private static String orDefault(String value, String fallback) {
        String trimmed = value == null ? "" : value.trim();
        return trimmed.isEmpty() ? fallback : trimmed;
    }
}
