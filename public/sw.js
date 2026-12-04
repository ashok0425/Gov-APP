/* Service worker: the app keeps working without internet.
 *
 * Pages. Every page opened online is kept (network first, so it is always
 * fresh when there is internet). Offline, the kept copy opens, marked with
 * the time it was saved (window.NC_SAVED_AT, shown by admin/js/nc-offline.js).
 * A page never opened online shows /mobile/offline.html.
 *
 * Files. Styles, scripts, fonts and pictures the pages load are kept too.
 * A versioned file (?v=…) and a font never change under their address, so
 * a kept copy is used at once (cache first); a new version has a new address.
 *
 * Slow server. When the server cannot be reached but the request hangs
 * instead of failing (a dead connection), a kept page or file is shown
 * after WAIT ms rather than after the browser gives up; the server's answer,
 * if it comes, still refreshes what is kept.
 * Data the pages fetch (lists, figures) is kept the same way as pages.
 *
 * Saving. A form sent (or a background save) that cannot reach the server
 * is kept whole, files included, in IndexedDB ("nc-offline" / "queue") and
 * the page goes back to where it was. admin/js/nc-offline.js sends what was
 * kept when the internet is back; the server books each one once
 * (App\Http\Middleware\OfflineReplay). The POS counter has its own queue
 * (resources/views/accounts/pos/index.blade.php) and is left to it.
 *
 * The login page throws the kept pages and data away (they belong to the
 * login that opened them); waiting entries stay until sent. */

var SHELL = 'offline-v2';
var PAGES = 'nc-pages-v1';
var FILES = 'nc-files-v1';
var DATA = 'nc-data-v1';
var KEEP = [SHELL, PAGES, FILES, DATA];
var OFFLINE_URL = '/mobile/offline.html';
var MAX_PAGES = 400, MAX_DATA = 400, MAX_FILES = 600;
var WAIT = 6000;

/* Never kept, never queued: signing in and out, language, office switch, previews. */
var SKIP = /^\/(login|logout|register|forgot-password|reset-password|two-factor|user\/|locale|offices\/(leave|\d+\/open)|sw\.js)/;
/* The POS counter queues its own sales. */
var POS_SAVES = /^\/accounts\/pos(\/holds.*)?\/?$/;
var PREVIEW = /\/preview\/?$/;

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(SHELL)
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

/* ---------- IndexedDB: the queue of entries saved offline ---------- */

function db() {
    return new Promise(function (resolve, reject) {
        var open = indexedDB.open('nc-offline', 1);
        open.onupgradeneeded = function () {
            var d = open.result;
            if (!d.objectStoreNames.contains('queue')) d.createObjectStore('queue', { keyPath: 'ref' });
            if (!d.objectStoreNames.contains('meta')) d.createObjectStore('meta', { keyPath: 'k' });
        };
        open.onsuccess = function () { resolve(open.result); };
        open.onerror = function () { reject(open.error); };
    });
}

function store(name, mode, fn) {
    return db().then(function (d) {
        return new Promise(function (resolve, reject) {
            var tx = d.transaction(name, mode), result;
            Promise.resolve(fn(tx.objectStore(name))).then(function (r) { result = r; });
            tx.oncomplete = function () { resolve(result); };
            tx.onerror = function () { reject(tx.error); };
        });
    });
}

function req(r) { return new Promise(function (resolve, reject) { r.onsuccess = function () { resolve(r.result); }; r.onerror = function () { reject(r.error); }; }); }

/* ---------- helpers ---------- */

function offlinePage() {
    return caches.match(OFFLINE_URL).then(function (cached) {
        return cached || new Response('No internet connection', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    });
}

function isFile(request) {
    if (['style', 'script', 'font', 'image'].indexOf(request.destination) > -1) return true;
    var u = new URL(request.url);
    return u.origin === self.location.origin && /\.(css|js|woff2?|ttf|eot|svg|png|jpe?g|gif|webp|ico)$/i.test(u.pathname);
}

/* A file whose address names its version, or a font: the same address always has the same contents. */
function isVersioned(request) {
    var u = new URL(request.url);
    return u.origin === self.location.origin && (/[?&](v|ver|version|id)=/.test(u.search) || request.destination === 'font' || /\.(woff2?|ttf|eot)$/i.test(u.pathname));
}

/*
 * The network, but a kept copy (looked up by find()) once ms pass with no
 * answer. With no kept copy it keeps waiting for the network. After one
 * request has waited in vain the server counts as down for DOWN_FOR ms:
 * kept copies are then given at once (the rest of the page's files do not
 * each wait again), while the network is still asked, and any answer that
 * comes back counts the server as up again.
 */
var downUntil = 0, DOWN_FOR = 30000;
function networkOr(network, find, ms) {
    return new Promise(function (resolve, reject) {
        var done = false;
        var give = function () {
            find().then(function (hit) { if (hit && !done) { done = true; resolve(hit); } }).catch(function () {});
        };
        var timer = setTimeout(function () { downUntil = Date.now() + DOWN_FOR; give(); }, Date.now() < downUntil ? 0 : ms);
        network.then(function (res) { downUntil = 0; clearTimeout(timer); if (!done) { done = true; resolve(res); } },
            function (err) { clearTimeout(timer); if (!done) { done = true; reject(err); } });
    });
}

function trim(name, max) {
    return caches.open(name).then(function (cache) {
        return cache.keys().then(function (keys) {
            return Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map(function (k) { return cache.delete(k); }));
        });
    });
}

