@extends('layout.master')
{{--
    सम्पत्ति / जिन्सी (Assets & supplies), as in the Nepal Connect reference:
    figures, "+ new registration / action" — "what to do?" (register, or an
    action on a chosen record), its fields, evidence files — and the records
    with search, filters, CSV, preview, a record's history and its actions.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncast .posting-hint{background:#f7eff2;border-radius:9px;padding:9px 13px;color:#581e2b;font-size:14px;margin:12px 0}
.ncast .bsnote{display:block;font-size:12px;color:#85727a;margin-top:3px}
.ncast .history{border-top:1px solid #eadde3;padding:8px 0}
.ncast .history.off{opacity:.55;text-decoration:line-through}
.ncast-dlg h2{color:#741128;font-size:20px;margin:0 0 4px}
.ncast-dlg dl{display:grid;grid-template-columns:minmax(120px,38%) 1fr;gap:4px 12px;margin:12px 0}
.ncast-dlg dt{color:#741128;font-weight:600}
.ncast-dlg dd{margin:0;white-space:pre-wrap}
.ncast-dlg .history{border-top:1px solid #eadde3;padding:8px 0;font-size:14px}
.ncast-dlg .history.off{opacity:.55}
.ncast-dlg .history strong{color:#581e2b}
.ncast-dlg .action-list{display:grid;gap:8px;margin:12px 0}
.ncast-dlg .action-list button{text-align:left}
.ncast-dlg{max-width:640px;width:calc(100% - 24px)}
.ncast .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncast .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncast .link-fold{border:1px dashed #dcc3cd;border-radius:10px;padding:10px 12px;margin:14px 0 4px}
.ncast .link-fold summary{cursor:pointer;color:#641920;font-weight:700}
.ncast .link-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
</style>

<div class="ncpos ncbill ncast" id="ncast">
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
        <div class="metrics">
            <div class="metric"><label id="mAll"></label><strong id="mAllV"></strong><small id="mAllHint"></small></div>
            <div class="metric received"><label id="mOpen"></label><strong id="mOpenV"></strong><small id="mOpenHint"></small></div>
            <div class="metric"><label id="mDue"></label><strong id="mDueV"></strong><small id="mDueHint"></small></div>
        </div>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false" aria-controls="entryForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endif

        <form id="entryForm" method="POST" action="{{ route('accounts.assets.store') }}" enctype="multipart/form-data" hidden>
            @csrf
            <input type="hidden" name="_action" id="actionField">
            <input type="hidden" name="_record" id="recordField">
            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="formTitle"></h2><p id="formSub"></p></div>
                <div class="fields">
                    <div data-no-dirty><label for="action" id="actionLabel"></label><select id="action" data-no-search></select></div>
                    <div id="recordWrap" data-no-dirty><label for="record" id="recordLabel"></label><select id="record"></select></div>
                </div>
                <p class="posting-hint" id="postingHint"></p>
                <div class="fields" id="fields"></div>
                <details class="link-fold" id="linkFold" hidden>
                    <summary id="linkSummary"></summary>
                    <div id="linkMinuteBox" style="margin-top:10px"><label for="refMinute" id="lRefMinute"></label>
                        <div class="link-row"><select id="refMinute" name="ref_minute_id"><option value=""></option>@foreach ($minutes as $m)<option value="{{ $m[0] }}" data-print="{{ $m[2] }}">{{ $m[1] }}</option>@endforeach</select><button type="button" class="link-view" data-link-view="refMinute"></button></div></div>
                    <div id="linkAgreementBox" style="margin-top:10px"><label for="refAgreement" id="lRefAgreement"></label>
                        <div class="link-row"><select id="refAgreement" name="ref_agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a[0] }}" data-print="{{ $a[2] }}">{{ $a[1] }}</option>@endforeach</select><button type="button" class="link-view" data-link-view="refAgreement"></button></div></div>
                    <div style="margin-top:10px"><label for="refNote" id="lRefNote"></label><textarea id="refNote" name="ref_note" rows="2" maxlength="500"></textarea></div>
                    <p class="field-hint" id="linkHint"></p>
                </details>
                <div id="fileWrap" style="margin-top:14px">
                    <label for="attachments" id="filesLabel"></label>
                    <input id="attachments" name="files[]" type="file" multiple accept="image/*,.pdf,.doc,.docx,.xlsx">
                </div>
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <p class="field-hint" id="approvalHint" hidden></p>
                {{-- सेभ गर्नुहोस् · मस्यौदामा राख्नुहोस् · प्रिन्ट, as the reference's three buttons. --}}
                <div class="cart-actions" style="grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;padding:14px 0 0">
                    <button type="submit" class="primary" id="save"></button>
                    @include('accounts.partials.draft-button', ['module' => 'assets'])
                    <button type="button" id="formPrint"></button>
                </div>
            </section>
        </form>

        @include('accounts.partials.drafts', ['module' => 'assets'])
        @include('accounts.partials.approval-requests', ['module' => 'assets'])

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fKindLabel"></span><select id="fKind" data-no-search></select></label>
                <label><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg ncast-dlg">
    <div id="viewContent"></div>
    <div class="dialog-actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div>
</dialog>
<dialog id="actionPicker" class="ncpos-dlg ncast-dlg">
    <h2 id="pickerTitle"></h2>
    <div class="action-list" id="pickerList"></div>
    <div class="dialog-actions"><button type="button" id="pickerClose"></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    suppliers: @json($suppliers),
    moneyAccounts: @json($moneyAccounts),
    programs: @json((object) $programs),
    agreements: @json($agreements),
    minutes: @json($minutes),
    funds: @json($funds),
    methods: @json($methods),
    can: @json($can),
    focus: @json($focus),
    old: @json($oldInput ?: null),
    openNew: @json(request()->boolean('new')),
    store: @json(route('accounts.assets.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }

const KINDS = {asset: ['स्थिर सम्पत्ति', 'Fixed asset'], supply: ['प्रयोग सामग्री', 'Office supplies']};
const STATUS = {active: ['दर्ता भएको', 'Registered'], 'in-use': ['प्रयोगमा', 'In use'], disposed: ['बेचिएको / हटाइएको', 'Sold / removed']};
const BASES = {purchase: ['खरिद — तिर्न बाँकीमा जोड्ने', 'Purchase — link to payable'], opening: ['सुरु सम्पत्ति — पूँजीसँग जोड्ने', 'Opening asset — equity counterpart']};
const METHODS = {cash: ['नगद', 'Cash'], bank: ['बैंक', 'Bank'], cheque: ['चेक', 'Cheque'], online: ['QR / वालेट', 'QR / wallet'], other: ['अन्य', 'Other']};
const ACTIONS = [
    {id: 'acquire', title: ['खरिद / सुरु सम्पत्ति हिसाबमा ल्याउने', 'Recognize acquisition / opening asset'], fields: ['basis*', 'party_id', 'date*', 'due', 'description*', 'fund', 'program', 'agreement_id'], files: true},
    {id: 'pay', title: ['सम्पत्ति खरिदको भुक्तानी', 'Pay acquisition invoice'], fields: ['invoice', 'amount*', 'method*', 'money_account_id', 'date*', 'description*']},
    {id: 'depreciate', title: ['मूल्यह्रास लागू गर्ने', 'Post depreciation'], fields: ['period*', 'amount*', 'date*', 'description*', 'fund']},
    {id: 'issue', title: ['प्रयोग सामग्री निकासा', 'Issue supplies for use'], fields: ['quantity*', 'date*', 'description*', 'fund']},
    {id: 'dispose', title: ['सम्पत्ति बिक्री / हटाउने', 'Dispose / sell asset'], fields: ['amount', 'method', 'money_account_id', 'date*', 'description*'], files: true},
    {id: 'reverse', title: ['गलत चढेको हिसाब रद्द गर्ने', 'Cancel an incorrect posting'], fields: ['event_id*', 'date*', 'description*']},
    {id: 'update', title: ['दर्ता विवरण सच्याउने', 'Edit registered details'], fields: ['name*', 'kind*', 'cost*', 'quantity*', 'unit*', 'location', 'reference', 'description', 'date*', 'reason']},
];
const CREATE = ['name*', 'date*', 'kind*', 'cost*', 'quantity*', 'unit*', 'location', 'reference', 'description'];
const LABELS = {
    name: ['नाम / विषय', 'Name / subject'], date: ['मिति', 'Date'], description: ['विवरण / प्रयोजन', 'Description / purpose'], reason: ['कारण / निर्णय', 'Reason / decision'],
    amount: ['रकम (रु.)', 'Amount (Rs.)'], cost: ['खरिद / सुरु लागत', 'Acquisition / opening cost'], quantity: ['परिमाण', 'Quantity'], unit: ['एकाइ', 'Unit'],
    location: ['स्थान / जिम्मेवार व्यक्ति', 'Location / custodian'], reference: ['सन्दर्भ / पत्र नम्बर', 'Reference / letter number'], kind: ['प्रकार', 'Type'],
    basis: ['हिसाबमा ल्याउने तरिका', 'Recognition basis'], party_id: ['व्यक्ति / संस्था (आपूर्तिकर्ता)', 'Party (supplier)'], due: ['तिर्ने म्याद', 'Due date'],
    program: ['सम्बन्धित बजेट / कार्यक्रम — भए मात्र', 'Related budget / program — optional'], agreement_id: ['सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'],
    invoice: ['सम्बन्धित बाँकी बिल', 'Linked outstanding invoice'], method: ['भुक्तानी माध्यम', 'Payment method'], money_account_id: ['नगद / बैंक / वालेट खाता', 'Cash / bank / wallet account'],
    period: ['अवधि (AD YYYY-MM, जस्तै 2026-11)', 'Period (AD YYYY-MM, e.g. 2026-11)'], event_id: ['उल्ट्याउने लागू कारोबार', 'Posting to reverse'],
    fund: ['कोष — आवश्यक भए', 'Fund — if applicable'],
};
/* Dates: AD or BS, always posted as AD (the office-records page's pattern). */
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
function dateBox(name, value, required, fixed) {
    const box = document.createElement('div'); box.className = 'rdate';
    const ad = document.createElement('input'), bs = document.createElement('input'), mode = document.createElement('button'), hidden = document.createElement('input');
    ad.type = 'date'; ad.id = 'f_' + name; ad.required = required; bs.type = 'text'; bs.hidden = true; bs.autocomplete = 'off'; bs.placeholder = '२०८३-०८-१७';
    mode.type = 'button'; mode.className = 'dp-mode'; hidden.type = 'hidden'; hidden.name = name;
    // An action is dated today, as the reference fixes it; only the calendar shown can change.
    if (fixed) { ad.readOnly = bs.readOnly = true; }
    let m = 'AD';
    const api = {
        set(v) { hidden.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return hidden.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; ad.required = required && x === 'AD'; },
        input: hidden,
    };
    ad.oninput = ad.onchange = () => { hidden.value = ad.value; bs.value = bsOf(ad.value); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { hidden.value = v; ad.value = v; } };
    bs.onchange = bs.onblur = fromBs;
    if (!fixed && window.jQuery && jQuery.fn.NepaliDatePicker) { try { jQuery(bs).NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    box.append(ad, bs, mode, hidden);
    api.set(value); api.mode(fixed && window.NepaliFunctions ? 'BS' : 'AD');
    dates[name] = api;
    return box;
}
const actionTitle = id => { const a = ACTIONS.find(a => a.id === id); return a ? t(a.title[0], a.title[1]) : id === 'create' ? t('नयाँ दर्ता', 'New registration') : id; };
const statusLabel = s => STATUS[s] ? t(STATUS[s][0], STATUS[s][1]) : s;
const kindLabel = k => KINDS[k] ? t(KINDS[k][0], KINDS[k][1]) : k;
const record = () => DATA.records.find(r => String(r.id) === $('record').value);

/* The form: what to do, to which record, and that action's fields. */
function options(name, r) {
    const pairs = o => Object.entries(o).map(([k, v]) => [k, Array.isArray(v) ? t(v[0], v[1]) : v]);
    switch (name) {
        case 'kind': return pairs(KINDS);
        case 'basis': return pairs(BASES);
        case 'method': return pairs(METHODS).filter(([k]) => DATA.methods.includes(k));
        case 'party_id': return DATA.suppliers;
        case 'money_account_id': return DATA.moneyAccounts.map(([id, label]) => [id, label]);
        case 'program': return pairs(DATA.programs);
        case 'agreement_id': return DATA.agreements.map(([id, label]) => [id, label]);
        case 'fund': return DATA.funds.map(f => [f, f]);
        case 'event_id': return r ? r.events.filter(e => e.counts).map(e => [e.id, '#' + e.id + ' · ' + actionTitle(e.action) + ' · ' + (e.bs || e.date) + (e.amount ? ' · ' + money(e.amount) : '')]) : [];
    }
    return null;
}
function field(spec, r) {
    const required = spec.endsWith('*'), name = spec.replace('*', '');
    if (name === 'program' && !Object.keys(DATA.programs).length) return null;
    if (name === 'agreement_id' && !DATA.agreements.length) return null;
    if (name === 'fund' && !DATA.funds.length) return null;
    const action = $('action').value;
    // Cost, quantity, unit and type are fixed once the asset is in the books.
    if (action === 'update' && r && r.posted && ['kind', 'cost', 'quantity', 'unit'].includes(name)) return null;
    const wrap = document.createElement('div'), label = document.createElement('label');
    if (['description', 'reason'].includes(name)) wrap.style.gridColumn = '1/-1';
    label.htmlFor = 'f_' + name;
    // Selling / removing and cancelling ask for the reason or decision (कारण / निर्णय).
    const lk = name === 'description' && ['dispose', 'reverse'].includes(action) ? 'reason' : name;
    label.textContent = t(LABELS[lk][0], LABELS[lk][1]) + (required ? ' *' : '');
    wrap.append(label);
    let el;
    if (name === 'invoice') {
        el = document.createElement('input'); el.readOnly = true;
        el.value = r && r.invoice ? r.invoice.number + ' · ' + t('बाँकी ', 'due ') + money(r.due) : t('बाँकी बिल छैन', 'No outstanding bill');
        wrap.append(el); return wrap;
    }
    if (name === 'date' || name === 'due') {
        const fixed = name === 'date' && !['create', 'update'].includes(action);
        const start = name === 'date' ? (action === 'update' && r ? r.date : today()) : '';
        wrap.append(dateBox(name, start, required, fixed));
        return wrap;
    }
    const opts = options(name, r);
    if (opts) {
        el = document.createElement('select');
        if (['kind', 'basis', 'method', 'event_id'].includes(name)) el.setAttribute('data-no-search', '');
        el.add(new Option(t('— छान्नुहोस् —', '— Select —'), ''));
        opts.forEach(([id, text]) => el.add(new Option(text, id)));
    } else if (['description', 'reason'].includes(name)) {
        el = document.createElement('textarea'); el.rows = 2;
    } else {
        el = document.createElement('input');
        el.type = ['amount', 'cost', 'quantity'].includes(name) ? 'number' : name === 'period' ? 'month' : 'text';
        if (el.type === 'number') { el.min = '0'; el.step = name === 'quantity' ? '0.001' : '0.01'; el.inputMode = 'decimal'; }
        if (name === 'unit') el.value = t('थान', 'pcs');
        if (name === 'period') el.placeholder = '2026-11';
    }
    el.id = 'f_' + name; el.name = name; el.required = required;
    wrap.append(el);
    // Sensible starting values from the record.
    if (r) {
        if (action === 'update' && r[name] !== undefined && name !== 'reason') el.value = r[name] ?? '';
        if (action === 'pay' && name === 'amount' && r.due) el.value = r.due;
        if (action === 'dispose' && name === 'amount') el.placeholder = t('किताबी मूल्य: ', 'Book value: ') + money(r.bookValue);
        if (action === 'depreciate' && name === 'amount') el.max = r.bookValue;
        if (action === 'issue' && name === 'quantity' && r.left !== null) { el.max = r.left; el.placeholder = t('बाँकी: ', 'Left: ') + r.left + ' ' + (r.unit || ''); }
    }
    return wrap;
}
function drawForm(keep) {
    const action = $('action').value, r = record();
    const meta = action === 'create' ? {fields: CREATE, files: true} : ACTIONS.find(a => a.id === action);
    $('recordWrap').hidden = action === 'create';
    $('record').required = action !== 'create';
    Object.keys(dates).forEach(k => delete dates[k]);
    $('fields').replaceChildren(...meta.fields.map(f => field(f, r)).filter(Boolean));
    $('fileWrap').hidden = !meta.files;
    // "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्" on the registration and its edit.
    const linking = ['create', 'update'].includes(action);
    $('linkFold').hidden = !linking;
    for (const [id, k] of [['refMinute', 'ref_minute_id'], ['refAgreement', 'ref_agreement_id'], ['refNote', 'ref_note']]) { $(id).disabled = !linking; if (!keep) $(id).value = action === 'update' && r ? (r[k] ?? '') : ''; }
    // The action / record pickers may be set from code (openAction, drafts): their select2 boxes follow.
    // jQuery's trigger also runs an inline onchange (which redraws this form), so it is held off meanwhile.
    if (window.jQuery) {
        const held = ['action', 'record'].map(id => [$(id), $(id).onchange]);
        held.forEach(([el]) => { el.onchange = null; });
        try { jQuery('#refMinute, #refAgreement, #action, #record').trigger('change.select2'); } finally { held.forEach(([el, fn]) => { el.onchange = fn; }); }
    }
    $('linkFold').open = !!(action === 'update' && r && (r.ref_minute_id || r.ref_agreement_id || r.ref_note));
    $('attachments').value = '';
    $('entryForm').action = action === 'create' ? DATA.store : (r ? r.act.replace('__ACTION__', action) : DATA.store);
    $('actionField').value = action; $('recordField').value = $('record').value;
    $('postingHint').textContent = action === 'create'
        ? t('दर्ताले आफैँ नगद/बैंक बदल्दैन। हिसाब चढाउने काम सम्बन्धित चरणबाट गर्नुहोस्।', 'Registration does not move money. Use the relevant posting action.')
        : action === 'update' ? t('विवरण मात्र सच्याइन्छ; हिसाबमा ल्याएपछि लागत, परिमाण र प्रकार बदलिँदैन।', 'Only the details change; once in the books, cost, quantity and type stay fixed.')
        : t('यो कारबाहीले सम्बन्धित खाता र लेजरमा सन्तुलित प्रविष्टि गर्छ।', 'This action posts a balanced entry to the accounts and ledger.');
    if (!keep) $('formErrors').textContent = '';
    $('save').textContent = t('सेभ गर्नुहोस्', 'Save'); $('formPrint').textContent = t('प्रिन्ट', 'Print');
    // Postings, and an edit of an asset in the books, go as approval requests for one who may not approve.
    $('approvalHint').hidden = DATA.can.approve || action === 'create' || (action === 'update' && !(r && r.posted));
    $('approvalHint').textContent = t('स्वीकृति चाहिने कारबाही अनुरोधका रूपमा सुरक्षित हुन्छ। अनुमति भएको खाताले छुट्टै समीक्षा गर्छ।', 'Approval-required actions are saved as requests. The authorized account reviews them separately.');
    $('formTitle').textContent = actionTitle(action) + (r && action !== 'create' ? ' — ' + r.code + ' · ' + r.name : '');
    $('formSub').textContent = action === 'create' ? t('सामानको नाम, लागत, परिमाण र एकाइ राख्नुहोस्।', 'Enter the item, its cost, quantity and unit.') : '';
}
function paintActions() {
    const old = $('action').value;
    $('action').replaceChildren(...(DATA.can.create ? [new Option(actionTitle('create'), 'create')] : []), ...(DATA.can.edit ? ACTIONS.map(a => new Option(t(a.title[0], a.title[1]), a.id)) : []));
    $('action').value = old || $('action').options[0]?.value || 'create';
    const keep = $('record').value;
    $('record').replaceChildren(new Option(t('— अभिलेख छान्नुहोस् —', '— Select record —'), ''), ...DATA.records.map(r => new Option(r.code + ' · ' + r.name, r.id)));
    $('record').value = keep;
    $('actionLabel').textContent = t('के गर्ने?', 'Action'); $('recordLabel').textContent = t('सम्बन्धित अभिलेख', 'Record');
    $('filesLabel').textContent = t('प्रमाण / कागजात — ५ वटासम्म, प्रति फाइल २ MB', 'Evidence — up to 5 files, 2 MB each');
    $('linkSummary').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    $('linkMinuteBox').hidden = !DATA.minutes.length; $('linkAgreementBox').hidden = !DATA.agreements.length;
    $('lRefMinute').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision'); $('lRefAgreement').textContent = t('सम्झौता खोज्नुहोस्', 'Find an agreement');
    $('refMinute').options[0].textContent = $('refAgreement').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —');
    document.querySelectorAll('#ncast .link-view').forEach(b => b.textContent = t('हेर्नुहोस्', 'View'));
    $('lRefNote').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Note on this reference — if any');
    $('refNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।', 'E.g. Materials bought under clause 3 of agreement no. 12.');
    $('linkHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may write only the note, or leave all of this empty.');
}
$('action').onchange = () => drawForm();
document.querySelectorAll('[data-link-view]').forEach(b => b.onclick = () => { const o = $(b.dataset.linkView).selectedOptions[0]; if (o && o.dataset.print) window.open(o.dataset.print, '_blank'); });
$('record').onchange = () => drawForm();
$('entryForm').onsubmit = e => {
    const action = $('action').value;
    if (action !== 'create' && !$('record').value) { e.preventDefault(); $('formErrors').textContent = t('सम्बन्धित अभिलेख छान्नुहोस्।', 'Choose the record.'); return; }
    if ($('attachments').files.length > 5 || [...$('attachments').files].some(f => f.size > 2 * 1024 * 1024)) { e.preventDefault(); $('formErrors').textContent = t('५ वटासम्म, प्रति फाइल २ MB भित्र राख्नुहोस्।', 'Choose up to 5 files, 2 MB each.'); return; }
    if (dates.date && document.body.contains(dates.date.input) && !dates.date.get()) { e.preventDefault(); $('formErrors').textContent = t('मिति राख्नुहोस्।', 'Enter the date.'); return; }
    if (!['create', 'update'].includes(action) && !confirm(t('विवरण जाँचेर यो कारबाही सुरक्षित गर्ने?', 'Save this action after checking the details?'))) e.preventDefault();
};
function openForm(open) { $('entryForm').hidden = !open; $('begin')?.setAttribute('aria-expanded', String(open)); }
function openAction(action, id) { paintActions(); $('action').value = action; $('record').value = id || ''; drawForm(); openForm(true); $('entryForm').scrollIntoView({block: 'start', behavior: 'smooth'}); }
$('begin') && ($('begin').onclick = () => { if ($('entryForm').hidden) { paintActions(); if (!$('record').value) $('action').value = $('action').options[0]?.value; drawForm(); } openForm($('entryForm').hidden); });

/* Top and figures */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('सम्पत्ति / जिन्सी', 'Assets & Supplies');
    $('pageHint').textContent = t('स्थिर सम्पत्ति, प्रयोग सामग्री, खरिद, मूल्यह्रास र निसर्ग।', 'Fixed assets, supplies, acquisition, depreciation and disposal.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, open = R.filter(r => r.status !== 'disposed'), due = R.reduce((n, r) => n + Number(r.due || 0), 0);
    $('mAll').textContent = t('जम्मा अभिलेख', 'Total records'); $('mAllV').textContent = R.length;
    $('mAllHint').textContent = t('स्थिर: ', 'Fixed: ') + R.filter(r => r.kind === 'asset').length + ' · ' + t('सामग्री: ', 'Supplies: ') + R.filter(r => r.kind === 'supply').length;
    $('mOpen').textContent = t('सक्रिय / खुला', 'Active / open'); $('mOpenV').textContent = open.length;
    $('mOpenHint').textContent = t('किताबी मूल्य: रु. ', 'Book value: Rs. ') + money(open.filter(r => r.posted).reduce((n, r) => n + Number(r.bookValue || 0), 0));
    $('mDue').textContent = t('सम्बन्धित बक्यौता', 'Linked outstanding'); $('mDueV').textContent = money(due);
    $('mDueHint').textContent = t('तिर्न बाँकी खरिद बिल: ', 'Unpaid purchase bills: ') + R.filter(r => r.due > 0).length;
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता / कारबाही', 'New registration / action');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* Records */
const F = {q: '', state: '', kind: '', from: '', to: ''};
function info(r) {
    const out = [];
    if (r.due > 0) out.push([t('बाँकी रकम', 'Outstanding'), money(r.due)]);
    out.push([t('लागत', 'Cost'), money(r.cost)]);
    if (r.kind === 'supply') out.push([t('बाँकी सामग्री', 'Supplies remaining'), (r.left ?? r.quantity) + ' ' + (r.unit || '')]);
    else out.push([t('किताबी मूल्य', 'Book value'), r.posted ? money(r.bookValue) : '—']);
    return out;
}
function filtered() {
    return DATA.records.filter(r => NCSearch.match([r.code, r.name, r.reference, r.description, r.location, r.unit, kindLabel(r.kind), statusLabel(r.status)].join(' '), F.q)
        && (!F.state || r.status === F.state) && (!F.kind || r.kind === F.kind) && (!F.from || (r.date || '') >= F.from) && (!F.to || (r.date || '') <= F.to));
}
function paintRecords() {
    $('recordsTitle').textContent = t('सम्पत्ति / जिन्सी अभिलेख', 'Asset / supplies records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम / कोड / सन्दर्भ', 'Name / code / reference'); $('fq').placeholder = t('सामानको नाम / कोड / राखिएको स्थान / सन्दर्भ', 'Item name / code / location / reference');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fKindLabel').textContent = t('प्रकार', 'Type'); $('fFromLabel').textContent = t('मिति देखि', 'Date from'); $('fToLabel').textContent = t('मिति सम्म', 'Date to');
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = Object.values(F).some(Boolean) ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै', 'All')], ...Object.keys(STATUS).map(s => [s, statusLabel(s)])]);
    fill($('fKind'), [['', t('सबै', 'All')], ...Object.keys(KINDS).map(k => [k, kindLabel(k)])]);
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.code) + '</strong><small>' + esc((r.bs || r.date)) + '</small></header>'
        + '<h4>' + esc(r.name) + '</h4><small>' + esc([kindLabel(r.kind), r.reference, r.location, r.quantity + ' ' + (r.unit || '')].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics">' + info(r).map(([k, v]) => '<div><small>' + esc(k) + '</small><strong>' + esc(v) + '</strong></div>').join('') + '</div>'
        + '<footer><span class="badge-pos ' + (r.status === 'disposed' ? 'overdue' : r.posted ? 'paid' : '') + '">' + esc(statusLabel(r.status)) + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit ? '<button type="button" data-work="' + r.id + '">' + t('कारबाही', 'Actions') + '</button> ' : '')
        + (DATA.can.delete && !r.posted ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.code + ' ' + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new registration.') + '</p>';
}
function view(id) {
    const r = DATA.records.find(x => String(x.id) === String(id)); if (!r) return;
    const rows = [[t('कोड', 'Code'), r.code], [t('प्रकार', 'Type'), kindLabel(r.kind)], [t('मिति', 'Date'), (r.bs ? r.bs + ' · ' : '') + r.date], [t('लागत', 'Cost'), money(r.cost)],
        [t('परिमाण', 'Quantity'), r.quantity + ' ' + (r.unit || '')], [t('स्थान / जिम्मेवार व्यक्ति', 'Location / custodian'), r.location], [t('सन्दर्भ', 'Reference'), r.reference],
        [t('विवरण', 'Description'), r.description], [t('किताबी मूल्य', 'Book value'), r.posted ? money(r.bookValue) : '—'], [t('मूल्यह्रास', 'Depreciated'), r.kind === 'asset' && r.depreciated ? money(r.depreciated) : ''],
        [t('खरिद बिल', 'Purchase bill'), r.invoice ? r.invoice.number + (r.due > 0 ? ' · ' + t('बाँकी ', 'due ') + money(r.due) : '') : '']].filter(([, v]) => v !== null && v !== undefined && v !== '');
    $('viewContent').innerHTML = '<h2>' + esc(r.name) + '</h2><p>' + esc(statusLabel(r.status)) + '</p><dl>' + rows.map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>'
        + (r.invoice ? '<p><a href="' + esc(r.invoice.url) + '" target="_blank">' + t('खरिद बिल हेर्नुहोस्', 'Open the purchase bill') + ' ↗</a></p>' : '')
        + r.files.map(f => '<a href="' + esc(f.url) + '" target="_blank" style="display:block">📎 ' + esc(f.name) + '</a>').join('')
        + '<h3 style="color:#741128;font-size:16px;margin:14px 0 4px">' + t('सम्बन्धित हिसाब / इतिहास', 'Linked accounting / history') + '</h3>'
        + (r.events.map(e => '<div class="history' + (e.reversed ? ' off' : '') + '"><strong>#' + e.id + ' · ' + esc(actionTitle(e.action)) + (e.reversed ? ' · ' + t('रद्द', 'cancelled') : '') + (e.reverses ? ' → #' + e.reverses : '') + '</strong><br><small>' + esc([e.bs || e.date, e.by].filter(Boolean).join(' · ')) + '</small>'
            + '<div>' + esc([e.basis && BASES[e.basis] ? t(BASES[e.basis][0], BASES[e.basis][1]) : '', e.party, e.period, e.quantity !== null && e.action === 'issue' ? e.quantity + ' ' + (r.unit || '') : '', e.amount ? money(e.amount) : '', e.fund ? t('कोष: ', 'Fund: ') + e.fund : '', e.description].filter(Boolean).join(' · ')) + '</div>'
            + e.files.map(f => '<a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a> ').join('') + '</div>').join('') || '<p class="field-hint">' + t('अहिलेसम्म कारबाही छैन।', 'Nothing done yet.') + '</p>');
    $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('viewDialog').showModal();
}
function pick(id) {
    const r = DATA.records.find(x => String(x.id) === String(id)); if (!r) return;
    $('pickerTitle').textContent = t('कारबाही — ', 'Actions — ') + r.name;
    $('pickerList').replaceChildren(...ACTIONS.filter(a => !(r.status === 'disposed' && ['acquire', 'depreciate', 'issue', 'dispose'].includes(a.id)) && !(a.id === 'depreciate' && r.kind !== 'asset') && !(a.id === 'issue' && r.kind !== 'supply') && !(a.id === 'acquire' && r.posted) && !(a.id === 'pay' && !(r.due > 0))).map(a => {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = t(a.title[0], a.title[1]);
        b.onclick = () => { $('actionPicker').close(); openAction(a.id, r.id); };
        return b;
    }));
    $('pickerClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('actionPicker').showModal();
}
$('results').onclick = e => { const v = e.target.closest('[data-view]'), w = e.target.closest('[data-work]'); if (v) view(v.dataset.view); if (w) pick(w.dataset.work); };
$('closeView').onclick = () => $('viewDialog').close();
$('pickerClose').onclick = () => $('actionPicker').close();
$('printView').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Asset</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px 12px}dt{font-weight:700}.history{border-top:1px solid #ddd;padding:6px 0}.off{opacity:.5}</style>' + $('viewContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fState', 'state'], ['fKind', 'kind'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState', 'fKind', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
$('csv').onclick = () => {
    const head = ['Code', 'Name', 'Type', 'Date', 'Status', 'Cost', 'Quantity', 'Unit', 'Book value', 'Outstanding', 'Location', 'Reference'];
    const rows = filtered().map(r => [r.code, r.name, kindLabel(r.kind), r.date, statusLabel(r.status), r.cost, r.quantity, r.unit, r.posted ? r.bookValue : '', r.due || '', r.location || '', r.reference || '']);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'assets-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    $('viewContent').innerHTML = '<h2>' + t('सम्पत्ति / जिन्सी अभिलेख', 'Asset / supplies records') + '</h2><table class="lines-table"><thead><tr><th>' + t('कोड', 'Code') + '</th><th>' + t('नाम', 'Name') + '</th><th>' + t('प्रकार', 'Type') + '</th><th class="num">' + t('लागत', 'Cost') + '</th><th class="num">' + t('किताबी मूल्य', 'Book value') + '</th><th>' + t('अवस्था', 'Status') + '</th></tr></thead><tbody>'
        + filtered().map(r => '<tr><td>' + esc(r.code) + '</td><td>' + esc(r.name) + '</td><td>' + esc(kindLabel(r.kind)) + '</td><td class="num">' + money(r.cost) + '</td><td class="num">' + (r.posted ? money(r.bookValue) : '—') + '</td><td>' + esc(statusLabel(r.status)) + '</td></tr>').join('') + '</tbody></table>';
    $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('viewDialog').showModal();
};

function render() { document.documentElement.lang = lang; paintTop(); paintActions(); drawForm(true); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

render();
/* मस्यौदा: a form kept unfinished reopens on its action and record. */
const drafts = window.NCDrafts && NCDrafts.init({
    root: '#draftFold',
    name: d => actionTitle(d.data._action || 'create') + (d.data._record ? ' — ' + (DATA.records.find(r => String(r.id) === String(d.data._record))?.code || '') : '') + (d.data.name ? ' · ' + d.data.name : '') + (d.data.description ? ' · ' + String(d.data.description).slice(0, 40) : ''),
    onNew: () => { paintActions(); $('action').value = $('action').options[0]?.value; $('record').value = ''; drawForm(); $('entryForm').draft_id.value = ''; openForm(true); },
    onOpen: d => {
        paintActions(); $('action').value = d.data._action || 'create'; $('record').value = d.data._record || ''; drawForm();
        NCDrafts.fill($('entryForm'), d.data);
        for (const [k, api] of Object.entries(dates)) if (d.data[k]) api.set(d.data[k]);
        $('entryForm').draft_id.value = d.id; openForm(true); $('entryForm').scrollIntoView({behavior: 'smooth'});
    },
});
$('formPrint').onclick = () => {
    // The form as filled so far, on paper.
    const rows = [...$('fields').querySelectorAll('label')].map(l => { const el = $(l.htmlFor); const v = !el ? '' : el.tagName === 'SELECT' ? (el.value ? el.selectedOptions[0].textContent : '') : el.value; return [l.textContent, v]; }).filter(([, v]) => v);
    const w = window.open('', '_blank'); if (!w) return;
    w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(t('सम्पत्ति / जिन्सी', 'Assets & Supplies')) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:8px;text-align:left}</style><h2>' + esc($('formTitle').textContent) + '</h2><table>' + rows.map(([k, v]) => '<tr><th>' + esc(k) + '</th><td>' + esc(v) + '</td></tr>').join('') + '</table>');
    w.document.close(); setTimeout(() => w.print(), 300);
};
if (DATA.old && DATA.old._action) {
    // Back with an error: the same action, record and values.
    $('action').value = DATA.old._action; $('record').value = DATA.old._record || ''; drawForm(true);
    for (const [k, v] of Object.entries(DATA.old)) { if (dates[k] && typeof v === 'string') { dates[k].set(v); continue; } const el = $('entryForm').elements.namedItem(k); if (el && el.type !== 'file' && typeof v === 'string') el.value = v; }
    openForm(true);
} else if (DATA.openNew) openForm(true);
if (DATA.focus && !(DATA.old && DATA.old._action)) { const card = $('results').querySelector('[data-view="' + DATA.focus + '"]'); card?.closest('article')?.scrollIntoView({block: 'center'}); }
})();
</script>
@endpush
