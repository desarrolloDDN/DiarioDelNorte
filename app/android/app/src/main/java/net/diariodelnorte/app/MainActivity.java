package net.diariodelnorte.app;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebView;

import com.getcapacitor.BridgeActivity;
import com.getcapacitor.BridgeWebViewClient;

import org.json.JSONObject;

public class MainActivity extends BridgeActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        // El visor de Android no descarga archivos (el PDF de la edición impresa): lo hace el navegador.
        bridge.getWebView().setDownloadListener(
                (url, userAgent, contentDisposition, mimeType, length) -> openInBrowser(Uri.parse(url)));

        bridge.setWebViewClient(new BridgeWebViewClient(bridge) {
            private String lastError = "";
            private String lastOwnPage = bridge.getServerUrl();
            private String openedOutside = "";

            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                boolean outside = super.shouldOverrideUrlLoading(view, request);
                if (outside) {
                    openedOutside = request.getUrl().toString();
                }
                return outside;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                String errorUrl = bridge.getErrorUrl();
                if (!request.isForMainFrame() || errorUrl == null) {
                    return;
                }
                // Un enlace externo (un anuncio) que falla dentro de la app va al navegador
                // y la app vuelve donde estaba: eso no es «falta de internet».
                if (!isOwnSite(request.getUrl())) {
                    if (!request.getUrl().toString().equals(openedOutside)) {
                        openInBrowser(request.getUrl());
                    }
                    openedOutside = "";
                    view.loadUrl(lastOwnPage);
                    return;
                }
                // La dirección va tal cual: Capacitor solo reconoce la suya exacta.
                lastError = detail(error, request);
                view.loadUrl(errorUrl);
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                super.onPageFinished(view, url);
                if (url != null && isOwnSite(Uri.parse(url))) {
                    lastOwnPage = url;
                }
                // La pantalla «sin conexión» muestra la causa real, para poder diagnosticar.
                if (url != null && url.equals(bridge.getErrorUrl())) {
                    view.evaluateJavascript(
                            "document.getElementById('detalle').textContent=" + JSONObject.quote(lastError), null);
                }
            }

            @Override
            public void onReceivedHttpError(WebView view, WebResourceRequest request, WebResourceResponse response) {
                // El servidor sí respondió (404, 500...): se muestra su propia página,
                // no el aviso de que no hay internet.
            }
        });
    }

    private boolean isOwnSite(Uri url) {
        return Uri.parse(bridge.getServerUrl()).getHost().equalsIgnoreCase(url.getHost());
    }

    private void openInBrowser(Uri url) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, url));
        } catch (ActivityNotFoundException e) {
            // Sin navegador no hay dónde abrirlo; la app simplemente sigue donde estaba.
        }
    }

    private String detail(WebResourceError error, WebResourceRequest request) {
        String webView = "?";
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && WebView.getCurrentWebViewPackage() != null) {
            webView = WebView.getCurrentWebViewPackage().versionName;
        }

        return error.getDescription() + " (" + error.getErrorCode() + ")\n"
                + request.getUrl().getHost() + request.getUrl().getPath() + "\n"
                + "App " + BuildConfig.VERSION_NAME + " · Android " + Build.VERSION.RELEASE
                + " · WebView " + webView + " · " + Build.MANUFACTURER + " " + Build.MODEL;
    }
}