/* Put a fresh copy last (so the oldest go first when the cache is trimmed). */
function keep(name, key, res, max, stamp) {
    var work = stamp
        ? res.blob().then(function (body) {
            var headers = new Headers(res.headers);
            headers.set('X-NC-Saved', String(Date.now()));
            return new Response(body, { status: res.status, statusText: res.statusText, headers: headers });
        })
        : Promise.resolve(res);
    return work.then(function (copy) {
        return caches.open(name).then(function (cache) {
            return cache.delete(key).then(function () { return cache.put(key, copy); });
        });
    }).then(function () { return trim(name, max); }).catch(function () {});
}

/* A kept page, marked as a saved copy so the page can say so. */
function savedCopy(hit) {
    var saved = hit.headers.get('X-NC-Saved') || '';
    return hit.text().then(function (html) {
        var mark = '<script>window.NC_SAVED_AT=' + JSON.stringify(Number(saved) || null) + ';</script>';
        html = /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, function (m) { return m + mark; }) : mark + html;
        var headers = new Headers(hit.headers);
        headers.delete('Content-Length');
        return new Response(html, { status: 200, headers: headers });
    });
}

/* ---------- fetch ---------- */

self.addEventListener('fetch', function (event) {
    var request = event.request, url = new URL(request.url), same = url.origin === self.location.origin;

    if (request.method !== 'GET') {
        // Sent again from the offline queue: straight to the server, never queued twice.
        if (!same || request.headers.has('X-Offline-Ref') || SKIP.test(url.pathname) || POS_SAVES.test(url.pathname) || PREVIEW.test(url.pathname)) return;
        event.respondWith(sendOrKeep(request));
        return;
    }

    if (request.mode === 'navigate') {
        if (!same || SKIP.test(url.pathname)) {
            event.respondWith(fetch(request).catch(offlinePage));
            return;
        }
        event.respondWith(page(request));
        return;
    }

    if (isFile(request)) {
        var kept = function () { return caches.match(request.url, { ignoreVary: true, cacheName: FILES }); };
        var fresh = function () {
            return fetch(request).then(function (res) {
                if (res.ok || res.type === 'opaque') keep(FILES, request.url, res.clone(), MAX_FILES, false);
                return res;
            });
        };
        if (isVersioned(request)) {
            event.respondWith(kept().then(function (hit) {
                return hit || fresh().catch(function () { return Response.error(); });
            }));
            return;
        }
        event.respondWith(networkOr(fresh(), kept, WAIT).catch(function () {
            return kept().then(function (hit) { return hit || Response.error(); });
        }));
        return;
    }

    // Data a page fetches from this site (lists, figures): fresh online, the kept copy offline.
    if (same && !SKIP.test(url.pathname)) {
        event.respondWith(fetch(request).then(function (res) {
            if (res.ok && !res.redirected) keep(DATA, request.url, res.clone(), MAX_DATA, false);
            return res;
        }).catch(function () {
            return caches.match(request.url, { cacheName: DATA }).then(function (hit) { return hit || Response.error(); });
        }));
    }
});

