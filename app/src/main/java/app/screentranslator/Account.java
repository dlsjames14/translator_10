package app.screentranslator;

import android.content.Context;
import android.content.Intent;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.os.Build;
import android.util.Base64;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/**
 * The Best AI account: sign-in with Google (in the browser), the token balance, and every call
 * to the Best AI server. Network calls block: call them on a background thread.
 *
 * Sign-in: the app makes a random secret, keeps it, and sends only its hash to the browser.
 * After Google, the server hands back a one-time code; the app swaps code + secret for a sign-in
 * token. Someone who catches the code can't use it without the secret.
 */
final class Account {

    /**
     * The Best AI server: the web address of the server's "public" folder, without a slash at the
     * end. Testing builds can use another one (Help & tips → Server address).
     */
    static final String SERVER_URL = "https://translator.cstoneonline.com";

    private static final SecureRandom RANDOM = new SecureRandom();

    private Account() {
    }

    // ----------------------------------------------------------------------------------------
    // Where the server is

    static String server(Context context) {
        String override = new Prefs(context).serverOverride();
        String url = !override.isEmpty() && isTestBuild(context) ? override : SERVER_URL;
        while (url.endsWith("/")) {
            url = url.substring(0, url.length() - 1);
        }
        return url;
    }

    /** True when this copy of the app knows its Best AI server. */
    static boolean available(Context context) {
        String url = server(context);
        return url.startsWith("https://") || (isTestBuild(context) && url.startsWith("http://"));
    }

