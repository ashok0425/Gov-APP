@extends('layout.master')
{{--
    भौचर (Vouchers), as in the Nepal Connect reference: today's figures,
    "+ new voucher" — pick receipt / payment / journal / contra, then 1. the
    number, date and party, 2. the accounts with debit and credit (balanced),
    3. the description and documents — kept as a draft or reviewed and
    saved; the records (posted, drafts, reversed) with view, print with the
    signature lines, and reversal by reason.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncvch .types{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:0 0 12px}
.ncvch .types button{display:flex;gap:9px;align-items:center;text-align:left;padding:10px}
.ncvch .types button .ic{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#f7eff2;color:#741128;font-size:18px;flex:0 0 34px}
.ncvch .types button small{display:block;color:#85727a;font-size:12px}
.ncvch .types button[aria-pressed=true]{border-color:#741128;box-shadow:0 0 0 2px #741128 inset}
.ncvch .step{display:flex;gap:9px;align-items:center;color:#741128;font-size:17px;margin:16px 0 10px}
.ncvch .step span{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#741128;color:#fff;font-size:14px}
.ncvch .tip{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:14px;color:#581e2b;margin:0 0 10px}
.ncvch .lines .row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) minmax(0,1fr) 38px;gap:8px;margin-bottom:8px;align-items:center}
.ncvch .lines .head{font-size:13px;font-weight:700;color:#581e2b}
.ncvch .lines .row button{padding:4px;min-height:38px}
.ncvch .totals{background:#fffbfc;border:1px solid #eadde3;border-radius:9px;padding:8px 12px;font-size:15px}
.ncvch .totals .bad{color:#962938;font-weight:700}.ncvch .totals .ok{color:#287650;font-weight:700}
.ncvch .review{background:#fff8ec;border:1px solid #f0d9b5;border-radius:10px;padding:10px 14px;margin-top:12px}
.ncvch .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.ncvch .three button{width:100%}
.ncvch-dlg{width:min(96vw,720px)}
.ncvch-dlg table{width:100%;border-collapse:collapse;font-size:14px}.ncvch-dlg th,.ncvch-dlg td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left}.ncvch-dlg .n{text-align:right}
.ncvch-dlg dl{display:grid;grid-template-columns:34% 1fr;gap:4px 12px}.ncvch-dlg dt{color:#741128;font-weight:600}.ncvch-dlg dd{margin:0}
@media(max-width:700px){.ncvch .types{grid-template-columns:1fr 1fr}.ncvch .lines .row{grid-template-columns:1fr 1fr 38px}.ncvch .lines .row select{grid-column:1/-1}.ncvch .lines .head{display:none}}
</style>

<div class="ncpos ncbill ncvch" id="ncvch">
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
            <form id="entryForm" method="POST" action="{{ route('accounts.vouchers.store') }}" enctype="multipart/form-data" hidden>
                @csrf
                <input type="hidden" name="type" id="typeField" value="receipt">
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="voucher_id" id="voucherId">
                <section class="bcard customer-section">
                    <div class="section-identity"><h2 id="formTitle"></h2></div>
                    <div class="types" id="types"></div>
                    <h2 class="step"><span>1</span><b id="s1"></b></h2>
                    <div class="fields">
                        <div><label id="lNumber"></label><input id="number" readonly></div>
                        <div><label for="date" id="lDate"></label><input type="date" id="date" name="date"><small class="field-hint" id="dateBs"></small></div>
                        <div><label for="party" id="lParty"></label><select id="party" name="party_id"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select></div>
                    </div>
                    <h2 class="step"><span>2</span><b id="s2"></b></h2>
                    <p class="tip" id="tip"></p>
                    <div class="lines">
                        <div class="row head"><span id="hAccount"></span><span id="hDebit"></span><span id="hCredit"></span><span></span></div>
                        <div id="lines"></div>
                        <button type="button" id="addLine"></button>
                        @if ($can['accounts'])<a href="{{ route('accounts.ledger.index') }}" target="_blank" style="margin-left:10px" id="newAccount"></a>@endif
                    </div>
                    <div class="totals" id="totals" style="margin-top:10px"></div>
                    <h2 class="step"><span>3</span><b id="s3"></b></h2>
                    <div class="fields">
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"></div>
                        <div><label for="files" id="lFiles"></label><input type="file" id="files" name="files[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf"><small class="field-hint" id="keptFiles"></small></div>
                        <div style="grid-column:1/-1"><label for="narration" id="lNote"></label><textarea id="narration" name="narration" rows="2" maxlength="255"></textarea></div>
                    </div>
                    <div class="review" id="review" hidden></div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="three"><button type="button" id="clearBtn"></button><button type="button" id="draftBtn"></button><button type="button" class="primary" id="postBtn"></button></div>
                </section>
            </form>
        @endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fTypeLabel"></span><select id="fType" data-no-search></select></label>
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

<dialog id="viewDialog" class="ncpos-dlg ncvch-dlg">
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
    records: @json($records),
    accounts: @json($accounts),
    next: @json($next),
    can: @json($can),
    old: @json($oldInput ?: null),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, type = 'receipt', lines = [];
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100,
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const TYPES = {receipt: ['↓', 'प्राप्ति', 'Receipt'], payment: ['↑', 'भुक्तानी', 'Payment'], journal: ['≡', 'जर्नल', 'Journal'], contra: ['⇄', 'स्थानान्तरण', 'Contra']};
const TIPS = {receipt: ['नगद वा बैंकमा रकम आएको भौचर। प्राप्त खातामा डेबिट र सम्बन्धित खातामा क्रेडिट राख्नुहोस्।', 'Money received in cash or bank: debit the receiving account and credit the relevant account.'], payment: ['नगद वा बैंकबाट रकम गएको भौचर। सम्बन्धित खातामा डेबिट र रकम गएको खातामा क्रेडिट राख्नुहोस्।', 'Money paid from cash or bank: debit the relevant account and credit the paying account.'], journal: ['समायोजनका लागि सम्बन्धित खातामा डेबिट–क्रेडिट राख्नुहोस्। जस्तै: बैंक ब्याज वा छुटेको कारोबारको समायोजन।', 'Enter debit and credit lines for adjustments, such as bank interest or a missed transaction.'], contra: ['आफ्नै नगद तथा बैंक खाताबीच रकम सार्ने भौचर। आउने खातामा डेबिट र जाने खातामा क्रेडिट राख्नुहोस्।', 'Move money between your own cash and bank accounts: debit the destination and credit the source.']};
const STATE = {posted: ['लागू', 'Posted'], draft: ['मस्यौदा', 'Draft'], reversed: ['उल्टाइएको', 'Reversed']};
const typeName = k => TYPES[k] ? t(TYPES[k][1], TYPES[k][2]) : k;
const money1 = () => DATA.accounts.find(a => a.money && /cash|नगद/i.test(a.name))?.id || DATA.accounts.find(a => a.money)?.id || '';

/* ---------- Top and figures ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('भौचर', 'Vouchers');
    $('pageHint').textContent = t('प्राप्ति, भुक्तानी, समायोजन र खाताबीच रकम स्थानान्तरण', 'Receipts, payments, adjustments and account transfers');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const todays = DATA.records.filter(r => r.date === today() && r.status === 'posted' && !r.reversalOf);
    $('metrics').innerHTML = [[t('आजको रकम', 'Today\'s amount'), money(todays.reduce((n, r) => n + r.amount, 0)), 'received'], [t('आजका कारोबार', 'Today\'s transactions'), todays.length, ''], [t('मस्यौदा', 'Drafts'), DATA.records.filter(r => r.status === 'draft').length, '']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ भौचर', 'New voucher');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- The voucher form ---------- */
function accountOptions(selected) { return '<option value="">' + esc(t('— खाता छान्नुहोस् —', '— Select account —')) + '</option>' + DATA.accounts.filter(a => type !== 'contra' || a.money).map(a => '<option value="' + a.id + '"' + (String(a.id) === String(selected) ? ' selected' : '') + '>' + esc(a.code + ' · ' + a.name) + '</option>').join(''); }
function drawLines() {
    $('lines').innerHTML = lines.map((l, i) => '<div class="row"><select name="lines[' + i + '][account]" data-i="' + i + '" data-k="account">' + accountOptions(l.account) + '</select>'
        + '<input type="number" min="0" step="0.01" name="lines[' + i + '][debit]" data-i="' + i + '" data-k="debit" value="' + (l.debit || '') + '" placeholder="0.00" inputmode="decimal">'
        + '<input type="number" min="0" step="0.01" name="lines[' + i + '][credit]" data-i="' + i + '" data-k="credit" value="' + (l.credit || '') + '" placeholder="0.00" inputmode="decimal">'
        + '<button type="button" data-rm="' + i + '" aria-label="Remove"' + (lines.length <= 2 ? ' disabled' : '') + '>×</button></div>').join('');
    totals();
}
function totals() {
    const dr = round(lines.reduce((n, l) => n + Number(l.debit || 0), 0)), cr = round(lines.reduce((n, l) => n + Number(l.credit || 0), 0)), d = round(dr - cr);
    $('totals').innerHTML = t('डेबिट: ', 'Debit: ') + '<b>' + money(dr) + '</b> · ' + t('क्रेडिट: ', 'Credit: ') + '<b>' + money(cr) + '</b> · ' + t('फरक: ', 'Difference: ') + '<span class="' + (Math.abs(d) < 0.005 && dr > 0 ? 'ok' : 'bad') + '">' + money(d) + (Math.abs(d) < 0.005 && dr > 0 ? ' ✓' : '') + '</span>';
}
function setType(k, keep) {
    type = k; $('typeField').value = k;
    document.querySelectorAll('#types [data-type]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.type === k)));
    if (!$('voucherId').value) $('number').value = DATA.next[k];
    $('tip').textContent = t(TIPS[k][0], TIPS[k][1]);
    if (!keep) {
        const m = money1();
        lines = k === 'receipt' ? [{account: m, debit: '', credit: ''}, {account: '', debit: '', credit: ''}] : k === 'payment' ? [{account: '', debit: '', credit: ''}, {account: m, debit: '', credit: ''}] : [{account: '', debit: '', credit: ''}, {account: '', debit: '', credit: ''}];
    }
    drawLines(); review(false);
}
function paintForm() {
    if (!$('entryForm')) return;
    $('formTitle').textContent = t('कुन भौचर?', 'Which voucher?');
    $('types').innerHTML = Object.entries(TYPES).map(([k, [ic, ne, en]]) => '<button type="button" data-type="' + k + '" aria-pressed="' + (k === type) + '"><span class="ic">' + ic + '</span><span><b>' + esc(t(ne, en)) + '</b><small>' + esc(t(en, ne)) + '</small></span></button>').join('');
    $('s1').textContent = t('भौचर नम्बर र मिति', 'Voucher number and date'); $('s2').textContent = t('खाता छान्नुहोस् र रकम भर्नुहोस्', 'Choose accounts and enter the amount'); $('s3').textContent = t('कारोबारको विवरण लेख्नुहोस् र प्रमाण भए जोड्नुहोस्', 'Describe the transaction and attach evidence if available');
    $('lNumber').textContent = t('भौचर नम्बर — स्वतः', 'Voucher number — automatic'); $('lDate').textContent = t('मिति *', 'Date *'); $('lParty').textContent = t('व्यक्ति / संस्था — आवश्यक भए', 'Party — if applicable');
    $('party').options[0].textContent = t('— छैन —', '— None —');
    $('hAccount').textContent = t('खाता', 'Account'); $('hDebit').textContent = t('डेबिट (बायाँ)', 'Debit (left side)'); $('hCredit').textContent = t('क्रेडिट (दायाँ)', 'Credit (right side)');
    $('addLine').textContent = t('＋ पंक्ति थप्नुहोस्', '＋ Add line'); if ($('newAccount')) $('newAccount').textContent = t('＋ नयाँ खाता', '＋ New account');
    $('lReference').textContent = t('सन्दर्भ / बिल नम्बर', 'Reference / bill number'); $('lFiles').textContent = t('प्रमाण — फोटो वा PDF, प्रत्येक ५ MB, जम्मा १२ MB', 'Documents — photos or PDFs, 5 MB each, 12 MB total');
    $('lNote').textContent = t('विवरण', 'Description');
    $('clearBtn').textContent = t('खाली गर्नुहोस्', 'Clear'); $('draftBtn').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft');
    $('postBtn').textContent = $('review').hidden ? t('विवरण जाँच्नुहोस्', 'Review details') : t('भौचर सुरक्षित गर्नुहोस्', 'Save voucher');
    $('tip').textContent = t(TIPS[type][0], TIPS[type][1]); totals();
}
function review(show) {
    if (!$('review')) return;
    $('review').hidden = !show;
    if (show) {
        const dr = round(lines.reduce((n, l) => n + Number(l.debit || 0), 0)), name = id => DATA.accounts.find(a => String(a.id) === String(id))?.name || '';
        $('review').innerHTML = '<b>' + esc(typeName(type) + ' · ' + $('number').value + ' · ' + (bsOf($('date').value) || $('date').value)) + '</b><br>' + lines.filter(l => l.account && (l.debit || l.credit)).map(l => esc(name(l.account)) + ': ' + (Number(l.debit) ? t('डेबिट ', 'Dr ') + money(l.debit) : t('क्रेडिट ', 'Cr ') + money(l.credit))).join(' · ') + '<br>' + t('जम्मा: रु. ', 'Total: Rs. ') + money(dr) + ' — ' + t('सुरक्षित गरेपछि सच्याउन उल्टाउनुपर्छ।', 'Once saved, a correction needs a reversal.');
    }
    paintForm();
}
function check() {
    const errors = [], usable = lines.filter(l => l.account && (Number(l.debit) || Number(l.credit))), dr = round(usable.reduce((n, l) => n + Number(l.debit || 0), 0)), cr = round(usable.reduce((n, l) => n + Number(l.credit || 0), 0));
    const isMoney = id => DATA.accounts.find(a => String(a.id) === String(id))?.money;
    if (!$('date').value) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
    if (usable.length < 2) errors.push(t('कम्तीमा दुई पंक्ति भर्नुहोस्।', 'Fill in at least two lines.'));
    if (lines.some(l => Number(l.debit) > 0 && Number(l.credit) > 0)) errors.push(t('एउटा पंक्तिमा डेबिट वा क्रेडिट मात्र राख्नुहोस्।', 'Each line takes a debit or a credit, not both.'));
    if (Math.abs(dr - cr) > 0.004 || dr <= 0) errors.push(t('डेबिट र क्रेडिट बराबर हुनुपर्छ।', 'Debit and credit must be equal.'));
    if (type === 'receipt' && !usable.some(l => isMoney(l.account) && Number(l.debit) > 0)) errors.push(t('प्राप्तिमा नगद / बैंक खातामा डेबिट हुनुपर्छ।', 'A receipt debits cash, bank or QR.'));
    if (type === 'payment' && !usable.some(l => isMoney(l.account) && Number(l.credit) > 0)) errors.push(t('भुक्तानीमा नगद / बैंक खातामा क्रेडिट हुनुपर्छ।', 'A payment credits cash, bank or QR.'));
    const files = [...$('files').files]; if (files.some(f => f.size > 5 * 1024 * 1024) || files.reduce((n, f) => n + f.size, 0) > 12 * 1024 * 1024) errors.push(t('प्रत्येक ५ MB र जम्मा १२ MB भित्र राख्नुहोस्।', 'Keep files to 5 MB each and 12 MB in all.'));
    $('formErrors').innerHTML = errors.map(e => '<div>• ' + esc(e) + '</div>').join('');
    return !errors.length;
}
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('voucherId').value = ''; $('keptFiles').textContent = ''; $('formErrors').textContent = '';
    $('date').value = today(); $('date').oninput(); setType('receipt');
}
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('types').onclick = e => { const b = e.target.closest('[data-type]'); if (b) setType(b.dataset.type); };
    $('lines').oninput = $('lines').onchange = e => { const i = e.target.dataset.i, k = e.target.dataset.k; if (i === undefined) return; lines[i][k] = e.target.value; if (k !== 'account' && e.target.value) { const other = k === 'debit' ? 'credit' : 'debit'; if (Number(lines[i][other])) { lines[i][other] = ''; e.target.parentElement.querySelector('[data-k="' + other + '"]').value = ''; } } totals(); review(false); };
    $('lines').onclick = e => { const b = e.target.closest('[data-rm]'); if (b && lines.length > 2) { lines.splice(Number(b.dataset.rm), 1); drawLines(); } };
    $('addLine').onclick = () => { lines.push({account: '', debit: '', credit: ''}); drawLines(); };
    $('date').oninput = () => { $('dateBs').textContent = bsOf($('date').value) ? t('वि.सं. ', 'BS ') + bsOf($('date').value) : ''; review(false); };
    $('clearBtn').onclick = () => { if (confirm(t('फारम खाली गर्ने? नसुरक्षित विवरण हट्छ।', 'Clear the form? Unsaved information will be lost.'))) resetForm(); };
    $('draftBtn').onclick = () => { $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => { if (!check()) return; if ($('review').hidden) { review(true); return; } $('draftFlag').value = '0'; $('entryForm').submit(); };
}

/* ---------- Records ---------- */
const F = {q: '', type: '', state: '', period: '', from: '', to: ''};
function inPeriod(d) { if (!F.period) return true; if (F.period === 'today') return d === today(); if (F.period === 'month') return (d || '').slice(0, 7) === today().slice(0, 7); return (!F.from || d >= F.from) && (!F.to || d <= F.to); }
function filtered() { return DATA.records.filter(r => NCSearch.match([r.number, r.party, r.narration, r.reference, ...r.lines.map(l => l.name)].join(' '), F.q) && (!F.type || r.type === F.type) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = t('भौचर अभिलेख', 'Voucher records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('भौचर खोज्नुहोस्', 'Search vouchers'); $('fq').placeholder = t('नम्बर, पक्ष, खाता वा विवरण', 'Number, party, account or description');
    $('fTypeLabel').textContent = t('प्रकार', 'Type'); $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fType'), [['', t('सबै प्रकार', 'All types')], ...Object.keys(TYPES).map(k => [k, typeName(k)])]);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, t(STATE[k][0], STATE[k][1])])]);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All periods')], ['today', t('आज', 'Today')], ['month', t('यो महिना', 'This month')], ['custom', t('मिति छान्नुहोस्', 'Custom dates')]]);
    $('fFromWrap').hidden = $('fToWrap').hidden = F.period !== 'custom';
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('printList').textContent = t('सूची प्रिन्ट', 'Print list');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('लागू रकम: ', 'Posted amount: ') + money(list.filter(r => r.status === 'posted' && !r.reversalOf).reduce((n, r) => n + r.amount, 0));
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + ' · ' + esc(typeName(r.type)) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.narration || r.lines.map(l => l.name).join(' / ')) + '</h4><small>' + esc([r.party, r.reference, r.reversalOf ? t('उल्टाइएको: ', 'Reverses: ') + r.reversalOf : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('रकम (रु.)', 'Amount (Rs.)') + '</small><strong>' + money(r.amount) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'posted' ? 'paid' : r.status === 'reversed' ? 'overdue' : '') + '">' + esc(t(STATE[r.status][0], STATE[r.status][1])) + '</span><div><button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer></article>').join('') || '<p>' + t('अभिलेख छैन।', 'No records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.records.find(r => String(r.id) === b.dataset.view)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fType', 'type'], ['fState', 'state'], ['fPeriod', 'period'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fType', 'fState', 'fPeriod', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
const heads = () => [t('नम्बर', 'Number'), t('प्रकार', 'Type'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('विवरण', 'Description'), t('रकम', 'Amount'), t('अवस्था', 'Status')];
const rows = () => filtered().map(r => [r.number, typeName(r.type), r.date, r.party || '', r.narration || '', r.amount, t(STATE[r.status][0], STATE[r.status][1])]);
$('csv').onclick = () => { const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"'; const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [heads(), ...rows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'vouchers-' + today() + '.csv'; a.click(); };
function printHTML(title, body) { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}.n{text-align:right}dl{display:grid;grid-template-columns:30% 1fr;gap:4px}dt{font-weight:700}.sign{display:flex;justify-content:space-between;gap:16px;margin-top:60px}.sign span{flex:1;border-top:1px solid #444;text-align:center;padding-top:4px;font-size:13px}button,.dialog-actions{display:none}</style>' + body); w.document.close(); setTimeout(() => w.print(), 300); }
$('printList').onclick = () => printHTML($('recordsTitle').textContent, '<h2>' + esc($('recordsTitle').textContent) + '</h2><table><thead><tr>' + heads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.map(v => '<td>' + esc(typeof v === 'number' ? money(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>');
function view(r) {
    const info = [[t('मिति', 'Date'), r.bs + ' (' + r.date + ')'], [t('पक्ष', 'Party'), r.party], [t('सन्दर्भ', 'Reference'), r.reference], [t('विवरण', 'Description'), r.narration], [t('अवस्था', 'Status'), t(STATE[r.status][0], STATE[r.status][1])], [t('उल्टाइएको भौचर', 'Reverses'), r.reversalOf], [t('उल्टाउने कारण', 'Reversal reason'), r.reason ? r.reason + (r.reversedBy ? ' · ' + r.reversedBy : '') : '']];
    $('viewContent').innerHTML = '<h2 style="color:#741128">' + esc(typeName(r.type) + ' ' + t('भौचर', 'voucher') + ' · ' + r.number) + '</h2><dl>' + info.filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>'
        + '<table><thead><tr><th>' + t('खाता', 'Account') + '</th><th class="n">' + t('डेबिट', 'Debit') + '</th><th class="n">' + t('क्रेडिट', 'Credit') + '</th></tr></thead><tbody>' + r.lines.map(l => '<tr><td>' + esc((l.code ? l.code + ' · ' : '') + l.name) + '</td><td class="n">' + (l.debit ? money(l.debit) : '') + '</td><td class="n">' + (l.credit ? money(l.credit) : '') + '</td></tr>').join('')
        + '<tr><th>' + t('जम्मा', 'Total') + '</th><th class="n">' + money(r.lines.reduce((n, l) => n + l.debit, 0)) + '</th><th class="n">' + money(r.lines.reduce((n, l) => n + l.credit, 0)) + '</th></tr></tbody></table>'
        + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('')
        + '<div class="sign" style="display:flex;justify-content:space-between;gap:12px;margin-top:40px;font-size:13px">' + [t('तयार गर्ने', 'Prepared by'), t('जाँच / स्वीकृत गर्ने', 'Checked / approved by'), r.type === 'receipt' ? t('रकम बुझ्ने', 'Received by') : t('रकम दिने', 'Paid by')].map(s => '<span style="flex:1;border-top:1px solid #999;text-align:center;padding-top:4px">' + esc(s) + '</span>').join('') + '</div>';
    const acts = [['print', t('प्रिन्ट', 'Print')], ...(r.status === 'draft' && DATA.can.create ? [['open', t('खोलेर सुरक्षित गर्नुहोस्', 'Open and save')], ['delete', t('मस्यौदा हटाउनुहोस्', 'Delete draft')]] : []), ...(r.reverse && DATA.can.delete ? [['reverse', t('उल्टाउनुहोस्', 'Reverse')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = acts.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('');
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') printHTML(r.number, $('viewContent').innerHTML);
        if (k === 'reverse') { $('reverseForm').hidden = false; $('reverseForm').action = r.reverse; $('viewActions').hidden = true; $('reason').focus(); }
        if (k === 'delete' && confirm(t('यो मस्यौदा हटाउने?', 'Delete this draft?'))) { const f = document.createElement('form'); f.method = 'POST'; f.action = r.destroy; f.innerHTML = '<input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">'; document.body.append(f); f.submit(); }
        if (k === 'open') { $('viewDialog').close(); resetForm(); $('entryForm').hidden = false; $('voucherId').value = r.id; $('number').value = r.number; setType(r.type, true); lines = r.lines.length ? r.lines.map(l => ({account: l.account, debit: l.debit || '', credit: l.credit || ''})) : lines; while (lines.length < 2) lines.push({account: '', debit: '', credit: ''}); drawLines(); $('date').value = r.date || today(); $('date').oninput(); $('party').value = r.partyId || ''; $('reference').value = r.reference || ''; $('narration').value = r.narration || ''; $('keptFiles').textContent = r.files.length ? t('राखिएको: ', 'Kept: ') + r.files.map(f => f.name).join(', ') : ''; $('entryForm').scrollIntoView({behavior: 'smooth'}); }
    };
    $('lReason').textContent = t('उल्टाउने कारण *', 'Reason for reversal *'); $('cancelReverse').textContent = t('रद्द', 'Cancel'); $('confirmReverse').textContent = t('उल्टाउने पुष्टि गर्नुहोस्', 'Confirm reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
resetForm();
render();
if ($('entryForm') && DATA.old && DATA.old.type) {
    // Back with an error: the voucher as it was.
    $('entryForm').hidden = false; if (DATA.old.voucher_id) $('voucherId').value = DATA.old.voucher_id;
    setType(DATA.old.type, true);
    if (DATA.old.lines) { lines = Object.values(DATA.old.lines).map(l => ({account: l.account || '', debit: l.debit || '', credit: l.credit || ''})); while (lines.length < 2) lines.push({account: '', debit: '', credit: ''}); drawLines(); }
    for (const k of ['date', 'reference', 'narration']) if (DATA.old[k]) $(k).value = DATA.old[k];
    if (DATA.old.party_id) $('party').value = DATA.old.party_id; $('date').oninput();
}
})();
</script>
@endpush
