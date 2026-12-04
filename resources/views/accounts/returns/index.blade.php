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
@include('accounts.partials.print-preview')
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
/* "सामान, मिति वा रकमबाट थप खोजी": the source bill found from what is remembered. */
.ncret-dlg .src-adv{border:1px solid #eadde3;border-radius:10px;padding:0 12px;margin-top:8px;background:#fffbfc}
.ncret-dlg .src-adv>summary{cursor:pointer;font-weight:700;color:#741128;padding:10px 0}
.ncret-dlg .src-adv[open]{padding-bottom:12px}
.ncret-dlg .src-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncret-dlg .src-chip{display:grid;grid-template-columns:minmax(0,1fr) 110px auto;gap:6px;align-items:center;background:#f7eff2;border-radius:8px;padding:6px 8px;margin-top:6px}
.ncret-dlg .src-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.ncret-dlg .src-count{margin:8px 0 4px;font-weight:700;color:#581e2b}
.ncret-dlg .bill-list button .items{display:block;width:100%;color:#5c4a52;font-size:13px}
.ncret-dlg .bill-list button .review-hint{display:block;width:100%;color:#87262E;font-weight:700;font-size:13px}
.ncret-dlg .return-source-summary{margin-top:10px;padding:12px;border:1px solid #e7cfd5;border-radius:12px;background:#fffbfc}
.ncret-dlg .return-source-summary h4{margin:0 0 6px;color:#741128}
.ncret-dlg .review-table{width:100%;border-collapse:collapse;font-size:13px}
.ncret-dlg .review-table th,.ncret-dlg .review-table td{padding:6px;border-bottom:1px solid #f0dde2;text-align:left}
/* A bill line is picked with its tick first, then the quantity. */
.ncret-dlg .rline .pick{display:flex;gap:8px;align-items:center;font-weight:700;color:#581e2b;margin:8px 0 0}
.ncret-dlg .rline .pick input{width:auto;min-height:0}
.ncret-dlg .rline .facts{display:flex;flex-wrap:wrap;gap:4px 14px;color:#6f5d65;font-size:13px;margin:6px 0}
.ncret-dlg .nc-reference-fields{margin:14px 0 0}
.ncret-dlg .ack{margin-top:12px;background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px 12px}
.ncret-dlg .dialog-actions{flex-wrap:wrap}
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
        @if ($can['create'])
            @include('accounts.partials.drafts', ['module' => 'returns', 'drafts' => $drafts])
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
            <details class="src-adv" id="srcAdv">
                <summary id="srcAdvTitle"></summary>
                <label for="srcProduct" id="srcTogetherLabel"></label>
                <div class="src-row"><input id="srcProduct" list="srcProductOptions" autocomplete="off"><datalist id="srcProductOptions"></datalist><button type="button" id="srcProductAdd"></button></div>
                <p class="field-hint" id="srcTogetherHelp"></p>
                <div id="srcChosen"></div>
                <div class="grid" style="margin-top:8px">
                    <div class="full"><label for="srcCalendar" id="srcCalendarLabel"></label><select id="srcCalendar" data-no-search><option value="AD">AD</option><option value="BS">BS</option></select></div>
                    <div><label for="srcFrom" id="srcFromLabel"></label><input type="date" id="srcFrom"></div>
                    <div><label for="srcTo" id="srcToLabel"></label><input type="date" id="srcTo"></div>
                    <div><label for="srcAmount" id="srcAmountLabel"></label><input type="number" min="0" step="0.01" id="srcAmount" inputmode="decimal"></div>
                    <div><label for="srcTolerance" id="srcToleranceLabel"></label><input type="number" min="0" step="0.01" id="srcTolerance" value="0" inputmode="decimal"></div>
                    <div class="full"><label for="srcBatch" id="srcBatchLabel"></label><input id="srcBatch" autocomplete="off"></div>
                </div>
                <div class="src-actions"><button type="button" class="primary" id="srcFind"></button><button type="button" id="srcReset"></button>@if ($can['create'])<button type="button" id="srcUnidentified"></button>@endif</div>
            </details>
            <p class="src-count" id="billCount"></p>
            <div class="bill-list" id="billList"></div>
            {{-- "बिल हेरेर पुष्टि गर्नुहोस्": the found bill is looked at before it is used (reference viewSource). --}}
            <section class="return-source-summary" id="billReview" hidden>
                <h4 id="billReviewTitle"></h4>
                <div id="billReviewBody"></div>
                <div class="src-actions"><button type="button" id="billReviewBack"></button><button type="button" class="primary" id="billReviewUse"></button></div>
            </section>
            <div class="src-actions" id="billPager" hidden><button type="button" id="billPrev"></button><button type="button" id="billNext"></button></div>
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
        {{-- The decision and/or agreement behind the return, and a note — all optional. --}}
        <details class="nc-reference-fields" id="retRefs">
            <summary id="refsTitle"></summary>
            <input type="hidden" name="minute_id" id="minuteId">
            <input type="hidden" name="agreement_id" id="agreementId">
            <div class="nc-ref-grid">
                @if ($decisions !== null)
                    <div class="nc-ref-field"><label for="refDecisionPicker" id="refDecisionLabel"></label>
                        <div class="nc-ref-row"><button type="button" class="nc-ref-select" id="refDecisionPicker" aria-haspopup="dialog"></button><button type="button" class="nc-ref-view-button" id="refDecisionView"></button></div></div>
                @endif
                @if ($agreements !== null)
                    <div class="nc-ref-field"><label for="refAgreementPicker" id="refAgreementLabel"></label>
                        <div class="nc-ref-row"><button type="button" class="nc-ref-select" id="refAgreementPicker" aria-haspopup="dialog"></button><button type="button" class="nc-ref-view-button" id="refAgreementView"></button></div></div>
                @endif
                <div class="nc-ref-field"><label for="refNote" id="refNoteLabel"></label><textarea id="refNote" name="reference_note" maxlength="4000" rows="3"></textarea></div>
                <p class="nc-ref-linked field-hint" id="refLinked"></p>
                <p class="nc-ref-hint field-hint" id="refHint"></p>
            </div>
        </details>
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
        <label class="check ack"><input type="checkbox" name="checked" value="1" id="ack"><span id="ackText"></span></label>
        {{-- A draft keeps the quantities by bill line: the drafts store flattens arrays. --}}
        <input type="hidden" name="lines_json" id="linesJson">
        <div class="form-errors" id="returnError" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="cancel"></button><button type="button" id="formPreview"></button>@include('accounts.partials.draft-button', ['module' => 'returns'])<button type="submit" class="primary" id="save"></button></div>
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
@if ($can['create'])
<dialog id="refPicker" class="ncpos-dlg nc-reference-picker">
    <h2 id="refPickerTitle"></h2>
    <input type="search" id="refPickerSearch" autocomplete="off">
    <p class="nc-ref-count" id="refPickerCount"></p>
    <div class="nc-ref-list" id="refPickerList"></div>
    <div class="nc-ref-picker-footer"><button type="button" id="refPickerClose"></button></div>
</dialog>
<dialog id="refView" class="ncpos-dlg nc-reference-view">
    <h3 id="refViewTitle"></h3>
    <p id="refViewText"></p>
    <div class="dialog-actions"><button type="button" id="refViewClose"></button></div>
</dialog>
{{-- "फिर्ता जारी गर्ने?" — asked once more before stock and the books move. --}}
<dialog id="issueConfirm" class="ncpos-dlg ncret-dlg" style="width:min(94vw,520px)">
    <h2 id="confirmTitle"></h2>
    <p id="confirmText"></p>
    <div class="dialog-actions"><button type="button" id="confirmNo"></button><button type="button" class="primary" id="confirmYes"></button></div>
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
    decisions: @json($decisions),
    agreements: @json($agreements),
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
const handlingLabel = h => h === 'refund' ? (mode === 'purchase' ? t('रकम फिर्ता लिनुपर्ने', 'Refund receivable') : t('रकम फिर्ता दिनुपर्ने', 'Refund payable'))
    : h === 'credit' ? (mode === 'purchase' ? t('आपूर्तिकर्तासँग हाम्रो अग्रिम', 'Our advance with supplier') : t('ग्राहकको अग्रिम', 'Customer advance'))
    : (HANDLING[h] ? t(HANDLING[h][0], HANDLING[h][1]) : h);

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
        + [[t('बैठक / निर्णय', 'Meeting / decision'), r.decision], [t('सम्झौता', 'Agreement'), r.agreement], [t('सन्दर्भ नोट', 'Reference note'), r.referenceNote]].filter(x => x[1]).map(([k, v]) => '<p>' + esc(k) + ': ' + esc(v) + '</p>').join('')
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
// The shared A4 preview (zoom, fit page, print) — as every register of the reference prints.
$('printReport').onclick = () => { $('report').close(); NCPreview.open(null, '<!doctype html><html lang="' + lang + '"><meta charset="utf-8"><title>Returns</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px;color:#222}h2,h3{color:#741128}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px 8px;text-align:left}.n{text-align:right}.field-hint{color:#777}</style><body>' + $('reportContent').innerHTML + '</body></html>'); };

/* ---------- The new-return popup ---------- */
if (DATA.can.create) {
    const lineInputs = () => [...$('returnLines').querySelectorAll('input[data-line]')];
    const ADV = {products: [], ran: false, page: 0}, PAGE = 8;
    function paintForm() {
        $('formTitle').textContent = mode === 'purchase' ? t('नयाँ खरिद फिर्ता', 'New purchase return') : t('नयाँ बिक्री फिर्ता', 'New sales return');
        $('h1').textContent = t('१. मूल बिल र पक्ष', '1. Source invoice and party'); $('h2').textContent = t('२. फिर्ता हुने सामान', '2. Returned items'); $('h3').textContent = t('३. रकम र बाँकीको हिसाब', '3. Amount and settlement');
        $('billLabel').textContent = t('मूल बिल खोज्नुहोस् *', 'Find the source invoice *'); $('billSearch').placeholder = t('नाम वा बिल नम्बर', 'Name or invoice no.');
        $('billHelp').textContent = t('जारी भएका बिल मात्र देखिन्छन्। पहिले दर्ता गरेको फिर्ता कटाएर बाँकी परिमाणसम्म थप्न मिल्छ।', 'Issued invoices only. Previously registered returns reduce the quantity available to return.');
        $('billChange').textContent = t('बिल बदल्नुहोस्', 'Change invoice');
        paintAdvLabels();
        $('dateLabel').textContent = t('फिर्ता मिति *', 'Return date *'); $('reasonLabel').textContent = t('फिर्ताको कारण *', 'Return reason *'); $('detailsLabel').textContent = t('थप विवरण — ऐच्छिक', 'Additional details — optional');
        $('conditionLabel').textContent = t('फिर्ता सामानको अवस्था', 'Returned item condition');
        const c = $('condition').value; $('condition').innerHTML = '<option value="saleable">' + t('सही / प्रयोगयोग्य', 'Good / usable') + '</option><option value="damaged">' + t('बिग्रेको / प्रयोग गर्न नमिल्ने', 'Damaged / unusable') + '</option>'; $('condition').value = c || 'saleable';
        $('handlingLabel').textContent = t('रकम मिलाउने तरिका', 'Settlement');
        const h = $('handling').value; $('handling').innerHTML = ['balance', 'credit', 'refund'].map(v => '<option value="' + v + '">' + esc(handlingLabel(v)) + '</option>').join(''); $('handling').value = h || 'balance';
        $('handlingHelp').textContent = $('handling').value === 'refund' ? t('रकम अहिले वास्तवमै दिएको / पाएको भए मात्र भर्नुहोस्; नत्र बाँकी हिसाबमा रहन्छ।', 'Fill in only money actually paid / received now; the rest stays on the balance.') : t('बाँकीमा मिलाउँदा मिल्न सक्ने रकम कट्छ; बढी रकम क्रेडिटमा रहन्छ। रकम फिर्ता लिन/दिन वास्तविक पुष्टि अलग्गै हुन्छ।', 'Offset outstanding balance where possible; excess remains as credit. Actual cash/bank refund confirmation is separate.');
        $('refundAmountLabel').textContent = mode === 'purchase' ? t('अहिले फिर्ता पाएको रकम', 'Refund received now') : t('अहिले फिर्ता दिएको रकम', 'Refund paid now');
        $('refundMethodLabel').textContent = t('माध्यम', 'Method'); $('accountLabel').textContent = t('बैंक / वालेट खाता', 'Bank / wallet account'); $('refundDateLabel').textContent = t('रकमको मिति', 'Refund date');
        const m = $('refundMethod').value; $('refundMethod').innerHTML = Object.entries(METHODS).map(([k, v]) => '<option value="' + k + '">' + t(v[0], v[1]) + '</option>').join(''); $('refundMethod').value = m || 'cash';
        const a = $('moneyAccount').value; $('moneyAccount').innerHTML = '<option value="">' + t('— छान्नुहोस् —', '— Select —') + '</option>' + DATA.moneyAccounts.map(([id, label]) => '<option value="' + id + '">' + esc(label) + '</option>').join(''); $('moneyAccount').value = a;
        syncRefund(); paintReferences();
        $('ackText').textContent = t('फिर्ता सामान, परिमाण, अवस्था र रकम जाँचेको छु।', 'I checked the returned items, quantities, condition and amounts.');
        $('cancel').textContent = t('बन्द', 'Close'); $('formPreview').textContent = t('प्रिभ्यु', 'Preview'); $('save').textContent = t('फिर्ता जारी गर्नुहोस्', 'Issue return');
        const draft = $('returnForm').querySelector('[data-draft-save]');
        if (draft) { draft.dataset.ne = 'मस्यौदा'; draft.dataset.en = 'Draft'; draft.textContent = t('मस्यौदा', 'Draft'); }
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

    /* The source bill: a live search by name or number, narrowed by remembered items, dates, amount ± and batch. */
    const nameKey = v => String(v || '').toLowerCase().replace(/\s+/g, ' ').trim();
    function productChoices() {
        const map = new Map();
        for (const b of DATA.bills[mode]) for (const l of b.lines) { const k = l.code ? 'code:' + l.code : 'name:' + nameKey(l.name); if (!map.has(k)) map.set(k, {key: k, code: l.code || '', name: l.name || l.code, unit: l.unit || ''}); }
        return [...map.values()];
    }
    const choiceLabel = p => p.name + (p.code ? ' · ' + p.code : '');
    function paintAdvLabels() {
        for (const [id, ne, en] of [['srcAdvTitle', 'सामान, मिति वा रकमबाट थप खोजी', 'Narrow by items, dates or amount'], ['srcTogetherLabel', 'सँगै किनेका सम्झिएका सामान', 'Items remembered from the same purchase'],
            ['srcTogetherHelp', 'सम्झिएका सामान एक–एक गरी थप्नुहोस्। छानेका सबै सामान भएका बिल मात्र भेटिन्छन्। परिमाण सम्झिए थप्न सक्नुहुन्छ।', 'Add remembered items. Only invoices containing all selected items match. Quantity is optional.'],
            ['srcCalendarLabel', 'खोजी मिति प्रणाली', 'Search date system'], ['srcFromLabel', 'मिति देखि', 'From date'], ['srcToLabel', 'मिति सम्म', 'To date'], ['srcAmountLabel', 'करिब कुल बिल रकम', 'Approximate invoice total'],
            ['srcToleranceLabel', 'रकम तलमाथि सीमा ±', 'Amount tolerance ±'], ['srcBatchLabel', 'ब्याच नम्बर — ऐच्छिक', 'Batch number — optional'], ['srcProductAdd', 'थप्नुहोस्', 'Add'], ['srcFind', 'बिल खोज्नुहोस्', 'Find invoices'],
            ['srcReset', 'खोजी खाली गर्नुहोस्', 'Clear search'], ['srcUnidentified', 'मूल बिल पहिचान भएन — स्वीकृति अनुरोध', 'Source not identified — request approval'], ['billPrev', 'अघिल्लो', 'Previous'], ['billNext', 'अर्को', 'Next']]) if ($(id)) $(id).textContent = t(ne, en);
        if (mode === 'sales') $('srcTogetherLabel').textContent = t('सँगै बेचेका सम्झिएका सामान', 'Items remembered from the same sale');
        $('srcProduct').placeholder = t('सामानको नाम वा कोड', 'Product name or code');
        $('srcProductOptions').innerHTML = productChoices().map(p => '<option value="' + esc(choiceLabel(p)) + '"></option>').join('');
        if ($('srcCalendar').value === 'BS') for (const id of ['srcFrom', 'srcTo']) $(id).placeholder = '२०८३-०७-२७';
        paintChosen();
    }
    function paintChosen() {
        $('srcChosen').innerHTML = ADV.products.map((p, i) => '<div class="src-chip"><span>' + esc(choiceLabel(p)) + '</span><input type="number" min="0.001" step="0.001" data-chip="' + i + '" value="' + esc(p.qty) + '" placeholder="' + esc(t('परिमाण', 'Qty')) + '" aria-label="' + esc(p.name + ' ' + t('मूल परिमाण — ऐच्छिक', 'Original qty — optional')) + '"><button type="button" data-unchip="' + i + '" aria-label="' + esc(t('सामान हटाउनुहोस्', 'Remove item')) + '">×</button></div>').join('');
    }
    $('srcChosen').oninput = e => { const i = e.target.dataset.chip; if (i !== undefined) { ADV.products[i].qty = e.target.value; ADV.ran = false; } };
    $('srcChosen').onclick = e => { const b = e.target.closest('[data-unchip]'); if (b) { ADV.products.splice(Number(b.dataset.unchip), 1); paintChosen(); if (ADV.ran) paintBills(); } };
    $('srcProductAdd').onclick = () => {
        const v = $('srcProduct').value.trim(), match = productChoices().find(p => v === choiceLabel(p) || nameKey(v) === nameKey(p.name) || (p.code && v === p.code));
        if (!match) { $('billCount').textContent = t('सूचीबाट सामान छान्नुहोस्।', 'Choose an item from the list.'); return; }
        if (!ADV.products.some(p => p.key === match.key)) ADV.products.push({...match, qty: ''});
        $('srcProduct').value = ''; paintChosen(); ADV.ran = false;
    };
    $('srcProduct').onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); $('srcProductAdd').click(); } };
    $('srcCalendar').onchange = () => {
        const bs = $('srcCalendar').value === 'BS';
        for (const id of ['srcFrom', 'srcTo']) { const el = $(id), v = el.value ? (bs ? bsOf(el.value) : NC.adOf(el.value)) : ''; el.type = bs ? 'text' : 'date'; el.value = v; el.placeholder = bs ? '२०८३-०७-२७' : ''; }
        if (ADV.ran) paintBills();
    };
    const advDate = id => $('srcCalendar').value === 'BS' ? ($(id).value ? NC.adOf($(id).value) : '') : $(id).value;
    function advFilters() { return {from: advDate('srcFrom'), to: advDate('srcTo'), amount: $('srcAmount').value, tolerance: $('srcTolerance').value, batch: $('srcBatch').value.trim()}; }
    function advProblem() {
        const f = advFilters();
        if ($('srcCalendar').value === 'BS' && ['srcFrom', 'srcTo'].some(id => $(id).value && !NC.adOf($(id).value))) return t('खोजीको नेपाली मिति सही राख्नुहोस्।', 'Enter valid BS search dates.');
        if ((f.from && f.to && f.from > f.to) || (f.amount !== '' && Number(f.amount) < 0) || Number(f.tolerance) < 0 || ADV.products.some(p => p.qty !== '' && !(Number(p.qty) > 0))) return t('मिति, रकम वा परिमाण सही राख्नुहोस्।', 'Check dates, amount and quantities.');
        return '';
    }
    function advMatch(b) {
        const f = advFilters();
        if ((f.from && b.date < f.from) || (f.to && b.date > f.to)) return false;
        if (f.amount !== '' && Math.abs(Number(b.total || 0) - Number(f.amount)) > Math.max(0, Number(f.tolerance || 0)) + 0.000001) return false;
        if (f.batch && !b.lines.some(l => NCSearch.match(l.batch || '', f.batch))) return false;
        // Every remembered item on the bill — with its original quantity, when one was given.
        return ADV.products.every(p => { const ls = b.lines.filter(l => p.code ? l.code === p.code : nameKey(l.name) === nameKey(p.name)); return ls.length && (!p.qty || Math.abs(ls.reduce((n, l) => n + Number(l.qty || 0), 0) - Number(p.qty)) < 0.000001); });
    }
    $('srcFind').onclick = () => { ADV.ran = true; ADV.page = 0; paintBills(); };
    $('srcReset').onclick = () => { ADV.products = []; ADV.ran = false; ADV.page = 0; for (const id of ['billSearch', 'srcFrom', 'srcTo', 'srcAmount', 'srcBatch', 'srcProduct']) $(id).value = ''; $('srcTolerance').value = '0'; paintChosen(); paintBills(); };
    for (const id of ['srcFrom', 'srcTo', 'srcAmount', 'srcTolerance', 'srcBatch']) $(id).onchange = () => { if (ADV.ran) { ADV.page = 0; paintBills(); } };
    if ($('srcUnidentified')) $('srcUnidentified').onclick = () => { $('editor').close(); if ($('requestDlg')) openRequest(); };
    $('billPrev').onclick = () => { ADV.page--; paintBills(); };
    $('billNext').onclick = () => { ADV.page++; paintBills(); };
    function paintBills() {
        const q = $('billSearch').value, problem = ADV.ran ? advProblem() : '';
        $('billPager').hidden = true;
        if (problem) { $('billCount').textContent = problem; $('billList').innerHTML = ''; return; }
        const list = DATA.bills[mode].filter(b => NCSearch.match([b.number, b.billNo, b.party, ...b.lines.map(l => l.name + ' ' + (l.code || '') + ' ' + (l.batch || ''))].join(' '), q) && (!ADV.ran || advMatch(b)));
        const max = Math.max(0, Math.ceil(list.length / PAGE) - 1); ADV.page = Math.max(0, Math.min(ADV.page, max));
        $('billCount').textContent = q.trim() || ADV.ran ? t('भेटिएका बिल: ', 'Matching invoices: ') + list.length : '';
        $('billList').innerHTML = list.slice(ADV.page * PAGE, (ADV.page + 1) * PAGE).map(b => '<button type="button" data-bill="' + b.id + '"><span><strong>' + esc(b.number) + (b.billNo ? ' / ' + esc(b.billNo) : '') + '</strong> · ' + esc(b.party || t('नाम नभएको नगद कारोबार', 'Unnamed cash transaction')) + '</span><small>' + esc(b.bs) + ' · ' + t('रु. ', 'Rs. ') + money(b.total) + (b.lines.every(l => l.left <= 0) ? ' · ' + t('सबै फिर्ता भइसकेको', 'all returned') : '') + '</small>'
            + '<span class="items">' + esc(b.lines.slice(0, 5).map(l => l.name + ' ' + l.qty + ' ' + (l.unit || '')).join(' · ') + (b.lines.length > 5 ? ' …' : '')) + ' · ' + (b.returns ? t('पहिले फिर्ता अभिलेख: ', 'Previous return records: ') + b.returns : t('पहिले फिर्ता छैन', 'No previous returns')) + '</span><span class="review-hint">' + t('बिल हेरेर पुष्टि गर्नुहोस्', 'Review and confirm invoice') + ' →</span></button>').join('')
            || '<p class="field-hint">' + (ADV.ran ? t('मिल्ने बिल भेटिएन। मिति/सामान/रकम फराकिलो बनाएर फेरि खोज्नुहोस्।', 'No matches. Broaden the dates, items or amount tolerance.') : t('मिल्ने बिल भेटिएन।', 'No matching invoice.')) + '</p>';
        if (list.length > PAGE) { $('billPager').hidden = false; $('billPrev').disabled = ADV.page === 0; $('billNext').disabled = ADV.page === max; }
    }
    $('billSearch').oninput = () => { ADV.page = 0; paintBills(); };
    $('billList').onclick = e => { const b = e.target.closest('[data-bill]'); if (b) review(DATA.bills[mode].find(x => String(x.id) === b.dataset.bill)); };
    /* The source bill shown first — its items, what can still come back, the total — then used or put back. */
    let reviewing = null;
    function review(b) {
        reviewing = b || null; $('billReview').hidden = !b; if (!b) return;
        $('billReviewTitle').textContent = t('मूल बिल पुष्टि', 'Confirm source invoice') + ' · ' + b.number;
        $('billReviewBody').innerHTML = '<p>' + esc(b.party || t('नाम नभएको नगद कारोबार', 'Unnamed cash transaction')) + ' · ' + esc(b.bs) + '</p><div style="overflow:auto"><table class="review-table"><thead><tr>'
            + [t('सामान', 'Item'), t('मूल मात्रा', 'Original qty'), t('फिर्ता बाँकी', 'Returnable'), t('दर', 'Rate')].map(v => '<th>' + v + '</th>').join('') + '</tr></thead><tbody>'
            + b.lines.map(l => '<tr><td>' + esc(l.name) + (l.code ? ' · ' + esc(l.code) : '') + (l.batch ? ' ' + esc(l.batch) : '') + '</td><td>' + esc(l.qty) + ' ' + esc(l.unit || '') + '</td><td>' + esc(l.left) + '</td><td>' + money(l.rate) + '</td></tr>').join('')
            + '</tbody></table></div><p>' + t('कुल बिल: रु. ', 'Invoice total: Rs. ') + money(b.total) + '</p><p class="field-hint">' + t('सँगैका सामान खोज्न प्रयोग भएका हुन्; फिर्ता गर्ने सामान अर्को चरणमा छुट्टै छान्नुहोस्।', 'The matching items identified this invoice. Select only the items actually being returned in the next step.') + '</p>';
        $('billReviewBack').textContent = t('खोजीमा फर्कनुहोस्', 'Back to search');
        $('billReviewUse').textContent = t('यही बिलबाट फिर्ता गर्नुहोस्', 'Return against this invoice');
        $('billReview').scrollIntoView({block: 'nearest', behavior: 'smooth'});
    }
    $('billReviewBack').onclick = () => review(null);
    $('billReviewUse').onclick = () => { const b = reviewing; review(null); choose(b); $('returnLines').scrollIntoView({block: 'start', behavior: 'smooth'}); };
    $('billChange').onclick = () => { $('billPick').hidden = false; $('billChosen').hidden = true; $('billSearch').focus(); };
    function choose(b) {
        review(null);
        bill = b || null; $('invoiceField').value = bill ? bill.id : '';
        $('billPick').hidden = !!bill; $('billChosen').hidden = !bill;
        if (bill) { $('billChosenText').textContent = t('पुष्टि भएको बिल: ', 'Confirmed invoice: ') + bill.number + ' · ' + bill.bs + ' · ' + (bill.party || t('नगद कारोबार', 'Cash transaction')); $('returnDate').min = bill.date; }
        lines();
    }

    /* The bill's lines: tick "यो सामान फिर्ता गर्ने" first, then the quantity, within what can still come back. */
    function lines() {
        const box = $('returnLines'), kept = {};
        for (const i of lineInputs()) if (!i.disabled) kept[i.dataset.line] = i.value;
        box.replaceChildren();
        if (!bill) { box.innerHTML = '<p class="field-hint">' + t('पहिले मूल बिल छान्नुहोस्।', 'Choose the source invoice first.') + '</p>'; total(); return; }
        for (const l of bill.lines) {
            const max = mode === 'purchase' && l.stock !== null ? Math.max(0, Math.min(l.left, l.stock)) : l.left, unit = l.unit ? ' ' + l.unit : '';
            const facts = [[mode === 'purchase' ? t('मूल खरिद', 'Original purchase') : t('मूल बिक्री', 'Original sale'), l.qty + unit], [t('पहिले फिर्ता', 'Previously returned'), Math.max(0, round(l.qty - l.left)) + unit], [t('बिलबाट बाँकी सीमा', 'Invoice return limit'), l.left + unit]];
            if (mode === 'purchase' && l.stock !== null) facts.push([t('स्टकमा', 'In stock'), l.stock + unit]);
            facts.push([t('अहिले बढीमा फिर्ता', 'Maximum return now'), max + unit], [t('मूल दर', 'Original rate'), money(l.rate)]);
            const card = document.createElement('div'); card.className = 'rline';
            card.innerHTML = '<strong>' + esc(l.name) + (l.code ? ' · ' + esc(l.code) : '') + '</strong><small>' + (l.batch ? t('ब्याच: ', 'Batch: ') + esc(l.batch) + ' · ' : '') + (l.expiry ? esc(l.expiry) : '') + '</small>'
                + '<label class="pick"><input type="checkbox" data-pick="' + l.id + '"' + (max <= 0 ? ' disabled' : '') + '><span>' + t('यो सामान फिर्ता गर्ने', 'Return this item') + ' · ' + t('बढीमा: ', 'Maximum: ') + max + esc(unit) + '</span></label>'
                + '<div class="body" hidden><div class="facts">' + facts.map(([k, v]) => '<span>' + esc(k) + ': ' + esc(v) + '</span>').join('') + '</div>'
                + '<label for="qty-' + l.id + '">' + t('अहिले फिर्ता गर्ने परिमाण', 'Quantity to return now') + '</label><input id="qty-' + l.id + '" name="lines[' + l.id + ']" data-line="' + l.id + '" type="number" min="0" max="' + max + '" step="0.001" value="0" inputmode="decimal" disabled>'
                + '<p class="field-hint">' + t('बाँकी सीमाभित्र परिमाण राख्नुहोस्।', 'Enter quantity within the remaining limit.') + '</p></div>';
            const input = card.querySelector('input[data-line]'), tick = card.querySelector('input[data-pick]');
            input.oninput = () => { total(); $('returnError').textContent = ''; };
            tick.onchange = () => { card.querySelector('.body').hidden = !tick.checked; input.disabled = !tick.checked; if (!tick.checked) input.value = '0'; total(); if (tick.checked) input.focus(); };
            box.append(card);
            if (kept[l.id] !== undefined) setLine(l.id, kept[l.id]);
        }
        total();
    }
    /* A line ticked with its quantity (a draft or a form sent back with an error). */
    function setLine(id, qty) {
        const tick = $('returnLines').querySelector('input[data-pick="' + id + '"]'), input = $('qty-' + id);
        if (!tick || !input || tick.disabled) return;
        tick.checked = true; input.disabled = false; input.closest('.rline').querySelector('.body').hidden = false; input.value = qty;
    }

    /* "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।" — a decision and/or an agreement, and a note; all optional. */
    let refKind = 'decision';
    const REF = {
        decision: {list: () => DATA.decisions || [], field: 'minuteId', picker: 'refDecisionPicker', view: 'refDecisionView', label: 'refDecisionLabel', find: ['बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision'], choose: ['बैठक / निर्णय छान्नुहोस्', 'Choose a meeting / decision']},
        agreement: {list: () => DATA.agreements || [], field: 'agreementId', picker: 'refAgreementPicker', view: 'refAgreementView', label: 'refAgreementLabel', find: ['सम्झौता खोज्नुहोस्', 'Find an agreement'], choose: ['सम्झौता छान्नुहोस्', 'Choose an agreement']},
    };
    const refRecord = kind => { const id = $(REF[kind].field).value; return id ? REF[kind].list().find(d => String(d.id) === String(id)) : null; };
    const refLabel = d => [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · ');
    function paintReferences() {
        $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
        $('refNoteLabel').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Description of this reference — optional');
        $('refNote').placeholder = t('जस्तै: निर्णय नं. ५ अनुसार बिग्रेको सामान आपूर्तिकर्तालाई फिर्ता गरिएको।', 'Example: Damaged goods returned to the supplier under decision no. 5.');
        $('refHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may add a description alone or leave everything blank.');
        const linked = [];
        for (const kind of ['decision', 'agreement']) {
            const c = REF[kind], d = refRecord(kind);
            if (d) linked.push(refLabel(d));
            if (!$(c.picker)) continue;
            $(c.label).textContent = t(...c.find);
            $(c.picker).textContent = d ? refLabel(d) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
            $(c.view).textContent = t('हेर्नुहोस्', 'View'); $(c.view).disabled = !d;
        }
        $('refLinked').textContent = linked.length ? t('जोडिएको सन्दर्भ: ', 'Linked reference: ') + linked.join(' / ') : '';
    }
    function paintPicker() {
        const q = $('refPickerSearch').value, rows = [{id: '', label: t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave blank —')}, ...REF[refKind].list()
            .map(d => ({id: String(d.id), label: refLabel(d), small: [d.bs, d.number, d.party].filter(Boolean).join(' · '), score: NCSearch.rank([d.title, d.number, d.date, d.bs, d.summary, d.party], q)}))
            .filter(d => Number.isFinite(d.score)).sort((a, b) => a.score - b.score)];
        $('refPickerCount').textContent = t('भेटिएका: ', 'Found: ') + (rows.length - 1);
        $('refPickerList').innerHTML = rows.map(r => '<button type="button" data-ref="' + esc(r.id) + '">' + esc(r.label) + (r.small ? '<small>' + esc(r.small) + '</small>' : '') + '</button>').join('');
    }
    for (const kind of ['decision', 'agreement']) {
        const c = REF[kind];
        if (!$(c.picker)) continue;
        $(c.picker).onclick = () => {
            refKind = kind; $('refPickerTitle').textContent = t(...c.choose);
            $('refPickerSearch').placeholder = t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…'); $('refPickerClose').textContent = t('बन्द गर्नुहोस्', 'Close');
            $('refPickerSearch').value = ''; paintPicker(); $('refPicker').showModal(); $('refPickerSearch').focus();
        };
        $(c.view).onclick = () => {
            const d = refRecord(kind); if (!d) return;
            $('refViewTitle').textContent = refLabel(d);
            $('refViewText').textContent = [d.bs ? t('मिति (वि.सं.): ', 'Date (BS): ') + d.bs : '', d.party ? t('व्यक्ति / संस्था: ', 'Person / organization: ') + d.party : '', d.summary || ''].filter(Boolean).join('\n\n');
            $('refViewClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refView').showModal();
        };
    }
    $('refPickerSearch').oninput = paintPicker;
    $('refPickerList').onclick = e => { const b = e.target.closest('[data-ref]'); if (!b) return; $(REF[refKind].field).value = b.dataset.ref; $('refPicker').close(); paintReferences(); };
    $('refPickerClose').onclick = () => $('refPicker').close();
    $('refViewClose').onclick = () => $('refView').close();
    function setReferences(minute, agreement, note) {
        $('minuteId').value = minute || ''; $('agreementId').value = agreement || ''; $('refNote').value = note || '';
        $('retRefs').open = !!(minute || agreement || note); paintReferences();
    }
    window.setReturnRefs = setReferences;

    function capture() {
        if (!bill) return null;
        const items = lineInputs().filter(i => !i.disabled && Number(i.value) > 0).map(i => { const l = bill.lines.find(x => String(x.id) === i.dataset.line); return {...l, qty: Number(i.value), amount: round(Number(i.value) * l.rate)}; });
        const subtotal = round(items.reduce((n, i) => n + i.amount, 0)), base = Number(bill.subtotal) || bill.lines.reduce((n, l) => n + l.qty * l.rate, 0), ratio = base > 0 ? subtotal / base : 0;
        const discount = round(Number(bill.discount || 0) * ratio), tax = round(Number(bill.tax || 0) * ratio);
        const d = refRecord('decision'), a = refRecord('agreement');
        return {invoice: bill.number, party: bill.party, date: $('returnDate').value, reason: $('reason').value, details: $('details').value, handling: $('handling').value,
            decision: d ? refLabel(d) : '', agreement: a ? refLabel(a) : '', referenceNote: $('refNote').value.trim(),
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
    function validate(full) {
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
        if (full && !$('ack').checked) errors.push(t('फिर्ता सामान, परिमाण, अवस्था र रकम जाँचेको पुष्टि गर्नुहोस्।', 'Confirm you checked the returned items, quantities, condition and amounts.'));
        $('returnError').innerHTML = [...new Set(errors)].map(e => '<div>• ' + esc(e) + '</div>').join('');
        return !errors.length;
    }
    const keepLines = () => { const o = {}; for (const i of lineInputs()) if (!i.disabled && Number(i.value) > 0) o[i.dataset.line] = i.value; $('linesJson').value = Object.keys(o).length ? JSON.stringify(o) : ''; };
    $('formPreview').onclick = () => { if (validate(false)) report([capture()]); };
    let confirmed = false;
    $('returnForm').onsubmit = e => {
        keepLines();
        // "मस्यौदा": kept as typed, nothing checked and nothing moved.
        if (e.submitter && e.submitter.hasAttribute('data-draft-save')) return;
        if (confirmed) return;
        e.preventDefault();
        if (!validate(true)) return;
        $('confirmTitle').textContent = t('फिर्ता जारी गर्ने?', 'Issue return?');
        $('confirmText').textContent = t('जारी गरेपछि बिक्री फिर्ताको स्टक थपिन्छ र खरिद फिर्ताको घट्छ। फिर्ता हिसाब सुरक्षित हुन्छ; पैसा फिर्ताको पुष्टि अलग्गै हो।', 'Issuing adds sales-return stock or subtracts purchase-return stock and records the adjustment. Actual refunds are confirmed separately.');
        $('confirmNo').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('confirmYes').textContent = t('जारी गर्नुहोस्', 'Issue');
        $('issueConfirm').showModal();
    };
    $('confirmNo').onclick = () => $('issueConfirm').close();
    $('confirmYes').onclick = () => { confirmed = true; $('issueConfirm').close(); $('confirmYes').disabled = true; $('returnForm').submit(); };
    $('returnForm').onkeydown = e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') e.preventDefault(); };
    $('returnDate').oninput = () => { $('dateBs').textContent = bsOf($('returnDate').value) ? t('वि.सं. ', 'BS ') + bsOf($('returnDate').value) : ''; };
    $('cancel').onclick = () => $('editor').close();
    window.openReturn = function (billId) {
        $('typeField').value = mode; $('returnForm').reset(); $('typeField').value = mode;
        $('returnDate').value = today(); $('returnDate').oninput(); $('refundDate').value = ''; $('returnError').textContent = ''; $('billSearch').value = '';
        ADV.products = []; ADV.ran = false; ADV.page = 0; $('srcAdv').open = false; $('srcCalendar').value = 'AD'; $('srcCalendar').onchange();
        bill = null; $('returnLines').replaceChildren(); setReferences('', '', ''); $('returnForm').querySelector('input[name=draft_id]').value = ''; confirmed = false; $('confirmYes').disabled = false; paintForm();
        choose(billId ? DATA.bills[mode].find(b => b.id === billId) : null);
        $('editor').showModal();
    };
    $('begin').onclick = () => window.openReturn(null);

    /* मस्यौदा: a return kept unfinished, opened again to complete. */
    const draftName = d => { const v = d.data || {}, b = (DATA.bills[v.type === 'sales' ? 'sales' : 'purchase'] || []).find(x => String(x.id) === String(v.invoice_id));
        return (v.type === 'sales' ? t('बिक्री फिर्ता', 'Sales return') : t('खरिद फिर्ता', 'Purchase return')) + (b ? ' · ' + b.number + (b.party ? ' · ' + b.party : '') : '') + (v.reason ? ' · ' + v.reason : '') + (v.date ? ' · ' + v.date : ''); };
    window.openReturnDraft = function (d) {
        const v = d.data || {};
        mode = v.type === 'sales' ? 'sales' : 'purchase'; render();
        window.openReturn(v.invoice_id ? Number(v.invoice_id) : null);
        for (const k of ['date', 'reason', 'details', 'condition', 'handling', 'refund_amount', 'refund_method', 'money_account_id', 'refund_date', 'refund_reference']) { const el = $('returnForm').elements.namedItem(k); if (el && v[k] !== undefined && v[k] !== null) el.value = v[k]; }
        $('handling').dispatchEvent(new Event('change')); $('returnDate').oninput();
        let kept = {}; try { kept = v.lines_json ? JSON.parse(v.lines_json) : {}; } catch (e) {}
        for (const [id, q] of Object.entries(kept)) setLine(id, q);
        setReferences(v.minute_id, v.agreement_id, v.reference_note);
        $('returnForm').querySelector('input[name=draft_id]').value = d.id;
        total();
    };
    if (window.NCDrafts) NCDrafts.init({root: '#draftFold', name: draftName, onOpen: window.openReturnDraft, onNew: () => window.openReturn(null)});
}

function render() { document.documentElement.lang = lang; paintTop(); paintRecords(); paintRequests(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();

if (DATA.can.create) {
    if (DATA.old && DATA.old.invoice_id) {
        // Back with an error: the same bill, ticked lines and quantities.
        const old = DATA.old;
        mode = old.type === 'sales' ? 'sales' : 'purchase'; render();
        window.openReturn(Number(old.invoice_id));
        for (const [k, v] of Object.entries(old)) { if (['lines', '_token', 'draft_id', 'draft_module', 'lines_json', 'minute_id', 'agreement_id', 'reference_note'].includes(k)) continue; const el = $('returnForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'checkbox' && !(el instanceof RadioNodeList)) el.value = v; }
        document.querySelectorAll('#returnForm select').forEach(s => s.dispatchEvent(new Event('change')));
        // A select's change repaints the lines: tick them after.
        for (const [id, q] of Object.entries(old.lines || {})) setLineFromOld(id, q);
        window.setReturnRefs(old.minute_id, old.agreement_id, old.reference_note);
        if (old.draft_id) $('returnForm').querySelector('input[name=draft_id]').value = old.draft_id;
        $('returnError').innerHTML = @json($errors->all()).map(e => '<div>• ' + esc(e) + '</div>').join('');
    } else if (DATA.from) {
        mode = DATA.from.side; render(); window.openReturn(DATA.from.bill);
    }
}
function setLineFromOld(id, q) {
    const tick = document.querySelector('#returnLines input[data-pick="' + id + '"]');
    if (tick && !tick.disabled && Number(q) > 0) { tick.checked = true; tick.dispatchEvent(new Event('change')); const el = $('qty-' + id); el.value = q; el.dispatchEvent(new Event('input')); }
}
})();
</script>
@endpush
