package app.screentranslator;

import android.content.Context;
import android.graphics.Bitmap;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;

/**
 * Best AI: the same translation as the ChatGPT engine, but through the Best AI server with the
 * account's tokens instead of the user's own OpenAI key. The server picks the AI model, checks the
 * balance and takes the tokens each request used.
 */
final class BestAiEngine implements TranslationEngine {

    private final Context context;

    BestAiEngine(Context context) {
        this.context = context.getApplicationContext();
    }

    @Override
    public Translation.Result translateOnce(Bitmap image, Translation.Request request) throws TranslateException {
        String prompt = Prompts.once(request.language, request.showOriginal,
                request.history(Prompts.ONLINE_HISTORY_ITEMS, Prompts.ONLINE_HISTORY_CHARS));
        String content = Account.chat(context, messages(prompt, "Translate the text in this screenshot.",
                Http.jpegBase64(image)), false, "translate").trim();
        if (content.isEmpty()) {
            content = Translation.NO_TEXT;
        }
        return new Translation.Result(content, request.showOriginal ? Translation.pairsFromCard(content) : null);
    }

    @Override
    public List<Translation.Line> translateLive(Bitmap image, Translation.Request request) throws TranslateException {
        String prompt = Prompts.live(request.language, request.shown,
                request.history(Prompts.ONLINE_HISTORY_ITEMS, Prompts.ONLINE_HISTORY_CHARS),
                request.waitForSentences ? request.waiting : null);
        String content = Account.chat(context, messages(prompt,
                "Check which text in this screenshot is new, and translate only that.", Http.jpegBase64(image)),
                true, "live");
        return Prompts.parseLines(content);
    }

    @Override
    public List<Translation.Line> translateSpeech(byte[] wav, Translation.Request request, boolean microphone)
            throws TranslateException {
        String transcript = Account.transcribe(context, wav, speechContext(request));
        if (!Translation.hasLetters(transcript)) {
            return new ArrayList<>();   // nothing was said
        }
        request.reading.onReading(Collections.singletonList(transcript));   // shown while translating
        String prompt = Prompts.speechText(request.language, microphone, request.shown,
                request.history(Prompts.ONLINE_HISTORY_ITEMS, Prompts.ONLINE_HISTORY_CHARS), request.waiting);
        return Prompts.parseLines(Account.chat(context, messages(prompt, transcript, null), true, "audio_text"));
    }

    @Override
    public String summarize(String text, String earlier, Translation.Request request) throws TranslateException {
        return Prompts.cleanSummary(Account.chat(context, messages(Prompts.summarySystem(request.language),
                Prompts.summaryInput(text, earlier), null), false, "summary"));
    }

    @Override
    public void close() {
        // Nothing to free.
    }

    /** The last words said (in the spoken language), which helps the transcription. */
    private static String speechContext(Translation.Request request) {
        StringBuilder words = new StringBuilder();
        for (Translation.Line line : request.shown) {
            words.append(line.original).append(' ');
        }
        for (Translation.Line line : request.waiting) {
            words.append(line.original).append(' ');
        }
        String text = words.toString().trim();
        return text.length() > 300 ? text.substring(text.length() - 300) : text;
    }

    private static JSONArray messages(String systemPrompt, String userText, String jpegBase64)
            throws TranslateException {
        try {
            Object userContent = userText;
            if (jpegBase64 != null) {
                userContent = new JSONArray()
                        .put(new JSONObject().put("type", "text").put("text", userText))
                        .put(new JSONObject()
                                .put("type", "image_url")
                                .put("image_url", new JSONObject()
                                        .put("url", "data:image/jpeg;base64," + jpegBase64)
                                        .put("detail", "high")));
            }
            return new JSONArray()
                    .put(new JSONObject().put("role", "system").put("content", systemPrompt))
                    .put(new JSONObject().put("role", "user").put("content", userContent));
        } catch (JSONException e) {
            throw new TranslateException("Couldn't prepare the request.", false);
        }
    }
}
