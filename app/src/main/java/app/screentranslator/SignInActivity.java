package app.screentranslator;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.util.TypedValue;
import android.view.Gravity;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

/**
 * Where the browser comes back after "Sign in with Google" (bestaitranslator://signin?code=…).
 * Swaps the one-time code for the sign-in, then closes, showing whatever was open before.
 */
public class SignInActivity extends Activity {

    private final Handler main = new Handler(Looper.getMainLooper());

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        LinearLayout column = new LinearLayout(this);
        column.setOrientation(LinearLayout.VERTICAL);
        column.setGravity(Gravity.CENTER);
        int pad = Ui.dp(this, 32);
        column.setPadding(pad, pad, pad, pad);
        column.addView(new ProgressBar(this));
        TextView text = new TextView(this);
        text.setText("Signing in…");
        text.setTextSize(TypedValue.COMPLEX_UNIT_SP, 17);
        text.setGravity(Gravity.CENTER);
        text.setPadding(0, Ui.dp(this, 16), 0, 0);
        column.addView(text);
        setContentView(column);

        Uri data = getIntent() == null ? null : getIntent().getData();
        String code = data == null ? null : data.getQueryParameter("code");
        new Thread(() -> {
            try {
                Account.finishSignIn(getApplicationContext(), code);
                Prefs prefs = new Prefs(this);
                String message = "Signed in as " + prefs.accountEmail() + " · "
                        + Account.formatTokens(Math.max(0, prefs.accountTokens())) + " tokens";
                main.post(() -> {
                    Toast.makeText(this, message, Toast.LENGTH_LONG).show();
                    done();
                });
            } catch (TranslateException e) {
                main.post(() -> {
                    if (isFinishing()) {
                        return;
                    }
                    new AlertDialog.Builder(this)
                            .setTitle("Couldn't sign in")
                            .setMessage(e.getMessage())
                            .setPositiveButton("OK", (dialog, which) -> done())
                            .setOnCancelListener(dialog -> done())
                            .show();
                });
            }
        }, "sign-in").start();
    }

    /** Back to the app (the guide or the main screen, whichever was open). */
    private void done() {
        if (isTaskRoot()) {
            startActivity(new Intent(this, MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
        }
        finish();
    }
}
