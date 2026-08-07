/* Minimal service worker for the installable admin PWA.
 * No precache list — installability only needs install/activate/fetch handlers.
 * Network-first passthrough with a cache fallback so offline navigation degrades
 * gracefully instead of erroring. Served from the site root (/sw.js) so its
 * scope can cover /admin. */
self.addEventListener('install', function (event) {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

/* Only intercept top-level navigations — NEVER Livewire/XHR/asset requests, so a
 * network failure on a page nav degrades gracefully while POST/fetch traffic is
 * left entirely to the browser (a network-first passthrough that returns
 * undefined from caches.match would otherwise mask Livewire errors). */
self.addEventListener('fetch', function (event) {
    if (event.request.mode !== 'navigate') {
        return;
    }
    event.respondWith(
        fetch(event.request).catch(function () {
            return caches.match(event.request);
        })
    );
});
