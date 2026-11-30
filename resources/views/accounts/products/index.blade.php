@extends('layout.master')
{{--
    सामान / वर्ग / एकाइ (Items / categories / units), as in the Nepal
    Connect reference: figures, three tabs, search and "+ add", the records,
    and one popup per kind. Products carry SKU, barcode, unit, category, cost
    and selling price, opening stock (with batch and expiry when followed),
    low-stock level, for sale or not, active or not.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncitems .tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 14px}
.ncitems .tabs button{border:0;font-weight:700}
.ncitems .tabs button[aria-pressed=true]{background:#741128;color:#fff}
.ncitems .bar{display:grid;grid-template-columns:1fr auto;gap:10px;margin:0 0 12px}
.ncitems .bar .primary{background:#741128;color:#fff;border-color:#741128}
.ncitems .tag{display:inline-block;font-size:12px;padding:2px 8px;border-radius:8px;background:#f3eef0;color:#581e2b;margin-left:4px}
.ncitems .tag.green{background:#eaf8ef;color:#287650}.ncitems .tag.red{background:#fff0f1;color:#962938}.ncitems .tag.amber{background:#fff4df;color:#8a5a12}
.ncitems-dlg{width:min(96vw,680px);max-height:94dvh;overflow:auto}
.ncitems-dlg h2{color:#741128;font-size:20px;margin:0 0 10px}
.ncitems-dlg .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.ncitems-dlg .full{grid-column:1/-1}
.ncitems-dlg .check{display:flex;gap:8px;align-items:center;font-weight:600}
.ncitems-dlg .check input{width:auto;min-height:0}
.ncitems-dlg .box{background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px 12px}
@media(max-width:640px){.ncitems-dlg .grid{grid-template-columns:1fr}.ncitems .bar{grid-template-columns:1fr}}
</style>

<div class="ncpos ncbill ncitems" id="ncitems">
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
        <div class="tabs"><button type="button" data-tab="products" id="productsTab"></button><button type="button" data-tab="categories" id="categoriesTab"></button><button type="button" data-tab="units" id="unitsTab"></button></div>
        @if ($errors->any())<div class="form-errors" style="margin:0 0 12px">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records">
            <p class="field-hint" id="sectionHint" style="margin-top:0"></p>
            <div class="bar"><input type="search" id="search" autocomplete="off">@if ($can['create'])<button type="button" class="primary" id="add"></button>@endif</div>
            <div class="archive-filters" id="filters">
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label id="fCatWrap"><span id="fCatLabel"></span><select id="fCat" data-no-search></select></label>
                <label id="fAlertWrap"><span id="fAlertLabel"></span><select id="fAlert" data-no-search></select></label>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

@if ($can['create'] || $can['edit'])
<dialog id="productEditor" class="ncpos-dlg ncitems-dlg">
    <form id="productForm" method="POST" action="{{ route('accounts.products.store') }}">
        @csrf
        <input type="hidden" name="_method" id="pMethod" value="POST">
        <input type="hidden" name="editing" id="pEditing">
        <input type="hidden" name="sellable_sent" value="1"><input type="hidden" name="track_expiry_sent" value="1"><input type="hidden" name="active_sent" value="1">
        <h2 id="pTitle"></h2>
        <div class="grid">
            <div><label for="p-name" id="lpName"></label><input id="p-name" name="name" maxlength="255" required></div>
            <div><label for="p-sku" id="lpSku"></label><input id="p-sku" name="sku" maxlength="60"></div>
            <div class="full" id="pReasonWrap" hidden><label class="check"><input type="checkbox" id="pSpelling"><span id="lpSpelling"></span></label><input id="p-reason" name="name_reason" maxlength="255"></div>
            <div><label for="p-barcode" id="lpBarcode"></label><input id="p-barcode" name="barcode" maxlength="60"></div>
            <div><label for="p-unit" id="lpUnit"></label><select id="p-unit" name="unit" required data-no-search></select></div>
            <div><label for="p-cat" id="lpCat"></label><input id="p-cat" name="category" list="catList" maxlength="255"><datalist id="catList"></datalist></div>
            <div><label for="p-cost" id="lpCost"></label><input id="p-cost" name="cost" type="number" min="0" step="0.01" required></div>
            <div><label for="p-price" id="lpPrice"></label><input id="p-price" name="price" type="number" min="0" step="0.01"></div>
            <div><label for="p-opening" id="lpOpening"></label><input id="p-opening" name="opening" type="number" min="0" step="0.001"></div>
            <div><label for="p-min" id="lpMin"></label><input id="p-min" name="min_stock" type="number" min="0" step="0.001"></div>
            <label class="check"><input type="checkbox" name="sellable" value="1" id="p-sellable" checked><span id="lpSellable"></span></label>
            <label class="check"><input type="checkbox" name="track_expiry" value="1" id="p-expiry"><span id="lpExpiry"></span></label>
            <div class="full box grid" id="expiryFields">
                <div><label for="p-oexp" id="lpOExp"></label><input id="p-oexp" name="opening_expiry" type="date"></div>
                <div><label for="p-obatch" id="lpOBatch"></label><input id="p-obatch" name="opening_batch" maxlength="60"></div>
                <div><label for="p-alert" id="lpAlert"></label><input id="p-alert" name="expiry_alert_days" type="number" min="0" max="3650" step="1"></div>
            </div>
            <label class="check full"><input type="checkbox" name="active" value="1" id="p-active" checked><span id="lpActive"></span></label>
            <div class="full"><label for="p-desc" id="lpDesc"></label><input id="p-desc" name="description" maxlength="255"></div>
            <p class="field-hint full" id="pHelp"></p>
        </div>
        <div class="form-errors" id="pError" role="alert"></div>
        <div class="dialog-actions"><button type="button" data-close></button><button type="submit" class="primary" id="pSave"></button></div>
    </form>
</dialog>
<dialog id="catEditor" class="ncpos-dlg ncitems-dlg">
    <form id="catForm" method="POST" action="{{ route('accounts.products.categories.store') }}">
        @csrf
        <input type="hidden" name="_method" id="cMethod" value="POST">
        <input type="hidden" name="old_name" id="cOld"><input type="hidden" name="active_sent" value="1">
        <h2 id="cTitle"></h2>
        <div class="grid">
            <div class="full"><label for="c-name" id="lcName"></label><input id="c-name" name="category_name" maxlength="255" required></div>
            <label class="check full"><input type="checkbox" name="active" value="1" id="c-active" checked><span id="lcActive"></span></label>
            <div class="full"><label for="c-desc" id="lcDesc"></label><input id="c-desc" name="description" maxlength="255"></div>
        </div>
        <div class="dialog-actions"><button type="button" data-close></button><button type="submit" class="primary" id="cSave"></button></div>
    </form>
</dialog>
<dialog id="unitEditor" class="ncpos-dlg ncitems-dlg">
    <form id="unitForm" method="POST" action="{{ route('accounts.units.store') }}">
        @csrf
        <input type="hidden" name="_method" id="uMethod" value="POST"><input type="hidden" name="active_sent" value="1">
        <h2 id="uTitle"></h2>
        <div class="grid">
            <div class="full"><label for="u-name" id="luName"></label><input id="u-name" name="unit_name" maxlength="30" required></div>
            <label class="check full"><input type="checkbox" name="active" value="1" id="u-active" checked><span id="luActive"></span></label>
            <div class="full"><label for="u-desc" id="luDesc"></label><input id="u-desc" name="description" maxlength="255"></div>
        </div>
        <div class="dialog-actions"><button type="button" data-close></button><button type="submit" class="primary" id="uSave"></button></div>
    </form>
</dialog>
@endif
<dialog id="report" class="ncpos-dlg ncitems-dlg" style="width:min(96vw,900px)">
    <div id="reportContent"></div>
    <div class="dialog-actions"><button type="button" id="reportPrint"></button><button type="button" data-close></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    products: @json($products),
    categories: @json($categories),
    units: @json($units),
    unitNames: @json($unitNames),
    tab: @json($tab),
    can: @json($can),
    old: @json($oldInput ?: null),
    categoriesUpdate: @json(route('accounts.products.categories.update')),
    categoriesStore: @json(route('accounts.products.categories.store')),
    categoriesDestroy: @json(route('accounts.products.categories.destroy')),
    productsStore: @json(route('accounts.products.store')),
    unitsStore: @json(route('accounts.units.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, mode = DATA.tab, editing = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    qty = n => Number(n || 0).toLocaleString('en-IN', {maximumFractionDigits: 3}),
    key = v => String(v || '').normalize('NFC').trim().toLowerCase(),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const tag = (l, c = '') => '<span class="tag ' + c + '">' + esc(l) + '</span>';
const lowOf = p => p.min > 0 && p.stock > 0 && p.stock <= p.min;
document.querySelectorAll('dialog [data-close]').forEach(b => b.onclick = () => b.closest('dialog').close());

/* ---------- Top, figures, tabs ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('सामान / वर्ग / एकाइ', 'Items / Categories / Units');
    $('pageHint').textContent = t('खरिद र बिक्रीमा प्रयोग हुने साझा सूची।', 'Shared catalogue for purchases and sales.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const P = DATA.products;
    $('metrics').innerHTML = [[t('जम्मा सामान', 'Products'), P.length, ''], [t('बिक्रीमा उपलब्ध', 'Available for sale'), P.filter(p => p.sellable && p.active).length, 'received'], [t('जम्मा वर्ग', 'Categories'), DATA.categories.length, '']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    $('productsTab').textContent = t('सामान / प्रोडक्ट', 'Products'); $('categoriesTab').textContent = t('वर्ग / क्याटेगोरी', 'Categories'); $('unitsTab').textContent = t('एकाइ', 'Units');
    for (const b of document.querySelectorAll('.tabs [data-tab]')) b.setAttribute('aria-pressed', String(b.dataset.tab === mode));
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
document.querySelector('.tabs').onclick = e => { const b = e.target.closest('[data-tab]'); if (b) { mode = b.dataset.tab; $('search').value = ''; ['fState', 'fCat', 'fAlert'].forEach(id => $(id).value = ''); render(); history.replaceState(null, '', '?tab=' + mode); } };

/* ---------- Records ---------- */
function list() { return mode === 'products' ? DATA.products : mode === 'units' ? DATA.units : DATA.categories; }
function filtered() {
    const q = key($('search').value), s = $('fState').value, c = $('fCat').value, a = $('fAlert').value;
    return list().filter(r => NCSearch.match(key([r.name, r.code, r.barcode, r.category, r.description].join(' ')), q) && (!s || (s === 'active' ? r.active : !r.active))
        && (mode !== 'products' || ((!c || r.category === c) && (!a || (a === 'low' ? lowOf(r) : a === 'out' ? r.stock <= 0 : a === 'notsale' ? !r.sellable : a === 'below' ? r.price > 0 && r.price < r.cost : true)))));
}
function card(r) {
    if (mode === 'products') {
        return '<article class="archive-card"><header><strong>' + esc(r.name) + '</strong><small>' + esc(r.code || '') + '</small></header>'
            + '<small>' + esc([r.category, r.unit, r.barcode ? t('बारकोड: ', 'Barcode: ') + r.barcode : ''].filter(Boolean).join(' · ')) + '</small>'
            + '<div class="archive-metrics"><div><small>' + t('स्टक', 'Stock') + '</small><strong>' + qty(r.stock) + ' ' + esc(r.unit) + '</strong></div><div><small>' + t('लागत', 'Cost') + '</small><strong>' + money(r.cost) + '</strong></div><div><small>' + t('बिक्रीदर', 'Selling price') + '</small><strong>' + (r.sellable ? money(r.price) : '—') + '</strong></div></div>'
            + '<footer><span>' + tag(r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.active ? 'green' : '') + (r.sellable ? '' : tag(t('बिक्रीमा छैन', 'Not for sale'))) + (lowOf(r) ? tag(t('स्टक कम', 'Low stock'), 'amber') : '') + (r.stock <= 0 ? tag(t('स्टक सकिएको', 'Out of stock'), 'red') : '') + (r.trackExpiry ? tag(t('म्याद', 'Expiry'), '') : '') + '</span><div>'
            + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
            + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button' + (r.used ? ' disabled title="' + esc(t('बिलमा प्रयोग भएको — निष्क्रिय बनाउनुहोस्', 'On bills — make it inactive')) + '"' : '') + '>' + t('हटाउनुहोस्', 'Delete') + '</button></form>' : '')
            + '</div></footer></article>';
    }
    const id = mode === 'units' ? r.id : r.name;
    return '<article class="archive-card"><header><strong>' + esc(r.name) + '</strong>' + tag(r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.active ? 'green' : '') + '</header>'
        + '<small>' + t('प्रयोग भएका सामान: ', 'Products using this: ') + r.uses + (r.description ? ' · ' + esc(r.description) : '') + '</small>'
        + '<footer><span></span><div>' + (DATA.can.edit ? '<button type="button" data-edit="' + esc(id) + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
        + (DATA.can.delete ? (mode === 'units'
            ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button' + (r.uses ? ' disabled' : '') + '>' + t('हटाउनुहोस्', 'Delete') + '</button></form>'
            : '<form method="POST" action="' + esc(DATA.categoriesDestroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><input type="hidden" name="name" value="' + esc(r.name) + '"><button' + (r.uses ? ' disabled' : '') + '>' + t('हटाउनुहोस्', 'Delete') + '</button></form>') : '')
        + '</div></footer></article>';
}
function paintRecords() {
    $('recordsTitle').textContent = (mode === 'products' ? t('सामान अभिलेख', 'Product records') : mode === 'units' ? t('एकाइ अभिलेख', 'Unit records') : t('वर्ग अभिलेख', 'Category records')) + ' · ' + list().length;
    $('sectionHint').textContent = t('खरिद र बिक्रीमा प्रयोग हुने साझा सूची। प्रयोग भएका सामान/वर्ग हटाउन मिल्दैन; निष्क्रिय बनाउनुहोस्।', 'Shared catalogue for purchases and sales. Products and categories in use cannot be deleted; make them inactive.');
    $('search').placeholder = t('नाम वा कोड लेखेर खोज्नुहोस्', 'Search by name or code');
    if ($('add')) $('add').textContent = mode === 'products' ? t('＋ नयाँ सामान थप्नुहोस्', '＋ Add product') : mode === 'units' ? t('＋ नयाँ एकाइ थप्नुहोस्', '＋ Add unit') : t('＋ नयाँ वर्ग थप्नुहोस्', '＋ Add category');
    const fill = (el, rows) => { const v = el.value; el.innerHTML = rows.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    $('fStateLabel').textContent = t('अवस्था', 'Status'); fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')]]);
    $('fCatLabel').textContent = t('वर्ग', 'Category'); fill($('fCat'), [['', t('सबै वर्ग', 'All categories')], ...DATA.categories.map(c => [c.name, c.name])]);
    $('fAlertLabel').textContent = t('सूचना', 'Alert'); fill($('fAlert'), [['', t('सबै', 'All')], ['low', t('स्टक कम', 'Low stock')], ['out', t('स्टक सकिएको', 'Out of stock')], ['notsale', t('बिक्रीमा नभएका', 'Not for sale')], ['below', t('लागतभन्दा कम दर', 'Priced below cost')]]);
    $('fCatWrap').hidden = $('fAlertWrap').hidden = mode !== 'products';
    $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('previewAll').textContent = t('प्रिभ्यु', 'Preview');
    const rows = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + rows.length;
    $('results').innerHTML = rows.map(card).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
}
$('search').oninput = paintRecords; ['fState', 'fCat', 'fAlert'].forEach(id => $(id).onchange = paintRecords);
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
function table() {
    const rows = filtered();
    if (mode === 'products') return [['SKU', t('नाम', 'Name'), t('बारकोड', 'Barcode'), t('वर्ग', 'Category'), t('एकाइ', 'Unit'), t('लागत', 'Cost'), t('बिक्रीदर', 'Price'), t('स्टक', 'Stock'), t('न्यूनतम', 'Minimum'), t('अवस्था', 'Status')], rows.map(p => [p.code, p.name, p.barcode, p.category, p.unit, p.cost, p.price, p.stock, p.min, p.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')])];
    return [[t('नाम', 'Name'), t('प्रयोग', 'Uses'), t('अवस्था', 'Status'), t('विवरण', 'Description')], rows.map(r => [r.name, r.uses, r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.description || ''])];
}
$('csv').onclick = () => {
    const [head, rows] = table(), c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = mode + '-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    const [head, rows] = table();
    $('reportContent').innerHTML = '<h2 style="color:#741128">' + esc($('recordsTitle').textContent) + '</h2><table class="lines-table" style="width:100%"><thead><tr>' + head.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows.map(r => '<tr>' + r.map(v => '<td>' + esc(v ?? '') + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
    $('reportPrint').textContent = t('प्रिन्ट', 'Print'); $('report').querySelector('[data-close]').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('report').showModal();
};
$('reportPrint').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Catalogue</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}</style>' + $('reportContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };

/* ---------- The popups ---------- */
if ($('productForm')) {
    const closeLabels = () => document.querySelectorAll('dialog [data-close]').forEach(b => b.textContent = t('बन्द', 'Close'));
    function openProduct(p) {
        editing = p || null; const f = $('productForm'); f.reset(); $('pError').textContent = '';
        f.action = p ? p.update : DATA.productsStore; $('pMethod').value = p ? 'PUT' : 'POST'; $('pEditing').value = p ? p.id : '';
        $('p-unit').innerHTML = '<option value="">' + t('एकाइ छान्नुहोस्', 'Select unit') + '</option>' + DATA.unitNames.map(u => '<option>' + esc(u) + '</option>').join('');
        $('catList').innerHTML = DATA.categories.filter(c => c.active).map(c => '<option value="' + esc(c.name) + '">').join('');
        $('p-name').value = p ? p.name : ''; $('p-sku').value = p ? (p.code || '') : ''; $('p-barcode').value = p ? (p.barcode || '') : '';
        $('p-unit').value = p ? p.unit : ''; $('p-cat').value = p ? (p.category || '') : ''; $('p-cost').value = p ? p.cost : ''; $('p-price').value = p ? p.price : '';
        $('p-opening').value = p ? p.stock : ''; $('p-opening').readOnly = !!p; $('p-opening').name = p ? '' : 'opening';
        $('p-min').value = p ? p.min : 0; $('p-sellable').checked = p ? p.sellable : true; $('p-expiry').checked = p ? p.trackExpiry : false; $('p-active').checked = p ? p.active : true;
        $('p-oexp').value = p ? (p.openingExpiry || '') : ''; $('p-obatch').value = p ? (p.openingBatch || '') : ''; $('p-alert').value = p ? p.alertDays : 30;
        $('p-oexp').disabled = $('p-obatch').disabled = !!p; $('p-desc').value = p ? (p.description || '') : '';
        $('p-name').readOnly = !!(p && p.used); $('pReasonWrap').hidden = !(p && p.used); $('pSpelling').checked = false; $('p-reason').disabled = true;
        paintProduct(); closeLabels(); $('productEditor').showModal();
    }
    function paintProduct() {
        const p = editing;
        $('pTitle').textContent = t('सामानको विवरण', 'Product details');
        $('lpName').textContent = t('नाम *', 'Name *'); $('lpSku').textContent = t('सामान कोड / SKU — खाली छोडे स्वतः बन्छ', 'SKU — automatic if blank');
        $('lpSpelling').textContent = t('हिज्जे मात्र सच्याउने (बिलमा प्रयोग भएको सामान) — कारण:', 'Spelling correction only (product on bills) — reason:');
        $('lpBarcode').textContent = t('बारकोड — ऐच्छिक', 'Barcode — optional'); $('lpUnit').textContent = t('एकाइ *', 'Unit *'); $('lpCat').textContent = t('वर्ग *', 'Category *');
        $('lpCost').textContent = t('लागत दर *', 'Cost price *'); $('lpPrice').textContent = t('बिक्रीदर', 'Selling price');
        $('lpOpening').textContent = p ? t('हालको स्टक — अभिलेखबाट', 'Current stock — read only') : t('सफ्टवेयर सुरु गर्नुअघिको मौज्दात', 'Opening quantity');
        $('lpMin').textContent = t('न्यूनतम स्टक सूचना सीमा', 'Low-stock warning level');
        $('lpSellable').textContent = t('बिक्रीमा उपलब्ध', 'Available for sale'); $('lpExpiry').textContent = t('म्यादको हिसाब राख्ने', 'Track expiry'); $('lpActive').textContent = t('सक्रिय', 'Active');
        $('lpOExp').textContent = t('सुरु स्टकको म्याद सकिने मिति (ई.सं.)', 'Opening-stock expiry date (AD)'); $('lpOBatch').textContent = t('सुरु स्टकको ब्याच — भएमा', 'Opening batch — optional'); $('lpAlert').textContent = t('म्यादको सूचना कति दिनअघि', 'Expiry warning days');
        $('lpDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional');
        $('expiryFields').hidden = !$('p-expiry').checked;
        $('pHelp').textContent = (p ? t('स्टक यहाँबाट बदलिँदैन; स्टक मिलानबाट कारणसहित बदल्नुहोस्। ', 'Stock is not changed here; use a stock adjustment with a reason. ') : '') + (DATA.can.approve ? '' : t('लागतभन्दा कम बिक्रीदरका लागि आधिकारिक व्यक्तिको स्वीकृति चाहिन्छ।', 'Selling below cost needs the owner\'s approval.'));
        $('pSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    }
    $('p-expiry').onchange = paintProduct;
    $('pSpelling').onchange = () => { $('p-name').readOnly = !$('pSpelling').checked; $('p-reason').disabled = !$('pSpelling').checked; if ($('pSpelling').checked) $('p-reason').focus(); };
    $('productForm').onsubmit = e => {
        const errors = [], name = key($('p-name').value);
        if (!name) errors.push(t('नाम राख्नुहोस्।', 'Enter a name.'));
        if (DATA.products.some(p => (!editing || p.id !== editing.id) && key(p.name) === name)) errors.push(t('यो नाम पहिले नै छ। पुरानो अभिलेख प्रयोग गर्नुहोस् वा फरक नाम छुट्याउनुहोस्।', 'This name already exists. Use the existing record or tell the new product apart.'));
        if (!$('p-unit').value) errors.push(t('एकाइ छान्नुहोस्।', 'Select a unit.'));
        if (!$('p-cat').value.trim()) errors.push(t('वर्ग राख्नुहोस्।', 'Enter a category.'));
        const cost = Number($('p-cost').value || 0), price = Number($('p-price').value || 0);
        if ($('p-sellable').checked && price > 0 && price < cost && !DATA.can.approve) errors.push(t('लागतभन्दा कम बिक्रीदरका लागि आधिकारिक व्यक्तिको स्वीकृति आवश्यक छ।', 'Selling below cost needs the owner\'s approval.'));
        if (editing && editing.used && $('p-name').value !== editing.name && !$('p-reason').value.trim()) errors.push(t('हिज्जे सुधारको कारण राख्नुहोस्।', 'Enter the spelling-correction reason.'));
        if (errors.length) { e.preventDefault(); $('pError').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); }
    };
    function openCat(c) {
        const f = $('catForm'); f.reset(); f.action = c ? DATA.categoriesUpdate : DATA.categoriesStore; $('cMethod').value = c ? 'PUT' : 'POST'; $('cOld').value = c ? c.name : '';
        $('c-name').value = c ? c.name : ''; $('c-active').checked = c ? c.active : true; $('c-desc').value = c ? (c.description || '') : '';
        $('cTitle').textContent = t('वर्गको विवरण', 'Category details'); $('lcName').textContent = t('नाम *', 'Name *'); $('lcActive').textContent = t('सक्रिय', 'Active'); $('lcDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional'); $('cSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        closeLabels(); $('catEditor').showModal();
    }
    function openUnit(u) {
        const f = $('unitForm'); f.reset(); f.action = u ? u.update : DATA.unitsStore; $('uMethod').value = u ? 'PUT' : 'POST';
        $('u-name').value = u ? u.name : ''; $('u-active').checked = u ? u.active : true; $('u-desc').value = u ? (u.description || '') : '';
        $('uTitle').textContent = t('एकाइको विवरण', 'Unit details'); $('luName').textContent = t('नाम *', 'Name *'); $('luActive').textContent = t('सक्रिय', 'Active'); $('luDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional'); $('uSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        closeLabels(); $('unitEditor').showModal();
    }
    $('add') && ($('add').onclick = () => mode === 'products' ? openProduct(null) : mode === 'units' ? openUnit(null) : openCat(null));
    $('results').onclick = e => {
        const b = e.target.closest('[data-edit]'); if (!b) return;
        if (mode === 'products') openProduct(DATA.products.find(p => String(p.id) === b.dataset.edit));
        else if (mode === 'units') openUnit(DATA.units.find(u => String(u.id) === b.dataset.edit));
        else openCat(DATA.categories.find(c => c.name === b.dataset.edit));
    };
    if (DATA.old && DATA.old.name !== undefined && DATA.old.unit !== undefined) {
        // Back with an error: the product popup as it was sent.
        mode = 'products';
        openProduct(DATA.old.editing ? DATA.products.find(p => String(p.id) === String(DATA.old.editing)) : null);
        for (const [k, v] of Object.entries(DATA.old)) { const el = $('productForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'checkbox' && !el.disabled && typeof v === 'string') el.value = v; }
        for (const k of ['sellable', 'track_expiry', 'active']) { const el = $('productForm').elements.namedItem(k); if (el) el.checked = DATA.old[k] !== undefined; }
        if (DATA.old.name_reason) { $('pSpelling').checked = true; $('pSpelling').onchange(); $('p-reason').value = DATA.old.name_reason; }
        paintProduct(); $('pError').innerHTML = @json($errors->all()).map(e => '<div>• ' + esc(e) + '</div>').join('');
    }
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
})();
</script>
@endpush
