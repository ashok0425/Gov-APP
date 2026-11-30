@extends('layout.master')
{{--
    ग्राहक / आपूर्तिकर्ता व्यवस्थापन, as in the Nepal Connect reference:
    figures, "+ add", the records (search, status, CSV, preview) with edit and
    delete (locked once in use), the add / edit popup with the opening
    balance (set once, when added), corrections waiting for approval, and
    the change history. ?type=customer|supplier picks the side.
--}}
@php
    $oldInput = session()->getOldInput();
    $customer = $type === 'customer';
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncparty .lock{display:block;color:#962938;font-size:12px;margin-top:4px}
.ncparty details.bcard{margin-top:14px}
.ncparty details.bcard summary{cursor:pointer;color:#741128;font-weight:700}
.ncparty .req{border-top:1px solid #eadde3;padding:10px 0;font-size:14px}
.ncparty .req ul{margin:4px 0 6px 18px;padding:0}
.ncparty .req form{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px}
.ncparty .req input{flex:1 1 200px;min-height:38px}
.ncparty .req .approve{background:#287650;border-color:#287650;color:#fff}
.ncparty-dlg{width:min(96vw,680px);max-height:94dvh;overflow:auto}
.ncparty-dlg h2{color:#741128;font-size:20px;margin:0 0 10px}
.ncparty-dlg .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.ncparty-dlg .full{grid-column:1/-1}
.ncparty-dlg details{border:1px solid #eadde3;border-radius:10px;padding:8px 12px}
.ncparty-dlg details summary{cursor:pointer;color:#741128;font-weight:600}
.ncparty-dlg .check{display:flex;gap:8px;align-items:center;font-weight:600}
.ncparty-dlg .check input{width:auto;min-height:0}
.ncparty-dlg .choices{display:flex;gap:16px;flex-wrap:wrap;margin:4px 0}
.ncparty-dlg .choices label{display:flex;gap:6px;align-items:center;font-weight:400}
.ncparty-dlg .choices input{width:auto;min-height:0}
.ncparty-dlg .suggest{font-size:13px;color:#8a5a12;margin-top:4px}
.ncparty-dlg .request{background:#fff8ec;border:1px solid #f0d9b5;border-radius:9px;padding:9px 12px}
@media(max-width:640px){.ncparty-dlg .grid{grid-template-columns:1fr}}
</style>

<div class="ncpos ncbill ncparty" id="ncparty">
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
        @if ($can['create'])
            <button type="button" class="begin-bill" id="begin"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
        @endif
        @if ($errors->any() && ! ($oldInput['name'] ?? null))<div class="form-errors" style="margin:0 0 12px">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fDueLabel"></span><select id="fDue" data-no-search></select></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>

        <details class="bcard" id="approvals"><summary id="approvalsTitle"></summary><p class="field-hint" id="approvalsHint"></p><div id="approvalRows"></div></details>
        <details class="bcard" id="historyPanel"><summary id="historyTitle"></summary><input type="search" id="historySearch" style="margin:8px 0"><div id="historyRows"></div></details>
    </div>
</div>

@if ($can['create'] || $can['edit'])
<dialog id="editor" class="ncpos-dlg ncparty-dlg">
    <form id="form" method="POST" action="{{ route('accounts.parties.store') }}">
        @csrf
        <input type="hidden" name="_method" id="formMethod" value="POST">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="from" value="list">
        <input type="hidden" name="editing" id="editing">
        <h2 id="formTitle"></h2>
        <div class="grid">
            <div><label for="f-name" id="lName"></label><input id="f-name" name="name" maxlength="255" required><div class="suggest" id="suggest"></div></div>
            <div><label for="f-code" id="lCode"></label><input id="f-code" name="code" maxlength="50" pattern="[A-Za-z0-9_\-]+"></div>
            <div class="full" id="spellWrap" hidden><label for="f-reason" id="lSpell"></label><input id="f-reason" name="correction_reason" maxlength="255"></div>
            <div><label for="f-phone" id="lPhone"></label><input id="f-phone" name="phone" type="tel" maxlength="30"></div>
            <div><label for="f-address" id="lAddress"></label><input id="f-address" name="address" maxlength="255"></div>
            <div><label for="f-pan" id="lPan"></label><input id="f-pan" name="tax_number" maxlength="50"></div>
            <div><label for="f-email" id="lEmail"></label><input id="f-email" name="email" type="email" maxlength="255"></div>
            @if ($customer)
                <div><label for="f-credit" id="lCredit"></label><input id="f-credit" name="credit_limit" type="number" min="0" step="0.01"></div>
            @else
                <div><label for="f-role" id="lRole"></label><select id="f-role" name="role" data-no-search>@foreach (\App\Models\Party::ROLES as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach</select></div>
            @endif
            <details class="full" id="more">
                <summary id="moreTitle"></summary>
                <label class="check"><input type="checkbox" id="hasOpening"><span id="lHasOpening"></span></label>
                <p class="field-hint" id="openingHint"></p>
                <div class="grid" id="openingFields">
                    <div><label for="f-opening" id="lOpening"></label><input id="f-opening" name="opening_balance" type="number" min="0" step="0.01"></div>
                    <div class="full"><span id="lDirection" style="font-weight:600;color:#581e2b"></span>
                        <div class="choices"><label><input type="radio" name="opening_direction" value="due" checked><span id="lDue"></span></label><label><input type="radio" name="opening_direction" value="advance"><span id="lAdvance"></span></label></div>
                        <p class="field-hint" id="directionHint"></p>
                    </div>
                    <div><label for="f-odate" id="lODate"></label><input id="f-odate" name="opening_date" type="date"></div>
                    <div><label for="f-odue" id="lODue"></label><input id="f-odue" name="opening_due_date" type="date"><p class="field-hint" id="dueHint"></p></div>
                </div>
                <label class="check" style="margin-top:10px"><input type="checkbox" name="status" value="1" id="f-active" checked><span id="lActive"></span></label>
                <p class="field-hint" id="activeHint"></p>
            </details>
            <div class="full"><label for="f-note" id="lNote"></label><input id="f-note" name="note" maxlength="1000"></div>
            <div class="full request" id="requestWrap" hidden><label for="f-request" id="lRequest"></label><input id="f-request" name="request_reason" maxlength="255"><p class="field-hint" id="requestHint"></p></div>
        </div>
        <div class="form-errors" id="formError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="cancel"></button><button type="submit" class="primary" id="save"></button></div>
    </form>
</dialog>
@endif
<dialog id="report" class="ncpos-dlg ncparty-dlg" style="width:min(96vw,900px)">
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
    type: @json($type),
    records: @json($records),
    corrections: @json($corrections),
    history: @json($history),
    can: @json($can),
    old: @json($oldInput ?: null),
    errors: @json($errors->all()),
    store: @json(route('accounts.parties.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch, C = DATA.type === 'customer';
let lang = DATA.lang, editing = null;
const t = (n, e) => lang === 'en' ? e : n,
    who = (cn, ce, sn, se) => C ? t(cn, ce) : t(sn, se),
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    key = v => String(v || '').normalize('NFC').trim().toLowerCase().replace(/\s+/g, ' '),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const FIELDS = {name: ['नाम', 'Name'], role: ['भूमिका', 'Role'], phone: ['फोन', 'Phone'], email: ['इमेल', 'Email'], address: ['ठेगाना', 'Address'], tax_number: ['PAN / VAT', 'PAN / VAT'], credit_limit: ['उधारो सीमा', 'Credit limit'], note: ['विवरण', 'Description'], status: ['सक्रिय अवस्था', 'Active status'], code: ['ID', 'ID'], opening_balance: ['सुरु बक्यौता', 'Opening balance']};
const show = (k, v) => v === null || v === undefined || v === '' ? t('खाली', 'Empty') : k === 'status' ? (Number(v) ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')) : String(v);

/* ---------- Top and figures ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = who('ग्राहक व्यवस्थापन', 'Customer management', 'आपूर्तिकर्ता व्यवस्थापन', 'Supplier management');
    $('pageHint').textContent = who('ग्राहकको परिचय, सम्पर्क र सुरु बक्यौता।', 'Customer identities, contact details and opening balances.', 'आपूर्तिकर्ताको परिचय, सम्पर्क र सुरु बक्यौता।', 'Supplier identities, contact details and opening balances.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, due = R.reduce((n, r) => n + Math.max(0, r.balance), 0);
    $('metrics').innerHTML = [[who('जम्मा ग्राहक', 'Total customers', 'जम्मा आपूर्तिकर्ता', 'Total suppliers'), R.length, ''], [who('सक्रिय ग्राहक', 'Active customers', 'सक्रिय आपूर्तिकर्ता', 'Active suppliers'), R.filter(r => r.active).length, 'received'], [who('लिन बाँकी', 'Receivable', 'तिर्न बाँकी', 'Payable'), 'रु. ' + money(due), '']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = who('नयाँ ग्राहक थप्नुहोस्', 'Add customer', 'नयाँ आपूर्तिकर्ता थप्नुहोस्', 'Add supplier');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- Records ---------- */
const F = {q: '', state: '', due: ''};
function filtered() {
    return DATA.records.filter(r => NCSearch.match(key([r.name, r.code, r.phone, r.address, r.email, r.pan].join(' ')), F.q) && (!F.state || (F.state === 'active' ? r.active : !r.active))
        && (!F.due || (F.due === 'due' ? r.balance > 0.004 : F.due === 'advance' ? r.balance < -0.004 : Math.abs(r.balance) <= 0.004)));
}
function paintRecords() {
    $('recordsTitle').textContent = who('ग्राहक अभिलेख', 'Customer records', 'आपूर्तिकर्ता अभिलेख', 'Supplier records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नाम, ID, फोन वा ठेगानाबाट खोज्नुहोस्', 'Search name, ID, phone or address');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fDueLabel').textContent = t('बाँकी', 'Balance');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')]]);
    fill($('fDue'), [['', t('सबै', 'All')], ['due', who('लिन बाँकी भएका', 'Owing us', 'तिर्न बाँकी भएका', 'We owe')], ['advance', t('अग्रिम भएका', 'With advance')], ['clear', t('हिसाब मिलेका', 'Settled')]]);
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = Object.values(F).some(Boolean) ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.code || '—') + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.name) + '</h4><small>' + esc([r.phone, r.address].filter(Boolean).join(' · ') || '—') + '</small>'
        + '<div class="archive-metrics"><div><small>PAN / VAT</small><strong>' + esc(r.pan || '—') + '</strong></div><div><small>' + t('सुरु बक्यौता', 'Opening balance') + '</small><strong>' + money(r.opening) + (r.opening && r.direction === 'advance' ? ' · ' + t('अग्रिम', 'advance') : '') + '</strong></div><div><small>' + who('लिन बाँकी', 'Receivable', 'तिर्न बाँकी', 'Payable') + '</small><strong>' + money(r.balance) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.active ? 'paid' : 'overdue') + '">' + (r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')) + (r.pending ? ' · ' + t('सुधार स्वीकृति बाँकी', 'correction pending') : '') + '</span><div>'
        + '<a href="' + esc(r.show) + '"><button type="button">' + t('खाता', 'Ledger') + '</button></a> '
        + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
        + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button' + (r.used ? ' disabled' : '') + '>' + t('हटाउनुहोस्', 'Delete') + '</button></form>' : '')
        + '</div></footer>' + (r.used && DATA.can.delete ? '<span class="lock">' + t('प्रयोगमा छ—हटाउन मिल्दैन। निष्क्रिय बनाउन सक्नुहुन्छ।', 'In use: cannot delete. Mark inactive instead.') + '</span>' : '') + '</article>').join('') || '<p>' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
    paintApprovals(); paintHistory();
}
function paintApprovals() {
    const rows = DATA.corrections, pending = rows.filter(c => c.status === 'pending');
    $('approvalsTitle').textContent = t('सच्याउने अनुरोध र निर्णय', 'Correction requests and decisions') + ' · ' + pending.length + ' / ' + rows.length;
    $('approvalsHint').textContent = who('प्रयोगमा रहेका ग्राहकको विवरण आधिकारिक व्यक्तिको स्वीकृतिपछि मात्र बदलिन्छ।', 'A customer already on bills changes only after the owner approves.', 'प्रयोगमा रहेका आपूर्तिकर्ताको विवरण आधिकारिक व्यक्तिको स्वीकृतिपछि मात्र बदलिन्छ।', 'A supplier already on bills changes only after the owner approves.');
    $('approvalRows').innerHTML = rows.map(c => '<div class="req"><strong>' + esc((c.code || '') + ' · ' + c.party) + '</strong> · <small>' + esc(c.status === 'pending' ? t('स्वीकृति बाँकी', 'Pending approval') : c.status === 'approved' ? t('स्वीकृत', 'Approved') : t('अस्वीकृत', 'Rejected')) + ' · ' + esc(c.at) + (c.by ? ' · ' + esc(c.by) : '') + '</small>'
        + '<p style="margin:4px 0">' + t('कारण: ', 'Reason: ') + esc(c.reason) + '</p><ul>' + c.changes.map(([k, a, b]) => '<li>' + esc(FIELDS[k] ? t(FIELDS[k][0], FIELDS[k][1]) : k) + ': ' + esc(show(k, a)) + ' → ' + esc(show(k, b)) + '</li>').join('') + '</ul>'
        + (c.decidedBy ? '<small>' + t('निर्णय: ', 'Decided by: ') + esc(c.decidedBy) + (c.note ? ' · ' + esc(c.note) : '') + '</small>' : '')
        + (c.status === 'pending' && DATA.can.approve ? '<form method="POST" action="' + esc(c.approve) + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input name="note" maxlength="255" placeholder="' + esc(t('निर्णय टिप्पणी — ऐच्छिक', 'Decision note — optional')) + '"><button class="approve">' + t('स्वीकृत', 'Approve') + '</button><button formaction="' + esc(c.reject) + '">' + t('अस्वीकार', 'Reject') + '</button></form>' : '')
        + '</div>').join('') || '<p class="field-hint">' + t('अनुरोध छैन।', 'No requests.') + '</p>';
}
function paintHistory() {
    const q = key($('historySearch').value), rows = DATA.history.filter(h => NCSearch.match(key((h.party || '') + ' ' + (h.code || '')), q));
    $('historyTitle').textContent = t('परिवर्तन इतिहास', 'Change history') + ' · ' + DATA.history.length;
    $('historySearch').placeholder = who('ग्राहकको नाम वा ID बाट खोज्नुहोस्', 'Search customer name or ID', 'आपूर्तिकर्ताको नाम वा ID बाट खोज्नुहोस्', 'Search supplier name or ID');
    $('historyRows').innerHTML = rows.map(h => '<div class="req"><strong>' + esc(h.party + ' · ' + (h.code || '—')) + '</strong> · <small>' + esc(h.at) + (h.by ? ' · ' + esc(h.by) : '') + '</small><ul>'
        + Object.entries(h.changes || {}).map(([k, [a, b]]) => '<li>' + esc(FIELDS[k] ? t(FIELDS[k][0], FIELDS[k][1]) : k) + ': ' + esc(show(k, a)) + ' → ' + esc(show(k, b)) + '</li>').join('') + '</ul></div>').join('') || '<p class="field-hint">' + t('परिवर्तन इतिहास भेटिएन।', 'No history found.') + '</p>';
}
$('historySearch').oninput = paintHistory;
$('results').onclick = e => { const b = e.target.closest('[data-edit]'); if (b) open(DATA.records.find(r => String(r.id) === b.dataset.edit)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fDue').onchange = () => { F.due = $('fDue').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.state = F.due = ''; $('fq').value = $('fState').value = $('fDue').value = ''; paintRecords(); };
const table = () => [[t('ID', 'ID'), t('नाम', 'Name'), t('फोन', 'Phone'), t('ठेगाना', 'Address'), 'PAN / VAT', t('इमेल', 'Email'), t('सुरु बक्यौता', 'Opening'), t('बाँकी', 'Balance'), t('अवस्था', 'Status')],
    filtered().map(r => [r.code, r.name, r.phone, r.address, r.pan, r.email, (r.direction === 'advance' ? -r.opening : r.opening), r.balance, r.active ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')])];
$('csv').onclick = () => {
    const [head, rows] = table(), c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = DATA.type + 's-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    const [head, rows] = table();
    $('reportContent').innerHTML = '<h2 style="color:#741128">' + esc($('pageTitle').textContent) + '</h2><table class="lines-table" style="width:100%"><thead><tr>' + head.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows.map(r => '<tr>' + r.map(v => '<td>' + esc(typeof v === 'number' ? money(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
    $('reportPrint').textContent = t('प्रिन्ट', 'Print'); $('reportClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('report').showModal();
};
$('reportClose').onclick = () => $('report').close();
$('reportPrint').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Records</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}</style>' + $('reportContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };

/* ---------- The add / edit popup ---------- */
function paintForm() {
    if (!$('form')) return;
    $('formTitle').textContent = editing ? who('ग्राहक सच्याउनुहोस्', 'Edit customer', 'आपूर्तिकर्ता सच्याउनुहोस्', 'Edit supplier') : who('नयाँ ग्राहक', 'New customer', 'नयाँ आपूर्तिकर्ता', 'New supplier');
    $('lName').textContent = t('नाम *', 'Name *'); $('lCode').textContent = who('ग्राहक ID — खाली छोडे स्वतः बन्छ', 'Customer ID — automatic if blank', 'आपूर्तिकर्ता ID — खाली छोडे स्वतः बन्छ', 'Supplier ID — automatic if blank');
    $('lSpell').textContent = t('हिज्जे सुधारको कारण *', 'Spelling-correction reason *');
    $('lPhone').textContent = t('फोन — ऐच्छिक', 'Phone — optional'); $('lAddress').textContent = t('ठेगाना — ऐच्छिक', 'Address — optional');
    $('lPan').textContent = t('PAN / VAT — ऐच्छिक', 'PAN / VAT — optional'); $('lEmail').textContent = t('इमेल — ऐच्छिक', 'Email — optional');
    if ($('lCredit')) $('lCredit').textContent = t('उधारो सीमा — ऐच्छिक', 'Credit limit — optional'); if ($('lRole')) $('lRole').textContent = t('भूमिका', 'Role');
    $('moreTitle').textContent = t('थप विवरण — सुरु मौज्दात', 'More details — opening balance');
    $('lHasOpening').textContent = t('सफ्टवेयर सुरु गर्नुअघि बक्यौता थियो', 'Opening balance existed before this software');
    $('openingHint').textContent = editing ? t('सुरु बक्यौता थप्दा मात्र राखिन्छ; पछि भुक्तानी वा समायोजनबाट मिलाउनुहोस्।', 'The opening balance is set only when adding; later, settle it through payments or adjustments.') : who('पुरानो हिसाब भए मात्र राख्नुहोस्। नयाँ उधारो बिक्री बिलमा राख्नुहोस्।', 'For pre-software balances only. New credit sales belong in sales invoices.', 'पुरानो हिसाब भए मात्र राख्नुहोस्। नयाँ उधारो खरिद बिलमा राख्नुहोस्।', 'For pre-software balances only. New credit purchases belong in purchase invoices.');
    $('lOpening').textContent = t('सुरु बक्यौता रकम', 'Opening balance'); $('lDirection').textContent = t('बक्यौताको प्रकार', 'Balance direction');
    $('lDue').textContent = who('ग्राहकबाट लिनुपर्ने', 'Receivable from customer', 'आपूर्तिकर्तालाई तिर्नुपर्ने', 'Payable to supplier');
    $('lAdvance').textContent = who('ग्राहकको अग्रिम रकम', 'Customer advance', 'आपूर्तिकर्तालाई दिएको अग्रिम', 'Advance to supplier');
    const adv = $('form').querySelector('[name=opening_direction]:checked')?.value === 'advance';
    $('directionHint').textContent = adv ? who('सफ्टवेयर सुरु गर्नुअघि ग्राहकले दिएको तर सामान वा सेवामा मिलाउन बाँकी रकम।', 'Money received from the customer before this software, still to apply to goods or services.', 'सफ्टवेयर सुरु गर्नुअघि आपूर्तिकर्तालाई दिएको तर सामानमा मिलाउन बाँकी रकम।', 'Money paid to the supplier before this software, still to apply to goods.') : who('सफ्टवेयर सुरु गर्नुअघि ग्राहकले तपाईंलाई तिर्न बाँकी रकम।', 'Money the customer owed you before this software.', 'सफ्टवेयर सुरु गर्नुअघि तपाईंले आपूर्तिकर्तालाई तिर्न बाँकी रकम।', 'Money you owed the supplier before this software.');
    $('lODate').textContent = t('सुरु बक्यौताको मिति', 'Opening balance date'); $('lODue').textContent = t('बुझ्ने/तिर्ने अन्तिम मिति — ऐच्छिक', 'Due date — optional');
    $('dueHint').textContent = t('पुरानो बक्यौताका लागि मात्र। नयाँ बिलको म्याद अलग हुन्छ।', 'For the opening balance only. New invoices have separate due dates.');
    $('lActive').textContent = t('सक्रिय', 'Active');
    $('activeHint').textContent = $('f-active').checked ? who('नयाँ बिक्रीमा छान्न उपलब्ध हुन्छ।', 'Available for new sales.', 'नयाँ खरिदमा छान्न उपलब्ध हुन्छ।', 'Available for new purchases.') : t('नयाँ सूचीमा लुक्छ; पुरानो हिसाब यथावत् रहन्छ।', 'Hidden from new selections; past records remain.');
    $('lNote').textContent = t('विवरण — ऐच्छिक', 'Description — optional');
    $('lRequest').textContent = t('सच्याउने अनुरोधको कारण *', 'Correction-request reason *');
    $('requestHint').textContent = who('यो ग्राहक प्रयोगमा छ। आधिकारिक व्यक्ति/एडमिनको स्वीकृतिपछि मात्र सुधार लागू हुन्छ।', 'This customer is in use. Changes apply only after owner/admin approval.', 'यो आपूर्तिकर्ता प्रयोगमा छ। आधिकारिक व्यक्ति/एडमिनको स्वीकृतिपछि मात्र सुधार लागू हुन्छ।', 'This supplier is in use. Changes apply only after owner/admin approval.');
    $('cancel').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('save').textContent = editing && editing.used && !DATA.can.approve ? t('सच्याउने अनुरोध पठाउनुहोस्', 'Send correction request') : t('सुरक्षित गर्नुहोस्', 'Save');
}
function open(r) {
    editing = r || null;
    $('form').reset(); $('formError').textContent = ''; $('suggest').textContent = '';
    $('form').action = r ? r.update : DATA.store; $('formMethod').value = r ? 'PUT' : 'POST'; $('editing').value = r ? r.id : '';
    $('f-name').value = r ? r.name : ''; $('f-code').value = r ? (r.code || '') : ''; $('f-code').readOnly = !!r;
    $('f-phone').value = r ? (r.phone || '') : ''; $('f-address').value = r ? (r.address || '') : ''; $('f-pan').value = r ? (r.pan || '') : ''; $('f-email').value = r ? (r.email || '') : '';
    if ($('f-credit')) $('f-credit').value = r && r.credit ? r.credit : ''; if ($('f-role')) $('f-role').value = r ? (r.role || 'supplier') : 'supplier';
    $('f-note').value = r ? (r.note || '') : ''; $('f-active').checked = r ? r.active : true;
    $('hasOpening').checked = !!(r && r.opening); $('hasOpening').disabled = !!r;
    $('f-opening').value = r ? r.opening : ''; $('f-odate').value = r ? (r.openingDate || '') : today(); $('f-odue').value = r ? (r.openingDue || '') : '';
    $('form').querySelector('[name=opening_direction][value=' + (r ? r.direction : 'due') + ']').checked = true;
    for (const el of $('openingFields').querySelectorAll('input')) el.disabled = !!r;
    $('openingFields').hidden = !$('hasOpening').checked;
    $('more').open = !!(r && r.opening);
    // In use: the name is fixed unless a spelling correction is asked for; other changes are requests.
    $('f-name').readOnly = !!(r && r.used);
    $('spellWrap').hidden = true;
    if (r && r.used) {
        const b = document.createElement('button'); b.type = 'button'; b.id = 'spellBtn'; b.textContent = t('हिज्जे मात्र सच्याउनुहोस्', 'Correct spelling only');
        $('spellBtn')?.remove(); $('f-name').after(b);
        b.onclick = () => { if (!confirm(who('उही ग्राहकको हिज्जे मात्र सच्याउने हो। फरक ग्राहक भए नयाँ दर्ता गर्नुहोस्। पुराना बिल बदलिँदैनन्।', 'Spelling correction for the same customer only. Add a new customer for a different person. Old bills stay as they are.', 'उही आपूर्तिकर्ताको हिज्जे मात्र सच्याउने हो। फरक भए नयाँ दर्ता गर्नुहोस्। पुराना बिल बदलिँदैनन्।', 'Spelling correction for the same supplier only. Add a new supplier for a different one. Old bills stay as they are.'))) return; $('f-name').readOnly = false; $('spellWrap').hidden = false; b.remove(); $('f-name').focus(); };
    } else $('spellBtn')?.remove();
    $('requestWrap').hidden = !(r && r.used && !DATA.can.approve);
    paintForm();
    $('editor').showModal();
}
if ($('form')) {
    $('begin') && ($('begin').onclick = () => open(null));
    $('cancel').onclick = () => $('editor').close();
    $('hasOpening').onchange = () => { $('openingFields').hidden = !$('hasOpening').checked; if (!$('hasOpening').checked) $('f-opening').value = ''; };
    $('f-active').onchange = paintForm;
    $('form').querySelectorAll('[name=opening_direction]').forEach(r => r.onchange = paintForm);
    $('f-name').oninput = () => {
        const q = key($('f-name').value), twins = q.length > 1 ? DATA.records.filter(r => (!editing || r.id !== editing.id) && key(r.name).includes(q)).slice(0, 3) : [];
        $('suggest').textContent = twins.length ? t('मिल्दाजुल्दा: ', 'Similar: ') + twins.map(r => r.name + (r.phone ? ' (' + r.phone + ')' : '')).join(', ') : '';
    };
    $('form').onsubmit = e => {
        const errors = [];
        if (!$('f-name').value.trim()) errors.push(t('नाम राख्नुहोस्।', 'Enter a name.'));
        const phone = $('f-phone').value.trim();
        if (DATA.records.some(r => (!editing || r.id !== editing.id) && key(r.name) === key($('f-name').value) && (r.phone || '').trim() === phone)) errors.push(t('यो नाम र फोनको अभिलेख पहिले नै छ।', 'A record with this name and phone already exists.'));
        if (!editing && $('hasOpening').checked) {
            if (!(Number($('f-opening').value) > 0)) errors.push(t('सुरु बक्यौता रकम शून्यभन्दा बढी राख्नुहोस्।', 'Enter an opening balance greater than zero.'));
            if (!$('f-odate').value) errors.push(t('सुरु बक्यौताको मिति राख्नुहोस्।', 'Enter the opening balance date.'));
            if ($('f-odue').value && $('f-odate').value && $('f-odue').value < $('f-odate').value) errors.push(t('अन्तिम मिति सुरु मितिभन्दा अगाडि हुन मिल्दैन।', 'Due date cannot precede the opening date.'));
        }
        if (!$('spellWrap').hidden && !$('f-reason').value.trim()) errors.push(t('हिज्जे सुधारको कारण राख्नुहोस्।', 'Enter the spelling-correction reason.'));
        if (!$('requestWrap').hidden && !$('f-request').value.trim()) errors.push(t('सच्याउने अनुरोधको कारण राख्नुहोस्।', 'Enter a correction-request reason.'));
        if (errors.length) { e.preventDefault(); $('formError').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); return; }
        if (!$('hasOpening').checked && !editing) { $('f-opening').value = ''; for (const el of $('openingFields').querySelectorAll('input')) el.disabled = true; }
    };
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); paintForm(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
if ($('form') && DATA.old && DATA.old.name !== undefined && DATA.old.from === 'list') {
    // Back with an error: the popup as it was sent.
    open(DATA.old.editing ? DATA.records.find(r => String(r.id) === String(DATA.old.editing)) : null);
    for (const [k, v] of Object.entries(DATA.old)) { const el = $('form').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'radio' && el.type !== 'checkbox' && !el.disabled) el.value = v; }
    if (DATA.old.correction_reason) { $('f-name').readOnly = false; $('spellWrap').hidden = false; $('spellBtn')?.remove(); }
    if (!DATA.old.editing && Number(DATA.old.opening_balance) > 0) { $('hasOpening').checked = true; $('openingFields').hidden = false; $('more').open = true; }
    $('formError').innerHTML = DATA.errors.map(e => '<div>• ' + esc(e) + '</div>').join('');
}
})();
</script>
@endpush
