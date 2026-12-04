@extends('layout.master')
{{--
    स्टक व्यवस्थापन (Stock management), as in the Nepal Connect reference:
    figures, the low / out / expiring / expired alerts, four views (stock,
    movements, batches & expiry, adjustments), "count or valuation differs?"
    with the adjustment request, the records (search, filters, CSV, preview),
    requests waiting for a decision, and the decisions made.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncstock .alerts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:0 0 14px}
.ncstock .alerts button{display:flex;justify-content:space-between;align-items:center;gap:6px;background:#fff8ec;border-color:#f0d9b5;color:#7a4b0c;font-weight:600}
.ncstock .alerts button.red{background:#fff0f1;border-color:#efc2c8;color:#962938}
.ncstock .alerts button[aria-pressed=true]{outline:3px solid #741128;outline-offset:1px}
.ncstock .alerts strong{font-size:18px}
.ncstock .tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 14px}
.ncstock .tabs button{border:0;font-weight:700;padding:9px 4px}
.ncstock .tabs button[aria-current=true]{background:#741128;color:#fff}
.ncstock .action{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 14px}
.ncstock .action h2{color:#741128;font-size:18px;margin:0}
.ncstock .action p{margin:2px 0 0;color:#6c6068;font-size:14px}
.ncstock .action .primary{background:#741128;color:#fff;border-color:#741128}
.ncstock .note{color:#6c6068;font-size:13px;margin:0 0 10px}
.ncstock .tag{display:inline-block;font-size:12px;padding:2px 8px;border-radius:8px;background:#f3eef0;color:#581e2b;margin-left:4px}
.ncstock .tag.green{background:#eaf8ef;color:#287650}.ncstock .tag.amber{background:#fff4df;color:#8a5a12}.ncstock .tag.red{background:#fff0f1;color:#962938}
.ncstock details.bcard{margin-top:14px}
.ncstock details.bcard summary{cursor:pointer;color:#741128;font-weight:700}
.ncstock .req{border-top:1px solid #eadde3;padding:10px 0}
.ncstock .req p{margin:2px 0;font-size:14px;color:#5f4f57}
.ncstock .req form{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px}
.ncstock .req input{flex:1 1 200px;min-height:38px}
.ncstock .req .approve{background:#287650;border-color:#287650;color:#fff}
.ncstock-dlg{width:min(96vw,640px)}
.ncstock-dlg h2{color:#741128;font-size:20px;margin:0 0 10px}
.ncstock-dlg .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.ncstock-dlg .full{grid-column:1/-1}
.ncstock .metric button.metric-count-link{background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;text-decoration:underline dotted;min-height:0}
.ncstock .req .refs,.ncstock .archive-card .refs{margin:4px 0;font-size:13px}
.ncstock .req .refs a,.ncstock .archive-card .refs a{color:#741128}
.ncstock .req .own{color:#8a5a12;font-size:13px;margin:6px 0 0}
.ncstock-dlg .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncstock-dlg .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncstock-dlg details.nc-reference-fields{border:1px solid #eadde3;border-radius:10px;padding:8px 12px;background:#fffbfc}
.ncstock-dlg details.nc-reference-fields summary{cursor:pointer;color:#741128;font-weight:700}
.ncstock-dlg .link-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncstock-dlg .compare{background:#f7eff2;border-radius:9px;padding:9px 12px;font-size:15px}
@media(max-width:700px){.ncstock .alerts{grid-template-columns:1fr 1fr}.ncstock .tabs{grid-template-columns:1fr 1fr}.ncstock-dlg .grid{grid-template-columns:1fr}}
</style>

<div class="ncpos ncbill ncstock" id="ncstock">
    <section class="pos-intro">
        <div>
            <h1 id="pageTitle"></h1>
            <p id="pageHint"></p>
            <div class="pos-intro-date"><span id="todayChip"></span><button type="button" id="todayCalendar"></button></div>
        </div>
        <div class="top-actions">
            <select id="language" aria-label="Language" data-no-search><option value="ne">नेपाली</option><option value="en">English</option></select>
        </div>
    </section>

    <div class="wrapb">
        <div class="metrics" id="metrics"></div>
        <div class="alerts" id="alerts"></div>
        <nav class="tabs" id="tabs" aria-label="Inventory sections"></nav>

        <section class="bcard action">
            <div><h2 id="actionTitle"></h2><p id="actionHint"></p></div>
            @if ($can['request'])<button type="button" class="primary" id="newAdjustment"></button>@endif
        </section>
        @if ($errors->any())<div class="form-errors" style="margin:0 0 12px">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label id="fCatWrap"><span id="fCatLabel"></span><select id="fCat" data-no-search></select></label>
                <label id="fStateWrap"><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <div id="fPeriodWrap" style="display:contents">@include('accounts.partials.archive-period', ['id' => 'f'])</div>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <p class="note" id="listNote"></p>
            <div class="archive-results" id="results"></div>
        </section>

        <details class="bcard" id="approvalPanel" @if ($errors->has('approval') || $errors->has('note')) open @endif><summary id="approvalTitle"></summary><p class="note" id="approvalHint"></p><div id="approvalRecords"></div></details>
        <details class="bcard" id="historyPanel"><summary id="historyTitle"></summary><div id="historyRecords"></div></details>
    </div>
</div>

@if ($can['request'])
<dialog id="editor" class="ncpos-dlg ncstock-dlg">
    <form id="adjustForm" method="POST" action="{{ route('accounts.stock.adjust') }}">
        @csrf
        <h2 id="formTitle"></h2>
        <div class="grid">
            <div class="full"><label for="productSearch" id="productLabel"></label><input type="search" id="productSearch" autocomplete="off"><select id="product" name="product_id" required></select></div>
            <div><label for="kind" id="kindLabel"></label><select id="kind" name="kind" data-no-search><option value="count"></option><option value="value"></option></select></div>
            <div><label for="location" id="locationLabel"></label><select id="location" name="location" data-no-search><option value="saleable"></option><option value="damaged"></option></select></div>
            <div class="full" id="lotWrap"><label for="batch" id="batchLabel"></label><select id="batch" name="batch" data-no-search></select><p class="field-hint" id="batchHelp"></p></div>
            <div><label for="dateAd" id="dateLabel"></label><div class="rdate" id="dateBox"><input type="date" class="dp-ad" id="dateAd" aria-label="Date"><input type="text" class="dp-bs" id="dateBsInput" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="BS date"><button type="button" class="dp-mode" id="dateMode">AD</button><input type="hidden" name="date" id="date"></div><small class="field-hint" id="dateBs"></small></div>
            <div><label for="actual" id="actualLabel"></label><input type="number" min="0" step="0.001" id="actual" name="actual" required inputmode="decimal"></div>
            <div class="full compare" id="compare"></div>
            <div class="full"><label for="reason" id="reasonLabel"></label><input id="reason" name="reason" maxlength="255" required></div>
            <div class="full"><label for="note" id="noteLabel"></label><input id="note" name="note" maxlength="255"></div>
            <details class="full nc-reference-fields" id="refs">
                <summary id="refsTitle"></summary>
                @if (count($decisions))
                <div style="margin-top:10px"><label for="minuteId" id="refDecisionLabel"></label>
                    <div class="link-row"><select id="minuteId" name="minute_id"><option value=""></option>@foreach ($decisions as $o)<option value="{{ $o['id'] }}" data-print="{{ $o['print'] }}">{{ $o['label'] }}</option>@endforeach</select><button type="button" data-link-view="minuteId" id="refDecisionView"></button></div></div>
                @endif
                @if (count($agreements))
                <div style="margin-top:10px"><label for="agreementId" id="refAgreementLabel"></label>
                    <div class="link-row"><select id="agreementId" name="agreement_id"><option value=""></option>@foreach ($agreements as $o)<option value="{{ $o['id'] }}" data-print="{{ $o['print'] }}">{{ $o['label'] }}</option>@endforeach</select><button type="button" data-link-view="agreementId" id="refAgreementView"></button></div></div>
                @endif
                <div style="margin-top:10px"><label for="refNote" id="refNoteLabel"></label><textarea id="refNote" name="reference_note" maxlength="4000" rows="2"></textarea></div>
                <p class="field-hint" id="refsHint"></p>
            </details>
            <p class="field-hint full" id="adjustHelp"></p>
        </div>
        <div class="form-errors" id="formError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="formClose"></button><button type="submit" class="primary" id="formSave"></button></div>
    </form>
</dialog>
@endif
@if ($can['approve'])
<dialog id="inventoryConfirm" class="ncpos-dlg ncstock-dlg">
    <form id="decisionForm" method="POST">
        @csrf
        <h2 id="confirmTitle"></h2>
        <p id="confirmText"></p>
        <label for="reviewNote" id="reviewLabel"></label>
        <textarea id="reviewNote" name="note" maxlength="255" rows="3"></textarea>
        <div class="form-errors" id="confirmError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="confirmCancel"></button><button type="submit" class="primary" id="confirmAccept"></button></div>
    </form>
</dialog>
@endif
<dialog id="report" class="ncpos-dlg ncstock-dlg" style="width:min(96vw,900px)">
    <div id="reportContent"></div>
    <div class="dialog-actions"><button type="button" id="reportPrint"></button><button type="button" id="reportClose"></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    products: @json($products),
    moves: @json($moves),
    adjustments: @json($adjustments),
    expiryDays: @json($expiryDays),
    view: @json($view),
    can: @json($can),
    decisions: @json($decisions),
    agreements: @json($agreements),
    old: @json($oldInput ?: null),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, view = DATA.view, alertFilter = '';
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    qty = n => Number(n || 0).toLocaleString('en-IN', {maximumFractionDigits: 3}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const days = d => d ? Math.round((Date.parse(d + 'T00:00:00Z') - Date.parse(today() + 'T00:00:00Z')) / 86400000) : null;
const lotState = l => { const d = days(l.expiry); return !(l.qty > 0) || d === null ? '' : d < 0 ? 'expired' : d <= DATA.expiryDays ? 'near' : ''; };
const flags = p => ({low: p.stock > 0 && p.min > 0 && p.stock <= p.min, empty: p.stock <= 0, near: p.lots.some(l => lotState(l) === 'near'), expired: p.lots.some(l => lotState(l) === 'expired'), damaged: p.damaged > 0});
const ALERTS = {low: ['स्टक कम', 'Low stock'], empty: ['स्टक सकिएको', 'Out of stock'], near: ['म्याद नजिक', 'Expiring soon'], expired: ['म्याद सकिएको', 'Expired'], damaged: ['बिग्रेको स्टक भएका सामान', 'Products with damaged stock']};
const lotRows = () => DATA.products.flatMap(p => p.lots.length ? p.lots.map(l => ({p, ...l, identified: true})) : [{p, batch: '—', expiry: '', qty: null, invoice: '', identified: false}]);
const MOVE = {opening: ['सुरु मौज्दात', 'Opening'], purchase: ['खरिद', 'Purchase'], sale: ['बिक्री', 'Sale'], 'purchase-return': ['खरिद फिर्ता', 'Purchase return'], 'sale-return': ['बिक्री फिर्ता', 'Sales return'], 'count-adjustment': ['गन्ती समायोजन', 'Count adjustment']};
const STATE = {pending: ['स्वीकृति बाँकी', 'Pending'], approved: ['स्वीकृत', 'Approved'], rejected: ['अस्वीकृत', 'Rejected']};
const tag = (label, cls = '') => '<span class="tag ' + cls + '">' + esc(label) + '</span>';
const TABS = () => [['stock', t('मौज्दात', 'Stock')], ['movements', t('स्टक इतिहास', 'Movements')], ['lots', t('ब्याच तथा म्याद', 'Batches & expiry')], ['adjustments', t('स्टक मिलान', 'Stock adjustment')]];

/* ---------- Top, figures, alerts, tabs ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('स्टक व्यवस्थापन', 'Stock management');
    $('pageHint').textContent = t('सामानको मौज्दात, आवागमन र स्टक समायोजनको विवरण।', 'Review stock balances, movements and adjustments.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const P = DATA.products;
    $('metrics').innerHTML = [[t('स्टकमा राखिने सामान', 'Tracked products'), P.length, ''], [t('बिग्रेको स्टक भएका सामान', 'Products with damaged stock'), P.filter(p => p.damaged > 0).length, ''], [t('अनुमानित स्टक मूल्य', 'Estimated stock value'), 'रु. ' + money(P.reduce((n, p) => n + p.value, 0)), 'received']]
        .map(([l, v, c], i) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong><button type="button" class="metric-count-link" data-metric="' + i + '" aria-label="' + esc(l + ': ' + v + ' — ' + t('अभिलेख हेर्नुहोस्', 'View records')) + '">' + esc(v) + '</button></strong></div>').join('');
    $('alerts').innerHTML = [['low', 'स्टक कम', 'Low stock'], ['empty', 'स्टक सकिएको', 'Out of stock'], ['near', 'म्याद नजिक', 'Expiring soon'], ['expired', 'म्याद सकिएको', 'Expired']]
        .map(([k, ne, en2]) => '<button type="button" data-alert="' + k + '" class="' + (['empty', 'expired'].includes(k) ? 'red' : '') + '" aria-pressed="' + (alertFilter === k) + '"><span>' + t(ne, en2) + '</span><strong>' + P.filter(p => flags(p)[k]).length + '</strong></button>').join('');
    $('tabs').innerHTML = TABS().map(([k, n]) => '<button type="button" data-tab="' + k + '" aria-current="' + (view === k) + '">' + esc(n) + '</button>').join('');
    $('actionTitle').textContent = t('गन्ती वा लागत फरक छ?', 'Count or valuation differs?');
    $('actionHint').textContent = t('बिल गलत भए मूल बिल सच्याउनुहोस्। वास्तविक फरक भए कारणसहित मिलान अनुरोध गर्नुहोस्।', 'Correct an erroneous source bill. Request adjustment for a genuine count or valuation difference.');
    if ($('newAdjustment')) $('newAdjustment').textContent = t('＋ मिलान अनुरोध', '＋ Adjustment request');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
// The figures open their records: the damaged count lists the products with damaged stock.
$('metrics').onclick = e => { const b = e.target.closest('[data-metric]'); if (!b) return; view = 'stock'; alertFilter = b.dataset.metric === '1' ? 'damaged' : ''; render(); $('records').hidden = false; $('recordsToggle').scrollIntoView({behavior: 'smooth', block: 'start'}); };
$('alerts').onclick = e => { const b = e.target.closest('[data-alert]'); if (!b) return; alertFilter = alertFilter === b.dataset.alert ? '' : b.dataset.alert; if (['near', 'expired'].includes(alertFilter) && view !== 'lots' && view !== 'stock') view = 'stock'; render(); };
$('tabs').onclick = e => { const b = e.target.closest('[data-tab]'); if (b) { view = b.dataset.tab; render(); } };

/* ---------- Records ---------- */
const F = {q: '', cat: '', state: ''};
function filtered() {
    const cat = p => !F.cat || p.category === F.cat, state = p => !F.state || (F.state === 'active' ? p.active : !p.active);
    if (view === 'stock') return DATA.products.filter(p => NCSearch.match([p.name, p.code, p.unit, p.category].join(' '), F.q) && cat(p) && state(p) && (!alertFilter || flags(p)[alertFilter]));
    if (view === 'lots') return lotRows().filter(r => NCSearch.match([r.p.name, r.p.code, r.batch, r.invoice].join(' '), F.q) && cat(r.p) && state(r.p) && (!alertFilter ? true : ['low', 'empty'].includes(alertFilter) ? flags(r.p)[alertFilter] : lotState(r) === alertFilter));
    if (view === 'movements') return DATA.moves.filter(m => NCSearch.match([m.name, m.code, m.source, t(MOVE[m.type][0], MOVE[m.type][1])].join(' '), F.q) && period.test(m.date) && (!F.cat || DATA.products.find(p => p.id === m.product)?.category === F.cat));
    return DATA.adjustments.filter(a => NCSearch.match([a.number, a.name, a.code, a.reason, a.note].join(' '), F.q) && period.test(a.date));
}
function card(r) {
    if (view === 'stock') {
        const f = flags(r), badges = [[f.low, t('स्टक कम', 'Low stock'), 'amber'], [f.empty, t('स्टक सकिएको', 'Out of stock'), 'red'], [f.near, t('म्याद नजिक', 'Near expiry'), 'amber'], [f.expired, t('म्याद सकिएको', 'Expired'), 'red']].filter(([s]) => s).map(([, l, c]) => tag(l, c)).join('');
        return '<article class="archive-card"><header><strong>' + esc(r.code) + ' · ' + esc(r.name) + '</strong><span>' + badges + tag(r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.active ? 'green' : '') + '</span></header>'
            + '<small>' + esc([r.category, r.unit].filter(Boolean).join(' · ')) + '</small>'
            + '<div class="archive-metrics"><div><small>' + t('बिक्रीयोग्य स्टक', 'Saleable stock') + '</small><strong>' + qty(r.stock) + ' ' + esc(r.unit) + '</strong></div><div><small>' + t('बिग्रेको स्टक', 'Damaged stock') + '</small><strong>' + qty(r.damaged) + ' ' + esc(r.unit) + '</strong></div><div><small>' + t('अनुमानित मूल्य', 'Estimated value') + '</small><strong>' + money(r.value) + '</strong></div></div>'
            + '<footer><span class="note" style="margin:0">' + t('न्यूनतम: ', 'Minimum: ') + qty(r.min) + '</span><div><button type="button" data-moves="' + r.id + '">' + t('स्टक इतिहास', 'Movements') + '</button> <button type="button" data-lots="' + r.id + '">' + t('ब्याच', 'Batches') + '</button>' + (DATA.can.request ? ' <button type="button" data-adjust="' + r.id + '">' + t('मिलान', 'Adjust') + '</button>' : '') + '</div></footer></article>';
    }
    if (view === 'lots') {
        const s = lotState(r), d = days(r.expiry);
        return '<article class="archive-card"><header><strong>' + esc(r.p.code) + ' · ' + esc(r.batch || '—') + '</strong>' + tag(s === 'expired' ? t('म्याद सकिएको', 'Expired') : s === 'near' ? t('म्याद नजिक', 'Near expiry') : r.identified ? t('ब्याच अभिलेख', 'Lot record') : t('पहिचान बाँकी', 'Unallocated'), s === 'expired' ? 'red' : s === 'near' ? 'amber' : '') + '</header>'
            + '<h4>' + esc(r.p.name) + '</h4><small>' + t('मूल बिल: ', 'Source invoice: ') + esc(r.invoice || '—') + '</small>'
            + '<div class="archive-metrics"><div><small>' + t('बाँकी', 'Remaining') + '</small><strong>' + (r.identified ? qty(r.qty) + ' ' + esc(r.p.unit) : '—') + '</strong></div><div><small>' + t('म्याद', 'Expiry') + '</small><strong>' + esc(r.expiry ? (bsOf(r.expiry) || r.expiry) : '—') + '</strong></div><div><small>' + t('दिन', 'Days') + '</small><strong>' + (d === null ? '—' : d) + '</strong></div></div>'
            + '<footer><span class="note" style="margin:0">' + (r.identified ? '' : t('कुल सामान स्टक: ', 'Total product stock: ') + qty(r.p.stock)) + '</span><button type="button" data-moves="' + r.p.id + '">' + t('स्टक इतिहास', 'Movements') + '</button></footer></article>';
    }
    if (view === 'movements') {
        return '<article class="archive-card"><header><strong>' + esc(r.source || '—') + '</strong><small>' + esc(r.bs || t('मिति अभिलेख छैन', 'Date not recorded')) + '</small></header>'
            + '<h4>' + esc(r.name) + '</h4><small>' + esc(t(MOVE[r.type][0], MOVE[r.type][1])) + ' · ' + esc(r.code) + (r.by ? ' · ' + esc(r.by) : '') + '</small>'
            + '<div class="archive-metrics"><div><small>' + t('परिमाण परिवर्तन', 'Quantity change') + '</small><strong style="color:' + (r.qty < 0 ? '#962938' : '#287650') + '">' + (r.qty > 0 ? '+' : '') + qty(r.qty) + ' ' + esc(r.unit || '') + '</strong></div><div><small>' + t('स्थान', 'Location') + '</small><strong>' + (r.location === 'damaged' ? t('बिग्रेको', 'Damaged') : t('बिक्रीयोग्य', 'Saleable')) + '</strong></div></div></article>';
    }
    return request(r, false);
}
function request(r, controls) {
    const unit = r.kind === 'value' ? '' : ' ' + (r.unit || '');
    return '<article class="' + (controls ? 'req' : 'archive-card') + '"><header><strong>' + esc(r.number) + ' · ' + esc(r.name) + '</strong> ' + tag(t(STATE[r.status][0], STATE[r.status][1]), r.status === 'approved' ? 'green' : r.status === 'rejected' ? 'red' : 'amber') + '</header>'
        + '<p>' + esc(r.bs) + ' · ' + esc(r.code) + ' · ' + (r.kind === 'value' ? t('मूल्य समायोजन', 'Value adjustment') : t('गन्ती मिलान', 'Count adjustment')) + (r.kind === 'count' ? ' · ' + (r.location === 'damaged' ? t('बिग्रेको', 'Damaged') : t('बिक्रीयोग्य', 'Saleable')) : '') + (r.batch ? ' · ' + t('ब्याच: ', 'Batch: ') + esc(r.batch) : '') + '</p>'
        + '<p>' + t('पहिले: ', 'Before: ') + (r.kind === 'value' ? money(r.before) : qty(r.before) + unit) + ' → ' + t('प्रस्तावित: ', 'Proposed: ') + (r.kind === 'value' ? money(r.after) : qty(r.after) + unit) + ' · ' + t('फरक: ', 'Difference: ') + (r.delta > 0 ? '+' : '') + (r.kind === 'value' ? money(r.delta) + ' · ' + t('मूल्य: ', 'Worth: ') + money(r.valueDelta) : qty(r.delta) + unit) + '</p>'
        + '<p>' + t('कारण: ', 'Reason: ') + esc(r.reason) + (r.note ? ' · ' + esc(r.note) : '') + (r.by ? ' · ' + t('अनुरोध: ', 'Asked by: ') + esc(r.by) : '') + '</p>'
        + refsHtml(r)
        + (r.decidedBy ? '<p>' + t('निर्णय: ', 'Decided by: ') + esc(r.decidedBy) + '</p>' : '')
        + (r.reviewNote ? '<p>' + t('निर्णय टिप्पणी: ', 'Decision note: ') + esc(r.reviewNote) + '</p>' : '')
        + (controls && r.status === 'pending' && DATA.can.approve ? (r.byMe && !DATA.can.selfApprove
            ? '<p class="own">' + t('आफ्नै अनुरोध आफैँ स्वीकृत गर्न मिल्दैन। अर्को आधिकारिक व्यक्तिले समीक्षा गर्नुपर्छ।', 'Self approval is not allowed. Another authorised person must review it.') + '</p>'
            : '<form onsubmit="return false"><button type="button" class="approve" data-approve="' + r.id + '">' + t('स्वीकृत', 'Approve') + '</button><button type="button" data-reject="' + r.id + '">' + t('अस्वीकृत', 'Reject') + '</button></form>') : '')
        + '</article>';
}
// The decision or agreement a request points to, and its note.
function refsHtml(r) {
    const parts = [];
    if (r.minute) parts.push(t('निर्णय: ', 'Decision: ') + '<a href="' + esc(r.minute.print) + '" target="_blank" rel="noopener">' + esc(r.minute.label) + '</a>');
    if (r.agreement) parts.push(t('सम्झौता: ', 'Agreement: ') + '<a href="' + esc(r.agreement.print) + '" target="_blank" rel="noopener">' + esc(r.agreement.label) + '</a>');
    if (r.referenceNote) parts.push(t('सन्दर्भ: ', 'Reference: ') + esc(r.referenceNote));
    return parts.length ? '<p class="refs">' + parts.join(' · ') + '</p>' : '';
}
function paintRecords() {
    const label = TABS().find(([k]) => k === view)[1];
    $('recordsTitle').textContent = label + ' ' + t('अभिलेख', 'records');
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('सामान, कोड, ब्याच वा कारोबारबाट खोज्नुहोस्', 'Search item, code, batch or transaction');
    $('fCatLabel').textContent = t('वर्ग', 'Category'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fCat'), [['', t('सबै वर्ग', 'All categories')], ...[...new Set(DATA.products.map(p => p.category).filter(Boolean))].sort().map(c => [c, c])]);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')]]);
    $('fCatWrap').hidden = view === 'adjustments'; $('fStateWrap').hidden = !['stock', 'lots'].includes(view);
    $('fPeriodWrap').hidden = ['stock', 'lots'].includes(view); $('fPeriodWrap').style.display = $('fPeriodWrap').hidden ? 'none' : 'contents';
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = Object.values(F).some(Boolean) || alertFilter ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    const rows = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + rows.length + (alertFilter ? ' · ' + t(ALERTS[alertFilter][0], ALERTS[alertFilter][1]) : '');
    $('listNote').textContent = view === 'stock' ? t('मूल्य हालको प्रोडक्ट लागतबाट अनुमानित हो। फरक एकाइको मात्रा जोडेर कुल देखाइएको छैन।', 'Value is estimated from current product cost. Quantities of different units are not added together.')
        : view === 'movements' ? t('जारी बिल, फिर्ता र स्टक मिलानबाट बनेको इतिहास।', 'History from issued bills, returns and stock adjustments.')
        : view === 'lots' ? t('पहिचान भएको ब्याचको मात्र बाँकी/म्याद सूचना निश्चित हुन्छ। छुट्याउन बाँकी स्टकलाई अनुमान गरेर बाँडिएको छैन।', 'Only identified lot balances drive expiry alerts. Unallocated stock is not guessed into batches.')
        : t('अनुरोधले स्टक बदल्दैन। स्वीकृतिपछि मात्रै समायोजन लागू हुन्छ।', 'Requests do not change stock. Changes apply only after approval.');
    $('results').innerHTML = rows.map(card).join('') || '<p class="note">' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
    const pending = DATA.adjustments.filter(a => a.status === 'pending');
    $('approvalTitle').textContent = t('समायोजन अनुरोध र निर्णय', 'Adjustment requests & decisions') + ' · ' + pending.length;
    $('approvalHint').textContent = DATA.can.approve ? t('स्वीकृत गर्दा गन्ती अहिलेको स्टकसँग दाँजेर लागू हुन्छ।', 'On approval the count is set against the stock as it stands now.') : t('स्वीकृतिको अधिकार भएका व्यक्तिले मात्र निर्णय गर्न सक्छन्।', 'Only someone allowed to approve can decide.');
    $('approvalRecords').innerHTML = pending.map(a => request(a, true)).join('') || '<p class="note">' + t('अनुरोध छैन।', 'No requests.') + '</p>';
    $('historyTitle').textContent = t('समायोजन परिवर्तन इतिहास', 'Adjustment audit history');
    $('historyRecords').innerHTML = DATA.adjustments.filter(a => a.status !== 'pending').map(a => request(a, false)).join('') || '<p class="note">' + t('निर्णय इतिहास छैन।', 'No decisions yet.') + '</p>';
}
$('results').onclick = e => {
    const m = e.target.closest('[data-moves]'), l = e.target.closest('[data-lots]'), a = e.target.closest('[data-adjust]');
    const name = b => DATA.products.find(p => String(p.id) === b)?.code || '';
    if (m) { view = 'movements'; F.q = $('fq').value = name(m.dataset.moves); alertFilter = ''; render(); }
    if (l) { view = 'lots'; F.q = $('fq').value = name(l.dataset.lots); alertFilter = ''; render(); }
    if (a) openAdjustment(Number(a.dataset.adjust));
};
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
// The shared period filter (सबै मिति | आज | … | आफैँ मिति छान्ने).
const period = NCPeriod.bind('f', () => paintRecords());
for (const [id, k] of [['fCat', 'cat'], ['fState', 'state']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); alertFilter = ''; ['fq', 'fCat', 'fState'].forEach(id => $(id).value = ''); period.reset(); render(); };
function table() {
    const rows = filtered();
    if (view === 'stock') return [[t('कोड', 'Code'), t('सामान', 'Product'), t('वर्ग', 'Category'), t('बिक्रीयोग्य', 'Saleable'), t('बिग्रेको', 'Damaged'), t('एकाइ', 'Unit'), t('न्यूनतम', 'Minimum'), t('मूल्य', 'Value')], rows.map(p => [p.code, p.name, p.category || '', p.stock, p.damaged, p.unit, p.min, p.value])];
    if (view === 'lots') return [[t('कोड', 'Code'), t('सामान', 'Product'), t('ब्याच', 'Batch'), t('बाँकी', 'Remaining'), t('म्याद', 'Expiry'), t('मूल बिल', 'Source invoice')], rows.map(r => [r.p.code, r.p.name, r.batch, r.identified ? r.qty : '', r.expiry || '', r.invoice || ''])];
    if (view === 'movements') return [[t('मिति', 'Date'), t('सामान', 'Product'), t('प्रकार', 'Type'), t('परिमाण', 'Quantity'), t('स्थान', 'Location'), t('स्रोत', 'Source')], rows.map(m => [m.date, m.name, t(MOVE[m.type][0], MOVE[m.type][1]), m.qty, m.location, m.source || ''])];
    return [[t('नं.', 'No.'), t('मिति', 'Date'), t('सामान', 'Product'), t('प्रकार', 'Type'), t('पहिले', 'Before'), t('प्रस्तावित', 'Proposed'), t('फरक', 'Difference'), t('कारण', 'Reason'), t('अवस्था', 'Status')], rows.map(a => [a.number, a.date, a.name, a.kind, a.before, a.after, a.delta, a.reason, t(STATE[a.status][0], STATE[a.status][1])])];
}
$('csv').onclick = () => {
    const [head, rows] = table(), c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'stock-' + view + '-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    const [head, rows] = table();
    $('reportContent').innerHTML = '<h2 style="color:#741128">' + esc(t('स्टक व्यवस्थापन', 'Stock management') + ' — ' + TABS().find(([k]) => k === view)[1]) + '</h2><table class="lines-table" style="width:100%"><thead><tr>' + head.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows.map(r => '<tr>' + r.map(v => '<td>' + esc(typeof v === 'number' ? qty(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
    $('reportPrint').textContent = t('प्रिन्ट', 'Print'); $('reportClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('report').showModal();
};
$('reportClose').onclick = () => $('report').close();
$('reportPrint').onclick = () => { $('report').close(); NCPreview.open(null, '<!doctype html><meta charset="utf-8"><title>Stock</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}</style>' + $('reportContent').innerHTML); };

/* ---------- The adjustment request ---------- */
function openAdjustment(productId) {
    if (!DATA.can.request) return;
    $('adjustForm').reset(); $('formError').textContent = ''; $('refs').open = false;
    // Counted today: the date cannot be moved back or forward.
    $('dateAd').min = $('dateAd').max = today(); dateBox.set(today()); $('dateBs').textContent = t('वि.सं. ', 'BS ') + bsOf(today());
    paintForm(); products(productId || ''); $('editor').showModal();
}
function paintForm() {
    $('formTitle').textContent = t('स्टक मिलान अनुरोध', 'Stock adjustment request');
    $('productLabel').textContent = t('सामान *', 'Product *'); $('productSearch').placeholder = t('नाम वा कोडबाट खोज्नुहोस्', 'Search name or code');
    $('kindLabel').textContent = t('मिलानको प्रकार', 'Adjustment type'); $('kind').options[0].textContent = t('वास्तविक गन्ती मिलाउने', 'Physical count adjustment'); $('kind').options[1].textContent = t('लागत मूल्य सच्याउने', 'Cost valuation correction');
    $('locationLabel').textContent = t('स्टकको अवस्था', 'Stock condition'); $('location').options[0].textContent = t('बिक्रीयोग्य', 'Saleable'); $('location').options[1].textContent = t('बिग्रेको', 'Damaged');
    $('batchLabel').textContent = t('ब्याच / स्टकको दायरा', 'Batch / stock scope'); $('dateLabel').textContent = t('गन्ती/समायोजन मिति *', 'Count/adjustment date *');
    $('reasonLabel').textContent = t('फरक परेको स्पष्ट कारण *', 'Reason for difference *'); $('noteLabel').textContent = t('प्रमाण / गन्ती गर्ने व्यक्ति / टिप्पणी — ऐच्छिक', 'Evidence / counted by / note — optional');
    $('adjustHelp').textContent = t('अनुरोधले स्टक बदल्दैन; अर्को आधिकारिक व्यक्तिको समीक्षा र स्वीकृतिपछि मात्र लागू हुन्छ।', 'The request changes nothing until another authorised person reviews and approves it.');
    $('formClose').textContent = t('बन्द', 'Close'); $('formSave').textContent = t('अनुरोध पठाउनुहोस्', 'Send request');
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    if ($('minuteId')) { $('refDecisionLabel').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision'); $('minuteId').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —'); $('refDecisionView').textContent = t('हेर्नुहोस्', 'View'); }
    if ($('agreementId')) { $('refAgreementLabel').textContent = t('सम्झौता खोज्नुहोस्', 'Find an agreement'); $('agreementId').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —'); $('refAgreementView').textContent = t('हेर्नुहोस्', 'View'); }
    $('refNoteLabel').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Note on this reference — if any');
    $('refNote').placeholder = t('जस्तै: समिति बैठकको निर्णय नं. ३ अनुसार बिग्रेको सामान छुट्याइएको।', 'E.g. Damaged goods set aside under committee decision no. 3.');
    $('refsHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may write only the note, or leave all of this empty.');
    kindChanged();
}
function products(selected) {
    const q = $('productSearch').value, list = DATA.products.filter(p => NCSearch.match(p.name + ' ' + p.code, q));
    $('product').innerHTML = '<option value="">' + t('सामान छान्नुहोस्', 'Select product') + '</option>' + list.map(p => '<option value="' + p.id + '">' + esc(p.name + ' · ' + p.code) + '</option>').join('');
    if (list.some(p => p.id === selected)) $('product').value = selected;
    lots();
}
const current = () => DATA.products.find(p => String(p.id) === $('product').value);
function lots() {
    const p = current();
    $('batch').innerHTML = '<option value="">' + t('सबै स्टक (ब्याच नछुट्याई)', 'All stock (no batch)') + '</option>' + (p ? p.lots.map(l => '<option value="' + esc(l.batch || '') + '">' + esc((l.batch || '—') + ' · ' + (l.expiry || '—') + ' · ' + qty(l.qty)) + '</option>').join('') : '');
    $('batchHelp').textContent = p && !p.lots.length ? t('यो सामानको ब्याच अभिलेख छैन; पूरा स्टकमा मिलान हुन्छ।', 'No batch records for this product: the whole stock is adjusted.') : '';
    compare();
}
function kindChanged() {
    const value = $('kind').value === 'value';
    $('location').disabled = value; $('lotWrap').hidden = value;
    $('actualLabel').textContent = value ? t('सही लागत मूल्य प्रति एकाइ (रु.) *', 'Correct cost per unit (Rs.) *') : t('गनेको वास्तविक परिमाण *', 'Actual counted quantity *');
    $('actual').step = value ? '0.01' : '0.001';
    compare();
}
function compare() {
    const p = current(), a = $('actual').value;
    if (!p) { $('compare').textContent = t('सामान छान्नुहोस्।', 'Choose a product.'); return; }
    if ($('kind').value === 'value') {
        const d = Number(a || 0) - p.cost;
        $('compare').textContent = t('हालको औसत लागत: रु. ', 'Current average cost: Rs. ') + money(p.cost) + (a !== '' ? ' → ' + money(a) + ' · ' + t('स्टकको मूल्य फरक: रु. ', 'Stock worth changes by Rs. ') + money(d * Math.max(0, p.stock)) : '');
    } else {
        const before = $('location').value === 'damaged' ? p.damaged : p.stock, d = Number(a || 0) - before;
        $('compare').textContent = t('प्रणालीमा: ', 'In the system: ') + qty(before) + ' ' + p.unit + (a !== '' ? ' → ' + t('गनेको: ', 'counted: ') + qty(a) + ' · ' + t('फरक: ', 'difference: ') + (d > 0 ? '+' : '') + qty(d) : '');
    }
}
if (DATA.can.request) {
    $('newAdjustment').onclick = () => openAdjustment(0);
    $('productSearch').oninput = () => products(Number($('product').value));
    $('product').onchange = lots; $('kind').onchange = kindChanged; $('location').onchange = compare; $('actual').oninput = () => { compare(); $('formError').textContent = ''; };
    document.querySelectorAll('[data-link-view]').forEach(b => b.onclick = () => { const o = $(b.dataset.linkView).selectedOptions[0]; if (o && o.dataset.print) window.open(o.dataset.print, '_blank', 'noopener'); });
    $('formClose').onclick = () => $('editor').close();
    $('adjustForm').onsubmit = e => {
        const p = current(), errors = [];
        if (!p) errors.push(t('सामान छान्नुहोस्।', 'Select a product.'));
        if (p && DATA.adjustments.some(a => a.product === p.id && a.status === 'pending')) errors.push(t('यो सामानको एउटा अनुरोध स्वीकृत हुन बाँकी छ।', 'This product already has a pending request.'));
        if ($('date').value !== today()) errors.push(t('नयाँ दर्ता वा कारोबारको मिति आजकै (' + today() + ') राख्नुहोस्। म्याद र योजनाको अवधि छुट्टै हो।', 'New entries must use today\'s Nepal date (' + today() + '). Due dates and planned periods may differ.'));
        if ($('actual').value === '' || Number($('actual').value) < 0) errors.push(t('सही परिमाण / मूल्य राख्नुहोस्।', 'Enter a valid quantity / cost.'));
        if (!$('reason').value.trim()) errors.push(t('कारण राख्नुहोस्।', 'Enter the reason.'));
        if (errors.length) { e.preventDefault(); $('formError').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); return; }
        $('location').disabled = false;
    };
}

/* ---------- Count date: AD or BS (always today), posted as AD ---------- */
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dateBox = (() => {
    if (!$('dateBox')) return {set() {}};
    const ad = $('dateAd'), bs = $('dateBsInput'), mode = $('dateMode'), value = $('date');
    let m = 'AD';
    const show = () => { $('dateBs').textContent = value.value ? (m === 'AD' ? t('वि.सं. ', 'BS ') + bsOf(value.value) : t('ई.सं. ', 'AD ') + value.value) : ''; };
    const api = {set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; show(); }};
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); show(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } show(); };
    bs.onchange = bs.onblur = fromBs;
    mode.onclick = () => { m = m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD'; ad.hidden = m !== 'AD'; bs.hidden = m !== 'BS'; mode.textContent = m; show(); };
    return api;
})();

/* ---------- The authorised review: approve or reject with a decision note ---------- */
if ($('inventoryConfirm')) {
    let deciding = null;
    $('approvalRecords').onclick = e => {
        const b = e.target.closest('[data-approve],[data-reject]'); if (!b) return;
        const approve = !!b.dataset.approve, r = DATA.adjustments.find(a => String(a.id) === (b.dataset.approve || b.dataset.reject)); if (!r) return;
        deciding = {r, approve};
        $('decisionForm').action = approve ? r.approve : r.reject;
        $('confirmTitle').textContent = t('आधिकारिक व्यक्ति समीक्षा', 'Authorised review');
        $('confirmText').textContent = r.number + ' · ' + r.name + ' — ' + (approve ? t('स्वीकृत गरेपछि स्टक/लागतमा फरक लागू हुन्छ। पुराना बिल बदलिँदैनन्।', 'Approval applies the stock/cost difference. Historical invoices stay unchanged.') : t('अनुरोध अस्वीकार गर्ने? स्टक बदलिँदैन।', 'Reject this request? Stock remains unchanged.'));
        $('reviewLabel').textContent = t('निर्णय टिप्पणी *', 'Decision note *'); $('reviewNote').value = ''; $('confirmError').textContent = '';
        $('confirmCancel').textContent = t('रद्द', 'Cancel'); $('confirmAccept').textContent = t('पुष्टि गर्नुहोस्', 'Confirm');
        $('inventoryConfirm').showModal(); $('reviewNote').focus();
    };
    $('confirmCancel').onclick = () => { deciding = null; $('inventoryConfirm').close(); };
    $('decisionForm').onsubmit = e => { if (!$('reviewNote').value.trim()) { e.preventDefault(); $('confirmError').textContent = t('निर्णय टिप्पणी राख्नुहोस्।', 'Enter a decision note.'); $('reviewNote').focus(); } };
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); if (DATA.can.request) paintForm(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
if (DATA.can.request && DATA.old && DATA.old.product_id) {
    openAdjustment(Number(DATA.old.product_id));
    for (const k of ['kind', 'location', 'actual', 'reason', 'note']) if (DATA.old[k] !== undefined) $(k).value = DATA.old[k];
    for (const [k, id] of [['minute_id', 'minuteId'], ['agreement_id', 'agreementId'], ['reference_note', 'refNote']]) if ($(id) && DATA.old[k]) { $(id).value = DATA.old[k]; $('refs').open = true; }
    kindChanged(); $('formError').innerHTML = @json($errors->all()).map(e => '<div>• ' + esc(e) + '</div>').join('');
}
})();
</script>
@endpush
