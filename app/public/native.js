/*
 * Pont entre le site et les applications iOS / Android (Capacitor).
 * Dans un navigateur classique, window.Capacitor est absent : rien ne se passe.
 */
(function () {
    'use strict';

    var Cap = window.Capacitor;
    if (!Cap || !Cap.isNativePlatform || !Cap.isNativePlatform()) return;

    var P = Cap.Plugins || {};
    var platform = Cap.getPlatform();
    document.documentElement.classList.add('is-native-app', 'is-' + platform);

    function haptic(style) {
        if (P.Haptics) P.Haptics.impact({ style: style || 'LIGHT' }).catch(function () {});
    }

    // Partage : les boutons « copier le lien » ouvrent la feuille de partage native.
    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-share-url]');
        if (!btn || !P.Share) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        haptic('LIGHT');
        P.Share.share({
            title: btn.dataset.shareTitle || document.title,
            url: btn.dataset.shareUrl,
            dialogTitle: 'Partager'
        }).catch(function () {});
    }, true);

    // Retour haptique en cochant un élément de checklist.
    document.addEventListener('change', function (event) {
        if (event.target.matches('input[type="checkbox"]')) {
            haptic(event.target.checked ? 'MEDIUM' : 'LIGHT');
        }
    }, true);

    // Liens profonds (https://gribouillon.fr/c/…, /note/…) : on navigue dans l'app.
    if (P.App) {
        P.App.addListener('appUrlOpen', function (data) {
            try {
                var url = new URL(data.url);
                if (/(^|\.)gribouillon\.fr$/.test(url.hostname)) {
                    window.location.href = url.pathname + url.search + url.hash;
                }
            } catch (e) {}
        });

        // Android : le bouton retour remonte l'historique avant de quitter l'app.
        P.App.addListener('backButton', function (state) {
            if (state.canGoBack) window.history.back();
            else P.App.exitApp();
        });

        // Retour au premier plan : les données partagées ont pu changer.
        P.App.addListener('resume', function () {
            window.dispatchEvent(new Event('tb:resume'));
        });
    }

    if (P.SplashScreen) P.SplashScreen.hide().catch(function () {});
})();
