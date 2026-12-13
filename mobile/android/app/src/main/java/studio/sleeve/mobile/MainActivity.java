package studio.sleeve.mobile;

import android.app.Activity;
import android.app.AlertDialog;
import android.annotation.SuppressLint;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Insets;
import android.net.Uri;
import android.os.Bundle;
import android.view.View;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.ProgressBar;
import android.widget.Toast;
import android.window.OnBackInvokedDispatcher;

import java.util.Arrays;

public class MainActivity extends Activity {
    private static final String HOST = "sleeve-production-fwm9xb.laravel.cloud";
    private static final String HOME = "https://" + HOST + "/";
    private static final int PICK_FILES = 1;

    private WebView webView;
    private ValueCallback<Uri[]> fileSelection;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        FrameLayout content = new FrameLayout(this);
        content.setOnApplyWindowInsetsListener((view, insets) -> {
            if (android.os.Build.VERSION.SDK_INT >= 30) {
                Insets safe = insets.getInsets(android.view.WindowInsets.Type.systemBars()
                        | android.view.WindowInsets.Type.displayCutout()
                        | android.view.WindowInsets.Type.ime());
                view.setPadding(safe.left, safe.top, safe.right, safe.bottom);
            }
            return insets;
        });
        webView = new WebView(this);
        content.addView(webView);
        ProgressBar progress = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        progress.setMax(100);
        content.addView(progress, new FrameLayout.LayoutParams(FrameLayout.LayoutParams.MATCH_PARENT,
                Math.round(4 * getResources().getDisplayMetrics().density)));
        setContentView(content);

        webView.getSettings().setUserAgentString(webView.getSettings().getUserAgentString() + " SleeveAndroid/1");
        webView.getSettings().setJavaScriptEnabled(true);
        webView.getSettings().setDomStorageEnabled(true);
        webView.getSettings().setAllowFileAccess(false);
        webView.getSettings().setAllowContentAccess(false);
        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (!request.isForMainFrame() || isSleeve(request.getUrl())) return false;
                openInBrowser(request.getUrl());
                return true;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (!request.isForMainFrame() || isFinishing()) return;
                new AlertDialog.Builder(MainActivity.this)
                        .setMessage("Could not connect to Sleeve.")
                        .setPositiveButton("Retry", (dialog, button) -> view.loadUrl(request.getUrl().toString()))
                        .setNegativeButton("Cancel", null)
                        .show();
            }
        });
        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onProgressChanged(WebView view, int value) {
                progress.setProgress(value);
                progress.setVisibility(value >= 100 ? View.GONE : View.VISIBLE);
            }

            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (fileSelection != null) fileSelection.onReceiveValue(null);
                fileSelection = callback;
                try {
                    Intent picker = params.createIntent();
                    if (params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE) {
                        picker.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
                    }
                    startActivityForResult(picker, PICK_FILES);
                } catch (ActivityNotFoundException error) {
                    finishFileSelection(null);
                }
                return true;
            }
        });
        webView.setDownloadListener((url, agent, disposition, mime, length) -> openInBrowser(Uri.parse(url)));
        if (android.os.Build.VERSION.SDK_INT >= 33) {
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                    OnBackInvokedDispatcher.PRIORITY_DEFAULT, this::goBack);
        }
        if (state == null || webView.restoreState(state) == null) webView.loadUrl(HOME);
    }

    private static boolean isSleeve(Uri url) {
        return "https".equals(url.getScheme()) && HOST.equals(url.getHost())
                && (url.getPort() == -1 || url.getPort() == 443);
    }

    private void openInBrowser(Uri url) {
        if (!"https".equals(url.getScheme()) && !"http".equals(url.getScheme())) return;
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, url).addCategory(Intent.CATEGORY_BROWSABLE));
        } catch (ActivityNotFoundException error) {
            Toast.makeText(this, "No browser is available.", Toast.LENGTH_SHORT).show();
        }
    }

    private void finishFileSelection(Uri[] files) {
        if (fileSelection == null) return;
        Uri[] contentFiles = files == null ? null : Arrays.stream(files)
                .filter(uri -> "content".equals(uri.getScheme()))
                .toArray(Uri[]::new);
        fileSelection.onReceiveValue(contentFiles == null || contentFiles.length == 0 ? null : contentFiles);
        fileSelection = null;
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != PICK_FILES) return;
        if (resultCode == RESULT_OK && data != null && data.getClipData() != null) {
            android.content.ClipData items = data.getClipData();
            Uri[] files = new Uri[items.getItemCount()];
            for (int i = 0; i < files.length; i++) files[i] = items.getItemAt(i).getUri();
            finishFileSelection(files);
        } else {
            finishFileSelection(WebChromeClient.FileChooserParams.parseResult(resultCode, data));
        }
    }

    private void goBack() {
        if (webView.canGoBack()) webView.goBack();
        else finish();
    }

    @Override
    @SuppressLint("GestureBackNavigation") // Android 13+ uses the callback registered in onCreate.
    public void onBackPressed() {
        goBack();
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        webView.saveState(state);
    }

    @Override
    protected void onDestroy() {
        finishFileSelection(null);
        ((FrameLayout) webView.getParent()).removeView(webView);
        webView.destroy();
        super.onDestroy();
    }
}
