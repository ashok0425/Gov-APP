@extends('layout.master')
{{--
    लिन बाँकी / तिर्न बाँकी (Receivables / Payables), as in the Nepal Connect
    reference: what is owed and overdue, "+ record a collection / payment"
    in three steps (party and bill · amount and account · details and
    document) saved as a draft or reviewed and posted, the bills still owed
    with "settle", and the records (posted, drafts, reversed) with view,
    print and reversal by reason. ?side=receivable|payable.
--}}
@php
    $oldInput = session()->getOldInput();
    $in = $side === 'receivable';
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncrv .step{display:flex;gap:9px;align-items:center;color:#741128;font-size:17px;margin:18px 0 10px}
.ncrv .step span{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#741128;color:#fff;font-size:14px}
.ncrv .info{background:#f7eff2;border-radius:10px;padding:10px 14px;margin-top:10px;font-size:14px}
.ncrv .info dl{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin:0 0 6px}
.ncrv .info dt{color:#85727a;font-size:12px}.ncrv .info dd{margin:0;font-weight:700;color:#581e2b}
.ncrv .method{display:flex;gap:8px}
.ncrv .method button[aria-pressed=true]{background:#741128;color:#fff;border-color:#741128}
.ncrv .full-btn{margin-top:6px;font-size:13px;padding:5px 10px}
.ncrv .after{font-size:13px;color:#6c6068;margin-top:4px}
.ncrv .review{background:#fff8ec;border:1px solid #f0d9b5;border-radius:10px;padding:10px 14px;margin-top:12px}
.ncrv .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.ncrv .three button{width:100%}
.ncrv table.owed{width:100%;border-collapse:collapse;font-size:14px}
.ncrv table.owed th,.ncrv table.owed td{border-bottom:1px solid #eadde3;padding:7px 8px;text-align:left}
.ncrv table.owed td.n,.ncrv table.owed th.n{text-align:right}
.ncrv tr.late td{background:#fff6f7}
.ncrv .bar{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px}
.ncrv .bar h2{color:#741128;font-size:18px;margin:0}
.ncrv .bar select{width:auto}
.ncrv-dlg{width:min(96vw,640px)}
.ncrv-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}
.ncrv-dlg dt{color:#741128;font-weight:600}.ncrv-dlg dd{margin:0}
@media(max-width:700px){.ncrv .info dl{grid-template-columns:1fr}.ncrv table.owed thead{display:none}.ncrv table.owed tr{display:block;border:1px solid #eadde3;border-radius:9px;margin-bottom:8px;padding:6px}.ncrv table.owed td{display:flex;justify-content:space-between;border:0;padding:3px 6px}.ncrv table.owed td:before{content:attr(data-l);color:#85727a;font-size:12px}}
</style>

<div class="ncpos ncbill ncrv" id="ncrv">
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

        @if ($can['post'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.receivables.store') }}" enctype="multipart/form-data" hidden>
                @csrf
                <input type="hidden" name="side" value="{{ $side }}">
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="draft_id" id="draftId">
                <input type="hidden" name="method" id="methodField" value="cash">
                <section class="bcard customer-section">
                    <h2 class="step"><span>1</span><b id="s1"></b></h2>
                    <div class="fields">
                        <div><label id="lNumber"></label><input id="number" readonly value="{{ $nextNumber }}"></div>
                        <div><label for="date" id="lDate"></label><input type="date" id="date" name="date"><small class="field-hint" id="dateBs"></small></div>
                        <div><label for="partyFilter" id="lParty"></label><select id="partyFilter"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select></div>
                        <div><label for="invoice" id="lInvoice"></label><select id="invoice" name="invoice_id"></select></div>
                    </div>
                    <div class="info" id="invoiceInfo" hidden></div>

                    <h2 class="step"><span>2</span><b id="s2"></b></h2>
                    <div class="fields">
                        <div><label for="amount" id="lAmount"></label><input type="number" id="amount" name="amount" min="0.01" step="0.01" inputmode="decimal"><button type="button" class="full-btn" id="fullBtn"></button><div class="after" id="after"></div></div>
                        <div><label id="lHow"></label><div class="method"><button type="button" data-method="cash"></button><button type="button" data-method="bank"></button><button type="button" data-method="cheque"></button><button type="button" data-method="online"></button></div></div>
                        <div id="accountWrap"><label for="moneyAccount" id="lAccount"></label><select id="moneyAccount" name="money_account_id"><option value=""></option>@foreach ($moneyAccounts as $a)<option value="{{ $a['id'] }}" data-kind="{{ $a['kind'] }}">{{ $a['label'] }}</option>@endforeach</select><small class="field-hint" id="accountNote"></small></div>
                    </div>

                    <h2 class="step"><span>3</span><b id="s3"></b></h2>
                    <div class="fields">
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"></div>
                        <div><label for="attachment" id="lAttachment"></label><input type="file" id="attachment" name="attachment" accept="image/png,image/jpeg,application/pdf"><small class="field-hint" id="keptFile"></small></div>
                        <div style="grid-column:1/-1"><label for="note" id="lNote"></label><textarea id="note" name="note" rows="2" maxlength="255"></textarea></div>
                    </div>
                    <div class="review" id="review" hidden></div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="three"><button type="button" id="clearBtn"></button><button type="button" id="draftBtn"></button><button type="button" class="primary" id="postBtn"></button></div>
                </section>
            </form>
        @endif

        <section class="bcard" style="margin:14px 0">
            <div class="bar"><h2 id="owedTitle"></h2><select id="owedFilter" data-no-search></select></div>
            <div id="owedList"></div>
        </section>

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

<dialog id="viewDialog" class="ncpos-dlg ncrv-dlg">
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
    side: @json($side),
    invoices: @json($invoices),
    records: @json($records),
    moneyAccounts: @json($moneyAccounts),
    can: @json($can),
    old: @json($oldInput ?: null),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch, IN = DATA.side === 'receivable';
let lang = DATA.lang;
const t = (n, e) => lang === 'en' ? e : n,
    io = (rn, re, pn, pe) => IN ? t(rn, re) : t(pn, pe),
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100,
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const METHODS = {cash: ['नगद', 'Cash'], bank: ['बैंक', 'Bank'], cheque: ['चेक', 'Cheque'], online: ['QR / अनलाइन', 'QR / online'], other: ['अन्य', 'Other']};
const STATE = {posted: ['लागू', 'Posted'], draft: ['मस्यौदा', 'Draft'], reversed: ['उल्टाइएको', 'Reversed']};
const methodLabel = m => METHODS[m] ? t(METHODS[m][0], METHODS[m][1]) : (m || '');

/* ---------- Top and figures ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = io('लिन बाँकी', 'Receivables', 'तिर्न बाँकी', 'Payables');
    $('pageHint').textContent = io('व्यक्ति र बिलअनुसार बाँकी रकम तथा प्राप्तिको हिसाब', 'Outstanding amounts and collections by party and invoice', 'व्यक्ति र बिलअनुसार तिर्न बाँकी रकम तथा भुक्तानीको हिसाब', 'Outstanding amounts and payments by party and invoice');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const owed = DATA.invoices.filter(i => i.due > 0.004);
    $('metrics').innerHTML = [[io('लिन बाँकी', 'Outstanding', 'तिर्न बाँकी', 'Outstanding'), money(owed.reduce((n, i) => n + i.due, 0)), ''], [t('म्याद नाघेको', 'Overdue'), money(owed.filter(i => i.overdue).reduce((n, i) => n + i.due, 0)), ''], [t('बाँकी बिल', 'Outstanding invoices'), owed.length, 'received']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = io('लिन बाँकी रकम बुझ्नुहोस्', 'Record a collection', 'तिर्न बाँकी रकम तिर्नुहोस्', 'Record a payment');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- The bills still owed ---------- */
function paintOwed() {
    $('owedTitle').textContent = io('लिन बाँकी बिल', 'Outstanding invoices', 'तिर्न बाँकी बिल', 'Outstanding bills');
    const v = $('owedFilter').value || 'out';
    $('owedFilter').innerHTML = [['out', t('बाँकी भएका मात्र', 'Outstanding only')], ['overdue', t('म्याद नाघेका', 'Overdue')], ['all', t('सबै', 'All')]].map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); $('owedFilter').value = v;
    const list = DATA.invoices.filter(i => v === 'all' || (i.due > 0.004 && (v !== 'overdue' || i.overdue)));
    const heads = [t('बिल', 'Invoice'), io('ग्राहक', 'Customer', 'आपूर्तिकर्ता', 'Supplier'), t('तिर्ने म्याद', 'Due date'), t('मूल रकम', 'Original'), io('प्राप्त', 'Received', 'तिरेको', 'Paid'), t('बाँकी', 'Outstanding'), ''];
    $('owedList').innerHTML = list.length ? '<table class="owed"><thead><tr>' + heads.map((h, i) => '<th class="' + (i >= 3 && i <= 5 ? 'n' : '') + '">' + esc(h) + '</th>').join('') + '</tr></thead><tbody>'
        + list.map(i => '<tr class="' + (i.overdue ? 'late' : '') + '"><td data-l="' + esc(heads[0]) + '"><a href="' + esc(i.show) + '">' + esc(i.number) + '</a><br><small>' + esc(i.bs) + '</small></td><td data-l="' + esc(heads[1]) + '">' + esc(i.partyName || t('नगद कारोबार', 'Cash transaction')) + '</td><td data-l="' + esc(heads[2]) + '">' + esc(i.dueBs || '—') + (i.overdue ? ' <small style="color:#962938">' + t('नाघेको', 'overdue') + '</small>' : '') + '</td><td class="n" data-l="' + esc(heads[3]) + '">' + money(i.total) + '</td><td class="n" data-l="' + esc(heads[4]) + '">' + money(i.paid) + '</td><td class="n" data-l="' + esc(heads[5]) + '"><b>' + money(i.due) + '</b></td><td>' + (i.due > 0.004 && DATA.can.post ? '<button type="button" data-settle="' + i.id + '">' + io('बुझ्नुहोस्', 'Collect', 'तिर्नुहोस्', 'Pay') + '</button>' : '—') + '</td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('बाँकी बिल छैन।', 'Nothing outstanding.') + '</p>';
}
$('owedFilter').onchange = paintOwed;
$('owedList').onclick = e => { const b = e.target.closest('[data-settle]'); if (b) settle(DATA.invoices.find(i => String(i.id) === b.dataset.settle)); };

/* ---------- The collection / payment form ---------- */
let method = 'cash';
const invoice = () => DATA.invoices.find(i => String(i.id) === $('invoice')?.value);
function fillInvoices() {
    if (!$('invoice')) return;
    const p = $('partyFilter').value, old = $('invoice').value;
    $('invoice').innerHTML = '<option value="">' + esc(t('— बिल छान्नुहोस् —', '— Select an invoice —')) + '</option>' + DATA.invoices.filter(i => i.due > 0.004 && (!p || String(i.party) === p))
        .map(i => '<option value="' + i.id + '">' + esc(i.number + ' · ' + (i.partyName || t('नगद', 'Cash')) + ' · ' + t('बाँकी रु. ', 'Due Rs. ') + money(i.due)) + '</option>').join('');
    if ([...$('invoice').options].some(o => o.value === old)) $('invoice').value = old;
    info();
}
function info() {
    const i = invoice(), amount = Number($('amount').value) || 0;
    $('invoiceInfo').hidden = !i;
    if (!i) { $('after').textContent = ''; $('amount').removeAttribute('max'); return; }
    $('invoiceInfo').innerHTML = '<dl><div><dt>' + t('बिलको रकम', 'Invoice amount') + '</dt><dd>' + money(i.total) + '</dd></div><div><dt>' + io('पहिले प्राप्त', 'Previously collected', 'पहिले तिरेको', 'Previously paid') + '</dt><dd>' + money(i.paid) + '</dd></div><div><dt>' + t('अहिले बाँकी', 'Outstanding now') + '</dt><dd>' + money(i.due) + '</dd></div></dl>'
        + '<div>' + t('पक्ष: ', 'Party: ') + esc(i.partyName || t('नगद कारोबार', 'Cash transaction')) + ' · ' + t('बिल मिति: ', 'Invoice date: ') + esc(i.bs) + (i.dueBs ? ' · ' + t('तिर्ने म्याद: ', 'Due date: ') + esc(i.dueBs) : '') + '</div>';
    $('amount').max = i.due; $('date').min = i.date;
    $('after').textContent = amount > i.due + 0.001 ? t('रकम बाँकीभन्दा बढी छ।', 'The amount exceeds the outstanding balance.') : amount ? t('यसपछि बाँकी: रु. ', 'Balance after this: Rs. ') + money(round(i.due - amount)) : '';
}
function setMethod(m) {
    method = m; $('methodField').value = m;
    document.querySelectorAll('[data-method]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.method === m)));
    $('accountWrap').hidden = m === 'cash' || !DATA.moneyAccounts.length;
    const a = DATA.moneyAccounts.find(a => String(a.id) === $('moneyAccount').value);
    $('accountNote').textContent = m === 'cash' ? '' : a ? a.label : (DATA.moneyAccounts.length ? t('रकम जम्मा भएको / गएको खाता छान्नुहोस्।', 'Choose the account the money went into / out of.') : '');
    review(false);
}
function paintForm() {
    if (!$('entryForm')) return;
    $('s1').textContent = io('कसबाट र कुन बिलको रकम?', 'Party and invoice', 'कसलाई र कुन बिलको रकम?', 'Party and bill');
    $('s2').textContent = io('प्राप्त रकम र खाता', 'Collection and account', 'तिरेको रकम र खाता', 'Payment and account');
    $('s3').textContent = t('थप विवरण र प्रमाण', 'Details and supporting document');
    $('lNumber').textContent = io('प्राप्ति नम्बर — स्वतः', 'Receipt number — automatic', 'भुक्तानी नम्बर — स्वतः', 'Payment number — automatic');
    $('lDate').textContent = t('मिति *', 'Date *'); $('lParty').textContent = t('व्यक्ति / संस्था छान्नुहोस्', 'Choose a party');
    $('partyFilter').options[0].textContent = t('सबै व्यक्ति / संस्था', 'All parties');
    $('lInvoice').textContent = io('कुन बिलको रकम प्राप्त भयो? *', 'Which invoice was paid? *', 'कुन बिलको रकम तिरियो? *', 'Which bill is being paid? *');
    $('lAmount').textContent = io('अहिले प्राप्त रकम (रु.) *', 'Amount received now (Rs.) *', 'अहिले तिरेको रकम (रु.) *', 'Amount paid now (Rs.) *');
    $('fullBtn').textContent = t('पूरै बाँकी रकम राख्नुहोस्', 'Use the full outstanding amount');
    $('lHow').textContent = io('रकम कसरी प्राप्त भयो?', 'How was the money received?', 'रकम कसरी तिरियो?', 'How was it paid?');
    document.querySelectorAll('[data-method]').forEach(b => b.textContent = methodLabel(b.dataset.method));
    $('lAccount').textContent = io('रकम जम्मा भएको खाता *', 'Account receiving the money *', 'रकम गएको खाता *', 'Account paying the money *');
    $('moneyAccount').options[0].textContent = t('— खाता छान्नुहोस् —', '— Select account —');
    $('lReference').textContent = t('सन्दर्भ / चेक नम्बर', 'Reference / cheque number'); $('lAttachment').textContent = t('प्रमाण — JPG, PNG वा PDF, १ MB सम्म', 'Document — JPG, PNG or PDF, up to 1 MB');
    $('lNote').textContent = t('विवरण — आवश्यक भए', 'Description — if needed');
    $('clearBtn').textContent = t('खाली गर्नुहोस्', 'Clear'); $('draftBtn').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft');
    $('postBtn').textContent = $('review').hidden ? t('विवरण जाँच्नुहोस्', 'Review details') : io('रकम प्राप्ति लागू गर्नुहोस्', 'Post the collection', 'भुक्तानी लागू गर्नुहोस्', 'Post the payment');
}
function review(show) {
    if (!$('review')) return;
    $('review').hidden = !show;
    if (show) {
        const i = invoice(), a = DATA.moneyAccounts.find(a => String(a.id) === $('moneyAccount').value);
        $('review').innerHTML = '<b>' + t('जाँच्नुहोस्:', 'Please check:') + '</b> ' + esc($('number').value) + ' · ' + esc(bsOf($('date').value) || $('date').value) + ' · ' + esc(i.number + ' · ' + (i.partyName || '')) + ' · <b>' + t('रु. ', 'Rs. ') + money($('amount').value) + '</b> · ' + esc(methodLabel(method)) + (a && method !== 'cash' ? ' · ' + esc(a.label) : '') + '<br>' + t('यो लागू गरेपछि सच्याउन उल्टाउने प्रविष्टि चाहिन्छ।', 'Once posted, a correction needs a reversal.');
    }
    paintForm();
}
function check() {
    const errors = [], i = invoice(), amount = Number($('amount').value);
    if (!i) errors.push(t('बिल छान्नुहोस्।', 'Select an invoice.'));
    if (!$('date').value) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
    else if ($('date').value > today()) errors.push(t('भविष्यको मिति राख्न मिल्दैन।', 'The date cannot be in the future.'));
    else if (i && $('date').value < i.date) errors.push(t('मिति बिलभन्दा अगाडि हुन मिल्दैन।', 'The date cannot be before the bill.'));
    if (!(amount > 0)) errors.push(t('रकम राख्नुहोस्।', 'Enter the amount.'));
    else if (i && amount > i.due + 0.001) errors.push(t('रकम बाँकीभन्दा बढी छ।', 'The amount exceeds the outstanding balance.'));
    if (method !== 'cash' && DATA.moneyAccounts.length && !$('moneyAccount').value) errors.push(t('खाता छान्नुहोस्।', 'Choose the account.'));
    if (method === 'cheque' && !$('reference').value.trim()) errors.push(t('चेक नम्बर राख्नुहोस्।', 'Enter the cheque number.'));
    const f = $('attachment').files[0]; if (f && (f.size > 1024 * 1024 || !['image/png', 'image/jpeg', 'application/pdf'].includes(f.type))) errors.push(t('JPG, PNG वा PDF अधिकतम १ MB राख्नुहोस्।', 'Use JPG, PNG or PDF up to 1 MB.'));
    $('formErrors').innerHTML = errors.map(e => '<div>• ' + esc(e) + '</div>').join('');
    return !errors.length;
}
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('draftId').value = ''; $('draftFlag').value = '0'; $('keptFile').textContent = ''; $('formErrors').textContent = '';
    $('date').value = today(); $('date').oninput(); setMethod('cash'); fillInvoices(); review(false);
}
function openForm(open) { $('entryForm').hidden = !open; $('begin').setAttribute('aria-expanded', String(open)); }
function settle(i) {
    if (!$('entryForm')) return;
    resetForm(); openForm(true);
    $('partyFilter').value = i.party || ''; fillInvoices(); $('invoice').value = i.id; $('amount').value = i.due;
    $('note').value = io('बिलको रकम प्राप्ति: ', 'Collection on invoice: ', 'बिलको भुक्तानी: ', 'Payment of bill: ') + i.number; info();
    $('entryForm').scrollIntoView({behavior: 'smooth', block: 'start'});
}
if ($('entryForm')) {
    $('begin').onclick = () => openForm($('entryForm').hidden);
    $('partyFilter').onchange = () => { fillInvoices(); review(false); };
    $('invoice').onchange = () => { info(); review(false); };
    $('amount').oninput = () => { info(); review(false); };
    $('fullBtn').onclick = () => { const i = invoice(); if (i) { $('amount').value = i.due; info(); review(false); } };
    document.querySelectorAll('[data-method]').forEach(b => b.onclick = () => setMethod(b.dataset.method));
    $('moneyAccount').onchange = () => setMethod(method);
    $('date').oninput = () => { $('dateBs').textContent = bsOf($('date').value) ? t('वि.सं. ', 'BS ') + bsOf($('date').value) : ''; review(false); };
    $('clearBtn').onclick = resetForm;
    $('draftBtn').onclick = () => { $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => {
        if (!check()) return;
        if ($('review').hidden) { review(true); return; }
        $('draftFlag').value = '0'; $('entryForm').submit();
    };
}

/* ---------- Records ---------- */
const F = {q: '', state: '', period: '', from: '', to: ''};
function inPeriod(d) {
    if (!F.period) return true;
    if (F.period === 'today') return d === today();
    if (F.period === 'month') return (d || '').slice(0, 7) === today().slice(0, 7);
    return (!F.from || d >= F.from) && (!F.to || d <= F.to);
}
function filtered() { return DATA.records.filter(r => NCSearch.match([r.number, r.party, r.invoice, r.note, r.reference].join(' '), F.q) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = io('प्राप्ति अभिलेख', 'Collection records', 'भुक्तानी अभिलेख', 'Payment records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नम्बर, नाम, बिल वा विवरण', 'Number, party, invoice or description');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, t(STATE[k][0], STATE[k][1])])]);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All periods')], ['today', t('आज', 'Today')], ['month', t('यो महिना', 'This month')], ['custom', t('मिति छान्नुहोस्', 'Custom dates')]]);
    $('fFromWrap').hidden = $('fToWrap').hidden = F.period !== 'custom';
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('printList').textContent = t('सूची प्रिन्ट', 'Print list');
    const list = filtered(), posted = list.filter(r => r.status === 'posted');
    $('count').textContent = t('मिल्ने अभिलेख: ', 'Matching records: ') + list.length + ' · ' + t('लागू रकम: ', 'Posted amount: ') + money(posted.reduce((n, r) => n + r.amount, 0));
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.party || t('नगद कारोबार', 'Cash transaction')) + '</h4><small>' + esc([r.invoice ? t('बिल: ', 'Invoice: ') + r.invoice : '', methodLabel(r.method) + (r.account ? ' · ' + r.account : ''), r.reference, r.note].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('रकम', 'Amount') + '</small><strong' + (r.status === 'reversed' ? ' style="text-decoration:line-through"' : '') + '>' + money(r.amount) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'posted' ? 'paid' : r.status === 'reversed' ? 'overdue' : '') + '">' + esc(t(STATE[r.status][0], STATE[r.status][1])) + '</span><div><button type="button" data-view="' + esc(r.id) + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer></article>').join('') || '<p>' + t('अभिलेख छैन।', 'No records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.records.find(r => String(r.id) === b.dataset.view)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fState', 'state'], ['fPeriod', 'period'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState', 'fPeriod', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
const rows = () => filtered().map(r => [r.number, r.date, r.party || '', r.invoice || '', methodLabel(r.method), r.account || '', r.reference || '', r.note || '', r.amount, t(STATE[r.status][0], STATE[r.status][1])]);
const heads = () => [t('नम्बर', 'Number'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('बिल', 'Invoice'), t('माध्यम', 'Method'), t('खाता', 'Account'), t('सन्दर्भ', 'Reference'), t('विवरण', 'Description'), t('रकम', 'Amount'), t('अवस्था', 'Status')];
$('csv').onclick = () => {
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [heads(), ...rows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = DATA.side + '-' + today() + '.csv'; a.click();
};
function printHTML(title, body) { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}</style>' + body); w.document.close(); setTimeout(() => w.print(), 300); }
$('printList').onclick = () => printHTML($('recordsTitle').textContent, '<h2>' + esc($('recordsTitle').textContent) + '</h2><table><thead><tr>' + heads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.map(v => '<td>' + esc(typeof v === 'number' ? money(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>');

function view(r) {
    const rows = [[t('मिति', 'Date'), r.bs + ' (' + r.date + ')'], [t('पक्ष', 'Party'), r.party], [t('बिल', 'Invoice'), r.invoice], [t('रकम', 'Amount'), t('रु. ', 'Rs. ') + money(r.amount)], [t('माध्यम', 'Method'), methodLabel(r.method) + (r.account ? ' · ' + r.account : '')], [t('सन्दर्भ', 'Reference'), r.reference], [t('विवरण', 'Description'), r.note], [t('अवस्था', 'Status'), t(STATE[r.status][0], STATE[r.status][1])], [t('गर्ने', 'By'), r.by]];
    if (r.status === 'reversed') rows.push([t('उल्टाइएको कारण', 'Reversal reason'), r.reason + (r.reversedBy ? ' · ' + r.reversedBy : '') + (r.reversedAt ? ' · ' + r.reversedAt : '')]);
    $('viewContent').innerHTML = '<h2 style="color:#741128">' + esc(io('प्राप्ति', 'Collection', 'भुक्तानी', 'Payment') + ' · ' + r.number) + '</h2><dl>' + rows.filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>' + (r.file ? '<p><a href="' + esc(r.file.url) + '" target="_blank">📎 ' + esc(r.file.name) + '</a></p>' : '');
    const actions = [['print', t('प्रिन्ट', 'Print')], ...(r.status === 'draft' && DATA.can.post ? [['open', t('खोलेर लागू गर्नुहोस्', 'Open and post')], ['delete', t('मस्यौदा हटाउनुहोस्', 'Delete draft')]] : []), ...(r.status === 'posted' && DATA.can.reverse && r.reverse ? [['reverse', t('उल्टाउनुहोस्', 'Reverse')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = actions.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('');
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') printHTML(r.number, $('viewContent').innerHTML);
        if (k === 'reverse') { $('reverseForm').hidden = false; $('reverseForm').action = r.reverse; $('viewActions').hidden = true; $('reason').focus(); }
        if (k === 'delete' && confirm(t('यो मस्यौदा हटाउने?', 'Delete this draft?'))) { const f = document.createElement('form'); f.method = 'POST'; f.action = r.destroy; f.innerHTML = '<input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">'; document.body.append(f); f.submit(); }
        if (k === 'open') { $('viewDialog').close(); loadDraft(r); }
    };
    $('lReason').textContent = t('उल्टाउने कारण *', 'Reason for reversal *'); $('cancelReverse').textContent = t('रद्द', 'Cancel'); $('confirmReverse').textContent = t('उल्टाउने पुष्टि गर्नुहोस्', 'Confirm reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };
function loadDraft(r) {
    if (!$('entryForm')) return;
    resetForm(); openForm(true); $('draftId').value = r.draftId;
    fillInvoices(); if (r.invoiceId) $('invoice').value = r.invoiceId;
    if (r.date) { $('date').value = r.date; $('date').oninput(); }
    $('amount').value = r.amount || ''; $('reference').value = r.reference || ''; $('note').value = r.note || '';
    setMethod(r.method || 'cash'); if (r.moneyAccount) { $('moneyAccount').value = r.moneyAccount; setMethod(method); }
    $('keptFile').textContent = r.file ? t('राखिएको: ', 'Kept: ') + r.file.name : '';
    info(); $('entryForm').scrollIntoView({behavior: 'smooth', block: 'start'});
}

function render() { document.documentElement.lang = lang; paintTop(); paintOwed(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
resetForm();
render();
if ($('entryForm') && DATA.old && DATA.old.side !== undefined) {
    // Back with an error: the form as it was.
    openForm(true); if (DATA.old.draft_id) $('draftId').value = DATA.old.draft_id;
    fillInvoices(); if (DATA.old.invoice_id) $('invoice').value = DATA.old.invoice_id;
    for (const k of ['date', 'amount', 'reference', 'note']) if (DATA.old[k]) $(k).value = DATA.old[k];
    setMethod(DATA.old.method || 'cash'); if (DATA.old.money_account_id) $('moneyAccount').value = DATA.old.money_account_id;
    $('date').oninput(); info();
}
})();
</script>
@endpush
