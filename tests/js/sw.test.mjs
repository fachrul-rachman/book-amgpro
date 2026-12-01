// Tests for public/sw.js, run with: npm run test:js
// The worker is loaded in a sandbox with a fake browser, so what it does with each kind of request can be checked.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const source = readFileSync(
    new URL('../../public/sw.js', import.meta.url),
    'utf8',
);
const ORIGIN = 'https://acara.test';

/** A tiny pretend browser: a Cache Storage that remembers what was stored, and a controllable network. */
function boot({ online = true, status = 200 } = {}) {
    const stores = new Map(); // cache name -> Map(url -> response)
    const listeners = {};
    const fetched = [];

    const caches = {
        open: async (name) => {
            if (!stores.has(name)) stores.set(name, new Map());
            const store = stores.get(name);

            return {
                addAll: async (urls) =>
                    urls.forEach((url) =>
                        store.set(new URL(url, ORIGIN).href, {
                            ok: true,
                            status: 200,
                            precached: true,
                        }),
                    ),
                put: async (request, response) =>
                    store.set(request.url, response),
                match: async (request) =>
                    store.get(
                        typeof request === 'string'
                            ? new URL(request, ORIGIN).href
                            : request.url,
                    ),
            };
        },
        keys: async () => [...stores.keys()],
        delete: async (name) => stores.delete(name),
        match: async (request) => {
            for (const store of stores.values()) {
                const hit = store.get(
                    typeof request === 'string'
                        ? new URL(request, ORIGIN).href
                        : request.url,
                );
                if (hit) return hit;
            }
        },
    };

    const self = {
        location: { origin: ORIGIN },
        addEventListener: (type, handler) => (listeners[type] = handler),
    };

    const sandbox = {
        self,
        caches,
        URL,
        fetch: async (request) => {
            fetched.push(request.url);
            if (!online) throw new TypeError('offline');

            return {
                ok: status === 200,
                status,
                url: request.url,
                clone() {
                    return this;
                },
            };
        },
    };
    vm.runInNewContext(source, sandbox);

    /** Sends a request through the worker. Returns whether the worker took it and what it answered. */
    async function request(
        path,
        { method = 'GET', mode = 'cors', origin = ORIGIN } = {},
    ) {
        const req = { url: new URL(path, origin).href, method, mode };
        let answer;
        let handled = false;
        listeners.fetch({
            request: req,
            respondWith: (promise) => {
                handled = true;
                answer = promise;
            },
        });

        return { handled, response: handled ? await answer : undefined };
    }

    const lifecycle = async (type) => {
        let work;
        listeners[type]({ waitUntil: (promise) => (work = promise) });
        await work;
    };

    const cachedUrls = () =>
        [...stores.values()].flatMap((store) =>
            [...store.keys()].map((url) => new URL(url).pathname),
        );

    return { request, lifecycle, stores, fetched, cachedUrls };
}

test('install keeps only the offline page, the manifest and one icon', async () => {
    const sw = boot();
    await sw.lifecycle('install');

    assert.deepEqual(sw.cachedUrls().sort(), [
        '/icons/icon-192.png',
        '/manifest.webmanifest',
        '/offline.html',
    ]);
});

test('compiled assets, icons and sounds are cached once and then served from the cache', async () => {
    const sw = boot();

    for (const path of [
        '/build/assets/app-abc123.js',
        '/build/assets/app-abc123.css',
        '/icons/icon-512.png',
        '/audio/berhasil.wav',
    ]) {
        const first = await sw.request(path);
        assert.equal(first.handled, true, `${path} should be handled`);
    }

    assert.deepEqual(sw.cachedUrls().sort(), [
        '/audio/berhasil.wav',
        '/build/assets/app-abc123.css',
        '/build/assets/app-abc123.js',
        '/icons/icon-512.png',
    ]);

    const before = sw.fetched.length;
    await sw.request('/build/assets/app-abc123.js');
    assert.equal(
        sw.fetched.length,
        before,
        'second request must not touch the network',
    );
});

test('nothing private is ever put in the cache, whatever the request', async () => {
    const sw = boot();
    const privatePaths = [
        '/',
        '/login',
        '/registered',
        '/banner?v=1',
        '/checkin',
        '/checkin/search?q=budi',
        '/admin',
        '/admin/bookings',
        '/admin/bookings/1',
        '/admin/bookings/1/proof',
        '/admin/eligibility',
        '/admin/settings',
        '/up',
        '/build/manifest.json',
    ];

    for (const path of privatePaths) {
        for (const mode of ['cors', 'navigate', 'same-origin']) {
            await sw.request(path, { mode });
        }
    }

    assert.deepEqual(sw.cachedUrls(), [], 'the cache must stay empty');
});

test('business requests are left to the network: other methods, JSON calls, and other sites', async () => {
    const sw = boot();

    for (const [path, options] of [
        ['/checkin/scan', { method: 'POST' }],
        ['/lookup', { method: 'POST' }],
        ['/register', { method: 'POST' }],
        ['/logout', { method: 'POST' }],
        ['/admin/bookings', { method: 'GET', mode: 'cors' }], // an Inertia visit is a fetch(), not a navigation
        ['/admin/bookings/1/proof', { method: 'GET', mode: 'no-cors' }],
        ['/build/assets/app.js', { origin: 'https://evil.test' }],
    ]) {
        const result = await sw.request(path, options);
        assert.equal(
            result.handled,
            false,
            `${options.method ?? 'GET'} ${path} must not be touched`,
        );
    }

    assert.deepEqual(sw.cachedUrls(), []);
});

test('a page load works online without being stored, and shows the plain offline page when there is no network', async () => {
    const online = boot();
    await online.lifecycle('install');
    const live = await online.request('/checkin', { mode: 'navigate' });
    assert.equal(live.handled, true);
    assert.equal(live.response.url, `${ORIGIN}/checkin`);
    assert.ok(!online.cachedUrls().includes('/checkin'));

    const offline = boot({ online: false });
    await offline.lifecycle('install');
    const fallback = await offline.request('/admin/bookings/5', {
        mode: 'navigate',
    });
    assert.equal(fallback.handled, true);
    assert.equal(
        fallback.response.precached,
        true,
        'the answer is the precached offline page',
    );
    assert.ok(!offline.cachedUrls().includes('/admin/bookings/5'));
});

test('a partial or failed download of a static file is passed on but not stored', async () => {
    for (const status of [206, 404, 500]) {
        const sw = boot({ status });

        const result = await sw.request('/audio/berhasil.wav');

        assert.equal(result.handled, true);
        assert.equal(result.response.status, status);
        assert.deepEqual(
            sw.cachedUrls(),
            [],
            `a ${status} answer must not be cached`,
        );
    }
});

test('activation removes older caches', async () => {
    const sw = boot();
    sw.stores.set('static-v0', new Map([[`${ORIGIN}/old.js`, {}]]));

    await sw.lifecycle('activate');

    assert.deepEqual([...sw.stores.keys()], []);
});

test('there is no background sync and no forced takeover', () => {
    for (const forbidden of [
        'skipWaiting',
        'clients.claim',
        "'sync'",
        '"sync"',
        'periodicsync',
        'BackgroundSync',
        'push',
    ]) {
        assert.ok(
            !source.includes(forbidden),
            `sw.js must not use ${forbidden}`,
        );
    }
});
