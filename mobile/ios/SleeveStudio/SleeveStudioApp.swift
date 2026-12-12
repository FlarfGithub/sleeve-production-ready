import SwiftUI
import WebKit

@main
struct SleeveStudioApp: App {
    var body: some Scene {
        WindowGroup { SleeveBrowser() }
    }
}

struct SleeveBrowser: UIViewControllerRepresentable {
    func makeUIViewController(context: Context) -> SleeveViewController {
        SleeveViewController()
    }

    func updateUIViewController(_ controller: SleeveViewController, context: Context) {}
}

final class SleeveViewController: UIViewController, WKNavigationDelegate, WKUIDelegate {
    private static let home = URL(string: "https://sleeve-production-fwm9xb.laravel.cloud/")!
    private let browser = WKWebView()

    override func loadView() {
        view = browser
    }

    override func viewDidLoad() {
        super.viewDidLoad()
        browser.navigationDelegate = self
        browser.uiDelegate = self
        browser.allowsBackForwardNavigationGestures = true
        browser.load(URLRequest(url: Self.home))
    }

    func webView(_ webView: WKWebView, decidePolicyFor action: WKNavigationAction,
                 decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        guard let url = action.request.url else {
            decisionHandler(.cancel)
            return
        }
        if action.targetFrame?.isMainFrame == false {
            decisionHandler(.allow)
            return
        }
        let trusted = url.scheme == "https" && url.host == Self.home.host && (url.port == nil || url.port == 443)
        if !trusted {
            decisionHandler(.cancel)
            if url.scheme == "https" || url.scheme == "http" { UIApplication.shared.open(url) }
        } else if action.targetFrame == nil {
            decisionHandler(.cancel)
            webView.load(action.request)
        } else {
            decisionHandler(.allow)
        }
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        let failure = error as NSError
        guard failure.domain == NSURLErrorDomain, failure.code != NSURLErrorCancelled,
              presentedViewController == nil else { return }

        let alert = UIAlertController(title: "Could not connect to Sleeve", message: nil, preferredStyle: .alert)
        alert.addAction(UIAlertAction(title: "Retry", style: .default) { [weak webView] _ in
            webView?.load(URLRequest(url: webView?.url ?? Self.home))
        })
        alert.addAction(UIAlertAction(title: "Cancel", style: .cancel))
        present(alert, animated: true)
    }
}
