/* Service worker for the app.
 *
 * 1. Any page: when a navigation fails because there is no network, it
 *    answers with /mobile/offline.html instead of the browser's own error.
 * 2. The POS counter (/accounts/pos, /accounts/pos/sales) works offline:
 *    each time it opens online, the page and every file it loads (styles,
 *    scripts, fonts, pictures) are kept; with no network the kept copy opens.
 *    Sales made offline wait in the browser and are sent by the page itself
 *    when the internet is back (see resources/views/accounts/pos/index.blade.php).
 *
 * Other pages are never cached, so they never go stale. Signing in again
 * (the login page) throws the kept POS pages away. */

var CACHE = 'offline-v2';
var POS_PAGES = 'nc-pos-pages-v1';
var POS_FILES = 'nc-pos-files-v1';
var KEEP = [CACHE, POS_PAGES, POS_FILES];
var OFFLINE_URL = '/mobile/offline.html';

function isPosPath(path) {
    return /^\/accounts\/pos(\/sales)?\/?$/.test(path);
}

/* The kept copy of a POS page is filed under its path alone (no query string). */
function pageKey(url) {
    var u = new URL(url, self.location.origin);
    return u.origin + u.pathname.replace(/\/$/, '');
}

function offlinePage() {
    return caches.match(OFFLINE_URL).then(function (cached) {
        return cached || new Response('No internet connection', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        });
    });
}

/* A file worth keeping for the counter: a style, script, font or picture, or a same-site static file. */
function isFile(request) {
    if (request.method !== 'GET') return false;
    if (['style', 'script', 'font', 'image'].indexOf(request.destination) > -1) return true;
    var u = new URL(request.url);
    return u.origin === self.location.origin && /\.(css|js|woff2?|ttf|eot|svg|png|jpe?g|gif|webp|ico)$/i.test(u.pathname);
}

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE)
            .then(function (cache) { return cache.add(new Request(OFFLINE_URL, { cache: 'reload' })); })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (key) { return KEEP.indexOf(key) === -1; }).map(function (key) {
                return caches.delete(key);
            }));
        }).then(function () { return self.clients.claim(); })
    );
});

/* The POS page, the first time it opens (before this worker was in charge),
 * sends the list of files it loaded so they are kept too. */
self.addEventListener('message', function (event) {
    var data = event.data || {};
    if (data.type === 'pos-keep') {
        event.waitUntil(keepPosFiles(data.page, data.files || []));
    } else if (data.type === 'pos-forget') {
        event.waitUntil(Promise.all([caches.delete(POS_PAGES), caches.delete(POS_FILES)]));
    }
});

function keepPosFiles(page, files) {
    var jobs = [];
    if (page && isPosPath(new URL(page).pathname)) {
        jobs.push(fetch(page, { credentials: 'same-origin' }).then(function (res) {
            if (res.ok && !res.redirected) {
                return caches.open(POS_PAGES).then(function (cache) { return cache.put(pageKey(page), res); });
            }
        }).catch(function () {}));
    }
    jobs.push(caches.open(POS_FILES).then(function (cache) {
        return Promise.all(files.map(function (url) {
            return cache.match(url).then(function (hit) {
                if (hit) return;
                var same = new URL(url).origin === self.location.origin;
                return fetch(url, same ? { credentials: 'same-origin' } : { mode: 'no-cors' }).then(function (res) {
                    if (res.ok || res.type === 'opaque') return cache.put(url, res);
                }).catch(function () {});
            });
        }));
    }));
    return Promise.all(jobs);
}

self.addEventListener('fetch', function (event) {
    var request = event.request;

    if (request.mode === 'navigate') {
        var path = new URL(request.url).pathname;
        if (request.method === 'GET' && isPosPath(path)) {
            event.respondWith(posPage(request));
            return;
        }
        event.respondWith(fetch(request).catch(offlinePage));
        return;
    }

    if (!isFile(request)) return;
    // Only files the POS counter asks for are kept; every other page goes to the network as before.
    event.respondWith(fromPos(event).then(function (pos) {
        if (!pos) return fetch(request);
        return fetch(request).then(function (res) {
            if (res.ok || res.type === 'opaque') {
                var copy = res.clone();
                caches.open(POS_FILES).then(function (cache) { return cache.put(request.url, copy); });
            }
            return res;
        }).catch(function () {
            return caches.match(request.url, { ignoreVary: true }).then(function (hit) {
                return hit || Response.error();
            });
        });
    }));
});

function fromPos(event) {
    if (!event.clientId) return Promise.resolve(false);
    return self.clients.get(event.clientId).then(function (client) {
        return !!client && isPosPath(new URL(client.url).pathname);
    }).catch(function () { return false; });
}

/* Online first, so prices and stock are fresh; the kept copy when there is no network. */
function posPage(request) {
    var key = pageKey(request.url);
    return fetch(request).then(function (res) {
        // A redirect means signed out (or another office): not a counter page to keep.
        if (res.ok && !res.redirected) {
            var copy = res.clone();
            caches.open(POS_PAGES).then(function (cache) { return cache.put(key, copy); });
            return res;
        }
        if (res.status >= 500) return caches.match(key).then(function (hit) { return hit || res; });
        return res;
    }).catch(function () {
        return caches.match(key).then(function (hit) {
            if (hit) return hit;
            // The sales records page offline: the counter's copy, if there is one.
            return caches.match(pageKey('/accounts/pos')).then(function (counter) { return counter || offlinePage(); });
        });
    });
}
