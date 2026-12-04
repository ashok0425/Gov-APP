/*
 * Shared building blocks of the Nepal Connect pages (loaded by
 * layout/master.blade.php on every screen). How to use each one is in the
 * comments here and in the partials under resources/views/accounts/partials:
 *
 *   NC            language, escaping, today, AD ⇄ BS, words painted from data-ne / data-en
 *   NCPeriod      the archives' period filter: सबै मिति | आज | हिजो | यो हप्ता | गत हप्ता |
 *                 यो महिना | गत महिना | आफैँ मिति छान्ने (months are BS months)
 *   NCPreview     the A4 print preview dialog: NCPreview.open(url) or NCPreview.open(null, html)
 *   NCDrafts      the मस्यौदा fold of a module (partial accounts.partials.drafts)
 *   NC.issues     the validation summary box ("विवरण अधुरो वा गलत छ…") with a link per field
 *   unsaved work  a warning before leaving a form with unsaved input, and a notice when
 *                 the same register was changed in another tab
 */
(function (w, d) {
    'use strict';

    /* ---------------- NC: small helpers ---------------- */
    var NC = w.NC = w.NC || {};
    NC.lang = function () { return /^en/i.test(d.documentElement.lang || '') ? 'en' : 'ne'; };
    NC.t = function (ne, en) { return NC.lang() === 'en' ? (en === undefined ? ne : en) : ne; };
    NC.esc = function (v) { return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
    NC.today = function () { return new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date()); };
    NC.addDays = function (ad, n) { var x = new Date(ad + 'T00:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
    NC.bsOf = function (ad) { try { return ad && w.NepaliFunctions ? w.NepaliFunctions.AD2BS(String(ad).slice(0, 10), 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } };
    NC.adOf = function (bs) {
        try {
            var v = w.NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/);
            if (!m) return '';
            var b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = w.NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD');
            return ad && w.NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : '';
        } catch (e) { return ''; }
    };
    /* Words in the chosen language: data-ne / data-en (text), data-ph-ne / data-ph-en (placeholder). */
    NC.paint = function (root) {
        root = root || d;
        var all = function (sel) { var list = Array.prototype.slice.call(root.querySelectorAll(sel)); if (root.matches && root.matches(sel)) list.unshift(root); return list; };
        all('[data-ne]').forEach(function (el) { el.textContent = NC.t(el.getAttribute('data-ne'), el.getAttribute('data-en')); });
        all('[data-ph-ne]').forEach(function (el) { el.placeholder = NC.t(el.getAttribute('data-ph-ne'), el.getAttribute('data-ph-en')); });
    };
    /* The shared partials (.nc-i18n) follow the page's language switch: pages set <html lang>. */
    function paintShared() { Array.prototype.forEach.call(d.querySelectorAll('.nc-i18n'), function (el) { NC.paint(el); }); }
    new MutationObserver(paintShared).observe(d.documentElement, {attributes: true, attributeFilter: ['lang']});
    d.addEventListener('DOMContentLoaded', paintShared);

    /* ---------------- NCPeriod: the archives' period filter ----------------
     * Markup: @include('accounts.partials.archive-period', ['id' => 'f'])  → #fPeriod, #fFrom, #fTo, #fCustomPeriod
     * JS:     var period = NCPeriod.bind('f', paintRecords);
     *         list.filter(r => period.test(r.date))        // r.date is AD 'YYYY-MM-DD'
     * Or alone: NCPeriod.match('2026-12-01', 'month') / NCPeriod.match(date, 'custom', from, to).
     */
    var PERIODS = [
        ['', 'सबै मिति', 'All dates'], ['today', 'आज', 'Today'], ['yesterday', 'हिजो', 'Yesterday'],
        ['week', 'यो हप्ता', 'This week'], ['lastweek', 'गत हप्ता', 'Last week'],
        ['month', 'यो महिना', 'This month'], ['lastmonth', 'गत महिना', 'Last month'], ['custom', 'आफैँ मिति छान्ने', 'Choose dates'],
    ];
    function bsMonth(ad) { var b = NC.bsOf(ad); return b ? b.slice(0, 7) : String(ad).slice(0, 7); }
    var NCPeriod = w.NCPeriod = {
        options: PERIODS,
        /* Fill a <select> with the periods in the current language, keeping its value. */
        fill: function (select) {
            var v = select.value;
            select.innerHTML = PERIODS.map(function (p) { return '<option value="' + p[0] + '">' + NC.esc(NC.t(p[1], p[2])) + '</option>'; }).join('');
            select.value = v;
        },
        /* The first and last AD day of a period (week: Sunday–Saturday; month: the BS month). */
        range: function (period, from, to) {
            var now = NC.today(), dow = new Date(now + 'T00:00:00Z').getUTCDay(), ws = NC.addDays(now, -dow);
            switch (period) {
                case 'today': return [now, now];
                case 'yesterday': return [NC.addDays(now, -1), NC.addDays(now, -1)];
                case 'week': return [ws, now];
                case 'lastweek': return [NC.addDays(ws, -7), NC.addDays(ws, -1)];
                case 'custom': return [from || '', to || ''];
            }
            return null;
        },
        match: function (date, period, from, to) {
            if (!period) return true;
            if (!date) return false;
            date = String(date).slice(0, 10);
            if (period === 'month' || period === 'lastmonth') {
                var m = bsMonth(NC.today()), y = +m.slice(0, 4), mo = +m.slice(5, 7);
                if (period === 'lastmonth') { mo--; if (mo < 1) { mo = 12; y--; } }
                return bsMonth(date) === y + '-' + String(mo).padStart(2, '0');
            }
            var r = NCPeriod.range(period, from, to);
            return !r || ((!r[0] || date >= r[0]) && (!r[1] || date <= r[1]));
        },
        /* Wire the partial's controls (prefix as given to the partial); onChange() repaints the list. */
        bind: function (prefix, onChange) {
            var $ = function (x) { return d.getElementById(prefix + x); };
            var sel = $('Period'), from = $('From'), to = $('To'), box = $('CustomPeriod');
            var state = {
                period: '', from: '', to: '',
                test: function (date) { return NCPeriod.match(date, state.period, state.from, state.to); },
                reset: function () { state.period = state.from = state.to = ''; if (sel) sel.value = ''; if (from) from.value = ''; if (to) to.value = ''; if (box) box.hidden = true; },
                paint: function () { if (sel) NCPeriod.fill(sel); },
            };
            if (!sel) return state;
            NCPeriod.fill(sel);
            sel.addEventListener('change', function () { state.period = sel.value; if (box) box.hidden = sel.value !== 'custom'; if (onChange) onChange(); });
            if (from) from.addEventListener('change', function () { state.from = from.value; if (onChange) onChange(); });
            if (to) to.addEventListener('change', function () { state.to = to.value; if (onChange) onChange(); });
            new MutationObserver(function () { NCPeriod.fill(sel); }).observe(d.documentElement, {attributes: true, attributeFilter: ['lang']});
            return state;
        },
    };

    /* ---------------- NCPreview: the A4 print preview ----------------
     * Markup: @include('accounts.partials.print-preview') (added here by itself if a page forgets).
     * JS:     NCPreview.open(printUrl)            — a record's print page
     *         NCPreview.open(null, '<!doctype html>…') — a page made in JS (a list, a form)
     */
    var PREVIEW = '<dialog id="ncPreview" class="nc-prev nc-i18n" aria-label="A4 preview">'
        + '<div class="ptools"><strong>A4 · 210 × 297 mm</strong><button type="button" data-zoom="-1" aria-label="Zoom out">−</button><span class="zval"></span><button type="button" data-zoom="1" aria-label="Zoom in">＋</button>'
        + '<button type="button" data-fit data-ne="पाना अटाउने" data-en="Fit page">पाना अटाउने</button><button type="button" data-print data-ne="प्रिन्ट" data-en="Print">प्रिन्ट</button><button type="button" data-close data-ne="बन्द" data-en="Close">बन्द</button></div>'
        + '<div class="pinfo"><span data-ne="पाना:" data-en="Pages:">पाना:</span> <span class="pages">1</span></div>'
        + '<div class="pbody"><div class="pscale"><iframe title="Print preview"></iframe></div></div></dialog>';
    var PAGE_W = 794, PAGE_H = 1123, zoom = 1;
    function dlg() {
        var el = d.getElementById('ncPreview');
        if (!el) { d.body.insertAdjacentHTML('beforeend', PREVIEW); el = d.getElementById('ncPreview'); }
        if (!el.dataset.wired) {
            el.dataset.wired = '1';
            el.addEventListener('click', function (e) {
                var b = e.target.closest('button');
                if (!b) return;
                if (b.hasAttribute('data-zoom')) { zoom = Math.max(0.2, Math.min(2, zoom + 0.1 * Number(b.getAttribute('data-zoom')))); scale(); }
                if (b.hasAttribute('data-fit')) fit();
                if (b.hasAttribute('data-print')) { try { var f = el.querySelector('iframe'); f.contentWindow.focus(); f.contentWindow.print(); } catch (x) {} }
                if (b.hasAttribute('data-close')) el.close();
            });
        }
        return el;
    }
    function scale() {
        var el = dlg(), f = el.querySelector('iframe'), box = el.querySelector('.pscale');
        box.style.transform = 'scale(' + zoom + ')'; box.style.transformOrigin = 'top left';
        box.style.height = (f.offsetHeight * zoom) + 'px'; box.style.width = (PAGE_W * zoom) + 'px';
        el.querySelector('.zval').textContent = Math.round(zoom * 100) + '%';
    }
    function fit() { var w2 = dlg().querySelector('.pbody').clientWidth - 24; zoom = Math.max(0.2, Math.min(1, w2 / PAGE_W)); scale(); }
    w.NCPreview = {
        open: function (url, html) {
            var el = dlg(), f = el.querySelector('iframe');
            NC.paint(el);
            f.style.height = PAGE_H + 'px';
            f.onload = function () {
                try {
                    var doc = f.contentDocument, st = doc.createElement('style');
                    // The print pages' own buttons and screen frame are not part of the sheet.
                    st.textContent = '.actions{display:none!important}body{background:#fff!important}.sheet{box-shadow:none!important;margin:0 auto!important}';
                    doc.head.appendChild(st);
                    var h = Math.max(PAGE_H, doc.documentElement.scrollHeight);
                    f.style.height = h + 'px';
                    el.querySelector('.pages').textContent = Math.max(1, Math.ceil(h / PAGE_H));
                } catch (e) {}
                scale();
            };
            if (html) { f.removeAttribute('src'); f.srcdoc = html; } else { f.removeAttribute('srcdoc'); f.src = url; }
            if (!el.open) el.showModal();
            fit();
        },
        close: function () { var el = d.getElementById('ncPreview'); if (el && el.open) el.close(); },
    };

    /* ---------------- NCDrafts: the मस्यौदा fold ----------------
     * Markup: @include('accounts.partials.drafts', ['module' => 'advances']) — the fold, its data, the delete form.
     *         In the form: @include('accounts.partials.draft-button', ['module' => 'advances']) — the
     *         "मस्यौदामा राख्नुहोस्" button and the draft_module / draft_id fields.
     * JS:     NCDrafts.init({
     *             form: document.getElementById('entryForm'),   // filled by name from the draft (default open)
     *             name: d => d.data.name,                        // the line shown (default title / name / subject)
     *             onOpen: d => { … },                            // instead of the default fill
     *             onNew: () => { … },                            // "＋ नयाँ फाराम": a blank form
     *         });
     */
    w.NCDrafts = {
        init: function (cfg) {
            cfg = cfg || {};
            var root = typeof cfg.root === 'string' ? d.querySelector(cfg.root) : (cfg.root || d.querySelector('.nc-drafts'));
            if (!root) return null;
            var dataEl = root.querySelector('script[data-drafts]');
            var drafts = cfg.drafts || (dataEl ? JSON.parse(dataEl.textContent || '[]') : []);
            var search = root.querySelector('[data-drafts-search]'), list = root.querySelector('[data-drafts-list]'), add = root.querySelector('[data-drafts-new]');
            var name = cfg.name || function (x) { var v = x.data || {}; return (v.title || v.name || v.subject || v.full_name || NC.t('(नाम नभएको)', '(untitled)')) + (v.date ? ' · ' + v.date : ''); };
            var api = {
                drafts: drafts,
                paint: function () {
                    var q = (search && search.value || '').trim();
                    var shown = drafts.filter(function (x) { return !q || (w.NCSearch ? w.NCSearch.match(JSON.stringify(x.data), q) : JSON.stringify(x.data).toLowerCase().indexOf(q.toLowerCase()) >= 0); });
                    list.innerHTML = shown.map(function (x) {
                        return '<div class="draft-item"><strong>' + NC.esc(name(x)) + '</strong><div class="field-hint">' + NC.esc(NC.t('अन्तिम परिवर्तन: ', 'Last changed: ') + x.at) + (x.data && x.data.editing ? ' · ' + NC.esc(NC.t('सच्याउँदै', 'editing')) : '') + '</div>'
                            + '<div class="acts"><button type="button" class="rm" data-open-draft="' + x.id + '">' + NC.t('खोलेर पूरा गर्नुहोस्', 'Open and complete') + '</button><button type="button" class="rm" data-del-draft="' + x.id + '">' + NC.t('हटाउनुहोस्', 'Delete') + '</button></div></div>';
                    }).join('') || '<p class="field-hint">' + NC.t('मस्यौदा छैन।', 'No drafts.') + '</p>';
                    NC.paint(root);
                },
                find: function (id) { return drafts.find(function (x) { return String(x.id) === String(id); }); },
            };
            if (search) search.addEventListener('input', api.paint);
            if (add) add.addEventListener('click', function () { if (cfg.onNew) cfg.onNew(); else if (cfg.form) { cfg.form.reset(); setDraftId(cfg.form, ''); } });
            list.addEventListener('click', function (e) {
                var o = e.target.closest('[data-open-draft]'), x = e.target.closest('[data-del-draft]');
                if (o) {
                    var dr = api.find(o.getAttribute('data-open-draft'));
                    if (cfg.onOpen) cfg.onOpen(dr); else if (cfg.form) { NCDrafts.fill(cfg.form, dr.data); setDraftId(cfg.form, dr.id); cfg.form.scrollIntoView({behavior: 'smooth'}); }
                }
                if (x && confirm(NC.t('यो मस्यौदा हटाउने?', 'Delete this draft?'))) {
                    var del = root.parentNode.querySelector('form[data-drafts-delete]') || d.querySelector('form[data-drafts-delete]');
                    del.action = api.find(x.getAttribute('data-del-draft')).destroy; del.submit();
                }
            });
            new MutationObserver(api.paint).observe(d.documentElement, {attributes: true, attributeFilter: ['lang']});
            api.paint();
            return api;
        },
        /* Put a draft's values back in a form, field by field (files are never kept). */
        fill: function (form, data) {
            Object.keys(data || {}).forEach(function (k) {
                var el = form.elements.namedItem(k);
                if (!el || el.type === 'file') return;
                if (el instanceof RadioNodeList) { Array.prototype.forEach.call(el, function (r) { if (r.type === 'radio' || r.type === 'checkbox') r.checked = String(r.value) === String(data[k]); }); return; }
                if (el.type === 'checkbox') el.checked = !!data[k] && data[k] !== '0'; else el.value = data[k] === null ? '' : data[k];
                el.dispatchEvent(new Event('change', {bubbles: true}));
            });
        },
    };
    /* "मस्यौदामा राख्नुहोस्" posts to the drafts store, whatever method the form spoofs (an edit's PUT). */
    d.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-draft-save]');
        var m = b && b.form && b.form.querySelector('input[name=_method]');
        if (m) m.value = 'POST';
    }, true);
    function setDraftId(form, id) { var i = form.querySelector('input[name=draft_id]'); if (i) i.value = id; }

    /* ---------------- NC.issues: the validation summary ----------------
     * Automatic: when the browser refuses a form (required, min, pattern…), a box at the top of the
     * form lists each field — "विवरण अधुरो वा गलत छ। तल थिचेर सच्याउनुहोस्:" — each a link that opens
     * and focuses it; the fields are outlined (.nc-invalid) until changed.
     * Own checks: NC.issues(form, [{el: input, msg: 'मिति राख्नुहोस्।'}, …]); NC.issues(form, []) clears.
     */
    function fieldName(el) {
        var label = el.id ? d.querySelector('label[for="' + (w.CSS && CSS.escape ? CSS.escape(el.id) : el.id) + '"]') : null;
        var text = (label && label.textContent) || (el.closest('label') && el.closest('label').textContent) || '';
        if (!text) { var box = el.closest('.rec-field,.form-group,.field,.fields > div,[data-for]'); var l = box && box.querySelector('label'); text = l ? l.textContent : ''; }
        text = text || el.getAttribute('aria-label') || el.placeholder || el.name || NC.t('यो विवरण', 'This field');
        return text.replace(/[*:：]/g, '').replace(/\s+/g, ' ').trim().slice(0, 75);
    }
    function reveal(el) {
        for (var p = el.parentElement; p && p !== d.body; p = p.parentElement) { if (p.tagName === 'DETAILS') p.open = true; if (p.hidden) p.hidden = false; }
        var target = (el.type === 'hidden' || !el.getClientRects().length) && el.closest('[data-date]') ? el.closest('[data-date]').querySelector('input:not([type=hidden]):not([hidden])') || el : el;
        target.scrollIntoView({behavior: 'smooth', block: 'center'});
        setTimeout(function () { try { target.focus({preventScroll: true}); } catch (e) {} }, 160);
    }
    NC.issues = function (form, list) {
        var old = form.querySelector(':scope > .nc-issues');
        if (old) old.remove();
        Array.prototype.forEach.call(form.querySelectorAll('.nc-invalid'), function (el) { el.classList.remove('nc-invalid'); });
        if (!list || !list.length) return true;
        var box = d.createElement('div');
        box.className = 'nc-issues'; box.setAttribute('role', 'alert'); box.tabIndex = -1;
        var title = d.createElement('div');
        title.className = 'nc-issues-title';
        title.textContent = NC.t('विवरण अधुरो वा गलत छ। तल थिचेर सच्याउनुहोस्:', 'Some details are incomplete or incorrect. Select to correct:');
        box.appendChild(title);
        list.forEach(function (x) {
            var b = d.createElement('button');
            b.type = 'button'; b.className = 'nc-issue-link'; b.textContent = '• ' + x.msg;
            if (x.el) { x.el.classList.add('nc-invalid'); b.onclick = function () { reveal(x.el); }; }
            box.appendChild(b);
        });
        form.prepend(box);
        box.scrollIntoView({behavior: 'smooth', block: 'center'});
        try { box.focus({preventScroll: true}); } catch (e) {}
        return false;
    };
    var pending = new Set();
    d.addEventListener('invalid', function (e) {
        var form = e.target.form;
        if (!form || form.hasAttribute('data-no-summary') || !e.target.closest('main.content')) return;
        e.preventDefault();
        if (pending.has(form)) return;
        pending.add(form);
        setTimeout(function () {
            pending.delete(form);
            var items = Array.prototype.filter.call(form.elements, function (el) { return el.willValidate && !el.disabled && !el.checkValidity(); })
                .map(function (el) {
                    var n = fieldName(el);
                    return {el: el, msg: el.validity.valueMissing ? NC.t(n + ' भर्नुहोस् वा छान्नुहोस्।', 'Please complete ' + n + '.') : n + ': ' + el.validationMessage};
                });
            NC.issues(form, items);
        });
    }, true);
    d.addEventListener('input', function (e) { if (e.target.classList && e.target.classList.contains('nc-invalid')) e.target.classList.remove('nc-invalid'); }, true);

    /* ---------------- Unsaved work ----------------
     * Typing in a POST form on the page marks it unsaved; leaving the page then asks first.
     * Saving (any submit) clears it. Search boxes, filters (GET forms) and fields marked
     * data-no-dirty do not count. NC.clean() clears it from page JS (after a fetch save).
     * When another tab saves in the same register, this tab shows "अर्को ट्याबमा विवरण बदलिएको छ…".
     */
    var dirty = new Set(), TAB = Math.random().toString(36).slice(2), KEY = 'nc-changed';
    function counts(el) {
        var f = el.form;
        return f && (f.getAttribute('method') || 'get').toLowerCase() === 'post' && el.name && !el.closest('[data-no-dirty]')
            && ['search', 'hidden', 'submit', 'button'].indexOf(el.type) < 0 && !!el.closest('main.content');
    }
    function mark(e) { if (e.target && counts(e.target)) dirty.add(e.target.form); }
    d.addEventListener('input', mark, true);
    d.addEventListener('change', function (e) { if (e.isTrusted) mark(e); }, true);
    function section() { var p = location.pathname.replace(/\/+$/, ''); var m = p.match(/\/accounts\/([^\/]+)/); return m ? m[1] : p.split('/')[1] || ''; }
    function saved(form) {
        dirty.delete(form);
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        try { localStorage.setItem(KEY, JSON.stringify({section: section(), tab: TAB, at: Date.now()})); } catch (e) {}
    }
    d.addEventListener('submit', function (e) { if (!e.defaultPrevented) saved(e.target); });
    var nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () { saved(this); return nativeSubmit.apply(this, arguments); };
    NC.clean = function (form) { if (form) dirty.delete(form); else dirty.clear(); };
    NC.isDirty = function () { dirty.forEach(function (f) { if (!f.isConnected) dirty.delete(f); }); return dirty.size > 0; };
    w.addEventListener('beforeunload', function (e) { if (NC.isDirty()) { e.preventDefault(); e.returnValue = ''; } });
    w.addEventListener('storage', function (e) {
        if (e.key !== KEY || !e.newValue) return;
        var v; try { v = JSON.parse(e.newValue); } catch (x) { return; }
        if (!v || v.tab === TAB || v.section !== section()) return;
        var bar = d.getElementById('ncStale');
        if (!bar) {
            bar = d.createElement('div');
            bar.id = 'ncStale'; bar.className = 'nc-stale nc-i18n'; bar.setAttribute('role', 'status');
            bar.innerHTML = '<span data-ne="अर्को ट्याबमा विवरण बदलिएको छ। यहाँ भरेको विवरण सुरक्षित गरेर ताजा गर्नुहोस्।" data-en="Details changed in another tab. Save your work here, then refresh."></span><button type="button" data-ne="ताजा गर्नुहोस्" data-en="Refresh"></button>';
            bar.querySelector('button').onclick = function () {
                if (NC.isDirty() && !confirm(NC.t('ताजा गर्दा यहाँको सेभ नभएको विवरण हट्छ। ताजा गर्ने?', 'Refreshing discards unsaved changes in this tab. Refresh?'))) return;
                dirty.clear(); location.reload();
            };
            var main = d.querySelector('main.content') || d.body;
            main.prepend(bar);
        }
        NC.paint(bar);
    });
})(window, document);
