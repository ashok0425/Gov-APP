@extends('layout.master')
{{--
    नगद / बैंक (Cash & bank), as in the Nepal Connect reference: balance and
    today's in / out, "+ move money between accounts" (draft or posted),
    each account's balance and running ledger, the bank reconciliation with
    its history, and the transfer records (posted, drafts, reversed) with
    view, print and reversal by reason.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.nccash .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.nccash .three button{width:100%}
.nccash .acc{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:0 0 12px}
.nccash .acc div{background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px 12px}
.nccash .acc small{display:block;color:#85727a}.nccash .acc strong{font-size:20px;color:#741128}
.nccash .bar{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px;flex-wrap:wrap}
.nccash .bar h2{color:#741128;font-size:18px;margin:0}
.nccash table.led{width:100%;border-collapse:collapse;font-size:14px}
.nccash table.led th,.nccash table.led td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left}
.nccash table.led .n{text-align:right;white-space:nowrap}
.nccash .scroll{max-height:420px;overflow:auto}
.nccash details.bcard{margin:14px 0}
.nccash details.bcard summary{cursor:pointer;color:#741128;font-weight:700}
.nccash .recon{background:#f7eff2;border-radius:10px;padding:10px 14px;margin-top:10px}
.nccash-dlg{width:min(96vw,620px)}
.nccash-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}.nccash-dlg dt{color:#741128;font-weight:600}.nccash-dlg dd{margin:0}
@media(max-width:700px){.nccash table.led thead{display:none}.nccash table.led tr{display:block;border:1px solid #eadde3;border-radius:9px;margin-bottom:8px;padding:6px}.nccash table.led td{display:flex;justify-content:space-between;border:0;padding:3px 6px}.nccash table.led td:before{content:attr(data-l);color:#85727a;font-size:12px}}
</style>

<div class="ncpos ncbill nccash" id="nccash">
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
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.cash.transfer') }}" enctype="multipart/form-data" hidden>
                @csrf
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="voucher_id" id="voucherId">
                <section class="bcard customer-section">
                    <div class="section-identity"><h2 id="formTitle"></h2><p id="formSub"></p></div>
                    <div class="fields">
                        <div><label for="date" id="lDate"></label><input type="date" id="date" name="date"><small class="field-hint" id="dateBs"></small></div>
                        <div><label for="amount" id="lAmount"></label><input type="number" id="amount" name="amount" min="0.01" step="0.01" inputmode="decimal"></div>
                        <div><label for="from" id="lFrom"></label><select id="from" name="from" data-no-search></select><small class="field-hint" id="fromBal"></small></div>
                        <div><label for="to" id="lTo"></label><select id="to" name="to" data-no-search></select><small class="field-hint" id="toBal"></small></div>
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"></div>
                        <div><label for="attachment" id="lAttachment"></label><input type="file" id="attachment" name="attachment" accept="image/png,image/jpeg,application/pdf"><small class="field-hint" id="keptFile"></small></div>
                        <div style="grid-column:1/-1"><label for="narration" id="lNote"></label><textarea id="narration" name="narration" rows="2" maxlength="255"></textarea></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any() && ! isset($oldInput['statement_balance']))@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="three"><button type="button" id="clearBtn"></button><button type="button" id="draftBtn"></button><button type="button" class="primary" id="postBtn"></button></div>
                </section>
            </form>
        @endif

        <section class="bcard" style="margin:14px 0">
            <div class="bar"><h2 id="balTitle"></h2></div>
            <div class="acc" id="accounts"></div>
            <p class="field-hint" id="namedAccounts"></p>
            <div class="bar"><label for="ledgerAccount" id="lLedger" style="margin:0"></label><select id="ledgerAccount" data-no-search style="width:auto"></select></div>
            <div class="scroll" id="ledger"></div>
        </section>

        <details class="bcard" id="reconcile" @if (isset($oldInput['statement_balance'])) open @endif>
            <summary id="recTitle"></summary>
            @if ($can['create'])
            <form method="POST" action="{{ route('accounts.cash.reconcile') }}" id="recForm" style="margin-top:10px">
                @csrf
                <div class="fields">
                    <div><label for="recAccount" id="lRecAccount"></label><select id="recAccount" name="account" data-no-search></select></div>
                    <div><label for="recDate" id="lRecDate"></label><input type="date" id="recDate" name="statement_date" required></div>
                    <div><label for="recBalance" id="lRecBalance"></label><input type="number" step="0.01" id="recBalance" name="statement_balance" required></div>
                    <div><label for="recNote" id="lRecNote"></label><input id="recNote" name="note" maxlength="255"></div>
                </div>
                <div class="recon" id="recResult"></div>
                @if ($errors->any() && isset($oldInput['statement_balance']))<div class="form-errors">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
                <div class="three" style="grid-template-columns:1fr 1fr"><button type="button" id="recCalc"></button><button class="primary" id="recSave"></button></div>
            </form>
            @endif
            <div id="recHistory" style="margin-top:12px"></div>
        </details>

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fPeriodLabel"></span><select id="fPeriod" data-no-search></select></label>
                <label id="fFromWrap" hidden><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label id="fToWrap" hidden><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="printList"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg nccash-dlg">
    <div id="viewContent"></div>
    <form id="reverseForm" method="POST" hidden>
        @csrf
        <label for="reason" id="lReason"></label><textarea id="reason" name="reason" rows="2" maxlength="255" required style="width:100%"></textarea>
        <div class="dialog-actions"><button type="button" id="cancelReverse"></button><button type="submit" class="primary" id="confirmReverse"></button></div>
    </form>
    <div class="dialog-actions" id="viewActions"></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    accounts: @json($accounts),
    moneyAccounts: @json($moneyAccounts),
    transfers: @json($transfers),
    reconciliations: @json($reconciliations),
    can: @json($can),
    old: @json($oldInput ?: null),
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
const STATE = {posted: ['लागू', 'Posted'], draft: ['मस्यौदा', 'Draft'], reversed: ['उल्टाइएको', 'Reversed']};
const NAMES = {cash: ['नगद', 'Cash in hand'], bank: ['बैंक खाता', 'Bank account'], digital: ['QR / डिजिटल वालेट', 'QR / digital wallet']};
const accName = a => a ? (NAMES[a.key] ? t(NAMES[a.key][0], NAMES[a.key][1]) : a.name) : '';
const byId = id => DATA.accounts.find(a => String(a.id) === String(id));

/* ---------- Top, figures, balances ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('नगद / बैंक', 'Cash & Bank');
    $('pageHint').textContent = t('नगद, बैंक र QR को मौज्दात, आज आएको-गएको, खाताबीच रकम सार्ने र बैंक मिलान।', 'Cash, bank and QR balances, today\'s money in and out, transfers and bank reconciliation.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const A = DATA.accounts;
    $('metrics').innerHTML = [[t('मौज्दात', 'Balance'), money(A.reduce((n, a) => n + a.balance, 0)), 'received'], [t('आज आएको', 'Today inflow'), money(A.reduce((n, a) => n + a.in, 0)), ''], [t('आज गएको', 'Today outflow'), money(A.reduce((n, a) => n + a.out, 0)), '']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('खाताबीच रकम सार्नुहोस्', 'Move money between accounts');
    $('balTitle').textContent = t('खाताको मौज्दात', 'Account balances');
    $('accounts').innerHTML = A.map(a => '<div><small>' + esc(accName(a)) + ' · ' + esc(a.code) + '</small><strong>' + money(a.balance) + '</strong><small>' + t('आज: +', 'Today: +') + money(a.in) + ' / −' + money(a.out) + '</small></div>').join('');
    $('namedAccounts').textContent = DATA.moneyAccounts.length ? t('दर्ता भएका बैंक / वालेट खाता: ', 'Registered bank / wallet accounts: ') + DATA.moneyAccounts.map(a => a.label).join(' · ') : '';
    $('lLedger').textContent = t('खाताको विवरण', 'Account ledger');
    const v = $('ledgerAccount').value; $('ledgerAccount').innerHTML = A.map(a => '<option value="' + a.id + '">' + esc(accName(a)) + '</option>').join(''); if (v) $('ledgerAccount').value = v;
    paintLedger();
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
function paintLedger() {
    const a = byId($('ledgerAccount').value) || DATA.accounts[0];
    if (!a) { $('ledger').innerHTML = ''; return; }
    const h = [t('मिति', 'Date'), t('विवरण', 'Particulars'), t('आएको', 'In'), t('गएको', 'Out'), t('मौज्दात', 'Balance')];
    $('ledger').innerHTML = '<p class="field-hint">' + t('सुरु मौज्दात: ', 'Opening balance: ') + money(a.opening) + ' · ' + t('हालको मौज्दात: ', 'Balance now: ') + money(a.balance) + '</p>'
        + (a.lines.length ? '<table class="led"><thead><tr>' + h.map((x, i) => '<th class="' + (i > 1 ? 'n' : '') + '">' + esc(x) + '</th>').join('') + '</tr></thead><tbody>' + a.lines.map(l => '<tr><td data-l="' + esc(h[0]) + '">' + esc(l.bs) + '</td><td data-l="' + esc(h[1]) + '">' + (l.url ? '<a href="' + esc(l.url) + '">' + esc(l.label) + '</a>' : esc(l.label)) + ' <small>' + esc(l.group) + '</small></td><td class="n" data-l="' + esc(h[2]) + '">' + (l.debit ? money(l.debit) : '') + '</td><td class="n" data-l="' + esc(h[3]) + '">' + (l.credit ? money(l.credit) : '') + '</td><td class="n" data-l="' + esc(h[4]) + '">' + money(l.balance) + '</td></tr>').join('') + '</tbody></table>' : '<p class="field-hint">' + t('कारोबार छैन।', 'No entries.') + '</p>');
}
$('ledgerAccount').onchange = paintLedger;

/* ---------- Transfer form ---------- */
function paintForm() {
    if (!$('entryForm')) return;
    $('formTitle').textContent = t('रकम सार्नुहोस्', 'Transfer'); $('formSub').textContent = t('नगद बैंकमा जम्मा, बैंकबाट झिकेको वा QR बाट सारेको रकम।', 'Cash deposited in the bank, drawn out, or moved from QR.');
    $('lDate').textContent = t('मिति *', 'Date *'); $('lAmount').textContent = t('रकम (रु.) *', 'Amount (Rs.) *');
    $('lFrom').textContent = t('कुन खाताबाट *', 'Source account *'); $('lTo').textContent = t('कुन खातामा *', 'Destination *');
    for (const id of ['from', 'to']) { const v = $(id).value; $(id).innerHTML = '<option value="">' + t('— छान्नुहोस् —', '— Select —') + '</option>' + DATA.accounts.map(a => '<option value="' + a.id + '">' + esc(accName(a)) + '</option>').join(''); $(id).value = v; }
    $('lReference').textContent = t('सन्दर्भ / भौचर नम्बर', 'Reference / slip number'); $('lAttachment').textContent = t('प्रमाण — JPG, PNG वा PDF, १ MB सम्म', 'Document — JPG, PNG or PDF, up to 1 MB');
    $('lNote').textContent = t('विवरण', 'Description');
    $('clearBtn').textContent = t('खाली गर्नुहोस्', 'Clear'); $('draftBtn').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft'); $('postBtn').textContent = t('लागू गर्नुहोस्', 'Post');
    balances();
}
function balances() {
    const f = byId($('from').value), to = byId($('to').value);
    $('fromBal').textContent = f ? t('मौज्दात: रु. ', 'Balance: Rs. ') + money(f.balance) : ''; $('toBal').textContent = to ? t('मौज्दात: रु. ', 'Balance: Rs. ') + money(to.balance) : '';
}
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('voucherId').value = ''; $('keptFile').textContent = ''; $('formErrors').textContent = '';
    $('date').value = today(); $('date').oninput(); paintForm();
    const cash = DATA.accounts.find(a => a.key === 'cash'), bank = DATA.accounts.find(a => a.key === 'bank');
    if (cash) $('from').value = cash.id; if (bank) $('to').value = bank.id; balances();
}
function check() {
    const errors = [], f = byId($('from').value), amount = Number($('amount').value);
    if (!$('date').value) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.')); else if ($('date').value > today()) errors.push(t('भविष्यको मिति राख्न मिल्दैन।', 'The date cannot be in the future.'));
    if (!f || !$('to').value) errors.push(t('दुवै खाता छान्नुहोस्।', 'Choose both accounts.'));
    else if ($('from').value === $('to').value) errors.push(t('एउटै खाताभित्र सार्न मिल्दैन।', 'Choose two different accounts.'));
    if (!(amount > 0)) errors.push(t('रकम राख्नुहोस्।', 'Enter the amount.')); else if (f && amount > f.balance + 0.001) errors.push(t('खातामा यति रकम छैन: रु. ', 'Not enough in the account: Rs. ') + money(f.balance));
    const file = $('attachment').files[0]; if (file && (file.size > 1024 * 1024 || !['image/png', 'image/jpeg', 'application/pdf'].includes(file.type))) errors.push(t('JPG, PNG वा PDF अधिकतम १ MB राख्नुहोस्।', 'Use JPG, PNG or PDF up to 1 MB.'));
    $('formErrors').innerHTML = errors.map(e => '<div>• ' + esc(e) + '</div>').join('');
    return !errors.length;
}
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('date').oninput = () => { $('dateBs').textContent = bsOf($('date').value) ? t('वि.सं. ', 'BS ') + bsOf($('date').value) : ''; };
    $('from').onchange = $('to').onchange = balances;
    $('clearBtn').onclick = resetForm;
    $('draftBtn').onclick = () => { $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => { if (!check()) return; if (!confirm(t('यो रकम सार्ने पुष्टि गर्नुहुन्छ? लागू गरेपछि सच्याउन उल्टाउनुपर्छ।', 'Post this transfer? Once posted, a correction needs a reversal.'))) return; $('draftFlag').value = '0'; $('entryForm').submit(); };
}

/* ---------- Reconciliation ---------- */
function paintRecon() {
    $('recTitle').textContent = t('बैंक मिलान', 'Bank reconciliation');
    if ($('recForm')) {
        $('lRecAccount').textContent = t('खाता', 'Account'); $('lRecDate').textContent = t('बैंक विवरणको मिति', 'Statement date'); $('lRecBalance').textContent = t('बैंक विवरणअनुसार मौज्दात', 'Statement balance'); $('lRecNote').textContent = t('टिप्पणी', 'Note');
        const v = $('recAccount').value; $('recAccount').innerHTML = DATA.accounts.filter(a => a.key !== 'cash').map(a => '<option value="' + a.id + '">' + esc(accName(a)) + '</option>').join(''); if (v) $('recAccount').value = v;
        if (!$('recDate').value) $('recDate').value = today();
        $('recCalc').textContent = t('मिलान गर्नुहोस्', 'Reconcile'); $('recSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    }
    $('recHistory').innerHTML = DATA.reconciliations.length ? '<table class="led"><thead><tr><th>' + t('खाता', 'Account') + '</th><th>' + t('मिति', 'Date') + '</th><th class="n">' + t('बैंकअनुसार', 'Statement') + '</th><th class="n">' + t('हिसाबअनुसार', 'Books') + '</th><th class="n">' + t('फरक', 'Difference') + '</th><th>' + t('टिप्पणी', 'Note') + '</th></tr></thead><tbody>'
        + DATA.reconciliations.map(r => '<tr><td>' + esc(r.account) + '</td><td>' + esc(r.bs) + '</td><td class="n">' + money(r.statement) + '</td><td class="n">' + money(r.book) + '</td><td class="n" style="color:' + (Math.abs(r.difference) < 0.005 ? '#287650' : '#962938') + '">' + money(r.difference) + '</td><td>' + esc([r.note, r.by].filter(Boolean).join(' · ')) + '</td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('मिलान इतिहास छैन।', 'No reconciliations yet.') + '</p>';
}
function calc() {
    // Book balance on the statement date, from the account's running ledger.
    const a = byId($('recAccount').value), d = $('recDate').value, s = Number($('recBalance').value);
    if (!a || !d || $('recBalance').value === '') { $('recResult').textContent = t('खाता, मिति र बैंकको मौज्दात राख्नुहोस्।', 'Enter the account, date and statement balance.'); return; }
    const upto = a.lines.filter(l => l.date && l.date <= d), book = upto.length ? upto[0].balance : a.opening, diff = Math.round((s - book) * 100) / 100;
    $('recResult').innerHTML = t('हिसाबअनुसार मौज्दात: रु. ', 'Book balance: Rs. ') + '<b>' + money(book) + '</b> · ' + t('बैंकअनुसार: रु. ', 'Statement: Rs. ') + '<b>' + money(s) + '</b> · ' + t('फरक: रु. ', 'Difference: Rs. ') + '<b style="color:' + (Math.abs(diff) < 0.005 ? '#287650' : '#962938') + '">' + money(diff) + '</b>' + (Math.abs(diff) < 0.005 ? ' ✓' : '');
}
if ($('recForm')) { $('recCalc').onclick = calc; $('recBalance').oninput = calc; $('recAccount').onchange = calc; $('recDate').onchange = calc; }

/* ---------- Records ---------- */
const F = {q: '', state: '', period: '', from: '', to: ''};
function inPeriod(d) { if (!F.period) return true; if (F.period === 'today') return d === today(); if (F.period === 'month') return (d || '').slice(0, 7) === today().slice(0, 7); return (!F.from || d >= F.from) && (!F.to || d <= F.to); }
function filtered() { return DATA.transfers.filter(r => NCSearch.match([r.number, r.from, r.to, r.reference, r.narration].join(' '), F.q) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = t('रकम सारेको अभिलेख', 'Transfer records') + ' · ' + DATA.transfers.length;
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नम्बर, खाता वा विवरण', 'Number, account or description');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, t(STATE[k][0], STATE[k][1])])]);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All periods')], ['today', t('आज', 'Today')], ['month', t('यो महिना', 'This month')], ['custom', t('मिति छान्नुहोस्', 'Custom dates')]]);
    $('fFromWrap').hidden = $('fToWrap').hidden = F.period !== 'custom';
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('printList').textContent = t('सूची प्रिन्ट', 'Print list');
    const list = filtered();
    $('count').textContent = t('मिल्ने अभिलेख: ', 'Matching records: ') + list.length + ' · ' + t('लागू रकम: ', 'Posted amount: ') + money(list.filter(r => r.status === 'posted' && !r.reversalOf).reduce((n, r) => n + r.amount, 0));
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc((r.from || '—') + ' → ' + (r.to || '—')) + '</h4><small>' + esc([r.reversalOf ? t('उल्टाइएको: ', 'Reverses: ') + r.reversalOf : '', r.reference, r.narration].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('रकम', 'Amount') + '</small><strong>' + money(r.amount) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'posted' ? 'paid' : r.status === 'reversed' ? 'overdue' : '') + '">' + esc(t(STATE[r.status][0], STATE[r.status][1])) + '</span><div><button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer></article>').join('') || '<p>' + t('अभिलेख छैन।', 'No records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.transfers.find(r => String(r.id) === b.dataset.view)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fState', 'state'], ['fPeriod', 'period'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState', 'fPeriod', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
const heads = () => [t('नम्बर', 'Number'), t('मिति', 'Date'), t('कहाँबाट', 'From'), t('कहाँ', 'To'), t('रकम', 'Amount'), t('सन्दर्भ', 'Reference'), t('विवरण', 'Description'), t('अवस्था', 'Status')];
const rows = () => filtered().map(r => [r.number, r.date, r.from || '', r.to || '', r.amount, r.reference || '', r.narration || '', t(STATE[r.status][0], STATE[r.status][1])]);
$('csv').onclick = () => { const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"'; const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [heads(), ...rows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'transfers-' + today() + '.csv'; a.click(); };
function printHTML(title, body) { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}</style>' + body); w.document.close(); setTimeout(() => w.print(), 300); }
$('printList').onclick = () => printHTML($('recordsTitle').textContent, '<h2>' + esc($('recordsTitle').textContent) + '</h2><table><thead><tr>' + heads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.map(v => '<td>' + esc(typeof v === 'number' ? money(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>');
function view(r) {
    const list = [[t('मिति', 'Date'), r.bs + ' (' + r.date + ')'], [t('कहाँबाट', 'From'), r.from], [t('कहाँ', 'To'), r.to], [t('रकम', 'Amount'), t('रु. ', 'Rs. ') + money(r.amount)], [t('सन्दर्भ', 'Reference'), r.reference], [t('विवरण', 'Description'), r.narration], [t('अवस्था', 'Status'), t(STATE[r.status][0], STATE[r.status][1])], [t('उल्टाइएको भौचर', 'Reverses'), r.reversalOf], [t('उल्टाउने कारण', 'Reversal reason'), r.reason ? r.reason + (r.reversedBy ? ' · ' + r.reversedBy : '') : ''], [t('गर्ने', 'By'), r.by]];
    $('viewContent').innerHTML = '<h2 style="color:#741128">' + esc(t('रकम सारेको', 'Transfer') + ' · ' + r.number) + '</h2><dl>' + list.filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>' + (r.file ? '<p><a href="' + esc(r.file.url) + '" target="_blank">📎 ' + esc(r.file.name) + '</a></p>' : '');
    const acts = [['print', t('प्रिन्ट', 'Print')], ...(r.status === 'draft' && DATA.can.create ? [['open', t('खोलेर लागू गर्नुहोस्', 'Open and post')], ['delete', t('मस्यौदा हटाउनुहोस्', 'Delete draft')]] : []), ...(r.reverse && DATA.can.delete ? [['reverse', t('उल्टाउनुहोस्', 'Reverse')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = acts.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('');
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') printHTML(r.number, $('viewContent').innerHTML);
        if (k === 'reverse') { $('reverseForm').hidden = false; $('reverseForm').action = r.reverse; $('viewActions').hidden = true; $('reason').focus(); }
        if (k === 'delete' && confirm(t('यो मस्यौदा हटाउने?', 'Delete this draft?'))) { const f = document.createElement('form'); f.method = 'POST'; f.action = r.destroy; f.innerHTML = '<input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">'; document.body.append(f); f.submit(); }
        if (k === 'open') { $('viewDialog').close(); resetForm(); $('entryForm').hidden = false; $('voucherId').value = r.id; $('date').value = r.date || today(); $('date').oninput(); if (r.fromId) $('from').value = r.fromId; if (r.toId) $('to').value = r.toId; $('amount').value = r.amount || ''; $('reference').value = r.reference || ''; $('narration').value = r.narration || ''; $('keptFile').textContent = r.file ? t('राखिएको: ', 'Kept: ') + r.file.name : ''; balances(); $('entryForm').scrollIntoView({behavior: 'smooth'}); }
    };
    $('lReason').textContent = t('उल्टाउने कारण *', 'Reason for reversal *'); $('cancelReverse').textContent = t('रद्द', 'Cancel'); $('confirmReverse').textContent = t('उल्टाउने पुष्टि गर्नुहोस्', 'Confirm reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecon(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
resetForm();
render();
if ($('entryForm') && DATA.old && DATA.old.from !== undefined) {
    $('entryForm').hidden = false; for (const k of ['date', 'amount', 'from', 'to', 'reference', 'narration']) if (DATA.old[k]) $(k).value = DATA.old[k];
    if (DATA.old.voucher_id) $('voucherId').value = DATA.old.voucher_id; $('date').oninput(); balances();
}
})();
</script>
@endpush
