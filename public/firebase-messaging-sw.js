/*
 * Firebase Cloud Messaging service worker — browser web-push for FewaOMS.
 *
 * This static file is served from the site root so its scope can cover the
 * whole tenant site. Firebase web config is PER-TENANT, so rather than baking
 * values in, the page registers this worker with the tenant's config passed as
 * URL query params (see resources/js/web-push.js). The worker reads them from
 * its own registration URL (self.location.search) and boots the compat SDK to
 * display background notifications. Carries NO service-account secret — only the
 * public client config — so it is safe as a static asset.
 *
 * Pinned to the firebase-js-sdk compat build over importScripts (the only
 * Firebase distribution that works inside a classic service worker without a
 * bundler). Version is pinned for cache stability.
 */
/* global importScripts, firebase, self, clients */

importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js');

(function () {
    var params = new URLSearchParams(self.location.search);

    var config = {
        apiKey: params.get('apiKey') || '',
        authDomain: params.get('authDomain') || '',
        projectId: params.get('projectId') || '',
        messagingSenderId: params.get('messagingSenderId') || '',
        appId: params.get('appId') || '',
    };

    // Without an apiKey + projectId there is nothing to initialise; bail quietly
    // so an unconfigured tenant never throws inside the worker.
    if (!config.apiKey || !config.projectId || !config.messagingSenderId) {
        return;
    }

    try {
        firebase.initializeApp(config);
        var messaging = firebase.messaging();

        // Background message handler: the server send duplicates title/body into
        // the data payload (see PushNotifier), so we can render a notification
        // even when only the data block arrives.
        messaging.onBackgroundMessage(function (payload) {
            var data = payload.data || {};
            var notification = payload.notification || {};
            var title = notification.title || data.title || 'Notification';
            var body = notification.body || data.body || '';
            var link = data.link || '/';

            self.registration.showNotification(title, {
                body: body,
                icon: '/icons/favicon.png',
                badge: '/icons/favicon.png',
                data: { link: link },
            });
        });
    } catch (e) {
        // Swallow init errors — a misconfigured tenant must not break the SW.
    }
})();

// Focus/open the deep-linked page when the user taps the notification.
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var link = (event.notification.data && event.notification.data.link) || '/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (windowClients) {
            for (var i = 0; i < windowClients.length; i++) {
                var client = windowClients[i];
                if ('focus' in client) {
                    client.navigate(link);
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(link);
            }
        })
    );
});
