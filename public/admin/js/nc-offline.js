/* The app without internet: the page side of public/sw.js.
 *
 *  - Registers the service worker that keeps every page opened online and
 *    keeps any save that cannot reach the server (IndexedDB "nc-offline").
 *  - Shows a bar: no internet / this page is a saved copy from <time> /
 *    entries waiting to be sent / entries the server did not accept (with
 *    the reason, to send again or remove).
 *  - Sends what is waiting when the internet is back: one at a time, oldest
 *    first, with the entry's own id (booked once) and the time it was made
 *    (App\Http\Middleware\OfflineReplay). Only this login's entries for the
 *    office open now are sent; entries of another office wait until it is
 *    opened.
 *
 * The POS counter keeps its own sales queue and bar; this one only adds the
 * page-level parts there. */
(function () {
    'use strict';
    if (!('indexedDB' in window)) return;

    var meta = function (n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
    var WHO = { user: meta('nc-user') || null, office: meta('nc-office') || null };
    var lang = (document.documentElement.lang || 'ne').slice(0, 2) === 'en' ? 'en' : 'ne';
    var t = function (ne, en) { return lang === 'en' ? en : ne; };
    var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var savedAt = window.NC_SAVED_AT || null;
    // A saved copy opened: the server did not answer.
    var unreachable = !!savedAt, signedOut = false, syncing = false, sentNow = 0;

    /* ---------- IndexedDB (same database as the service worker) ---------- */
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
    function tx(name, mode, fn) {
        return db().then(function (d) {
            return new Promise(function (resolve, reject) {
                var x = d.transaction(name, mode), out;
                var r = fn(x.objectStore(name));
                if (r && 'onsuccess' in r) r.onsuccess = function () { out = r.result; };
                x.oncomplete = function () { resolve(out); };
                x.onerror = function () { reject(x.error); };
            });
        });
    }
    function all() { return tx('queue', 'readonly', function (s) { return s.getAll(); }).then(function (l) { return (l || []).sort(function (a, b) { return a.at - b.at; }); }); }
    function put(e) { return tx('queue', 'readwrite', function (s) { return s.put(e); }); }
    function drop(ref) { return tx('queue', 'readwrite', function (s) { return s.delete(ref); }); }
    function same(a, b) { return String(a == null ? '' : a) === String(b == null ? '' : b); }
    function mine(e) { return same(e.user, WHO.user); }
    function here(e) { return mine(e) && same(e.office, WHO.office); }

    // Who is signed in and which office is open: the worker tags what it keeps with it.
    if (!savedAt && WHO.user) tx('meta', 'readwrite', function (s) { return s.put({ k: 'who', user: WHO.user, office: WHO.office }); }).catch(function () {});

    /* ---------- the bar ---------- */
    var bar = document.createElement('div');
    bar.id = 'ncOfflineBar'; bar.className = 'nc-offline-bar'; bar.hidden = true;
    bar.setAttribute('role', 'status'); bar.setAttribute('aria-live', 'polite');
    var toastTimer;
    function toast(text, bad) {
        var n = document.getElementById('ncOfflineToast');
        if (!n) { n = document.createElement('div'); n.id = 'ncOfflineToast'; document.body.appendChild(n); n.onclick = function () { n.hidden = true; }; }
        n.className = 'nc-offline-toast' + (bad ? ' bad' : ''); n.textContent = text; n.hidden = false;
        clearTimeout(toastTimer); toastTimer = setTimeout(function () { n.hidden = true; }, 7000);
    }
    function when(ms) {
        try { return new Intl.DateTimeFormat(lang === 'en' ? 'en-GB' : 'ne-NP', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(ms)); } catch (e) { return new Date(ms).toLocaleString(); }
    }
    function label(e) { return (e.label || new URL(e.url).pathname) + ' · ' + when(e.at); }
    function online() { return navigator.onLine && !unreachable; }

    function paint() {
        return all().then(function (list) {
            var waiting = list.filter(function (e) { return here(e) && e.status !== 'refused'; }),
                refused = list.filter(function (e) { return here(e) && e.status === 'refused'; }),
                elsewhere = list.filter(function (e) { return mine(e) && !same(e.office, WHO.office); }).length,
                pos = !!document.getElementById('posOffline');
            var lines = [];
            if (!online() && !pos) lines.push('<strong>' + t('इन्टरनेट छैन', 'No internet') + '</strong> — ' + t('काम गर्न मिल्छ; सुरक्षित गरेको कुरा यही उपकरणमा राखिन्छ र इन्टरनेट आएपछि आफैं पठाइन्छ।', 'you can keep working; what you save is kept on this device and sent when the internet is back.'));
            if (savedAt) lines.push(t('यो पृष्ठ ', 'This page is the copy saved ') + esc(when(savedAt)) + t(' मा सुरक्षित गरिएको प्रति हो।', '.') + (online() ? ' <button type="button" data-nc-reload>' + t('ताजा गर्नुहोस्', 'Refresh') + '</button>' : ''));
            if (signedOut) lines.push(t('लगइन सकिएको छ। फेरि लगइन गरेपछि सुरक्षित प्रविष्टि पठाइन्छ।', 'You are signed out. Saved entries are sent after you sign in again.') + ' <a href="/login">' + t('लगइन', 'Sign in') + '</a>');
            if (waiting.length) lines.push(t('पठाउन बाँकी: ', 'Waiting to be sent: ') + waiting.length + (syncing ? ' — ' + t('पठाउँदै…', 'sending…') : online() && !signedOut ? ' <button type="button" data-nc-sync>' + t('अहिले पठाउनुहोस्', 'Send now') + '</button>' : ''));
            if (elsewhere) lines.push(t('अर्को कार्यालयका ', 'Entries of another office: ') + elsewhere + t(' प्रविष्टि — त्यो कार्यालय खोलेपछि पठाइन्छ।', ' — sent when that office is opened.'));
            var rows = refused.map(function (e) {
                return '<div class="nc-offline-row"><span><b>' + esc(label(e)) + '</b> — ' + esc(e.error || t('स्वीकार भएन', 'Not accepted')) + '</span><span>'
                    + '<button type="button" data-nc-retry="' + esc(e.ref) + '">' + t('फेरि पठाउनुहोस्', 'Send again') + '</button> '
                    + '<button type="button" data-nc-drop="' + esc(e.ref) + '">' + t('हटाउनुहोस्', 'Remove') + '</button></span></div>';
            }).join('');
            if (refused.length) lines.push('<strong>' + t('सर्भरले स्वीकार नगरेका प्रविष्टि: ', 'Entries the server did not accept: ') + refused.length + '</strong>');
            bar.hidden = !lines.length;
            bar.className = 'nc-offline-bar' + (refused.length || signedOut ? ' is-bad' : !online() || savedAt ? ' is-offline' : '');
            bar.innerHTML = lines.map(function (l) { return '<div>' + l + '</div>'; }).join('') + rows + (sentNow ? '<div><button type="button" data-nc-reload>' + t('नयाँ अभिलेख हेर्न पृष्ठ ताजा गर्नुहोस्', 'Refresh the page to see the new records') + '</button></div>' : '');
            return list;
        }).catch(function () {});
    }

    bar.addEventListener('click', function (ev) {
        var b = ev.target.closest('button');
        if (!b) return;
        if (b.hasAttribute('data-nc-reload')) return location.reload();
        if (b.hasAttribute('data-nc-sync')) return sync(true);
        var ref = b.getAttribute('data-nc-retry') || b.getAttribute('data-nc-drop');
        all().then(function (list) {
            var e = list.filter(function (x) { return x.ref === ref; })[0];
            if (!e) return;
            if (b.hasAttribute('data-nc-drop')) {
                if (!window.confirm(t('यो प्रविष्टि नपठाई हटाउने? यसमा भरेको विवरण हराउनेछ।', 'Remove this entry without sending it? What was filled in will be lost.'))) return;
                return drop(ref).then(paint);
            }
            e.status = 'waiting'; e.error = null; e.attempts = 0;
            return put(e).then(function () { return sync(true); });
        });
    });

    /* ---------- sending ---------- */
    function tokenHeaders() {
        var c = document.cookie.split('; ').filter(function (x) { return x.indexOf('XSRF-TOKEN=') === 0; })[0];
        return c ? { 'X-XSRF-TOKEN': decodeURIComponent(c.slice(11)) } : { 'X-CSRF-TOKEN': meta('csrf-token') };
    }

    function sendOne(e) {
        var headers = Object.assign({ 'X-Offline-Ref': e.ref, 'X-Offline-At': String(e.at) }, tokenHeaders()), body;
        if (e.navigate) headers.Accept = 'text/html,application/xhtml+xml';
        else { headers.Accept = e.accept || 'application/json'; headers['X-Requested-With'] = 'XMLHttpRequest'; }
        if (e.kind === 'form') {
            body = new FormData();
            (e.fields || []).forEach(function (f) {
                if (f[0] === '_token') return;
                if (f[1] instanceof Blob) body.append(f[0], f[1], f[1].name || 'file'); else body.append(f[0], f[1]);
            });
        } else {
            body = e.body || '';
            try { var j = JSON.parse(body); if (j && typeof j === 'object' && '_token' in j) { delete j._token; body = JSON.stringify(j); } } catch (x) {}
            headers['Content-Type'] = e.contentType || 'text/plain';
        }
        return fetch(e.url, { method: 'POST', credentials: 'same-origin', headers: headers, body: body }).then(function (res) {
            unreachable = false;
            var replay = res.headers.get('X-Offline-Replay');
            return (replay ? res.json() : Promise.resolve({})).catch(function () { return {}; }).then(function (json) {
                return { status: res.status, json: json, replay: !!replay };
            });
        });
    }

    function sync(manual) {
        if (syncing || !navigator.onLine) return paint();
        var run = function () {
            syncing = true; signedOut = false;
            return all().then(function (list) {
                var todo = list.filter(function (e) { return here(e) && e.status !== 'refused'; });
                if (!todo.length) return 0;
                paint();
                var sent = 0, i = 0;
                var next = function () {
                    if (i >= todo.length) return sent;
                    var e = todo[i++];
                    return sendOne(e).then(function (r) {
                        if (r.status === 419 || r.status === 401 || r.json.auth) { signedOut = true; return sent; }
                        if (r.json.busy) return next();
                        if (r.replay && r.json.ok) { sent++; return drop(e.ref).then(next); }
                        if (r.json.retry || r.status >= 500 || !r.replay) {
                            e.attempts = (e.attempts || 0) + 1;
                            if (e.attempts >= 3) { e.status = 'refused'; e.error = r.json.message || t('सर्भरमा समस्या आयो।', 'The server had a problem.'); }
                            return put(e).then(next);
                        }
                        e.status = 'refused'; e.error = r.json.message || t('स्वीकार भएन', 'Not accepted');
                        return put(e).then(next);
                    }, function () { unreachable = true; return sent; });
                };
                return next();
            }).then(function (sent) {
                syncing = false;
                if (sent) { sentNow += sent; toast(t('इन्टरनेट आयो — सुरक्षित प्रविष्टि पठाइयो: ', 'Back online — saved entries sent: ') + sent); }
                return paint();
            }, function () { syncing = false; return paint(); });
        };
        return navigator.locks ? navigator.locks.request('nc-offline-sync', { ifAvailable: true }, function (lock) { return lock ? run() : paint(); }) : run();
    }

    /* Entries kept while this page was away (the form went back here): say so once and name them after this page. */
    function welcome() {
        return all().then(function (list) {
            var fresh = list.filter(function (e) { return e.fresh && mine(e); });
            if (!fresh.length) return;
            toast(t('इन्टरनेट छैन — सुरक्षित भयो। इन्टरनेट आएपछि आफैं पठाइन्छ।', 'No internet — saved on this device. It will be sent when the internet is back.'));
            return Promise.all(fresh.map(function (e) {
                e.fresh = false;
                e.label = e.label || (document.title || '').split(/\s+[·|]\s+/).pop() || new URL(e.page || e.url).pathname;
                return put(e);
            }));
        }).then(paint).catch(function () {});
    }

    function start() {
        document.body.appendChild(bar);
        welcome().then(function () { if (navigator.onLine && !savedAt) sync(); });
        window.addEventListener('online', function () { unreachable = false; sync(); });
        window.addEventListener('offline', paint);
        setInterval(function () { sync(); }, 30000);
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.addEventListener('message', function (ev) {
                if (ev.data && ev.data.type === 'nc-offline-kept') { unreachable = true; welcome(); }
            });
            if (window.isSecureContext) {
                var first = !navigator.serviceWorker.controller;
                navigator.serviceWorker.register('/sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (reg) {
                    if (!first || !navigator.onLine || !reg.active || savedAt) return;
                    var files = performance.getEntriesByType('resource').filter(function (r) { return ['link', 'script', 'css', 'img'].indexOf(r.initiatorType) > -1; })
                        .map(function (r) { return r.name; }).filter(function (u) { return /^https?:/.test(u); });
                    reg.active.postMessage({ type: 'keep', page: location.href, files: files.filter(function (u, i) { return files.indexOf(u) === i; }) });
                }).catch(function () {});
            }
        }
    }

    window.NCOffline = { sync: sync, paint: paint, queue: all };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
