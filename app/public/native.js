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

    // Notifications push : uniquement connecté, notifications activées dans « Mon compte »
    // et si le serveur sait envoyer vers cette plateforme (balise posée par base.html.twig).
    var push = P.PushNotifications;
    var pushMeta = document.querySelector('meta[name="tb-push"]');
    if (push && pushMeta && pushMeta.content.split(' ').indexOf(platform) !== -1) {
        push.addListener('registration', function (token) {
            // Une fois par compte et par session de l'app (changement de compte → réenregistrement).
            var key = pushMeta.dataset.user + ':' + token.value;
            if (sessionStorage.getItem('tb-push-token') === key) return;
            fetch('/push/register', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ platform: platform, token: token.value })
            }).then(function (r) {
                if (r.ok) sessionStorage.setItem('tb-push-token', key);
            }).catch(function () {});
        });

        // Toucher une notification ouvre la note ou la checklist concernée.
        push.addListener('pushNotificationActionPerformed', function (action) {
            var url = action.notification && action.notification.data && action.notification.data.url;
            if (typeof url === 'string' && url.charAt(0) === '/' && url.charAt(1) !== '/') {
                window.location.href = url;
            }
        });

        if (platform === 'android') {
            push.createChannel({
                id: 'gribouillon', name: 'Notes et checklists partagées',
                description: 'Invitations, modifications et éléments cochés', importance: 4
            }).catch(function () {});
        }

        push.checkPermissions().then(function (status) {
            if (status.receive === 'granted') return status;
            if (status.receive === 'denied') return null;
            return push.requestPermissions();
        }).then(function (status) {
            if (status && status.receive === 'granted') return push.register();
        }).catch(function () {});
    }

    // Hors ligne : on garde sur le téléphone un instantané des notes et checklists
    // récentes (affiché par offline.html sans réseau), et on rejoue au retour du
    // réseau les éléments cochés hors ligne.
    var store = P.Preferences;
    var loggedIn = !!document.querySelector('meta[name="tb-user"]');
    var SNAPSHOT = 'tb-offline-snapshot', QUEUE = 'tb-offline-queue', LAST = 'tb-offline-at';
    if (store && !loggedIn) {
        // Déconnecté : les contenus du compte ne restent pas sur le téléphone.
        store.remove({ key: SNAPSHOT }).catch(function () {});
        store.remove({ key: LAST }).catch(function () {});
    }
    if (store && loggedIn) {

        function postJson(url, body) {
            return fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            });
        }

        function replayQueue() {
            return store.get({ key: QUEUE }).then(function (r) {
                var queue = [];
                try { queue = JSON.parse(r.value || '[]'); } catch (e) {}
                if (!queue.length) return false;
                // Une action à la fois, dans l'ordre ; les échecs définitifs (élément
                // supprimé entre-temps…) sont abandonnés, les erreurs réseau gardées.
                var left = [];
                return queue.reduce(function (p, a) {
                    return p.then(function () {
                        return postJson('/c/' + a.token + '/item/' + a.id + '/check', { checked: a.checked, name: a.name })
                            .catch(function () { left.push(a); });
                    });
                }, Promise.resolve()).then(function () {
                    return store.set({ key: QUEUE, value: JSON.stringify(left) });
                }).then(function () { return true; });
            });
        }

        function saveSnapshot(force) {
            return store.get({ key: LAST }).then(function (r) {
                if (!force && r.value && Date.now() - Number(r.value) < 120000) return;
                return fetch('/offline/snapshot', { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (data) {
                        if (!data || data.status !== 'ok') return;
                        data.name = localStorage.getItem('tb_participant_name') || data.user;
                        return store.set({ key: SNAPSHOT, value: JSON.stringify(data) })
                            .then(function () { return store.set({ key: LAST, value: String(Date.now()) }); });
                    });
            }).catch(function () {});
        }

        function syncOffline() {
            replayQueue().then(function (replayed) {
                // Des coches hors ligne viennent d'être envoyées : la page affichée est périmée.
                if (replayed && /^\/(c\/|dashboard)/.test(location.pathname)) location.reload();
                return saveSnapshot(replayed);
            }).catch(function () {});
        }

        syncOffline();
        if (P.App) P.App.addListener('resume', syncOffline);
    }

    if (P.SplashScreen) P.SplashScreen.hide().catch(function () {});
})();
