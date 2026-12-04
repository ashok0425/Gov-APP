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
.ncitems-dlg h3.sec{color:#741128;font-size:15px;margin:8px 0 0;padding-top:8px;border-top:1px solid #eadde3}
.ncitems-dlg h3.sec:first-child{border-top:0;padding-top:0;margin-top:0}
.ncitems-dlg .inline-select{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:6px}
.ncitems-dlg .inline-select .plus{min-width:44px;font-size:18px;font-weight:700}
.ncitems-dlg .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncitems-dlg .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncitems-dlg .field-hint{margin:4px 0 0;font-size:12.5px}
.ncitems-dlg .master-suggestions{border:1px solid #eadde3;border-radius:10px;background:#fff;padding:6px;margin-top:6px;display:grid;gap:4px}
.ncitems-dlg .master-suggestions[hidden]{display:none}
.ncitems-dlg .master-suggestions small{color:#6c6068;font-weight:700}
.ncitems-dlg .master-suggestions button{text-align:left;min-height:34px}
.ncitems-dlg #pHistory summary{cursor:pointer;color:#741128;font-weight:700}
.ncitems-dlg #pHistory p{margin:4px 0;font-size:13px}
.ncitems .metric button.metric-count-link{background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;text-decoration:underline dotted;min-height:0}
.ncitems .create-row{display:flex;justify-content:flex-end;margin:0 0 10px}
.ncitems .create-row .primary{background:#741128;color:#fff;border-color:#741128}
.ncitems .delete-lock-reason{flex-basis:100%;margin:4px 0 0;font-size:12px;color:#8a5a12;text-align:right}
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

        @if ($can['create'])<div class="create-row"><button type="button" class="primary" id="add"></button></div>@endif
        {{-- Items priced below cost wait here for the owner (आधिकारिक व्यक्ति/साहु → सामान स्वीकृति). --}}
        @include('accounts.partials.approval-requests', ['module' => 'stock'])
        {{-- The records start folded, as in the reference; an error or a chosen tab opens them. --}}
        @php $foldOpen = $errors->any() || request()->has('tab'); @endphp
        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="{{ $foldOpen ? 'true' : 'false' }}"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">{{ $foldOpen ? '👆' : '👇' }}</span></button>
        <section class="panel bcard" id="records" @unless ($foldOpen) hidden @endunless>
            <p class="field-hint" id="sectionHint" style="margin-top:0"></p>
            <div class="bar" style="grid-template-columns:1fr"><input type="search" id="search" autocomplete="off"></div>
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
    <form id="productForm" method="POST" action="{{ route('accounts.products.store') }}" novalidate>
        @csrf
        <input type="hidden" name="_method" id="pMethod" value="POST">
        <input type="hidden" name="editing" id="pEditing">
        <input type="hidden" name="sellable_sent" value="1"><input type="hidden" name="keep_stock_sent" value="1"><input type="hidden" name="track_expiry_sent" value="1"><input type="hidden" name="active_sent" value="1"><input type="hidden" name="has_opening_sent" id="pHasOpeningSent" value="1">
        <h2 id="pTitle"></h2>
        <div class="grid" id="pGrid">
            <h3 class="sec full" id="pSec1"></h3>
            <div class="full"><label for="p-name" id="lpName"></label><input id="p-name" name="name" maxlength="255" required autocomplete="off">
                <div class="master-suggestions" id="pSuggest" hidden></div>
                <div id="pNameGuard" hidden><p class="field-hint" id="pNameHelp"></p><button type="button" id="pSpellBtn"></button>
                    <div class="box" id="nameCorrectionBox" hidden style="margin-top:8px">
                        <label class="check"><input type="checkbox" name="name_spelling_only" value="1" id="pSpelling"><span id="lpSpelling"></span></label>
                        <label for="p-reason" id="lpReason"></label><input id="p-reason" name="name_reason" maxlength="255">
                        <p class="field-hint" id="pReasonHelp"></p>
                    </div>
                </div>
            </div>
            <div><label for="p-sku" id="lpSku"></label><input id="p-sku" name="sku" maxlength="60"></div>
            <div><label for="p-barcode" id="lpBarcode"></label><input id="p-barcode" name="barcode" maxlength="60"><p class="field-hint" id="hBarcode"></p></div>
            <div><label for="p-unit" id="lpUnit"></label><div class="inline-select"><select id="p-unit" name="unit" required data-no-search></select><button type="button" class="plus" data-quick="unit">＋</button></div></div>
            <div><label for="p-cat" id="lpCat"></label><div class="inline-select"><select id="p-cat" name="category" required data-no-search></select><button type="button" class="plus" data-quick="category">＋</button></div></div>
            <h3 class="sec full" id="pSec2"></h3>
            <div id="priceWrap"><label for="p-price" id="lpPrice"></label><input id="p-price" name="price" type="number" min="0" step="0.01"><p class="field-hint" id="hPrice"></p></div>
            <h3 class="sec full" id="pSec3"></h3>
            <div class="full" id="hasOpeningWrap"><label class="check"><input type="checkbox" name="has_opening" value="1" id="p-hasopening"><span id="lpHasOpening"></span></label><p class="field-hint" id="hHasOpening"></p></div>
            <div id="openingWrap"><label for="p-opening" id="lpOpening"></label><input id="p-opening" name="opening" type="number" min="0" step="0.001"><p class="field-hint" id="hOpening"></p></div>
            <div id="costWrap"><label for="p-cost" id="lpCost"></label><input id="p-cost" name="cost" type="number" min="0" step="0.01"><p class="field-hint" id="hCost"></p></div>
            <div class="full"><label class="check"><input type="checkbox" name="keep_stock" value="1" id="p-keep" checked><span id="lpKeep"></span></label><p class="field-hint" id="hKeep"></p></div>
            <div class="full"><label class="check"><input type="checkbox" name="sellable" value="1" id="p-sellable" checked><span id="lpSellable"></span></label><p class="field-hint" id="hSellable"></p></div>
            <div class="full"><label class="check"><input type="checkbox" name="track_expiry" value="1" id="p-expiry"><span id="lpExpiry"></span></label></div>
            <div class="full box grid" id="expiryFields">
                <div><label for="p-oexp-ad" id="lpOExp"></label>
                    <div class="rdate" id="oexpBox"><input type="date" class="dp-ad" id="p-oexp-ad"><input type="text" class="dp-bs" id="p-oexp-bs" hidden autocomplete="off" placeholder="२०८३-०८-०१" aria-label="BS date"><button type="button" class="dp-mode" id="p-oexp-mode" aria-label="AD / BS">AD</button><input type="hidden" name="opening_expiry" id="p-oexp"></div>
                    <p class="field-hint" id="hOExp"></p></div>
                <div><label for="p-obatch" id="lpOBatch"></label><input id="p-obatch" name="opening_batch" maxlength="60"><p class="field-hint" id="hOBatch"></p></div>
                <div><label for="p-alert" id="lpAlert"></label><input id="p-alert" name="expiry_alert_days" type="number" min="0" max="3650" step="1"><p class="field-hint" id="hAlert"></p></div>
            </div>
            <div><label for="p-min" id="lpMin"></label><input id="p-min" name="min_stock" type="number" min="0" step="0.001"><p class="field-hint" id="hMin"></p></div>
            <div class="full"><label class="check"><input type="checkbox" name="active" value="1" id="p-active" checked><span id="lpActive"></span></label><p class="field-hint" id="hActive"></p></div>
            <div class="full"><label for="p-desc" id="lpDesc"></label><input id="p-desc" name="description" maxlength="255"></div>
            <details class="full" id="pHistory" hidden><summary id="pHistoryTitle"></summary><div id="pHistoryList"></div></details>
            <p class="field-hint full" id="pHelp"></p>
        </div>
        <div class="form-errors" id="pError" role="alert"></div>
        <div class="dialog-actions"><button type="button" data-close></button><button type="submit" class="primary" id="pSave"></button></div>
    </form>
</dialog>
<dialog id="quickMaster" class="ncpos-dlg ncitems-dlg" style="width:min(96vw,440px)">
    <form id="quickMasterForm" novalidate>
        <h2 id="quickMasterTitle"></h2>
        <label for="quickMasterName" id="quickMasterLabel"></label><input id="quickMasterName" autocomplete="off" maxlength="255">
        <div class="master-suggestions" id="quickSuggest" hidden></div>
        <div class="form-errors" id="quickMasterError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="quickMasterClose"></button><button type="submit" class="primary" id="quickMasterSave"></button></div>
    </form>
</dialog>
<dialog id="masterExistingPrompt" class="ncpos-dlg ncitems-dlg" style="width:min(96vw,460px)" aria-labelledby="masterExistingPromptTitle">
    <h2 id="masterExistingPromptTitle"></h2><p id="masterExistingPromptText"></p>
    <div class="dialog-actions"><button type="button" id="masterExistingStay"></button><button type="button" class="primary" id="masterExistingOpen"></button></div>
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
<dialog id="masterConfirm" class="ncpos-dlg ncitems-dlg" style="width:min(96vw,460px)" aria-labelledby="masterConfirmTitle">
    <h2 id="masterConfirmTitle"></h2><p id="masterConfirmText"></p>
    <div class="dialog-actions"><button type="button" id="masterConfirmCancel"></button><button type="button" class="primary" id="masterConfirmAccept"></button></div>
</dialog>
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
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const tag = (l, c = '') => '<span class="tag ' + c + '">' + esc(l) + '</span>';
const lowOf = p => p.keepStock && p.min > 0 && p.stock > 0 && p.stock <= p.min;
document.querySelectorAll('dialog [data-close]').forEach(b => b.onclick = () => b.closest('dialog').close());

/* ---------- Top, figures, tabs ---------- */
let showBS = false, summaryFilter = '';
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('सामान / वर्ग / एकाइ', 'Items / Categories / Units');
    $('pageHint').textContent = t('सामान, वर्ग र एकाइ दर्ता तथा व्यवस्थापन।', 'Register and manage items, categories and units.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const P = DATA.products;
    // Each figure opens its records: all products, those for sale, the categories.
    $('metrics').innerHTML = [[t('जम्मा सामान', 'Products'), P.length, ''], [t('बिक्रीमा उपलब्ध', 'Available for sale'), P.filter(p => p.sellable && p.active).length, 'received'], [t('जम्मा वर्ग', 'Categories'), DATA.categories.length, '']]
        .map(([l, v, c], i) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong><button type="button" class="metric-count-link" data-metric="' + i + '" aria-label="' + esc(l + ': ' + v + ' — ' + t('अभिलेख हेर्नुहोस्', 'View records')) + '">' + esc(v) + '</button></strong></div>').join('');
    $('productsTab').textContent = t('सामान / प्रोडक्ट', 'Products'); $('categoriesTab').textContent = t('वर्ग / क्याटेगोरी', 'Categories'); $('unitsTab').textContent = t('एकाइ', 'Units');
    for (const b of document.querySelectorAll('.tabs [data-tab]')) b.setAttribute('aria-pressed', String(b.dataset.tab === mode));
}
$('todayCalendar').onclick = () => { showBS = !showBS; render(); };
function clearFilters() { $('search').value = ''; ['fState', 'fCat', 'fAlert'].forEach(id => $(id).value = ''); }
document.querySelector('.tabs').onclick = e => { const b = e.target.closest('[data-tab]'); if (b) { mode = b.dataset.tab; summaryFilter = ''; clearFilters(); render(); history.replaceState(null, '', '?tab=' + mode); } };
function openRecords() { $('records').hidden = false; $('recordsToggle').setAttribute('aria-expanded', 'true'); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = '👆'; }
$('metrics').onclick = e => {
    const b = e.target.closest('[data-metric]'); if (!b) return;
    mode = b.dataset.metric === '2' ? 'categories' : 'products'; summaryFilter = b.dataset.metric === '1' ? 'sellable' : ''; clearFilters();
    render(); openRecords(); history.replaceState(null, '', '?tab=' + mode); $('recordsToggle').scrollIntoView({behavior: 'smooth', block: 'start'});
};

/* ---------- Records ---------- */
function list() { return mode === 'products' ? DATA.products : mode === 'units' ? DATA.units : DATA.categories; }
function filtered() {
    const q = key($('search').value), s = $('fState').value, c = $('fCat').value, a = $('fAlert').value;
    return list().filter(r => NCSearch.match(key([r.name, r.code, r.barcode, r.category, r.description].join(' ')), q) && (!s || (s === 'active' ? r.active : !r.active))
        && (mode !== 'products' || ((!summaryFilter || (r.sellable && r.active)) && (!c || r.category === c) && (!a || (a === 'low' ? lowOf(r) : a === 'out' ? r.keepStock && r.stock <= 0 : a === 'notsale' ? !r.sellable : a === 'notstock' ? !r.keepStock : a === 'below' ? r.price > 0 && r.price < r.cost : true)))));
}
const IN_USE = () => t('प्रयोगमा छ—हटाउन मिल्दैन। निष्क्रिय बनाउन सक्नुहुन्छ।', 'In use: cannot delete. You can mark it inactive.');
function deleteForm(action, label, locked, extra = '') {
    return '<form method="POST" action="' + esc(action) + '" style="display:inline" data-confirm-delete="' + esc(label) + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">' + extra
        + '<button' + (locked ? ' disabled aria-disabled="true" title="' + esc(IN_USE()) + '"' : '') + '>' + t('हटाउनुहोस्', 'Delete') + '</button></form>';
}
const shown = d => d ? (showBS ? bsOf(d) || d : d) : '';
function card(r) {
    const state = tag(r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.active ? 'green' : '');
    if (mode === 'products') {
        return '<article class="archive-card"><header><strong>' + esc(r.code || '') + '</strong><small>' + esc(shown(r.date)) + '</small></header>'
            + '<h4 style="margin:2px 0">' + esc(r.name) + '</h4>'
            + '<small>' + esc([r.category, r.unit, r.barcode ? t('बारकोड: ', 'Barcode: ') + r.barcode : ''].filter(Boolean).join(' · ')) + '</small>'
            + '<div class="archive-metrics"><div><small>' + t('स्टक', 'Stock') + '</small><strong>' + (r.keepStock ? qty(r.stock) + ' ' + esc(r.unit) : '—') + '</strong></div><div><small>' + t('लागत दर', 'Cost price') + '</small><strong>' + money(r.cost) + '</strong></div><div><small>' + t('बिक्रीदर', 'Selling price') + '</small><strong>' + (r.sellable ? money(r.price) : '—') + '</strong></div></div>'
            + '<footer style="flex-wrap:wrap"><span>' + state + (r.sellable ? '' : tag(t('बिक्रीमा छैन', 'Not for sale'))) + (r.keepStock ? '' : tag(t('स्टकमा नराखिने', 'Not kept in stock'))) + (lowOf(r) ? tag(t('स्टक कम', 'Low stock'), 'amber') : '') + (r.keepStock && r.stock <= 0 ? tag(t('स्टक सकिएको', 'Out of stock'), 'red') : '') + (r.trackExpiry ? tag(t('म्याद', 'Expiry'), '') : '') + '</span><div>'
            + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
            + (DATA.can.delete ? deleteForm(r.destroy, r.name, r.locked) : '')
            + '</div>' + (DATA.can.delete && r.locked ? '<p class="delete-lock-reason">' + esc(IN_USE()) + '</p>' : '') + '</footer></article>';
    }
    const id = mode === 'units' ? r.id : r.name, locked = r.uses > 0 || !!r.billed;
    return '<article class="archive-card"><header><strong>' + esc(r.code || '') + '</strong><small>' + esc(shown(r.date)) + '</small></header>'
        + '<h4 style="margin:2px 0">' + esc(r.name) + ' ' + state + '</h4>'
        + '<small>' + t('प्रयोग भएका सामान: ', 'Products using this: ') + r.uses + (r.description ? ' · ' + esc(r.description) : '') + '</small>'
        + '<footer style="flex-wrap:wrap"><span></span><div>' + (DATA.can.edit ? '<button type="button" data-edit="' + esc(id) + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
        + (DATA.can.delete ? (mode === 'units' ? deleteForm(r.destroy, r.name, locked) : deleteForm(DATA.categoriesDestroy, r.name, locked, '<input type="hidden" name="name" value="' + esc(r.name) + '">')) : '')
        + '</div>' + (DATA.can.delete && locked ? '<p class="delete-lock-reason">' + esc(IN_USE()) + '</p>' : '') + '</footer></article>';
}
function paintRecords() {
    $('recordsTitle').textContent = (mode === 'products' ? t('सामान अभिलेख', 'Product records') : mode === 'units' ? t('एकाइ अभिलेख', 'Unit records') : t('वर्ग अभिलेख', 'Category records')) + ' · ' + list().length;
    $('sectionHint').textContent = t('खरिद र बिक्रीमा प्रयोग हुने साझा सूची। प्रयोग भएका सामान/वर्ग हटाउन मिल्दैन; निष्क्रिय बनाउनुहोस्।', 'Shared catalogue for purchases and sales. Products and categories in use cannot be deleted; make them inactive.');
    $('search').placeholder = t('नाम वा कोड लेखेर खोज्नुहोस्', 'Search by name or code');
    if ($('add')) $('add').textContent = mode === 'products' ? t('＋ नयाँ सामान थप्नुहोस्', '＋ Add product') : mode === 'units' ? t('＋ नयाँ एकाइ थप्नुहोस्', '＋ Add unit') : t('＋ नयाँ वर्ग थप्नुहोस्', '＋ Add category');
    const fill = (el, rows) => { const v = el.value; el.innerHTML = rows.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    $('fStateLabel').textContent = t('अवस्था', 'Status'); fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')]]);
    $('fCatLabel').textContent = t('वर्ग', 'Category'); fill($('fCat'), [['', t('सबै वर्ग', 'All categories')], ...DATA.categories.map(c => [c.name, c.name])]);
    $('fAlertLabel').textContent = t('सूचना', 'Alert'); fill($('fAlert'), [['', t('सबै', 'All')], ['low', t('स्टक कम', 'Low stock')], ['out', t('स्टक सकिएको', 'Out of stock')], ['notsale', t('बिक्रीमा नभएका', 'Not for sale')], ['notstock', t('स्टकमा नराखिने', 'Not kept in stock')], ['below', t('लागतभन्दा कम दर', 'Priced below cost')]]);
    $('fCatWrap').hidden = $('fAlertWrap').hidden = mode !== 'products';
    $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('previewAll').textContent = t('प्रिभ्यु', 'Preview');
    const rows = filtered();
    $('count').textContent = (summaryFilter ? t('बिक्रीमा उपलब्ध अभिलेख: ', 'Available-for-sale records: ') : t('अभिलेख: ', 'Records: ')) + rows.length;
    $('results').innerHTML = rows.map(card).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
}
$('search').oninput = paintRecords; ['fState', 'fCat', 'fAlert'].forEach(id => $(id).onchange = paintRecords);
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
function table() {
    const rows = filtered();
    if (mode === 'products') return [['SKU', t('नाम', 'Name'), t('बारकोड', 'Barcode'), t('वर्ग', 'Category'), t('एकाइ', 'Unit'), t('लागत', 'Cost'), t('बिक्रीदर', 'Price'), t('स्टक', 'Stock'), t('न्यूनतम', 'Minimum'), t('अवस्था', 'Status')], rows.map(p => [p.code, p.name, p.barcode, p.category, p.unit, p.cost, p.price, p.keepStock ? p.stock : '—', p.min, p.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')])];
    return [[t('कोड', 'Code'), t('नाम', 'Name'), t('प्रयोग भएका सामान', 'Products using this'), t('अवस्था', 'Status'), t('विवरण', 'Description')], rows.map(r => [r.code, r.name, r.uses, r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'), r.description || ''])];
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
$('reportPrint').onclick = () => { $('report').close(); NCPreview.open(null, '<!doctype html><meta charset="utf-8"><title>Catalogue</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}</style>' + $('reportContent').innerHTML); };

/* ---------- Confirmations: delete, unit spelling correction ---------- */
let confirmResolve = null;
function masterConfirm(message, deleting) {
    if (confirmResolve) return Promise.resolve(false);
    return new Promise(resolve => {
        confirmResolve = resolve;
        $('masterConfirmTitle').textContent = deleting ? t('अभिलेख हटाउने?', 'Delete record?') : t('सुधार पुष्टि गर्नुहोस्', 'Confirm correction');
        $('masterConfirmText').textContent = message + (deleting ? t(' हटाएपछि यो अभिलेख सूचीबाट हट्नेछ।', ' This record will be removed from the list.') : '');
        $('masterConfirmCancel').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('masterConfirmAccept').textContent = deleting ? t('हटाउनुहोस्', 'Delete') : t('पुष्टि गर्नुहोस्', 'Confirm');
        $('masterConfirm').showModal(); $('masterConfirmCancel').focus();
    });
}
function finishConfirm(value) { const r = confirmResolve; confirmResolve = null; $('masterConfirm').close(); r?.(value); }
$('masterConfirmCancel').onclick = () => finishConfirm(false); $('masterConfirmAccept').onclick = () => finishConfirm(true);
$('masterConfirm').addEventListener('cancel', e => { e.preventDefault(); finishConfirm(false); });
$('results').addEventListener('submit', async e => {
    const f = e.target.closest('[data-confirm-delete]'); if (!f || f.dataset.confirmed) return;
    e.preventDefault();
    const what = mode === 'products' ? t('यो सामान हटाउने?', 'Delete this product?') : mode === 'units' ? t('यो एकाइ हटाउने?', 'Delete this unit?') : t('यो वर्ग हटाउने?', 'Delete this category?');
    if (await masterConfirm(what + ' — ' + f.dataset.confirmDelete + '.', true)) { f.dataset.confirmed = '1'; f.submit(); }
});

/* ---------- Similar names already registered ---------- */
function rankOf(name, q) { return q && q.trim() ? NCSearch.rank(name, q) : Infinity; }
function suggest(box, q, rows, label, pick) {
    const matches = rows.map(r => ({r, rank: rankOf(r.name, q)})).filter(v => Number.isFinite(v.rank)).sort((a, b) => a.rank - b.rank || String(a.r.name).localeCompare(String(b.r.name))).slice(0, 5);
    box.hidden = !matches.length; box.innerHTML = '';
    if (!matches.length) return;
    const title = document.createElement('small'); title.textContent = t('पहिले दर्ता भएका मिल्दोजुल्दा नाम', 'Similar existing names'); box.append(title);
    for (const {r} of matches) { const b = document.createElement('button'); b.type = 'button'; b.textContent = label(r); b.onclick = () => pick(r); box.append(b); }
}
let existingAction = null;
function openExistingPrompt(action) {
    existingAction = action;
    $('masterExistingPromptTitle').textContent = t('पुरानो अभिलेख खोल्ने?', 'Open existing record?');
    $('masterExistingPromptText').textContent = t('अहिले लेख्दै गरेको विवरण सुरक्षित भएको छैन। पुरानो अभिलेख खोल्दा यो विवरण छोडिनेछ।', 'Your current entries have not been saved. Opening the existing record will discard these entries.');
    $('masterExistingStay').textContent = t('यहीँ रहनुहोस्', 'Stay here'); $('masterExistingOpen').textContent = t('पुरानो अभिलेख खोल्नुहोस्', 'Open existing record');
    $('masterExistingPrompt').showModal(); $('masterExistingStay').focus();
}
$('masterExistingStay').onclick = () => { existingAction = null; $('masterExistingPrompt').close(); };
$('masterExistingOpen').onclick = () => { const a = existingAction; existingAction = null; $('masterExistingPrompt').close(); a?.(); };

/* ---------- The popups ---------- */
if ($('productForm')) {
    const closeLabels = () => document.querySelectorAll('dialog [data-close]').forEach(b => b.textContent = t('बन्द गर्नुहोस्', 'Close'));
    // Opening-stock expiry: AD or BS, posted as AD.
    const oexp = (() => {
        const ad = $('p-oexp-ad'), bs = $('p-oexp-bs'), btn = $('p-oexp-mode'), value = $('p-oexp'); let m = 'AD';
        ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); };
        const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } else $('pError').textContent = t('सही नेपाली मिति राख्नुहोस्: वर्ष-महिना-दिन।', 'Enter a valid BS date: YYYY-MM-DD.'); };
        bs.onchange = bs.onblur = fromBs;
        btn.onclick = () => { m = m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD'; ad.hidden = m !== 'AD'; bs.hidden = m !== 'BS'; btn.textContent = m; };
        return {set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; }, disable(x) { ad.disabled = bs.disabled = btn.disabled = value.disabled = x; }};
    })();
    const extraUnits = [], extraCats = [];
    function fillSelects(p) {
        const units = [...new Set([...(DATA.units.length ? DATA.units.filter(u => u.active || (p && u.name === p.unit)).map(u => u.name) : DATA.unitNames), ...extraUnits])];
        if (p && p.unit && !units.includes(p.unit)) units.push(p.unit);
        $('p-unit').innerHTML = '<option value="">' + t('एकाइ छान्नुहोस्', 'Select unit') + '</option>' + units.map(u => '<option>' + esc(u) + '</option>').join('');
        const cats = [...new Set([...DATA.categories.filter(c => c.active || (p && c.name === p.category)).map(c => c.name), ...extraCats])];
        if (p && p.category && !cats.includes(p.category)) cats.push(p.category);
        $('p-cat').innerHTML = '<option value="">' + t('वर्ग छान्नुहोस्', 'Select category') + '</option>' + cats.map(c => '<option>' + esc(c) + '</option>').join('');
    }
    function openProduct(p) {
        editing = p || null; const f = $('productForm'); f.reset(); $('pError').textContent = ''; $('pSuggest').hidden = true;
        f.action = p ? p.update : DATA.productsStore; $('pMethod').value = p ? 'PUT' : 'POST'; $('pEditing').value = p ? p.id : '';
        fillSelects(p);
        $('p-name').value = p ? p.name : ''; $('p-sku').value = p ? (p.code || '') : ''; $('p-sku').readOnly = !!p; $('p-barcode').value = p ? (p.barcode || '') : '';
        $('p-unit').value = p ? p.unit : ''; $('p-cat').value = p ? (p.category || '') : ''; $('p-cost').value = p ? p.cost : ''; $('p-price').value = p && p.price ? p.price : '';
        $('p-opening').value = p ? p.stock : ''; $('p-opening').name = p ? '' : 'opening';
        $('p-min').value = p ? p.min : 0; $('p-keep').checked = p ? p.keepStock : true; $('p-sellable').checked = p ? p.sellable : true; $('p-expiry').checked = p ? p.trackExpiry : false; $('p-active').checked = p ? p.active : true;
        $('p-hasopening').checked = false; $('pHasOpeningSent').disabled = !!p;
        oexp.set(p ? (p.openingExpiry || '') : ''); $('p-obatch').value = p ? (p.openingBatch || '') : ''; $('p-alert').value = p ? p.alertDays : 30;
        $('p-desc').value = p ? (p.description || '') : '';
        // A name kept once it holds stock, had opening stock or is on bills.
        const guarded = !!(p && p.protected);
        $('p-name').readOnly = guarded; $('pNameGuard').hidden = !guarded; $('nameCorrectionBox').hidden = true; $('pSpelling').checked = false; $('p-reason').value = '';
        // The cost: the opening stock's cost on a new product (section 3), read only once saved (section 2).
        if (p) $('priceWrap').before($('costWrap')); else $('openingWrap').after($('costWrap'));
        $('p-cost').readOnly = !!p; $('p-cost').name = p ? '' : 'cost';
        paintProduct(); sync(); closeLabels(); $('productEditor').showModal();
    }
    function sync() {
        const p = editing, stock = $('p-keep').checked, sell = $('p-sellable').checked, opening = $('p-hasopening').checked;
        $('p-price').disabled = !sell;
        $('hasOpeningWrap').hidden = !!p; $('p-hasopening').disabled = !stock;
        if (!p) {
            const show = stock && opening;
            $('openingWrap').hidden = $('costWrap').hidden = !show; $('p-opening').disabled = $('p-cost').disabled = !show;
            $('p-opening').required = $('p-cost').required = show; $('p-opening').min = show ? '0.001' : '0';
            if (!show) { $('p-opening').value = ''; $('p-cost').value = ''; }
        } else {
            $('openingWrap').hidden = !p.keepStock; $('p-opening').disabled = true; $('costWrap').hidden = false; $('p-cost').disabled = false;
        }
        $('p-expiry').disabled = !stock; if (!stock) $('p-expiry').checked = false;
        $('expiryFields').hidden = !(stock && $('p-expiry').checked);
        oexp.disable(!!p || !(opening && stock)); $('p-obatch').disabled = !!p || !(opening && stock);
        $('hKeep').textContent = stock ? t('परिमाणको हिसाब राखिन्छ। खरिदले बढ्छ र बिक्री वा निकासले घट्छ।', 'Quantity is tracked: purchases increase it; sales or issues decrease it.') : t('यो सामानको स्टक परिमाणको हिसाब राखिँदैन।', 'Stock quantity is not tracked for this product.');
        $('hSellable').textContent = sell ? t('सक्रिय भए बिक्रीमा सामान छान्ने सूचीमा देखिन्छ।', 'When active, this product appears in sales selections.') : t('बिक्रीको सूचीमा देखिँदैन। खरिदमा प्रयोग गर्न मिल्छ।', 'Hidden from sales selections; it can still be used in purchases.');
        $('hActive').textContent = $('p-active').checked ? t('टिक छ: नयाँ विवरण छान्ने सूचीमा उपलब्ध हुन्छ।', 'Checked: available in new selection lists.') : t('टिक छैन: नयाँ विवरण छान्दा लुक्छ। पुराना कारोबार र अभिलेख यथावत् रहन्छन्।', 'Unchecked: hidden from new selections. Existing transactions and records remain.');
    }
    function paintProduct() {
        const p = editing;
        $('pTitle').textContent = t('सामानको विवरण', 'Product details');
        $('pSec1').textContent = t('१. सामानको विवरण', '1. Product details'); $('pSec2').textContent = t('२. बिक्रीदर — ऐच्छिक', '2. Selling price — optional'); $('pSec3').textContent = t('३. स्टक र बिक्री विकल्प', '3. Stock and sale options');
        $('lpName').textContent = t('नाम *', 'Name *'); $('lpSku').textContent = t('सामान कोड / SKU — खाली छोडे स्वतः बन्छ', 'SKU — automatic if blank');
        $('pNameHelp').textContent = t('स्टक वा कारोबार भएको सामानको नाम सिधै बदल्न मिल्दैन। फरक सामानका लागि नयाँ सामान बनाउनुहोस्।', 'A product with stock or transactions cannot be renamed directly. Create a new product for a different item.');
        $('pSpellBtn').textContent = t('हिज्जे मात्र सच्याउनुहोस्', 'Correct spelling only');
        $('lpSpelling').textContent = t('यो उही सामानको हिज्जे सुधार मात्र हो।', 'This is only a spelling correction for the same product.');
        $('lpReason').textContent = t('सुधारको कारण *', 'Correction reason *'); $('pReasonHelp').textContent = t('पुराना बिलको नाम र विवरण बदलिँदैन।', 'Names and details on existing invoices remain unchanged.');
        $('lpBarcode').textContent = t('बारकोड — ऐच्छिक', 'Barcode — optional'); $('hBarcode').textContent = t('प्याकेटको बारकोड अङ्क राख्न सक्नुहुन्छ। नभए खाली छोड्नुहोस्।', 'Enter the printed barcode if available; otherwise leave blank.');
        $('lpUnit').textContent = t('एकाइ *', 'Unit *'); $('lpCat').textContent = t('वर्ग *', 'Category *');
        document.querySelector('[data-quick="unit"]').setAttribute('aria-label', t('नयाँ एकाइ थप्नुहोस्', 'Add unit')); document.querySelector('[data-quick="category"]').setAttribute('aria-label', t('नयाँ वर्ग थप्नुहोस्', 'Add category'));
        $('lpCost').textContent = p ? t('अभिलेखको लागत दर — हेर्न मात्र', 'Recorded cost — read only') : t('सुरु मौज्दातको प्रतिएकाइ लागत *', 'Opening-stock cost per unit *');
        $('hCost').textContent = p ? t('लागत र मौज्दात खरिद वा कारणसहित स्टक समायोजनबाट बदलिन्छ।', 'Update cost and stock through purchases or a reasoned inventory adjustment.') : t('यही सुरु मौज्दात किन्दाको प्रतिएकाइ लागत राख्नुहोस्। यो नयाँ खरिदको दर होइन।', 'Enter the per-unit cost of this opening stock, not a new purchase price.');
        $('lpPrice').textContent = t('बिक्रीदर — पछि पनि तोक्न मिल्छ', 'Selling price — can be set later');
        $('hPrice').textContent = t('अहिले खाली छोड्न मिल्छ। बिक्री गर्नुअघि दर तोक्नुहोस्; खाली दर शून्यमा बिक्री गर्ने अनुमति होइन।', 'Leave blank for now. Set a price before selling; a missing price does not permit a zero-price sale.');
        $('lpHasOpening').textContent = t('सफ्टवेयर सुरु गर्नुअघि सामान थियो', 'I held stock before starting this software');
        $('hHasOpening').textContent = t('पहिल्यै बाँकी सामान भए मात्र टिक गर्नुहोस्। नयाँ खरिद खरिद बिलमा राख्नुहोस्।', 'Check only for stock already held. Record new purchases in purchase invoices.');
        $('lpOpening').textContent = p ? t('हालको स्टक — अभिलेखबाट', 'Current stock — read only') : t('सफ्टवेयर सुरु गर्नुअघिको मौज्दात', 'Opening quantity');
        $('hOpening').textContent = p ? t('स्टक यहाँबाट बदलिँदैन; स्टक मिलानबाट कारणसहित बदल्नुहोस्।', 'Stock is not changed here; use a stock adjustment with a reason.') : t('यो सफ्टवेयर चलाउन सुरु गर्नुअघि बाँकी रहेको सामानको परिमाण राख्नुहोस्। थिएन भने ० राख्नुहोस्। नयाँ खरिद खरिद बिलमा राख्नुहोस्।', 'Enter stock held before using this software, or 0 if none. Record new purchases in Purchase.');
        $('lpKeep').textContent = t('स्टकमा राख्ने', 'Track stock');
        $('lpSellable').textContent = t('बिक्रीमा उपलब्ध', 'Available for sale'); $('lpExpiry').textContent = t('म्यादको हिसाब राख्ने', 'Track expiry'); $('lpActive').textContent = t('सक्रिय', 'Active');
        $('lpOExp').textContent = t('सुरु स्टकको म्याद सकिने मिति', 'Opening-stock expiry date');
        $('hOExp').textContent = t('सफ्टवेयर सुरु गर्नुअघि बाँकी रहेको सामानको प्याकेटको म्याद राख्नुहोस्। नयाँ खरिदको म्याद खरिद बिलमा राख्नुहोस्।', 'Enter the expiry printed on stock held before starting this software. Enter new purchase expiry dates in the purchase invoice.');
        $('lpOBatch').textContent = t('सुरु स्टकको ब्याच — भएमा', 'Opening batch — optional');
        $('hOBatch').textContent = t('एउटै पटक उत्पादन भएको सामान छुट्याउने नम्बर हो; प्याकेटमा भए मात्र राख्नुहोस्। फरक ब्याच वा म्यादको विवरण छुट्टाछुट्टै राख्नुहोस्।', 'A batch identifies one production lot; enter it only if printed. Record different batches or expiry dates separately.');
        $('lpAlert').textContent = t('म्यादको सूचना कति दिनअघि', 'Expiry warning days'); $('hAlert').textContent = t('जस्तै ३० राख्दा म्याद सकिन ३० दिन बाँकी हुँदा सूचना दिने सीमा हुन्छ।', 'For example, 30 sets the warning threshold to 30 days before expiry.');
        $('lpMin').textContent = t('न्यूनतम स्टक सूचना सीमा', 'Low-stock warning level'); $('hMin').textContent = t('जस्तै ५ राख्दा स्टक ५ वा कम हुँदा सूचना दिने सीमा हुन्छ।', 'For example, 5 is the warning threshold when stock is 5 or less.');
        $('lpDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional');
        $('pHelp').textContent = DATA.can.approve ? '' : t('लागतभन्दा कम बिक्रीदर राखे आधिकारिक व्यक्ति/साहुको स्वीकृतिपछि मात्र बिक्रीमा देखिन्छ।', 'Priced below cost, it goes on sale only once the owner approves.');
        // Change history, from the audit trail.
        const h = p ? p.history || [] : [];
        $('pHistory').hidden = !h.length; $('pHistoryTitle').textContent = t('परिवर्तन इतिहास', 'Change history');
        $('pHistoryList').innerHTML = h.slice().reverse().map(e => '<p>' + esc((showBS && e.bs ? e.bs + (e.at || '').slice(10) : e.at) + ' · ' + (e.action === 'created' ? t('थपिएको', 'Created') : e.action === 'deleted' ? t('हटाइएको', 'Deleted') : t('सच्याइएको', 'Edited')) + (e.by ? ' · ' + e.by : '') + (e.fields && e.fields.length ? ' · ' + e.fields.join(', ') : '')) + '</p>').join('');
        $('pSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    }
    $('productForm').addEventListener('change', e => { if (e.target.type === 'checkbox') sync(); });
    $('pSpellBtn').onclick = () => { $('nameCorrectionBox').hidden = false; $('pSpelling').focus(); };
    $('pSpelling').onchange = () => { $('p-name').readOnly = !$('pSpelling').checked; if ($('pSpelling').checked) $('p-name').focus(); else $('p-name').value = editing.name; };
    let suggestTimer;
    const nameSuggest = () => suggest($('pSuggest'), $('p-name').value, DATA.products.filter(p => !editing || p.id !== editing.id), r => r.name + ' · ' + (r.code || '') + ' · ' + (r.unit || '') + (r.active ? '' : t(' · निष्क्रिय', ' · Inactive')), r => openExistingPrompt(() => { $('productEditor').close(); openProduct(r); }));
    $('p-name').addEventListener('input', () => { clearTimeout(suggestTimer); suggestTimer = setTimeout(nameSuggest, 140); });
    $('p-name').addEventListener('keydown', e => { if (e.key === 'Escape' && !$('pSuggest').hidden) { e.preventDefault(); $('pSuggest').hidden = true; } });
    $('productForm').onkeydown = e => { if (e.key === 'Enter' && e.target.tagName !== 'BUTTON' && e.target.tagName !== 'TEXTAREA') e.preventDefault(); };
    $('productForm').onsubmit = e => {
        const errors = [], name = key($('p-name').value), stock = $('p-keep').checked;
        if (!name) errors.push(t('नाम राख्नुहोस्।', 'Enter a name.'));
        if (DATA.products.some(p => (!editing || p.id !== editing.id) && key(p.name) === name)) errors.push(t('यो नाम पहिले नै छ। पुरानो अभिलेख प्रयोग गर्नुहोस् वा फरक सामानको नाम छुट्याउनुहोस्।', 'This name already exists. Use the existing record or distinguish the new product name.'));
        const barcode = $('p-barcode').value.trim();
        if (barcode && DATA.products.some(p => (!editing || p.id !== editing.id) && p.barcode === barcode)) errors.push(t('यो बारकोड अर्को सामानमा प्रयोग भएको छ।', 'Barcode already belongs to another product.'));
        if (!$('p-unit').value) errors.push(t('एकाइ छान्नुहोस्।', 'Select a unit.'));
        if (!$('p-cat').value.trim()) errors.push(t('वर्ग छान्नुहोस्।', 'Select a category.'));
        if (!editing && stock && $('p-hasopening').checked) {
            if (!(Number($('p-opening').value) > 0)) errors.push(t('पूरा गर्नुहोस्: ', 'Complete: ') + $('lpOpening').textContent);
            if ($('p-cost').value === '') errors.push(t('पूरा गर्नुहोस्: ', 'Complete: ') + $('lpCost').textContent);
        }
        const cost = Number($('p-cost').value || 0), price = Number($('p-price').value || 0);
        if (!(cost >= 0) || !(price >= 0)) errors.push(t('सही लागत र बिक्रीदर राख्नुहोस्।', 'Enter valid cost and selling prices.'));
        if (editing && $('p-sellable').checked && price > 0 && price < cost && !DATA.can.approve) errors.push(t('लागतभन्दा कम बिक्रीदरका लागि आधिकारिक व्यक्तिको स्वीकृति आवश्यक छ।', 'Selling below cost needs the owner\'s approval.'));
        if (editing && editing.protected && $('p-name').value.trim() !== editing.name && (!$('pSpelling').checked || !$('p-reason').value.trim())) errors.push(t('फरक सामान बनाउन मिल्दैन। हिज्जे सुधार मात्र पुष्टि गरेर कारण राख्नुहोस्।', 'Confirm spelling correction and enter a reason. Create a new product for a different item.'));
        if (editing && editing.keepStock && !stock && (editing.stock !== 0 || editing.damaged !== 0)) errors.push(t('स्टक बाँकी हुँदा स्टक ट्र्याकिङ हटाउन मिल्दैन।', 'Cannot stop tracking while stock remains.'));
        if (errors.length) { e.preventDefault(); $('pError').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); return; }
        $('p-price').disabled = false;
    };

    /* ＋ beside unit and category: add one without leaving the form */
    let quickTarget = null;
    function quickRows() { return quickTarget === 'category' ? DATA.categories.map(c => ({name: c.name, active: c.active})).concat(extraCats.map(n => ({name: n, active: true}))) : DATA.units.map(u => ({name: u.name, active: u.active})).concat(extraUnits.map(n => ({name: n, active: true}))); }
    document.querySelectorAll('[data-quick]').forEach(b => b.onclick = () => {
        quickTarget = b.dataset.quick;
        $('quickMasterTitle').textContent = quickTarget === 'category' ? t('नयाँ वर्ग थप्नुहोस्', 'Add category') : t('नयाँ एकाइ थप्नुहोस्', 'Add unit');
        $('quickMasterLabel').textContent = t('नाम *', 'Name *'); $('quickMasterClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('quickMasterSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        $('quickMasterName').value = ''; $('quickMasterError').textContent = ''; $('quickSuggest').hidden = true;
        $('quickMaster').showModal(); $('quickMasterName').focus();
    });
    const choose = name => { const s = quickTarget === 'category' ? $('p-cat') : $('p-unit'); if (![...s.options].some(o => o.value === name)) s.add(new Option(name, name)); s.value = name; $('quickMaster').close(); };
    $('quickMasterName').addEventListener('input', () => suggest($('quickSuggest'), $('quickMasterName').value, quickRows(), r => r.name + (r.active ? '' : t(' · निष्क्रिय', ' · Inactive')), r => {
        if (!r.active) { $('quickMasterError').textContent = t('यो अभिलेख निष्क्रिय छ। सम्बन्धित ट्याबबाट सक्रिय बनाउनुहोस्।', 'This record is inactive. Activate it in its tab.'); return; }
        choose(r.name);
    }));
    $('quickMasterClose').onclick = () => $('quickMaster').close();
    $('quickMasterForm').onkeydown = e => { if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') { e.preventDefault(); $('quickMasterForm').requestSubmit(); } };
    $('quickMasterForm').onsubmit = e => {
        e.preventDefault();
        const name = $('quickMasterName').value.trim();
        if (!name) { $('quickMasterError').textContent = t('नाम राख्नुहोस्।', 'Enter a name.'); $('quickMasterName').focus(); return; }
        if (quickTarget === 'unit' && name.length > 30) { $('quickMasterError').textContent = t('एकाइको नाम ३० अक्षरभित्र राख्नुहोस्।', 'Keep the unit name within 30 characters.'); return; }
        if (quickRows().some(r => key(r.name) === key(name))) { $('quickMasterError').textContent = t('यो नाम पहिले नै छ। सूचीबाट छान्नुहोस्।', 'This name already exists. Select it from the list.'); return; }
        // Kept with the product: the new unit / category is saved when the product is.
        (quickTarget === 'category' ? extraCats : extraUnits).push(name);
        choose(name);
    };

    function openCat(c) {
        const f = $('catForm'); f.reset(); f.action = c ? DATA.categoriesUpdate : DATA.categoriesStore; $('cMethod').value = c ? 'PUT' : 'POST'; $('cOld').value = c ? c.name : '';
        $('c-name').value = c ? c.name : ''; $('c-active').checked = c ? c.active : true; $('c-desc').value = c ? (c.description || '') : '';
        $('cTitle').textContent = t('वर्गको विवरण', 'Category details'); $('lcName').textContent = t('नाम *', 'Name *'); $('lcActive').textContent = t('सक्रिय', 'Active'); $('lcDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional'); $('cSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        closeLabels(); $('catEditor').showModal();
    }
    let unitEditing = null;
    function openUnit(u) {
        unitEditing = u || null;
        const f = $('unitForm'); f.reset(); f.action = u ? u.update : DATA.unitsStore; $('uMethod').value = u ? 'PUT' : 'POST'; delete f.dataset.confirmed;
        $('u-name').value = u ? u.name : ''; $('u-active').checked = u ? u.active : true; $('u-desc').value = u ? (u.description || '') : '';
        $('uTitle').textContent = t('एकाइको विवरण', 'Unit details'); $('luName').textContent = t('नाम *', 'Name *'); $('luActive').textContent = t('सक्रिय', 'Active'); $('luDesc').textContent = t('विवरण — ऐच्छिक', 'Description — optional'); $('uSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        closeLabels(); $('unitEditor').showModal();
    }
    // Renaming a unit in use: a spelling correction only; bills keep what they said.
    $('unitForm').addEventListener('submit', async e => {
        const f = $('unitForm'), u = unitEditing;
        if (!u || f.dataset.confirmed || $('u-name').value.trim() === u.name || !(u.uses > 0 || u.billed)) return;
        e.preventDefault();
        if (await masterConfirm(t('यो नामको हिज्जे मात्र सच्याउँदै हुनुहुन्छ? एकाइको अर्थ बदल्न नयाँ एकाइ बनाउनुहोस्। पुराना बिल बदलिँदैनन्।', 'Spelling correction only? Create a new unit to change its meaning. Existing invoices stay unchanged.'), false)) { f.dataset.confirmed = '1'; f.submit(); }
    });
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
        const was = DATA.old.editing ? DATA.products.find(p => String(p.id) === String(DATA.old.editing)) : null;
        if (DATA.old.unit && !DATA.units.some(u => u.name === DATA.old.unit)) extraUnits.push(DATA.old.unit);
        if (DATA.old.category && !DATA.categories.some(c => c.name === DATA.old.category)) extraCats.push(DATA.old.category);
        openProduct(was);
        for (const k of ['sellable', 'keep_stock', 'track_expiry', 'active', 'has_opening']) { const el = $('productForm').elements.namedItem(k); if (el) el.checked = DATA.old[k] !== undefined; }
        sync();
        for (const [k, v] of Object.entries(DATA.old)) { const el = $('productForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'checkbox' && !el.disabled && !el.readOnly && typeof v === 'string') el.value = v; }
        if (DATA.old.opening_expiry) oexp.set(DATA.old.opening_expiry);
        if (DATA.old.name_reason || DATA.old.name_spelling_only) { $('nameCorrectionBox').hidden = false; $('pSpelling').checked = true; $('p-name').readOnly = false; $('p-name').value = DATA.old.name; $('p-reason').value = DATA.old.name_reason || ''; }
        $('pError').innerHTML = @json($errors->all()).map(e => '<div>• ' + esc(e) + '</div>').join('');
    }
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
})();
</script>
@endpush