function page(request) {
    // The server's answer is kept whenever it comes, even after a kept copy was shown.
    var network = fetch(request).then(function (res) {
        var type = res.headers.get('Content-Type') || '';
        // A redirect means signed out or sent elsewhere: not a page to keep under this address.
        if (res.ok && !res.redirected && type.indexOf('text/html') > -1) keep(PAGES, request.url, res.clone(), MAX_PAGES, true);
        return res;
    });
    var kept = function () {
        return caches.match(request.url, { cacheName: PAGES }).then(function (hit) { return hit ? savedCopy(hit) : null; });
    };
    return networkOr(network, kept, WAIT).then(function (res) {
        // The server down or unreachable behind its proxy: the kept copy. A fault in the app itself (500)
        // is shown as it is, so it is seen and fixed, not hidden behind an old copy.
        if (res.status === 502 || res.status === 503 || res.status === 504) {
            return kept().then(function (hit) { return hit || res; });
        }
        return res;
    }).catch(function () {
        return kept().then(function (hit) {
            if (hit) return hit;
            // Same page with other filters, if that one was kept.
            return caches.match(request.url, { cacheName: PAGES, ignoreSearch: true }).then(function (near) {
                return near ? savedCopy(near) : offlinePage();
            });
        });
    });
}

/* A save: to the server; with no network, kept to send later. */
function sendOrKeep(request) {
    var copy = request.clone();
    return fetch(request).catch(function () {
        return entryOf(copy).then(function (entry) {
            return store('meta', 'readonly', function (s) { return req(s.get('who')); }).then(function (who) {
                entry.user = who ? who.user : null;
                entry.office = who ? who.office : null;
                return store('queue', 'readwrite', function (s) {
                    return req(s.getAll()).then(function (all) {
                        // The same save twice (a second click): kept once.
                        var twin = all.filter(function (e) { return e.status !== 'refused' && e.url === entry.url && e.digest === entry.digest; })[0];
                        if (!twin) s.put(entry);
                        return twin || entry;
                    });
                });
            });
        }).then(function (entry) {
            tell({ type: 'nc-offline-kept', ref: entry.ref });
            if (request.mode === 'navigate') {
                return Response.redirect(request.referrer || '/', 303);
            }
            var message = 'इन्टरनेट छैन — यो यही उपकरणमा सुरक्षित भयो र इन्टरनेट आएपछि आफैं पठाइन्छ। / No internet — saved on this device; it will be sent when the internet is back.';
            return new Response(JSON.stringify({ message: message, offline: true, queued: entry.ref, errors: { offline: [message] } }), {
                status: 503, headers: { 'Content-Type': 'application/json', 'X-NC-Queued': entry.ref },
            });
        }).catch(function () {
            return request.mode === 'navigate' ? offlinePage() : Response.error();
        });
    });
}

function entryOf(request) {
    var type = request.headers.get('Content-Type') || '';
    var base = {
        ref: self.crypto && self.crypto.randomUUID ? self.crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 14),
        url: request.url,
        page: request.referrer || '',
        navigate: request.mode === 'navigate',
        accept: request.headers.get('Accept') || '',
        at: Date.now(),
        status: 'waiting',
        error: null,
        attempts: 0,
        fresh: true,
    };
    if (/multipart\/form-data|application\/x-www-form-urlencoded/i.test(type)) {
        return request.formData().then(function (form) {
            var fields = [], parts = [];
            form.forEach(function (value, name) {
                fields.push([name, value]);
                if (name !== '_token') parts.push(name + '=' + (typeof value === 'string' ? value : (value.name + ':' + value.size)));
            });
            base.kind = 'form'; base.fields = fields; base.digest = parts.join('&');
            return base;
        });
    }
    return request.text().then(function (text) {
        base.kind = 'text'; base.body = text; base.contentType = type || 'text/plain'; base.digest = text;
        return base;
    });
}

function tell(message) {
    self.clients.matchAll({ includeUncontrolled: true }).then(function (list) {
        list.forEach(function (c) { c.postMessage(message); });
    });
}

/* A page opened before this worker was in charge sends the files it loaded, so they are kept too. */
self.addEventListener('message', function (event) {
    var data = event.data || {};
    if (data.type === 'keep' || data.type === 'pos-keep') {
        event.waitUntil(keepLoaded(data.page, data.files || []));
    } else if (data.type === 'forget') {
        event.waitUntil(Promise.all([caches.delete(PAGES), caches.delete(DATA)]));
    }
});

function keepLoaded(pageUrl, files) {
    var jobs = [];
    if (pageUrl && !SKIP.test(new URL(pageUrl).pathname)) {
        jobs.push(fetch(pageUrl, { credentials: 'same-origin' }).then(function (res) {
            if (res.ok && !res.redirected && (res.headers.get('Content-Type') || '').indexOf('text/html') > -1) return keep(PAGES, pageUrl, res, MAX_PAGES, true);
        }).catch(function () {}));
    }
    jobs.push(caches.open(FILES).then(function (cache) {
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
