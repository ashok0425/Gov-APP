@extends('layout.master')
{{--
    खरिद तथा बिक्री फिर्ता, as in the Nepal Connect reference: title and
    figures, Purchase returns / Sales returns tabs, "+ new return", and the
    records with search, CSV and preview. A return is made in a popup:
    1. the source bill (searched), 2. the items coming back, up to what is
    still returnable, 3. the amount and how it is settled.
--}}
@php
    $oldInput = session()->getOldInput();
    $side = in_array(request('side'), ['sales', 'purchase'], true) ? request('side') : ($from['side'] ?? ($oldInput['type'] ?? 'purchase'));
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncret .tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 14px}
.ncret .tabs button{border:0;font-weight:700}
.ncret .tabs button[aria-pressed=true]{background:#741128;color:#fff}
.ncret-dlg{width:min(96vw,760px);max-height:94dvh;overflow:auto}
.ncret-dlg h2{color:#741128;font-size:20px;margin:0 0 10px}
.ncret-dlg h3{color:#741128;font-size:16px;margin:16px 0 8px;border-top:1px solid #eadde3;padding-top:12px}
.ncret-dlg .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.ncret-dlg .full{grid-column:1/-1}
.ncret-dlg input,.ncret-dlg select{width:100%}
.ncret-dlg .bill-list{display:grid;gap:6px;max-height:240px;overflow:auto;margin-top:8px}
.ncret-dlg .bill-list button{text-align:left;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap}
.ncret-dlg .bill-list button small{color:#85727a}
.ncret-dlg .chosen{display:flex;justify-content:space-between;align-items:center;gap:8px;background:#f7eff2;border-radius:9px;padding:9px 12px}
.ncret-dlg .rline{background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px 12px;margin-bottom:8px}
.ncret-dlg .rline strong{color:#581e2b}
.ncret-dlg .rline small{display:block;color:#85727a;font-size:13px}
.ncret-dlg .rline label{margin-top:6px}
.ncret-dlg .summary{background:#f7eff2;border-radius:10px;padding:10px 14px;line-height:1.9;font-size:15px}
.ncret-dlg .summary b{color:#741128}
.ncret-dlg .summary .sum-row{display:flex;justify-content:space-between;align-items:baseline;gap:10px;border-bottom:1px dashed #e4cfd7;padding:3px 0}
.ncret-dlg .summary .sum-row>*{display:inline;margin:0}
.ncret-dlg .summary .sum-row strong{color:#741128}
.ncret-dlg textarea{width:100%}
.ncret .requests>div,.ncret .requests>.req-new{margin-left:4px}
.ncret-dlg .summary .movement{margin:6px 0 0;color:#8a7981;font-size:13px}
.ncret .requests{margin-top:14px}
.ncret .requests>summary{cursor:pointer;font-weight:700;color:#741128;padding:14px 18px;background:#fff;border:1px solid #eadde3;border-radius:12px}
.ncret .requests article{background:#fff;border:1px solid #eadde3;border-radius:12px;padding:12px 16px;margin-top:8px}
.ncret .requests article p{margin:4px 0;color:#5c4a52}
.ncret .requests form{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.ncret .requests form input{flex:1;min-width:180px}
.ncret .req-new{margin-top:8px}
.ncret-dlg .req-line{display:grid;grid-template-columns:2fr 1fr 1fr 1fr auto;gap:6px;margin-bottom:6px}
.ncret-dlg .history p{margin:2px 0;font-size:14px}
@media(max-width:640px){.ncret-dlg .req-line{grid-template-columns:1fr 1fr}}
.ncret-dlg .refund{border:1px dashed #d9b9c4;border-radius:10px;padding:10px 12px}
.ncret-dlg .check{display:flex;gap:8px;align-items:flex-start;font-weight:400}
.ncret-dlg .check input{width:auto;min-height:0;margin-top:5px}
.ncret-dlg table{width:100%;border-collapse:collapse;font-size:14px}
.ncret-dlg th,.ncret-dlg td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left}
.ncret-dlg td.n,.ncret-dlg th.n{text-align:right}
@media(max-width:640px){.ncret-dlg .grid{grid-template-columns:1fr}}
</style>

<div class="ncpos ncbill ncret" id="ncret">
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
            <div class="metric"><label id="mCount"></label><strong id="mCountV"></strong><small id="mCountHint"></small></div>
            <div class="metric received"><label id="mAmount"></label><strong id="mAmountV"></strong><small id="mAmountHint"></small></div>
            <div class="metric"><label id="mRefund"></label><strong id="mRefundV"></strong><small id="mRefundHint"></small></div>
        </div>
        <div class="tabs"><button type="button" id="purchaseTab"></button><button type="button" id="saleTab"></button></div>

        @if ($can['create'])
            <button type="button" class="begin-bill" id="begin"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
        @endif
        @if ($errors->any())<div class="form-errors" style="margin:0 0 12px">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
        {{-- Goods brought back when the original bill cannot be found: a request for the owner, never a guessed bill. --}}
        <details class="requests" id="requests"><summary id="requestsTitle"></summary><div id="requestList"></div>
            @if ($can['create'])<button type="button" class="req-new" id="requestNew"></button>@endif
        </details>
    </div>
</div>

@if ($can['create'])
<dialog id="editor" class="ncpos-dlg ncret-dlg">
    <form id="returnForm" method="POST" action="{{ route('accounts.returns.store') }}">
        @csrf
        <input type="hidden" name="type" id="typeField">
        <input type="hidden" name="invoice_id" id="invoiceField">
        <h2 id="formTitle"></h2>
        <h3 id="h1"></h3>
        <div id="billPick">
            <label for="billSearch" id="billLabel"></label>
            <input type="search" id="billSearch" autocomplete="off">
            <div class="bill-list" id="billList"></div>
        </div>
        <div class="chosen" id="billChosen" hidden><span id="billChosenText"></span><button type="button" id="billChange"></button></div>
        <p class="field-hint" id="billHelp"></p>
        <div class="grid">
            <div><label for="returnDate" id="dateLabel"></label><input type="date" id="returnDate" name="date" required><small class="field-hint" id="dateBs"></small></div>
        </div>
        <h3 id="h2"></h3>
        <div id="returnLines"></div>
        <div class="grid">
            <div class="full"><label for="reason" id="reasonLabel"></label><input id="reason" name="reason" maxlength="255" required></div>
            <div class="full"><label for="details" id="detailsLabel"></label><input id="details" name="details" maxlength="255"></div>
            <div class="full"><label for="condition" id="conditionLabel"></label><select id="condition" name="condition" data-no-search></select></div>
        </div>
        <h3 id="h3"></h3>
        <div class="grid">
            <div class="full"><label for="handling" id="handlingLabel"></label><select id="handling" name="handling" data-no-search></select><p class="field-hint" id="handlingHelp"></p></div>
        </div>
        <div class="refund" id="refundBox" hidden>
            <div class="grid">
                <div><label for="refundAmount" id="refundAmountLabel"></label><input type="number" min="0" step="0.01" id="refundAmount" name="refund_amount" inputmode="decimal"></div>
                <div><label for="refundMethod" id="refundMethodLabel"></label><select id="refundMethod" name="refund_method" data-no-search></select></div>
                <div id="accountWrap"><label for="moneyAccount" id="accountLabel"></label><select id="moneyAccount" name="money_account_id" data-no-search></select></div>
                <div><label for="refundDate" id="refundDateLabel"></label><input type="date" id="refundDate" name="refund_date"></div>
                <div class="full"><label for="refundRef" id="refundRefLabel"></label><input id="refundRef" name="refund_reference" maxlength="100"></div>
                <label class="check full"><input type="checkbox" name="refund_confirmed" value="1" id="refundConfirmed"><span id="refundConfirmText"></span></label>
            </div>
        </div>
        <div class="summary" id="summary" style="margin-top:12px"></div>
        <div class="form-errors" id="returnError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="cancel"></button><button type="button" id="formPreview"></button><button type="submit" class="primary" id="save"></button></div>
    </form>
</dialog>
@endif
@if ($can['edit'])
<dialog id="refundDlg" class="ncpos-dlg ncret-dlg">
    <form id="refundForm" method="POST">
        @csrf
        <h2 id="rfTitle"></h2>
        <p class="field-hint" id="rfLeft"></p>
        <div class="grid">
            <div><label for="rfAmount" id="rfAmountLabel"></label><input type="number" min="0.01" step="0.01" id="rfAmount" name="amount" inputmode="decimal" required></div>
            <div><label for="rfMethod" id="rfMethodLabel"></label><select id="rfMethod" name="method" data-no-search></select></div>
            <div id="rfAccountWrap"><label for="rfAccount" id="rfAccountLabel"></label><select id="rfAccount" name="money_account_id" data-no-search></select></div>
            <div><label for="rfDate" id="rfDateLabel"></label><input type="date" id="rfDate" name="date" required></div>
            <div class="full"><label for="rfRef" id="rfRefLabel"></label><input id="rfRef" name="reference" maxlength="100"></div>
            <div class="full"><label for="rfNote" id="rfNoteLabel"></label><input id="rfNote" name="note" maxlength="300"></div>
            <label class="check full"><input type="checkbox" name="confirmed" value="1" id="rfConfirmed" required><span id="rfConfirmText"></span></label>
        </div>
        <div class="dialog-actions"><button type="button" id="rfCancel"></button><button type="submit" class="primary" id="rfSave"></button></div>
    </form>
</dialog>
@endif
@if ($can['create'])
<dialog id="requestDlg" class="ncpos-dlg ncret-dlg">
    <form id="requestForm" method="POST" action="{{ route('accounts.returns.requests.store') }}">
        @csrf
        <input type="hidden" name="type" id="rqType">
        <h2 id="rqTitle"></h2>
        <p class="field-hint" id="rqHelp"></p>
        <div class="grid">
            <div><label for="rqParty" id="rqPartyLabel"></label><select id="rqParty" name="party_id" data-no-search></select></div>
            <div><label for="rqPartyName" id="rqPartyNameLabel"></label><input id="rqPartyName" name="party_name" maxlength="150"></div>
            <div><label for="rqDate" id="rqDateLabel"></label><input type="date" id="rqDate" name="date" required></div>
        </div>
        <h3 id="rqItemsTitle"></h3>
        <div id="rqLines"></div>
        <button type="button" id="rqAdd"></button>
        <div class="grid" style="margin-top:10px">
            <div class="full"><label for="rqReason" id="rqReasonLabel"></label><textarea id="rqReason" name="reason" maxlength="1000" rows="2" required></textarea></div>
            <div class="full"><label for="rqEvidence" id="rqEvidenceLabel"></label><textarea id="rqEvidence" name="evidence" maxlength="1000" rows="2"></textarea></div>
        </div>
        <div class="form-errors" id="rqError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="rqCancel"></button><button type="submit" class="primary" id="rqSave"></button></div>
    </form>
</dialog>
@endif
<dialog id="report" class="ncpos-dlg ncret-dlg">
    <div id="reportContent"></div>
    <div class="dialog-actions"><button type="button" id="printReport"></button><button type="button" id="closeReport"></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    requests: @json($requests),
    parties: @json($parties),
    bills: @json($bills),
    moneyAccounts: @json($moneyAccounts),
    can: @json($can),
    from: @json($from),
    old: @json($oldInput ?: null),
    side: @json($side),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, mode = DATA.side === 'sales' ? 'sales' : 'purchase', bill = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((n + Number.EPSILON) * 100) / 100,
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const HANDLING = {balance: ['बाँकी हिसाबमा मिलाउने', 'Adjust outstanding balance'], credit: ['अग्रिम / क्रेडिटमा राख्ने', 'Keep as advance / credit']};
const METHODS = {cash: ['नगद', 'Cash'], bank: ['बैंक', 'Bank'], cheque: ['चेक', 'Cheque'], online: ['QR / वालेट', 'QR / wallet']};
const handlingLabel = h => h === 'refund' ? (mode === 'purchase' ? t('रकम फिर्ता लिनुपर्ने', 'Refund receivable') : t('रकम फिर्ता दिनुपर्ने', 'Refund payable')) : (HANDLING[h] ? t(HANDLING[h][0], HANDLING[h][1]) : h);

/* ---------- Top, tabs, figures, records ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('खरिद तथा बिक्री फिर्ता', 'Purchase & sales returns');
    $('pageHint').textContent = t('जारी भएको बिलबाट सामान फिर्ता: स्टक, कर र बाँकी हिसाब आफैँ मिल्छ।', 'Goods returned against an issued bill: stock, tax and balances follow.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    $('purchaseTab').textContent = t('खरिद फिर्ता', 'Purchase returns'); $('saleTab').textContent = t('बिक्री फिर्ता', 'Sales returns');
    $('purchaseTab').setAttribute('aria-pressed', String(mode === 'purchase')); $('saleTab').setAttribute('aria-pressed', String(mode === 'sales'));
    const all = DATA.records.filter(r => r.type === mode), month = today().slice(0, 7);
    $('mCount').textContent = t('जम्मा फिर्ता अभिलेख', 'Total return records'); $('mCountV').textContent = all.length;
    $('mCountHint').textContent = t('यो महिना: ', 'This month: ') + all.filter(r => r.date.slice(0, 7) === month).length;
    $('mAmount').textContent = t('फिर्ता रकम', 'Return amount'); $('mAmountV').textContent = money(all.reduce((n, r) => n + r.total, 0));
    $('mAmountHint').textContent = t('कर: ', 'Tax: ') + money(all.reduce((n, r) => n + r.tax, 0));
    $('mRefund').textContent = mode === 'purchase' ? t('फिर्ता पाएको रकम', 'Refund received') : t('फिर्ता दिएको रकम', 'Refund paid');
    $('mRefundV').textContent = money(all.reduce((n, r) => n + r.refunded, 0));
    $('mRefundHint').textContent = t('बाँकी हिसाबमा: ', 'Against balances: ') + money(all.reduce((n, r) => n + r.total - r.refunded, 0));
    if ($('beginLabel')) $('beginLabel').textContent = mode === 'purchase' ? t('नयाँ खरिद फिर्ता', 'New purchase return') : t('नयाँ बिक्री फिर्ता', 'New sales return');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
for (const [id, m] of [['purchaseTab', 'purchase'], ['saleTab', 'sales']]) $(id).onclick = () => { mode = m; render(); };

const F = {q: '', from: '', to: ''};
function filtered() { return DATA.records.filter(r => r.type === mode && NCSearch.match([r.number, r.invoice, r.party, r.reason, r.details, ...r.items.map(i => i.name + ' ' + (i.batch || ''))].join(' '), F.q) && (!F.from || r.date >= F.from) && (!F.to || r.date <= F.to)); }
function status(r) { return r.items.some(i => i.restock) ? t('जारी — स्टक/समायोजन सुरक्षित', 'Issued — stock/adjustment recorded') : t('जारी — बिग्रेको सामान, स्टकमा नथपिएको', 'Issued — damaged, not restocked'); }
function paintRecords() {
    $('recordsTitle').textContent = (mode === 'purchase' ? t('खरिद फिर्ता अभिलेख', 'Purchase return records') : t('बिक्री फिर्ता अभिलेख', 'Sales return records')) + ' · ' + DATA.records.filter(r => r.type === mode).length;
    $('fqLabel').textContent = t('फिर्ता नं., मूल बिल वा नाम', 'Return no., source bill or party'); $('fq').placeholder = t('फिर्ता नं., मूल बिल वा नामबाट खोज्नुहोस्', 'Search return no., source invoice or party');
    $('fFromLabel').textContent = t('मिति देखि', 'Date from'); $('fToLabel').textContent = t('मिति सम्म', 'Date to'); $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters');
    $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('previewAll').textContent = Object.values(F).some(Boolean) ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.party || t('नगद कारोबार', 'Cash transaction')) + '</h4><small>' + t('मूल बिल: ', 'Source invoice: ') + esc(r.invoice || '—') + ' · ' + esc(r.reason || '') + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('सामान', 'Items') + '</small><strong>' + r.items.length + '</strong></div><div><small>' + t('फिर्ता रकम', 'Return amount') + '</small><strong>' + money(r.total) + '</strong></div><div><small>' + (mode === 'purchase' ? t('फिर्ता पाएको', 'Refund received') : t('फिर्ता दिएको', 'Refunded')) + '</small><strong>' + money(r.refunded + laterSum(r)) + '</strong></div></div>'
        + (r.left > 0 ? '<p class="field-hint">' + (mode === 'purchase' ? t('अझै लिन बाँकी: रु. ', 'Refund receivable: Rs. ') : t('अझै दिन बाँकी: रु. ', 'Refund payable: Rs. ')) + money(r.left) + '</p>' : '')
        + '<footer><span class="badge-pos paid">' + esc(status(r)) + '</span><div><button type="button" data-view="' + esc(r.number) + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit && r.left > 0 ? '<button type="button" data-refund="' + esc(r.number) + '">' + (mode === 'purchase' ? t('रकम फिर्ता लिनुहोस्', 'Receive refund') : t('रकम फिर्ता दिनुहोस्', 'Pay refund')) + '</button> ' : '')
        + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('यो फिर्ता हटाउने? स्टक र हिसाब फर्किन्छ।', 'Delete this return? Stock and balances go back.'))) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('फिर्ता अभिलेख छैन।', 'No return records.') + '</p>';
}
$('results').onclick = e => {
    const b = e.target.closest('[data-view]'); if (b) report([DATA.records.find(r => r.number === b.dataset.view && r.type === mode)]);
    const f = e.target.closest('[data-refund]'); if (f) openRefund(DATA.records.find(r => r.number === f.dataset.refund && r.type === mode));
};
function laterSum(r) { return (r.later || []).reduce((n, x) => n + Number(x.amount), 0); }

/* Money paid / received back on a return after its day. */
function openRefund(r) {
    if (!r || !$('refundDlg')) return;
    $('refundForm').action = r.refund; $('refundForm').reset();
    $('rfTitle').textContent = r.number + ' · ' + (mode === 'purchase' ? t('रकम फिर्ता लिनुहोस्', 'Receive refund') : t('रकम फिर्ता दिनुहोस्', 'Pay refund'));
    $('rfLeft').textContent = (mode === 'purchase' ? t('अझै लिन बाँकी: रु. ', 'Refund receivable: Rs. ') : t('अझै दिन बाँकी: रु. ', 'Refund payable: Rs. ')) + money(r.left) + (r.party ? ' · ' + r.party : '');
    $('rfAmount').max = r.left; $('rfAmount').value = r.left; $('rfDate').value = today(); $('rfDate').max = today(); $('rfDate').min = r.date;
    $('rfAmountLabel').textContent = mode === 'purchase' ? t('अहिले प्राप्त गर्ने फिर्ता रकम', 'Refund received now') : t('अहिले ग्राहकलाई दिने रकम', 'Refund paid now');
    $('rfMethodLabel').textContent = t('माध्यम', 'Method'); $('rfAccountLabel').textContent = t('खाता', 'Account'); $('rfDateLabel').textContent = t('रकमको मिति', 'Refund date');
    $('rfRefLabel').textContent = t('कारोबार / चेक नम्बर', 'Transaction / cheque no.'); $('rfNoteLabel').textContent = t('कैफियत — ऐच्छिक', 'Note — optional');
    $('rfConfirmText').textContent = t('यो रकम वास्तवमै दिइएको / प्राप्त भएको हो।', 'This money was actually paid / received.');
    $('rfCancel').textContent = t('रद्द', 'Cancel'); $('rfSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    $('rfMethod').innerHTML = Object.entries(METHODS).map(([k, v]) => '<option value="' + k + '">' + t(v[0], v[1]) + '</option>').join('');
    const accounts = () => {
        const m = $('rfMethod').value, kind = m === 'online' ? 'wallet' : 'bank';
        $('rfAccountWrap').hidden = m === 'cash';
        $('rfAccount').innerHTML = '<option value="">' + t('छान्नुहोस्', 'Select') + '</option>' + DATA.moneyAccounts.filter(a => m !== 'cash' && a[2] === kind).map(a => '<option value="' + a[0] + '">' + esc(a[1]) + '</option>').join('');
    };
    $('rfMethod').onchange = accounts; accounts();
    $('refundDlg').showModal();
}
if ($('rfCancel')) $('rfCancel').onclick = () => $('refundDlg').close();
if ($('refundForm')) $('refundForm').onsubmit = e => {
    const m = $('rfMethod').value, problems = [];
    if (Number($('rfAmount').value) > Number($('rfAmount').max) + 0.001) problems.push(t('बाँकीभन्दा बढी फिर्ता हुन मिल्दैन।', 'Cannot refund more than is left.'));
    if (m === 'cheque' && !$('rfRef').value.trim()) problems.push(t('चेक नम्बर राख्नुहोस्।', 'Enter the cheque number.'));
    if (m !== 'cash' && !$('rfAccount').value) problems.push(t('खाता छान्नुहोस्।', 'Pick the account.'));
    if (problems.length) { e.preventDefault(); alert(problems.join('\n')); }
};

/* Returns whose original bill cannot be found: requests the owner reviews. Nothing moves until then — or after. */
function paintRequests() {
    const rows = DATA.requests.filter(r => r.type === mode),
        state = {pending: t('आधिकारिक व्यक्तिको स्वीकृति बाँकी', 'Authorized person approval pending'), approved: t('स्वीकृत', 'Approved'), rejected: t('अस्वीकृत', 'Rejected')};
    $('requestsTitle').textContent = t('मूल बिल नभेटिएका फिर्ता अनुरोध', 'Unidentified-source return requests') + ' · ' + rows.length;
    if ($('requestNew')) $('requestNew').textContent = '+ ' + t('मूल बिल नभेटिएको फिर्ता अनुरोध', 'Return request without a source bill');
    $('requestList').innerHTML = rows.map(r => '<article><strong>' + esc(r.number) + ' · ' + esc(r.bs) + '</strong>'
        + '<p>' + esc(r.party || t('नाम नभएको नगद कारोबार', 'Unnamed cash transaction')) + ' · रु. ' + money(r.total) + ' · <span class="badge-state ' + (r.status === 'pending' ? '' : r.status) + '">' + esc(state[r.status]) + '</span></p>'
        + '<p>' + esc(r.items.map(i => i.name + ' ' + i.qty + (i.unit ? ' ' + i.unit : '')).join(' · ')) + '</p>'
        + '<p>' + esc(r.reason) + (r.evidence ? ' · ' + esc(r.evidence) : '') + '</p>'
        + (r.status !== 'pending' ? '<p class="field-hint">' + esc(r.decider || '') + (r.note ? ' · ' + esc(r.note) : '') + '</p>' : '')
        + (r.status === 'pending' && DATA.can.approve ? '<form method="POST" action="' + esc(r.decide) + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input name="note" maxlength="300" placeholder="' + esc(t('टिप्पणी — अस्वीकृत गर्दा अनिवार्य', 'Note — required to reject')) + '"><button name="status" value="approved">' + t('स्वीकृत गर्नुहोस्', 'Approve') + '</button><button name="status" value="rejected">' + t('अस्वीकृत गर्नुहोस्', 'Reject') + '</button></form>' : '')
        + '</article>').join('') || '<p class="field-hint" style="padding:8px 4px">' + t('अनुरोध छैन।', 'No requests.') + '</p>';
}
let requestRows = 0;
function requestLine() {
    const i = requestRows++, d = document.createElement('div'); d.className = 'req-line';
    d.innerHTML = '<input name="items[' + i + '][name]" required maxlength="150" placeholder="' + esc(t('सामान', 'Item')) + '">'
        + '<input name="items[' + i + '][qty]" type="number" min="0.001" step="0.001" required placeholder="' + esc(t('परिमाण', 'Qty')) + '">'
        + '<input name="items[' + i + '][unit]" maxlength="30" placeholder="' + esc(t('एकाइ', 'Unit')) + '">'
        + '<input name="items[' + i + '][rate]" type="number" min="0" step="0.01" placeholder="' + esc(t('दर', 'Rate')) + '">'
        + '<button type="button" aria-label="Remove">×</button>';
    d.querySelector('button').onclick = () => { if ($('rqLines').children.length > 1) d.remove(); };
    $('rqLines').append(d);
}
function openRequest() {
    $('requestForm').reset(); $('rqType').value = mode; $('rqLines').innerHTML = ''; requestLine(); $('rqError').textContent = '';
    $('rqTitle').textContent = t('मूल बिल नभेटिएको फिर्ता अनुरोध', 'Return request without a source bill');
    $('rqHelp').textContent = t('मूल बिल नभेटिए अनुमान नगर्नुहोस्। यो अनुरोधले स्टक, नगद वा पुरानो बिल बदल्दैन; आधिकारिक व्यक्तिले प्रमाण हेरेर निर्णय गर्नुहुन्छ।', 'Do not guess the bill. This request changes no stock, cash or old bill; an authorized person reviews the evidence and decides.');
    $('rqPartyLabel').textContent = mode === 'purchase' ? t('आपूर्तिकर्ता — ऐच्छिक', 'Supplier — optional') : t('ग्राहक — ऐच्छिक', 'Customer — optional');
    $('rqParty').innerHTML = '<option value="">' + t('नाम नभएको नगद कारोबार', 'Unnamed cash transaction') + '</option>' + DATA.parties.filter(p => p[2] === (mode === 'purchase' ? 'supplier' : 'customer')).map(p => '<option value="' + p[0] + '">' + esc(p[1]) + '</option>').join('');
    $('rqParty').onchange = () => { const p = DATA.parties.find(x => String(x[0]) === $('rqParty').value); $('rqPartyName').value = p ? p[1] : ''; };
    $('rqPartyNameLabel').textContent = t('नाम (थाहा भए)', 'Name (if known)'); $('rqDateLabel').textContent = t('मिति', 'Date');
    $('rqDate').value = today(); $('rqDate').max = today();
    $('rqItemsTitle').textContent = t('फिर्ता आएको सामान', 'Items brought back'); $('rqAdd').textContent = '+ ' + t('सामान थप्नुहोस्', 'Add item');
    $('rqReasonLabel').textContent = t('कारण *', 'Reason *'); $('rqEvidenceLabel').textContent = t('प्रमाण / विवरण', 'Evidence / details');
    $('rqCancel').textContent = t('रद्द', 'Cancel'); $('rqSave').textContent = t('स्वीकृतिका लागि पठाउनुहोस्', 'Send for approval');
    $('requestDlg').showModal();
}
if ($('requestNew')) $('requestNew').onclick = openRequest;
if ($('rqAdd')) $('rqAdd').onclick = () => requestLine();
if ($('rqCancel')) $('rqCancel').onclick = () => $('requestDlg').close();

$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fFrom').onchange = () => { F.from = $('fFrom').value; paintRecords(); };
$('fTo').onchange = () => { F.to = $('fTo').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.from = F.to = ''; $('fq').value = $('fFrom').value = $('fTo').value = ''; paintRecords(); };
$('csv').onclick = () => {
    const head = [t('फिर्ता नं.', 'Return no.'), t('प्रकार', 'Type'), t('मूल बिल', 'Source invoice'), t('नाम', 'Party'), t('मिति', 'Date'), t('रकम', 'Amount'), t('कर', 'Tax'), t('फिर्ता रकम', 'Refunded'), t('कारण', 'Reason')];
    const rows = filtered().map(r => [r.number, r.type, r.invoice, r.party, r.date, r.total, r.tax, r.refunded, r.reason]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = mode + '_returns.csv'; a.click();
};
$('previewAll').onclick = () => report(filtered());

/* A return, or several, laid out to read and print. */
function report(rows) {
    $('reportContent').innerHTML = '<h2>' + t('खरिद तथा बिक्री फिर्ता', 'Purchase & sales returns') + '</h2>' + rows.map(r => '<section style="margin-bottom:16px"><h3>' + esc(r.number || t('प्रिभ्यु — सुरक्षित भएको छैन', 'Preview — not saved')) + ' · ' + esc(r.invoice) + '</h3>'
        + '<p>' + esc(r.party || t('नगद कारोबार', 'Cash transaction')) + ' · ' + esc(r.bs || r.date) + '</p><p>' + t('कारण: ', 'Reason: ') + esc(r.reason) + (r.details ? ' · ' + esc(r.details) : '') + '</p>'
        + '<table><thead><tr><th>' + t('सामान', 'Item') + '</th><th class="n">' + t('परिमाण', 'Quantity') + '</th><th class="n">' + t('दर', 'Rate') + '</th><th class="n">' + t('रकम', 'Amount') + '</th></tr></thead><tbody>'
        + r.items.map(i => '<tr><td>' + esc(i.name) + (i.batch ? ' · ' + esc(i.batch) : '') + (i.expiry ? ' · ' + esc(i.expiry) : '') + (i.restock === false ? ' · ' + t('बिग्रेको', 'Damaged') : '') + '</td><td class="n">' + i.qty + '</td><td class="n">' + money(i.rate) + '</td><td class="n">' + money(i.amount) + '</td></tr>').join('') + '</tbody></table>'
        + '<p>' + t('छुट: ', 'Discount: ') + money(r.discount) + ' · ' + t('कर: ', 'Tax: ') + money(r.tax) + '</p><strong>' + t('कुल: रु. ', 'Total: Rs. ') + money(r.total) + '</strong>'
        + '<p>' + esc(handlingLabel(r.handling)) + (r.refunded ? ' · ' + t('रकम: ', 'Money: ') + money(r.refunded) + (r.method && METHODS[r.method] ? ' · ' + t(METHODS[r.method][0], METHODS[r.method][1]) : '') + (r.reference ? ' · ' + esc(r.reference) : '') : '') + '</p>'
        + ((r.later || []).length ? '<details class="history" open><summary>' + t('कार्य इतिहास र रकम फिर्ता', 'Action history and refunds') + '</summary>' + r.later.map(x => '<p>' + esc(x.bs || x.date) + ' · ' + esc(METHODS[x.method] ? t(METHODS[x.method][0], METHODS[x.method][1]) : x.method) + ' · ' + money(x.amount) + (x.reference ? ' · ' + esc(x.reference) : '') + (x.note ? ' · ' + esc(x.note) : '') + '</p>').join('') + '</details>' : '')
        + (r.number ? '' : '<p class="field-hint">' + t('प्रिभ्यु — स्टक र रकम बदलिएको छैन।', 'Preview — stock and money unchanged.') + '</p>') + '</section>').join('');
    $('printReport').textContent = t('प्रिन्ट', 'Print'); $('closeReport').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('report').showModal();
}
$('closeReport').onclick = () => $('report').close();
$('printReport').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Returns</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px 8px;text-align:left}.n{text-align:right}</style>' + $('reportContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };

/* ---------- The new-return popup ---------- */
if (DATA.can.create) {
    const lineInputs = () => [...$('returnLines').querySelectorAll('input[data-line]')];
    function paintForm() {
        $('formTitle').textContent = mode === 'purchase' ? t('नयाँ खरिद फिर्ता', 'New purchase return') : t('नयाँ बिक्री फिर्ता', 'New sales return');
        $('h1').textContent = t('१. मूल बिल र पक्ष', '1. Source invoice and party'); $('h2').textContent = t('२. फिर्ता हुने सामान', '2. Returned items'); $('h3').textContent = t('३. रकम र बाँकीको हिसाब', '3. Amount and settlement');
        $('billLabel').textContent = t('मूल बिल *', 'Source invoice *'); $('billSearch').placeholder = t('बिल नम्बर, नाम, सामान वा ब्याचबाट खोज्नुहोस्', 'Search bill number, party, item or batch');
        $('billHelp').textContent = t('जारी भएका बिल मात्र देखिन्छन्। पहिले दर्ता गरेको फिर्ता कटाएर बाँकी परिमाणसम्म थप्न मिल्छ।', 'Issued invoices only. Previously registered returns reduce the quantity available to return.');
        $('billChange').textContent = t('बिल बदल्नुहोस्', 'Change invoice');
        $('dateLabel').textContent = t('फिर्ता मिति *', 'Return date *'); $('reasonLabel').textContent = t('फिर्ताको कारण *', 'Return reason *'); $('detailsLabel').textContent = t('थप विवरण — ऐच्छिक', 'Additional details — optional');
        $('conditionLabel').textContent = t('फिर्ता सामानको अवस्था', 'Returned item condition');
        const c = $('condition').value; $('condition').innerHTML = '<option value="saleable">' + t('सही / प्रयोगयोग्य', 'Good / usable') + '</option><option value="damaged">' + t('बिग्रेको / प्रयोग गर्न नमिल्ने', 'Damaged / unusable') + '</option>'; $('condition').value = c || 'saleable';
        $('handlingLabel').textContent = t('रकम मिलाउने तरिका', 'Settlement');
        const h = $('handling').value; $('handling').innerHTML = ['balance', 'credit', 'refund'].map(v => '<option value="' + v + '">' + esc(handlingLabel(v)) + '</option>').join(''); $('handling').value = h || 'balance';
        $('handlingHelp').textContent = $('handling').value === 'refund' ? t('रकम अहिले वास्तवमै दिएको / पाएको भए मात्र भर्नुहोस्; नत्र बाँकी हिसाबमा रहन्छ।', 'Fill in only money actually paid / received now; the rest stays on the balance.') : t('फिर्ता रकम पक्षको बाँकी हिसाबबाट घट्छ; बढी भए अग्रिम / क्रेडिटमा रहन्छ।', 'The return comes off the party\'s balance; any excess stays as advance / credit.');
        $('refundAmountLabel').textContent = mode === 'purchase' ? t('अहिले फिर्ता पाएको रकम', 'Refund received now') : t('अहिले फिर्ता दिएको रकम', 'Refund paid now');
        $('refundMethodLabel').textContent = t('माध्यम', 'Method'); $('accountLabel').textContent = t('बैंक / वालेट खाता', 'Bank / wallet account'); $('refundDateLabel').textContent = t('रकमको मिति', 'Refund date');
        const m = $('refundMethod').value; $('refundMethod').innerHTML = Object.entries(METHODS).map(([k, v]) => '<option value="' + k + '">' + t(v[0], v[1]) + '</option>').join(''); $('refundMethod').value = m || 'cash';
        const a = $('moneyAccount').value; $('moneyAccount').innerHTML = '<option value="">' + t('— छान्नुहोस् —', '— Select —') + '</option>' + DATA.moneyAccounts.map(([id, label]) => '<option value="' + id + '">' + esc(label) + '</option>').join(''); $('moneyAccount').value = a;
        syncRefund();
        $('cancel').textContent = t('बन्द गर्नुहोस्', 'Close'); $('formPreview').textContent = t('प्रिभ्यु', 'Preview'); $('save').textContent = t('फिर्ता दर्ता गर्नुहोस्', 'Register return');
        paintBills(); lines();
    }
    function syncRefund() {
        const refund = $('handling').value === 'refund', method = $('refundMethod').value;
        $('refundBox').hidden = !refund;
        $('accountWrap').hidden = method === 'cash';
        $('refundRefLabel').textContent = method === 'cheque' ? t('चेक नम्बर *', 'Cheque number *') : t('कारोबार सन्दर्भ — ऐच्छिक', 'Reference — optional');
        $('refundConfirmText').textContent = method === 'cheque' ? t('यो चेक वास्तवमै दिएको / पाएको पुष्टि गर्छु।', 'I confirm this cheque has been handed over / received.') : mode === 'purchase' ? t('यो रकम आपूर्तिकर्ताबाट वास्तवमै प्राप्त भएको पुष्टि गर्छु।', 'I confirm this money was actually received from the supplier.') : t('यो रकम ग्राहकलाई वास्तवमै दिएको पुष्टि गर्छु।', 'I confirm this money was actually paid to the customer.');
        if (refund && !$('refundDate').value) $('refundDate').value = $('returnDate').value || today();
    }
    $('handling').onchange = () => { paintForm(); };
    $('refundMethod').onchange = syncRefund;
    function paintBills() {
        const q = $('billSearch').value, list = DATA.bills[mode].filter(b => NCSearch.match([b.number, b.billNo, b.party, ...b.lines.map(l => l.name + ' ' + (l.batch || ''))].join(' '), q)).slice(0, 40);
        $('billList').innerHTML = list.map(b => '<button type="button" data-bill="' + b.id + '"><span><strong>' + esc(b.number) + (b.billNo ? ' / ' + esc(b.billNo) : '') + '</strong> · ' + esc(b.party || t('नगद कारोबार', 'Cash transaction')) + '</span><small>' + esc(b.bs) + ' · ' + t('रु. ', 'Rs. ') + money(b.total) + (b.lines.every(l => l.left <= 0) ? ' · ' + t('सबै फिर्ता भइसकेको', 'all returned') : '') + '</small></button>').join('') || '<p class="field-hint">' + t('मिल्ने बिल भेटिएन।', 'No matching invoice.') + '</p>';
    }
    $('billSearch').oninput = paintBills;
    $('billList').onclick = e => { const b = e.target.closest('[data-bill]'); if (b) choose(DATA.bills[mode].find(x => String(x.id) === b.dataset.bill)); };
    $('billChange').onclick = () => { $('billPick').hidden = false; $('billChosen').hidden = true; $('billSearch').focus(); };
    function choose(b) {
        bill = b || null; $('invoiceField').value = bill ? bill.id : '';
        $('billPick').hidden = !!bill; $('billChosen').hidden = !bill;
        if (bill) { $('billChosenText').textContent = bill.number + ' · ' + bill.bs + ' · ' + (bill.party || t('नगद कारोबार', 'Cash transaction')); $('returnDate').min = bill.date; }
        lines();
    }
    function lines() {
        const box = $('returnLines'); box.replaceChildren();
        if (!bill) { box.innerHTML = '<p class="field-hint">' + t('पहिले मूल बिल छान्नुहोस्।', 'Choose the source invoice first.') + '</p>'; total(); return; }
        for (const l of bill.lines) {
            const max = mode === 'purchase' && l.stock !== null ? Math.min(l.left, l.stock) : l.left;
            const card = document.createElement('div'); card.className = 'rline';
            card.innerHTML = '<strong>' + esc(l.name) + '</strong><small>' + (l.batch ? t('ब्याच: ', 'Batch: ') + esc(l.batch) + ' · ' : '') + (l.expiry ? esc(l.expiry) : '') + '</small>'
                + '<small>' + t('मूल परिमाण: ', 'Original quantity: ') + l.qty + ' · ' + t('फिर्ता गर्न बाँकी: ', 'Returnable: ') + l.left + ' ' + esc(l.unit || '') + ' · ' + t('मूल दर: ', 'Original rate: ') + money(l.rate)
                + (mode === 'purchase' && l.stock !== null ? ' · ' + t('स्टकमा: ', 'In stock: ') + l.stock : '') + '</small>'
                + '<label for="qty-' + l.id + '">' + t('अहिले फिर्ता गर्ने परिमाण', 'Quantity to return now') + '</label><input id="qty-' + l.id + '" name="lines[' + l.id + ']" data-line="' + l.id + '" type="number" min="0" max="' + max + '" step="0.001" value="0" inputmode="decimal"' + (max <= 0 ? ' disabled' : '') + '>';
            card.querySelector('input').oninput = () => { total(); $('returnError').textContent = ''; };
            box.append(card);
        }
        total();
    }
    function capture() {
        if (!bill) return null;
        const items = lineInputs().filter(i => Number(i.value) > 0).map(i => { const l = bill.lines.find(x => String(x.id) === i.dataset.line); return {...l, qty: Number(i.value), amount: round(Number(i.value) * l.rate)}; });
        const subtotal = round(items.reduce((n, i) => n + i.amount, 0)), base = Number(bill.subtotal) || bill.lines.reduce((n, l) => n + l.qty * l.rate, 0), ratio = base > 0 ? subtotal / base : 0;
        const discount = round(Number(bill.discount || 0) * ratio), tax = round(Number(bill.tax || 0) * ratio);
        return {invoice: bill.number, party: bill.party, date: $('returnDate').value, reason: $('reason').value, details: $('details').value, handling: $('handling').value,
            items: items.map(i => ({name: i.name, qty: i.qty, rate: i.rate, amount: i.amount, batch: i.batch, expiry: i.expiry, restock: mode === 'purchase' || $('condition').value === 'saleable'})),
            subtotal, discount, tax, total: round(subtotal - discount + tax), refunded: $('handling').value === 'refund' ? Number($('refundAmount').value || 0) : 0, method: $('refundMethod').value, reference: $('refundRef').value};
    }
    function total() {
        const r = capture() || {subtotal: 0, discount: 0, tax: 0, total: 0};
        const offset = bill && $('handling').value === 'balance' ? Math.min(Number(bill.due || 0), r.total) : 0;
        const h = $('handling').value, paid = h === 'refund' ? Number($('refundAmount').value || 0) : 0, cheque = $('refundMethod').value === 'cheque', credit = round(Math.max(0, r.total - offset)), walkIn = bill && !bill.party;
        const rows = [[t('कुल फिर्ता', 'Total return'), r.total], [t('बाँकीमा मिल्ने', 'Balance offset'), offset],
            [h === 'credit' ? (mode === 'purchase' ? t('आपूर्तिकर्तासँग हाम्रो अग्रिम', 'Our supplier advance') : t('ग्राहकको अग्रिम', 'Customer advance')) : cheque ? t('साटिन बाँकी चेक', 'Cheque pending') : mode === 'purchase' ? t('अहिले प्राप्त', 'Received now') : t('अहिले दिएको', 'Paid now'), h === 'credit' ? credit : (walkIn ? r.total : paid)],
            [h === 'refund' ? (mode === 'purchase' ? t('अझै लिन बाँकी', 'Refund receivable') : t('अझै दिन बाँकी', 'Refund payable')) : t('बाँकी क्रेडिट', 'Remaining credit'), h === 'refund' ? (walkIn ? 0 : Math.max(0, credit - paid)) : (h === 'credit' ? credit : 0)]];
        $('summary').innerHTML = rows.map(([l, v]) => '<div class="sum-row"><span>' + esc(l) + '</span><strong>' + money(v) + '</strong></div>').join('')
            + (h === 'refund' && !walkIn && paid === 0 && bill ? '<p class="movement">' + t('अहिले पैसा फिर्ता भएको छैन।', 'No money has been refunded yet.') + '</p>' : '')
            + '<p class="movement">' + t('फिर्ता सामानको रकम: ', 'Returned goods: ') + '<b>' + money(r.subtotal) + '</b> · ' + t('छुट: ', 'Discount: ') + '<b>' + money(r.discount) + '</b> · ' + t('कर: ', 'Tax: ') + '<b>' + money(r.tax) + '</b><br>'
            + t('फिर्ता रकम: रु. ', 'Return amount: Rs. ') + '<b>' + money(r.total) + '</b>'
            + (bill && bill.party ? '<br>' + t('मूल बिलको बाँकीमा मिलाउने: ', 'Offset against the bill\'s balance: ') + '<b>' + money(offset) + '</b> · ' + t('अग्रिम / क्रेडिट: ', 'Advance / credit: ') + '<b>' + money(Math.max(0, r.total - offset - (r.refunded || 0))) + '</b>' : (bill ? '<br>' + t('नगद कारोबार: पूरा रकम फिर्ता हुन्छ।', 'Cash sale: the whole amount is paid back.') : ''));
    }
    $('refundAmount').oninput = total;
    function validate() {
        const errors = [], r = capture();
        if (!bill) errors.push(t('मूल बिल छान्नुहोस्।', 'Select a source invoice.'));
        if (!$('returnDate').value) errors.push(t('सही फिर्ता मिति राख्नुहोस्।', 'Enter a valid return date.'));
        else if (bill && $('returnDate').value < bill.date) errors.push(t('फिर्ता मिति मूल बिलभन्दा अगाडि हुन मिल्दैन।', 'Return date cannot precede the source invoice.'));
        for (const i of lineInputs()) if (!i.disabled && (Number(i.value) < 0 || Number(i.value) > Number(i.max) + 1e-9)) errors.push(t('फिर्ता परिमाण बाँकी सीमाभित्र राख्नुहोस्।', 'Return quantity must be within the remaining limit.'));
        if (bill && !(r && r.items.length)) errors.push(t('कम्तीमा एउटा सामानको फिर्ता परिमाण राख्नुहोस्।', 'Enter a return quantity for at least one item.'));
        if (!$('reason').value.trim()) errors.push(t('फिर्ताको कारण राख्नुहोस्।', 'Enter a return reason.'));
        if (r && $('handling').value === 'refund' && Number($('refundAmount').value) > 0) {
            if (Number($('refundAmount').value) > r.total + 0.001) errors.push(t('अहिलेको रकम फिर्ता रकमभित्र राख्नुहोस्।', 'Keep the refund within the return amount.'));
            if ($('refundMethod').value === 'cheque' && !$('refundRef').value.trim()) errors.push(t('चेक नम्बर राख्नुहोस्।', 'Enter the cheque number.'));
            if (!$('refundConfirmed').checked) errors.push(t('वास्तवमै रकम दिएको / पाएको पुष्टि गर्नुहोस्।', 'Confirm the money was actually paid / received.'));
        }
        $('returnError').innerHTML = [...new Set(errors)].map(e => '<div>• ' + esc(e) + '</div>').join('');
        return !errors.length;
    }
    $('formPreview').onclick = () => { if (validate()) report([capture()]); };
    $('returnForm').onsubmit = e => { if (!validate() || !confirm(t('फिर्ता दर्ता गर्ने? स्टक र हिसाबमा अहिले नै लागू हुन्छ। मूल बिल बदलिँदैन।', 'Register this return? Stock and accounts update now; the source invoice stays unchanged.'))) e.preventDefault(); };
    $('returnForm').onkeydown = e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') e.preventDefault(); };
    $('returnDate').oninput = () => { $('dateBs').textContent = bsOf($('returnDate').value) ? t('वि.सं. ', 'BS ') + bsOf($('returnDate').value) : ''; };
    $('cancel').onclick = () => $('editor').close();
    window.openReturn = function (billId) {
        $('typeField').value = mode; $('returnForm').reset(); $('typeField').value = mode;
        $('returnDate').value = today(); $('returnDate').oninput(); $('refundDate').value = ''; $('returnError').textContent = ''; $('billSearch').value = '';
        bill = null; paintForm();
        choose(billId ? DATA.bills[mode].find(b => b.id === billId) : null);
        $('editor').showModal();
    };
    $('begin').onclick = () => window.openReturn(null);
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); paintRequests(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();

if (DATA.can.create) {
    if (DATA.old && DATA.old.invoice_id) {
        // Back with an error: the same bill and quantities.
        mode = DATA.old.type === 'sales' ? 'sales' : 'purchase'; render();
        window.openReturn(Number(DATA.old.invoice_id));
        for (const [k, v] of Object.entries(DATA.old)) { if (k === 'lines' || k === '_token') continue; const el = $('returnForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'checkbox') el.value = v; }
        for (const [id, q] of Object.entries(DATA.old.lines || {})) { const el = $('qty-' + id); if (el) el.value = q; }
        document.querySelectorAll('#returnForm select').forEach(s => s.dispatchEvent(new Event('change')));
        for (const [id, q] of Object.entries(DATA.old.lines || {})) { const el = $('qty-' + id); if (el) { el.value = q; el.dispatchEvent(new Event('input')); } }
        $('returnError').innerHTML = @json($errors->all()).map(e => '<div>• ' + esc(e) + '</div>').join('');
    } else if (DATA.from) {
        mode = DATA.from.side; render(); window.openReturn(DATA.from.bill);
    }
}
})();
</script>
@endpush
