package app.screentranslator;

import android.app.Activity;
import android.content.Intent;
import android.content.res.ColorStateList;
import android.graphics.Color;
import android.graphics.Insets;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowInsets;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

/**
 * "How to use": a few short pages with the directions, shown once after the setup guide and
 * any time from the main screen (📖 How to use).
 */
public class HowToActivity extends Activity {

    /** Passed through: start the bubble when the pages are closed with "Start now". */
    static final String EXTRA_START_NOW = "start_now";

    private LinearLayout content;
    private LinearLayout dots;
    private Button backButton;
    private Button nextButton;
    private int page;
    private boolean startAfter;
    private boolean tokensPage;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        startAfter = getIntent().getBooleanExtra(EXTRA_START_NOW, false);
        tokensPage = Account.available(this);
        getWindow().setDecorFitsSystemWindows(false);   // draw behind the system bars (padded below)
        setContentView(buildFrame());
        if (Build.VERSION.SDK_INT >= 33) {
            // Android 13+: the back gesture goes to the previous page.
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                    android.window.OnBackInvokedDispatcher.PRIORITY_DEFAULT, this::goBack);
        }
        showPage(savedInstanceState == null ? 0 : savedInstanceState.getInt("page", 0));
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        state.putInt("page", page);
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        goBack();
    }

    private void goBack() {
        if (page > 0) {
            showPage(page - 1);
        } else {
            finishPages(false);
        }
    }

    private int pageCount() {
        return tokensPage ? 6 : 5;
    }

    private void finishPages(boolean startNow) {
        new Prefs(this).setHowToShown();
        setResult(RESULT_OK, new Intent().putExtra(EXTRA_START_NOW, startNow && startAfter));
        finish();
    }

    // ----------------------------------------------------------------------------------------

    private View buildFrame() {
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setOnApplyWindowInsetsListener((view, insets) -> {
            Insets bars = insets.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout());
            view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        LinearLayout top = new LinearLayout(this);
        top.setOrientation(LinearLayout.HORIZONTAL);
        top.setGravity(Gravity.CENTER_VERTICAL);
        top.setPadding(dp(22), dp(10), dp(8), 0);
        dots = new LinearLayout(this);
        dots.setOrientation(LinearLayout.HORIZONTAL);
        top.addView(dots, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        Button close = new Button(this, null, android.R.attr.borderlessButtonStyle);
        close.setText("Close");
        close.setAllCaps(false);
        close.setTextColor(secondaryColor());
        close.setOnClickListener(v -> finishPages(false));
        top.addView(close);
        root.addView(top);

        ScrollView scroll = new ScrollView(this);
        scroll.setFillViewport(true);
        content = new LinearLayout(this);
        content.setOrientation(LinearLayout.VERTICAL);
        content.setPadding(dp(24), dp(8), dp(24), dp(24));
        scroll.addView(content, new ScrollView.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        root.addView(scroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1));

        LinearLayout bottom = new LinearLayout(this);
        bottom.setOrientation(LinearLayout.HORIZONTAL);
        bottom.setPadding(dp(16), dp(8), dp(16), dp(16));
        backButton = new Button(this, null, android.R.attr.borderlessButtonStyle);
        backButton.setText("Back");
        backButton.setAllCaps(false);
        backButton.setTextSize(TypedValue.COMPLEX_UNIT_SP, 16);
        backButton.setOnClickListener(v -> goBack());
        bottom.addView(backButton);
        bottom.addView(new View(this), new LinearLayout.LayoutParams(0, 1, 1));
        nextButton = new Button(this);
        nextButton.setAllCaps(false);
        nextButton.setTextSize(TypedValue.COMPLEX_UNIT_SP, 17);
        nextButton.setTextColor(Color.WHITE);
        nextButton.setBackgroundTintList(ColorStateList.valueOf(Ui.ACCENT));
        nextButton.setMinWidth(dp(150));
        nextButton.setMinHeight(dp(52));
        nextButton.setOnClickListener(v -> {
            if (page < pageCount() - 1) {
                showPage(page + 1);
            } else {
                finishPages(true);
            }
        });
        bottom.addView(nextButton);
        root.addView(bottom);
        return root;
    }

    private void showPage(int number) {
        page = Math.max(0, Math.min(pageCount() - 1, number));
        content.removeAllViews();
        switch (page) {
            case 0:
                pageBubble();
                break;
            case 1:
                pageOnce();
                break;
            case 2:
                pageLive();
                break;
            case 3:
                pageAudio();
                break;
            case 4:
                if (tokensPage) {
                    pageTokens();
                } else {
                    pageTips();
                }
                break;
            default:
                pageTips();
                break;
        }
        backButton.setVisibility(page == 0 ? View.INVISIBLE : View.VISIBLE);
        boolean last = page == pageCount() - 1;
        nextButton.setText(last ? (startAfter ? "Start now" : "Got it") : "Next");
        dots.removeAllViews();
        for (int i = 0; i < pageCount(); i++) {
            View dot = new View(this);
            boolean current = i == page;
            dot.setBackground(Ui.rounded(current ? accentColor() : (dark() ? 0x33FFFFFF : 0x22000000), dp(4)));
            LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(dp(current ? 22 : 8), dp(8));
            params.rightMargin = dp(6);
            dots.addView(dot, params);
        }
    }

    // ---- Pages

    private void pageBubble() {
        header("🫧", "How to use Best AI Translator", "1 · The bubble");
        add(body("Everything starts from a small round bubble that floats over your other apps."), 14);
        add(step(1, "On the main screen, tap ▶ Start translator bubble."), 16);
        add(step(2, "Android asks two things: allow \"Display over other apps\", and allow screen sharing "
                + "(\"Start now\"). Allow both: the app only looks at the screen when you ask it to."), 12);
        add(step(3, "Open any app: a chat, a game, a website, a video. The bubble stays on top."), 12);
        add(step(4, "Drag the bubble anywhere. To turn it off, drag it onto the ✕ at the bottom of the screen."), 12);
        add(mock("🫧  ← the bubble", "Tap it to translate"), 20);
    }

    private void pageOnce() {
        header("🖼", "Translate what's on screen", "2 · Once");
        add(step(1, "Tap the bubble."), 16);
        add(step(2, "Drag a box over the text you want to understand. Or tap once anywhere for the whole screen."),
                12);
        add(step(3, "The translation appears in a card, with the original text above each line."), 12);
        add(mock("안녕하세요! 오늘 시간 있어요?", "Hi! Are you free today?"), 18);
        add(label("Buttons on the card"), 18);
        add(body("🔊 read it aloud  ·  Summary: the short version  ·  Copy  ·  ⚑ report a bad translation  ·  "
                + "✕ close"), 4);
    }

    private void pageLive() {
        header("●", "Keep translating: Live", "3 · Live");
        add(body("For chats, games, subtitles and live captions: new text is translated as it appears."), 14);
        add(step(1, "Tap the bubble, then choose ● Live at the bottom of the screen."), 16);
        add(step(2, "Drag a box over the part of the screen to watch (e.g. the chat or the subtitles)."), 12);
        add(step(3, "A panel shows each new line. It waits for whole sentences, so they aren't translated in "
                + "pieces."), 12);
        add(label("Panel buttons"), 18);
        add(body("⏸ pause  ·  🔇/🔊 read new lines aloud  ·  ≡ short summaries  ·  🗑 clear  ·  ⇅ move it up "
                + "or down  ·  ✕ stop"), 4);
        add(small("Tap a line to hear it. Long-press to copy it; long-press it again to report it."), 10);
    }

    private void pageAudio() {
        header("🎧", "Translate speech: Audio", "4 · Audio");
        add(step(1, "Tap the bubble, then choose 🎧 Audio."), 16);
        add(step(2, "Pick Sound on this phone (videos, streams, voice messages) or Microphone (people near "
                + "you)."), 12);
        add(step(3, "What's said appears in the panel, translated, sentence by sentence."), 12);
        add(small("The first time, Android asks to allow recording audio. The app only listens while 🎧 Audio is "
                + "on. Phone calls can't be translated: Android doesn't allow it."), 16);
        add(label("Read aloud"), 18);
        add(body("Turn on Read aloud (main screen, or 🔇 in the panel) to hear every translation in a natural "
                + "voice."), 4);
    }

    private void pageTokens() {
        Account.Config config = Account.config(this);
        header("⭐", "Best AI and tokens", "5 · Tokens");
        add(body("Best AI uses tokens: small units of AI work. Each translation takes some; you see how many are "
                + "left on the main screen."), 14);
        add(step(1, "Sign in with Google: new accounts get " + Account.formatTokens(config.freeTokens)
                + " free tokens."), 16);
        add(step(2, "A screen translation usually takes about 2,000–3,000 tokens; a line of speech or a "
                + "natural-voice reading, a few hundred to a few thousand."), 12);
        add(step(3, "When they run out, tap Buy tokens on the main screen. Payment goes through Google Play."), 12);
        add(small("Tip: a smaller box uses fewer tokens than the whole screen. \"On this phone\" (if your phone "
                + "can run it) is free and works offline."), 16);
    }

    private void pageTips() {
        header("💡", "Good to know", (tokensPage ? "6" : "5") + " · Tips");
        add(feature("🌐", "Your language", "Main screen → Language. Text already in your language is left as it is."),
                14);
        add(feature("📖", "Read this again", "Main screen → 📖 How to use."), 14);
        add(feature("🔒", "Apps that block screenshots", "Some banking and video apps show a black screen: they "
                + "can't be translated."), 14);
        add(feature("⚑", "Something wrong or offensive?", "Tap ⚑ on the card to report it to us."), 14);
        add(feature("✕", "Turn it off", "Drag the bubble onto ✕, or tap Stop in the app."), 14);
    }

    // ---- Building blocks

    private void header(String emoji, String title, String kicker) {
        TextView top = text(kicker.toUpperCase(java.util.Locale.ROOT), 12);
        top.setTypeface(Typeface.DEFAULT_BOLD);
        top.setLetterSpacing(0.08f);
        top.setTextColor(accentColor());
        add(top, 6);
        add(text(emoji, 40), 10);
        TextView heading = text(title, 25);
        heading.setTypeface(Typeface.DEFAULT_BOLD);
        add(heading, 6);
    }

    /** A small picture of a translation card: original (grey) over the translation. */
    private View mock(String original, String translation) {
        LinearLayout card = new LinearLayout(this);
        card.setOrientation(LinearLayout.VERTICAL);
        card.setPadding(dp(16), dp(12), dp(16), dp(14));
        card.setBackground(Ui.rounded(dark() ? 0xFF24262E : 0xFFFFFFFF, dp(16),
                dark() ? 0x33FFFFFF : 0x22000000, dp(1)));
        TextView label = text("ENGLISH", 11);
        label.setTypeface(Typeface.DEFAULT_BOLD);
        label.setTextColor(accentColor());
        card.addView(label);
        TextView first = text(original, 14);
        first.setTextColor(secondaryColor());
        card.addView(first);
        card.addView(text(translation, 17));
        return card;
    }

    private View step(int number, String value) {
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        TextView circle = text(String.valueOf(number), 14);
        circle.setTypeface(Typeface.DEFAULT_BOLD);
        circle.setTextColor(Color.WHITE);
        circle.setGravity(Gravity.CENTER);
        circle.setBackground(Ui.rounded(Ui.ACCENT, dp(14)));
        row.addView(circle, new LinearLayout.LayoutParams(dp(28), dp(28)));
        TextView words = body(value);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1);
        params.leftMargin = dp(12);
        row.addView(words, params);
        return row;
    }

    private View feature(String emoji, String title, String note) {
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        TextView icon = text(emoji, 22);
        row.addView(icon, new LinearLayout.LayoutParams(dp(40), ViewGroup.LayoutParams.WRAP_CONTENT));
        LinearLayout words = new LinearLayout(this);
        words.setOrientation(LinearLayout.VERTICAL);
        TextView name = text(title, 16);
        name.setTypeface(Typeface.DEFAULT_BOLD);
        words.addView(name);
        words.addView(body(note));
        row.addView(words, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1));
        return row;
    }

    private TextView label(String value) {
        TextView view = text(value, 16);
        view.setTypeface(Typeface.DEFAULT_BOLD);
        return view;
    }

    private TextView body(String value) {
        TextView view = text(value, 16);
        view.setLineSpacing(0, 1.2f);
        return view;
    }

    private TextView small(String value) {
        TextView view = text(value, 14);
        view.setTextColor(secondaryColor());
        view.setLineSpacing(0, 1.15f);
        return view;
    }

    private TextView text(String value, float sizeSp) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(TypedValue.COMPLEX_UNIT_SP, sizeSp);
        return view;
    }

    private void add(View view, int topDp) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.topMargin = dp(topDp);
        content.addView(view, params);
    }

    private boolean dark() {
        return Ui.isDark(this);
    }

    private int accentColor() {
        return dark() ? Ui.ACCENT_ON_DARK : Ui.ACCENT;
    }

    private int secondaryColor() {
        return dark() ? 0xB3FFFFFF : 0x99000000;
    }

    private int dp(float value) {
        return Ui.dp(this, value);
    }
}
