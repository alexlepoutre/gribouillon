import SwiftUI
import WebKit
import Capacitor

public struct CapacitorView: UIViewControllerRepresentable {
    public func makeUIViewController(context: Context) -> CAPBridgeViewController {
        AppBridgeViewController()
    }

    public func updateUIViewController(_ vc: CAPBridgeViewController, context: Context) {}
}

/// Contrôleur Capacitor de Gribouillon : installe le garde de navigation avant le premier chargement.
final class AppBridgeViewController: CAPBridgeViewController {
    private var navigationGuard: NavigationGuard?

    override func capacitorDidLoad() {
        guard let webView = webView, let original = webView.navigationDelegate else { return }
        let guardDelegate = NavigationGuard(wrapping: original, errorURL: bridge?.config.errorPathURL)
        navigationGuard = guardDelegate          // navigationDelegate est une référence faible
        webView.navigationDelegate = guardDelegate
    }
}

/// Relais devant le délégué de navigation de Capacitor.
///
/// Capacitor affiche la page d'erreur (offline.html) pour TOUT échec de navigation, y compris
/// les navigations simplement annulées ou interrompues (lien touché pendant un chargement,
/// téléchargement, redirection…), ce qui affichait « Pas de connexion » à tort.
/// Ici on ignore ces faux échecs, et pour les vrais on transmet le code d'erreur à la page.
final class NavigationGuard: NSObject, WKNavigationDelegate {
    private weak var original: WKNavigationDelegate?
    private let errorURL: URL?

    init(wrapping original: WKNavigationDelegate, errorURL: URL?) {
        self.original = original
        self.errorURL = errorURL
    }

    // Toutes les autres méthodes du protocole sont transmises telles quelles à Capacitor.
    override func responds(to aSelector: Selector!) -> Bool {
        super.responds(to: aSelector) || (original?.responds(to: aSelector) ?? false)
    }

    override func forwardingTarget(for aSelector: Selector!) -> Any? {
        original?.responds(to: aSelector) == true ? original : super.forwardingTarget(for: aSelector)
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        handle(webView, error)
    }

    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        handle(webView, error)
    }

    private func handle(_ webView: WKWebView, _ error: Error) {
        let nsError = error as NSError
        CAPLog.print("⚡️  Navigation échouée : \(nsError.domain) \(nsError.code) \(nsError.localizedDescription)")

        if Self.isBenign(nsError) { return }

        guard let errorURL = errorURL, var components = URLComponents(url: errorURL, resolvingAgainstBaseURL: false) else { return }
        components.queryItems = [
            URLQueryItem(name: "code", value: "\(nsError.domain.replacingOccurrences(of: "Domain", with: "")) \(nsError.code)"),
            URLQueryItem(name: "offline", value: Self.isOffline(nsError) ? "1" : "0"),
        ]
        if let url = components.url {
            webView.load(URLRequest(url: url))
        }
    }

    /// Échecs qui ne sont pas des erreurs pour l'utilisateur.
    private static func isBenign(_ error: NSError) -> Bool {
        if error.domain == NSURLErrorDomain && error.code == NSURLErrorCancelled { return true }  // -999
        if error.domain == "WebKitErrorDomain" && (error.code == 102 || error.code == 101) { return true } // interrompu / non affichable
        return false
    }

    /// Vrais problèmes de réseau (par opposition aux erreurs serveur, TLS…).
    private static func isOffline(_ error: NSError) -> Bool {
        guard error.domain == NSURLErrorDomain else { return false }
        return [NSURLErrorNotConnectedToInternet, NSURLErrorNetworkConnectionLost, NSURLErrorTimedOut,
                NSURLErrorCannotFindHost, NSURLErrorCannotConnectToHost, NSURLErrorDNSLookupFailed,
                NSURLErrorDataNotAllowed, NSURLErrorInternationalRoamingOff].contains(error.code)
    }
}
