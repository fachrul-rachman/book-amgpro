/*
 * Service worker.
 *
 * It keeps ONLY versioned static files (compiled assets, icons, sounds) and one plain offline page.
 * It never keeps pages, Inertia responses, JSON, photos, QR codes or anything about a person: every business
 * request (login, registration, lookup, check-in, admin) always goes to the network.
 * There is no background sync and no automatic takeover: an updated worker waits until the old pages are
 * closed, so an update can never interrupt a check-in in progress.
 *
 * Bump CACHE when a precached file below changes.
 */
const CACHE = 'static-v1';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/manifest.webmanifest', '/icons/icon-192.png'];

// Only these paths may ever be cached. Compiled assets have content hashes in their names.
const STATIC_PREFIXES = ['/build/assets/', '/icons/', '/audio/'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== CACHE)
                        .map((key) => caches.delete(key)),
                ),
            ),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        event.respondWith(cacheFirst(request));

        return;
    }

    // A page load while offline gets the plain offline page; a page load while online is never stored.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL)),
        );
    }

    // Anything else (Inertia visits, JSON, images of payments, banners...) is left to the network.
});

async function cacheFirst(request) {
    const cache = await caches.open(CACHE);
    const hit = await cache.match(request);

    if (hit) {
        return hit;
    }

    const response = await fetch(request);

    if (response.status === 200) {
        await cache.put(request, response.clone());
    }

    return response;
}