    /** Testing copies (not from Google Play) may point at another server. */
    static boolean isTestBuild(Context context) {
        return (context.getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0;
    }

    static int appVersion(Context context) {
        try {
            PackageInfo info = context.getPackageManager().getPackageInfo(context.getPackageName(), 0);
            return (int) info.getLongVersionCode();
        } catch (PackageManager.NameNotFoundException e) {
            return 0;
        }
    }

    // ----------------------------------------------------------------------------------------
    // The server's settings (what the admin panel switched on or off, packs, messages)

    static final class Pack {
        final String productId;
        final String title;
        final long tokens;

        Pack(String productId, String title, long tokens) {
            this.productId = productId;
            this.title = title;
            this.tokens = tokens;
        }
    }

    static final class Config {
        boolean maintenance;
        String maintenanceMessage = "";
        String announcement = "";
        int minVersionCode;
        boolean allowOnDevice = true;
        boolean allowOwnGemini = true;
        boolean allowOwnOpenAi = true;
        boolean voice = true;
        boolean newSignups = true;
        long freeTokens = 50000;
        String supportEmail = "";
        String signInUrl = "";
        String privacyUrl = "";
        String deleteUrl = "";
        final List<Pack> packs = new ArrayList<>();

        /** Whether an engine may be offered (Best AI always is, when there's a server). */
        boolean allows(String engine) {
            switch (engine) {
                case Prefs.ENGINE_ON_DEVICE:
                    return allowOnDevice;
                case Prefs.ENGINE_GEMINI:
                    return allowOwnGemini;
                case Prefs.ENGINE_OPENAI:
                    return allowOwnOpenAi;
                default:
                    return true;
            }
        }
    }

    /** The last settings heard from the server (or the defaults). Any thread. */
    static Config config(Context context) {
        return parseConfig(new Prefs(context).serverConfig());
    }

    static Config parseConfig(String json) {
        Config config = new Config();
        if (json == null || json.isEmpty()) {
            return config;
        }
        try {
            JSONObject data = new JSONObject(json);
            config.maintenance = data.optBoolean("maintenance", false);
            config.maintenanceMessage = data.optString("maintenance_message", "");
            config.announcement = data.optString("announcement", "");
            config.minVersionCode = data.optInt("min_version_code", 0);
            config.allowOnDevice = data.optBoolean("allow_on_device", true);
            config.allowOwnGemini = data.optBoolean("allow_own_gemini", true);
            config.allowOwnOpenAi = data.optBoolean("allow_own_openai", true);
            config.voice = data.optBoolean("voice", true);
            config.newSignups = data.optBoolean("new_signups", true);
            config.freeTokens = data.optLong("free_tokens", 50000);
            config.supportEmail = data.optString("support_email", "");
            config.signInUrl = data.optString("signin_url", "");
            config.privacyUrl = data.optString("privacy_url", "");
            config.deleteUrl = data.optString("delete_url", "");
            JSONArray packs = data.optJSONArray("packs");
            for (int i = 0; packs != null && i < packs.length(); i++) {
                JSONObject pack = packs.getJSONObject(i);
                config.packs.add(new Pack(pack.optString("product_id", ""), pack.optString("title", ""),
                        pack.optLong("tokens", 0)));
            }
        } catch (JSONException ignored) {
            // Keep the defaults.
        }
        return config;
    }

    /** Asks the server for its current settings and remembers them. */
    static Config refreshConfig(Context context) throws TranslateException {
        requireServer(context);
        Http.Reply reply = Http.get(server(context) + "/api.php?a=config", headers(context, false));
        if (!reply.ok()) {
            throw error(context, reply);
        }
        Config config = parseConfig(reply.body);
        new Prefs(context).setServerConfig(reply.body);
        return config;
    }

    // ----------------------------------------------------------------------------------------
    // Signing in and out

    /** The browser page that starts "Sign in with Google". Remembers the secret for the way back. */
    static Intent signInIntent(Context context) throws TranslateException {
        requireServer(context);
        byte[] secret = new byte[32];
        RANDOM.nextBytes(secret);
        String verifier = base64Url(secret);
        new Prefs(context).setSignInVerifier(verifier);
        String start = config(context).signInUrl;
        if (!start.startsWith(server(context))) {
            start = server(context) + "/auth.php";   // only ever our own server
        }
        String url = start + "?start=app&challenge=" + base64Url(sha256(verifier));
        return new Intent(Intent.ACTION_VIEW, Uri.parse(url)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
    }

    /** The browser came back with a one-time code: swap it for a sign-in token. */
    static void finishSignIn(Context context, String code) throws TranslateException {
        Prefs prefs = new Prefs(context);
        String verifier = prefs.signInVerifier();
        if (verifier.isEmpty() || code == null || !code.matches("[A-Za-z0-9_\\-]{43}")) {
            throw new TranslateException("This sign-in link expired. Tap \"Sign in with Google\" again.", true);
        }
        String body;
        try {
            body = new JSONObject().put("code", code).put("verifier", verifier)
                    .put("device", (Build.MANUFACTURER + " " + Build.MODEL).trim()).toString();
        } catch (JSONException e) {
            throw new TranslateException("Couldn't prepare the sign-in.", false);
        }
        Http.Reply reply = Http.postJson(server(context) + "/api.php?a=exchange", headers(context, false), body);
        if (!reply.ok()) {
            throw error(context, reply);
        }
        try {
            JSONObject data = new JSONObject(reply.body);
            JSONObject account = data.getJSONObject("account");
            prefs.setAccount(data.getString("token"), account.optString("email", ""),
                    account.optLong("tokens", 0), account.optString("account_ref", ""));
            prefs.setSignInVerifier("");
        } catch (JSONException e) {
            throw new TranslateException("The server's answer couldn't be read.", false);
        }
    }

    /** Fetches the balance and email again (e.g. when the main screen opens). */
    static void refreshAccount(Context context) throws TranslateException {
        if (!new Prefs(context).signedIn() || !available(context)) {
            return;
        }
        Http.Reply reply = Http.get(server(context) + "/api.php?a=me", headers(context, true));
        if (!reply.ok()) {
            throw error(context, reply);
        }
        try {
            JSONObject account = new JSONObject(reply.body).getJSONObject("account");
            Prefs prefs = new Prefs(context);
            prefs.setAccount(prefs.accountToken(), account.optString("email", prefs.accountEmail()),
                    account.optLong("tokens", 0), account.optString("account_ref", prefs.accountRef()));
        } catch (JSONException e) {
            throw new TranslateException("The server's answer couldn't be read.", false);
        }
    }

    static void signOut(Context context) {
        try {
            if (available(context) && new Prefs(context).signedIn()) {
                Http.postJson(server(context) + "/api.php?a=signout", headers(context, true), "{}");
            }
        } catch (TranslateException ignored) {
            // Signed out on this phone anyway.
        }
        new Prefs(context).clearAccount();
    }

    /** Deletes the account and its data on the server (Google Play requires this in the app). */
    static void deleteAccount(Context context) throws TranslateException {
        Http.Reply reply = Http.postJson(server(context) + "/api.php?a=delete_account", headers(context, true),
                "{\"confirm\":\"DELETE\"}");
        if (!reply.ok()) {
            throw error(context, reply);
        }
        new Prefs(context).clearAccount();
    }

    // ----------------------------------------------------------------------------------------
    // Buying tokens

    /**
     * Sends a Google Play purchase to the server, which checks it with Google and adds the tokens
     * (only once, however often it's sent). Returns the tokens added (0 if they were added before).
     */
    static long sendPurchase(Context context, String productId, String purchaseToken) throws TranslateException {
        String body;
        try {
            body = new JSONObject().put("product_id", productId).put("purchase_token", purchaseToken).toString();
        } catch (JSONException e) {
            throw new TranslateException("Couldn't prepare the purchase.", false);
        }
        Http.Reply reply = Http.postJson(server(context) + "/api.php?a=purchase", headers(context, true), body);
        if (reply.code == 202) {
            throw new TranslateException(message(reply, "Your payment is still being processed."), false, 60_000);
        }
        if (!reply.ok()) {
            throw error(context, reply);
        }
        try {
            JSONObject data = new JSONObject(reply.body);
            new Prefs(context).setAccountTokens(data.optLong("tokens", 0));
            return data.optLong("added", 0);
        } catch (JSONException e) {
            throw new TranslateException("The server's answer couldn't be read.", false);
        }
    }

    // ----------------------------------------------------------------------------------------
    // Reporting a translation (Google Play requires a way to flag AI output inside the app)

    static void report(Context context, String original, String translation, String engine)
            throws TranslateException {
        requireServer(context);
        String body;
        try {
            body = new JSONObject()
                    .put("original", cut(original, 3000))
                    .put("translation", cut(translation, 3000))
                    .put("reason", "Reported from the app")
                    .put("engine", engine)
                    .toString();
        } catch (JSONException e) {
            throw new TranslateException("Couldn't prepare the report.", false);
        }
        Http.Reply reply = Http.postJson(server(context) + "/api.php?a=report",
                headers(context, new Prefs(context).signedIn()), body);
        if (!reply.ok()) {
            throw error(context, reply);
        }
    }

    // ----------------------------------------------------------------------------------------
    // Paid AI (used by BestAiEngine and the natural voice)

    /** A translation request. Returns the AI's text. Takes the tokens it used. */
    static String chat(Context context, JSONArray messages, boolean json, String what) throws TranslateException {
        requireSignedIn(context);
        String body;
        try {
            body = new JSONObject().put("messages", messages).put("json", json).put("what", what).toString();
        } catch (JSONException e) {
            throw new TranslateException("Couldn't prepare the request.", false);
        }
        Http.Reply reply = Http.postJson(server(context) + "/api.php?a=chat", headers(context, true), body);
        if (!reply.ok()) {
            throw error(context, reply);
        }
        try {
            JSONObject data = new JSONObject(reply.body);
            noteTokens(context, data);
            return data.optString("content", "");
        } catch (JSONException e) {
            throw new TranslateException("The server's answer couldn't be read.", false);
        }
    }

    /** Speech to text for 🎧 Audio. */
    static String transcribe(Context context, byte[] wav, String prompt) throws TranslateException {
        requireSignedIn(context);
        String[] fields = prompt == null || prompt.isEmpty() ? new String[0] : new String[]{"prompt", prompt};
        Http.Reply reply = Http.postFile(server(context) + "/api.php?a=transcribe", headers(context, true), fields,
                "file", "speech.wav", "audio/wav", wav);
        if (!reply.ok()) {
            throw error(context, reply);
        }
        try {
            JSONObject data = new JSONObject(reply.body);
            noteTokens(context, data);
            return data.optString("text", "").trim();
        } catch (JSONException e) {
            throw new TranslateException("The server's answer couldn't be read.", false);
        }
    }

    /** Headers for every request: who's asking, and which app version. */
    static String[] headers(Context context, boolean signedIn) {
        String version = String.valueOf(appVersion(context));
        if (!signedIn) {
            return new String[]{"X-App-Version", version};
        }
        String token = new Prefs(context).accountToken();
        return new String[]{"Authorization", "Bearer " + token, "X-App-Token", token, "X-App-Version", version};
    }

    static void requireServer(Context context) throws TranslateException {
        if (!available(context)) {
            throw new TranslateException("Best AI isn't available in this copy of the app yet. Choose another way "
                    + "to translate under \"How to translate\".", true);
        }
    }

    static void requireSignedIn(Context context) throws TranslateException {
        requireServer(context);
        if (!new Prefs(context).signedIn()) {
            throw new TranslateException("Sign in to Best AI first: open Best AI Translator and tap \"Sign in with "
                    + "Google\" (new accounts get free tokens).", true);
        }
    }

    private static void noteTokens(Context context, JSONObject data) {
        if (data.has("tokens")) {
            new Prefs(context).setAccountTokens(data.optLong("tokens", 0));
        }
    }

    /** Turns the server's answer into a message for the user. Signs out when the sign-in ended. */
    static TranslateException error(Context context, Http.Reply reply) {
        String code = "";
        long retryAfter = 0;
        try {
            JSONObject error = new JSONObject(reply.body).getJSONObject("error");
            code = error.optString("code", "");
            retryAfter = error.optLong("retry_after", 0) * 1000L;
        } catch (JSONException ignored) {
            // Not the server's JSON (e.g. a hosting error page).
        }
        String message = message(reply, "");
        switch (reply.code) {
            case 401:
                new Prefs(context).clearAccount();
                return new TranslateException("Your Best AI sign-in ended. Open Best AI Translator and sign in again.",
                        true);
            case 402:
                new Prefs(context).setAccountTokens(0);
                return new TranslateException(message.isEmpty() ? "You've used all your tokens. Open Best AI "
                        + "Translator and tap \"Buy tokens\"." : message, true);
            case 403:
            case 426:
                return new TranslateException(message.isEmpty() ? "Best AI refused this request." : message, true);
            case 413:
                return new TranslateException(message.isEmpty() ? "Too large. Select a smaller area." : message, false);
            case 429:
                return new TranslateException(message.isEmpty() ? "Too many requests. Wait a few seconds." : message,
                        false, Math.max(5_000, Math.min(retryAfter, 3_600_000)));
            case 503:
                return new TranslateException(message.isEmpty() ? "Best AI is busy. Try again in a moment." : message,
                        "maintenance".equals(code) || "ai_unavailable".equals(code),
                        Math.max(30_000, Math.min(retryAfter, 3_600_000)));
            case 404:
                if (code.isEmpty()) {
                    return new TranslateException("The Best AI server couldn't be found at " + server(context)
                            + ".", true);
                }
                return new TranslateException(message, false);
            default:
                if (reply.code >= 500) {
                    return new TranslateException(message.isEmpty() ? "The Best AI server had a problem ("
                            + reply.code + "). Try again in a moment." : message, false, 5_000);
                }
                return new TranslateException(message.isEmpty() ? "Best AI couldn't do this (" + reply.code + ")."
                        : message, false);
        }
    }

    private static String message(Http.Reply reply, String fallback) {
        try {
            String text = new JSONObject(reply.body).getJSONObject("error").optString("message", "");
            return text.isEmpty() ? fallback : text;
        } catch (JSONException e) {
            return fallback;
        }
    }

    // ----------------------------------------------------------------------------------------

    static String formatTokens(long tokens) {
        return String.format(Locale.US, "%,d", Math.max(0, tokens));
    }

    static String urlEncode(String value) {
        try {
            return URLEncoder.encode(value, "UTF-8");
        } catch (java.io.UnsupportedEncodingException e) {
            return value;
        }
    }

    private static String cut(String text, int max) {
        String value = text == null ? "" : text;
        return value.length() > max ? value.substring(0, max) : value;
    }

    static String base64Url(byte[] bytes) {
        return Base64.encodeToString(bytes, Base64.URL_SAFE | Base64.NO_WRAP | Base64.NO_PADDING);
    }

    static byte[] sha256(String text) {
        try {
            return MessageDigest.getInstance("SHA-256").digest(text.getBytes(StandardCharsets.UTF_8));
        } catch (NoSuchAlgorithmException e) {
            throw new IllegalStateException(e);
        }
    }
}
