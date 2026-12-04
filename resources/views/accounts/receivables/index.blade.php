@extends('layout.master')
{{--
    लिन बाँकी / तिर्न बाँकी (Receivables / Payables), as in the Nepal Connect
    reference: what is owed, overdue and received (or paid) today; the list
    of bills still owed (search, party, status, period, CSV, A4 preview) with
    "रकम बुझ्नुहोस्" and each bill's balance and collection history; the
    collection / payment form in three steps (party and bill · amount and
    account · details, document, decision or agreement) reviewed and posted
    on the day, or kept as a draft; the confirmation with its receipt; the
    records with receipt view and print, reversal by reason, change history;
    and the cheques still to clear. ?side=receivable|payable.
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
.ncrv .metric small.note{display:block;color:#85727a;font-size:12px;font-weight:400}
.ncrv .info{background:#f7eff2;border-radius:10px;padding:10px 14px;margin-top:10px;font-size:14px}
.ncrv .info dl{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin:0 0 6px}
.ncrv .info dt{color:#85727a;font-size:12px}.ncrv .info dd{margin:0;font-weight:700;color:#581e2b}
.ncrv .method{display:flex;gap:8px;flex-wrap:wrap}
.ncrv .method button[aria-pressed=true]{background:#741128;color:#fff;border-color:#741128}
.ncrv .full-btn{margin-top:6px;font-size:13px;padding:5px 10px}
.ncrv .after{font-size:13px;color:#581e2b;margin-top:6px;font-weight:600}
.ncrv .help{font-size:12.5px;color:#6c6068;margin:4px 0 0}
.ncrv .warn{font-size:13px;color:#962938;font-weight:600;margin:4px 0 0}
.ncrv .review{background:#fff8ec;border:1px solid #f0d9b5;border-radius:10px;padding:10px 14px;margin-top:12px}
.ncrv .actions{display:flex;gap:10px;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;margin-top:12px}
.ncrv .actions details{flex:1;min-width:220px}.ncrv .actions summary{cursor:pointer;color:#741128;font-weight:600}
.ncrv .clear-row{display:flex;justify-content:flex-end}
.ncrv .purpose{font-size:13.5px;color:#6c6068;margin:8px 0}
.ncrv .filters{display:grid;grid-template-columns:2fr 1.4fr 1.2fr 1.2fr;gap:8px}
.ncrv .tools{display:flex;gap:8px;flex-wrap:wrap;margin:8px 0}
.ncrv .count{font-size:13px;color:#6c6068;margin:4px 0 8px}
.ncrv .cards{display:grid;gap:10px;max-height:560px;overflow:auto;align-content:start}
.ncrv .card-due{border:1px solid #eadde3;border-radius:12px;padding:10px 14px;background:#fff}
.ncrv .card-due .cd-top{display:flex;justify-content:space-between;gap:8px}
.ncrv .card-due .cd-main{display:flex;justify-content:space-between;gap:10px;margin:6px 0}
.ncrv .card-due .cd-detail{display:block;font-size:13px;color:#6c6068}
.ncrv .card-due .cd-amt{text-align:right}.ncrv .card-due .cd-amt small{display:block;color:#85727a}.ncrv .card-due .cd-amt strong{font-size:19px;color:#741128}
.ncrv .card-due .cd-bottom{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
.ncrv .badge{display:inline-block;padding:2px 9px;border-radius:12px;font-size:12px;font-weight:700;background:#f1e5ea;color:#741128}
.ncrv .badge.late{background:#fbe3e6;color:#962938}.ncrv .badge.part{background:#fff1d6;color:#8a5a00}.ncrv .badge.done{background:#e3f4ea;color:#287650}
.ncrv .saved{background:#e9f6ee;border:1px solid #b9dfc7;border-radius:10px;padding:10px 14px;margin:12px 0;display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center}
.ncrv .totals{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:8px 0}
.ncrv .totals div{background:#faf4f6;border-radius:8px;padding:8px 10px}.ncrv .totals small{display:block;color:#7d6972}
.ncrv .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncrv .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncrv details.bcard{margin:14px 0}.ncrv details.bcard>summary{cursor:pointer;color:#741128;font-weight:700}
.ncrv table.led{width:100%;border-collapse:collapse;font-size:14px}
.ncrv table.led th,.ncrv table.led td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left}
.ncrv table.led .n{text-align:right}
.ncrv-dlg{width:min(96vw,680px)}
.ncrv-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}
.ncrv-dlg dt{color:#741128;font-weight:600}.ncrv-dlg dd{margin:0}
.ncrv-dlg .tot{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:10px 0}
.ncrv-dlg .tot div{background:#faf4f6;border-radius:8px;padding:8px 10px}.ncrv-dlg .tot span{display:block;color:#7d6972;font-size:12px}
.ncrv-dlg article{border:1px solid #eadde3;border-radius:9px;padding:8px 10px;margin:6px 0;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center}
.ncrv-dlg table{width:100%;border-collapse:collapse}.ncrv-dlg td{border-bottom:1px solid #eadde3;padding:5px 7px}
.ncrv-dlg .sign{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:34px;text-align:center;font-size:12.5px}
.ncrv-dlg .sign div{border-top:1px solid #999;padding-top:4px}
@media(max-width:700px){.ncrv .info dl,.ncrv .filters{grid-template-columns:1fr}.ncrv .totals{grid-template-columns:1fr 1fr 1fr}.ncrv-dlg .sign{grid-template-columns:1fr 1fr}}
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
        <div class="saved" id="savedBox" hidden></div>

        <section class="bcard" id="owedCard" style="margin:14px 0">
            <h2 id="owedTitle" style="color:#741128;font-size:18px;margin:0 0 10px"></h2>
            <div class="filters" data-no-dirty>
                <input type="search" id="dueSearch" autocomplete="off">
                <select id="dueParty" data-no-search></select>
                <select id="dueStatus" data-no-search></select>
                <select id="duePeriod" data-no-search></select>
            </div>
            <div class="filters" id="dueDates" hidden style="grid-template-columns:1fr 1fr;margin-top:8px" data-no-dirty><input type="date" id="dueFrom" aria-label="From"><input type="date" id="dueTo" aria-label="To"></div>
            <div class="tools"><button type="button" id="dueReset"></button><button type="button" id="duePreview"></button><button type="button" id="dueCsv"></button></div>
            <div class="count" id="dueCount"></div>
            <div class="cards" id="owedList"></div>
        </section>

        @if ($can['post'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.receivables.store') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="side" value="{{ $side }}">
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="draft_id" id="draftId">
                <input type="hidden" name="method" id="methodField" value="cash">
                <input type="hidden" name="remove_attachment" id="removeFlag" value="0">
                <section class="bcard customer-section">
                    <p class="purpose" id="purpose"></p>
                    <div class="clear-row"><button type="button" id="clearBtn"></button></div>
                    <h2 class="step"><span>1</span><b id="s1"></b></h2>
                    <div class="fields">
                        <div><label id="lNumber"></label><input id="number" readonly value="{{ $nextNumber }}"></div>
                        <div><label id="lDate"></label><div class="rdate" data-date="date"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="BS date"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value" id="date"></div><p class="help" id="hDate"></p></div>
                        <div><label for="partyFilter" id="lParty"></label><select id="partyFilter" data-no-search><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select><p class="help" id="hParty"></p></div>
                        <div><label for="invoice" id="lInvoice"></label><select id="invoice" name="invoice_id" data-no-search></select><p class="help" id="hInvoice"></p></div>
                    </div>
                    <div class="info" id="invoiceInfo" hidden></div>

                    <h2 class="step"><span>2</span><b id="s2"></b></h2>
                    <div class="fields">
                        <div><label for="amount" id="lAmount"></label><input type="number" id="amount" name="amount" min="0.01" step="0.01" inputmode="decimal"><button type="button" class="full-btn" id="fullBtn"></button><p class="help" id="hAmount"></p></div>
                        <div><label id="lHow"></label><div class="method"><button type="button" data-method="cash"></button><button type="button" data-method="bank"></button><button type="button" data-method="cheque"></button></div><p class="help" id="hHow"></p></div>
                        <div id="accountWrap"><label for="moneyAccount" id="lAccount"></label><select id="moneyAccount" name="money_account_id" data-no-search></select><p class="help" id="accountNote"></p><p class="warn" id="noBank" hidden></p></div>
                    </div>
                    <div class="after" id="after" aria-live="polite"></div>
                    <p class="help" id="example"></p>

                    <h2 class="step"><span>3</span><b id="s3"></b></h2>
                    <div class="fields">
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"><p class="help" id="hReference"></p></div>
                        <div><label for="note" id="lNote"></label><textarea id="note" name="note" rows="2" maxlength="255"></textarea></div>
                        <div style="grid-column:1/-1"><label for="attachment" id="lAttachment"></label><input type="file" id="attachment" name="attachment" accept="image/png,image/jpeg,application/pdf"><small class="field-hint" id="keptFile"></small> <button type="button" class="link-btn" id="removeAttachment"></button><p class="help" id="hAttachment"></p></div>
                    </div>
                    <details id="linkFold" style="margin-top:10px">
                        <summary id="linkTitle" style="cursor:pointer;color:#741128;font-weight:600"></summary>
                        <div class="fields" style="margin-top:8px">
                            <div><label for="minute" id="lMinute"></label><select id="minute" name="minute_id" data-no-search><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}">{{ $d['label'] }}</option>@endforeach</select></div>
                            <div><label for="agreement" id="lAgreement"></label><select id="agreement" name="agreement_id" data-no-search><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></div>
                            <div style="grid-column:1/-1"><label for="refNote" id="lRefNote"></label><input id="refNote" name="reference_note" maxlength="500"></div>
                        </div>
                    </details>
                    <div class="review" id="review" hidden></div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="actions">
                        <button type="button" class="primary" id="postBtn"></button>
                        <details><summary id="laterTitle"></summary><p class="help" id="laterHelp"></p><button type="button" id="draftBtn"></button></details>
                    </div>
                </section>
            </form>
        @endif

        @if ($cashUrl || count($cheques))
        <details class="bcard" id="chequesFold">
            <summary id="chequesTitle"></summary>
            <div id="chequesList"></div>
        </details>
        @endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bcard" id="records" style="position:relative" hidden>
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fPartyLabel"></span><select id="fParty" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fPeriodLabel"></span><select id="fPeriod" data-no-search></select></label>
                <label id="fFromWrap" hidden><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label id="fToWrap" hidden><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="printList"></button></div>
            <div class="totals" id="totals"></div>
            <div class="archive-results" id="results"></div>
        </section>

        <details class="bcard" id="historyFold">
            <summary id="historyTitle"></summary>
            <div id="historyList" style="max-height:420px;overflow:auto"></div>
        </details>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg ncrv-dlg">
    <div id="viewContent"></div>
    <form id="reverseForm" method="POST" hidden>
        @csrf
        <input type="hidden" name="_method" value="DELETE" id="reverseMethod" disabled>
        <label for="reason" id="lReason"></label><textarea id="reason" name="reason" rows="2" maxlength="255" required style="width:100%"></textarea>
        <div class="dialog-actions"><button type="button" id="cancelReverse"></button><button type="submit" class="primary" id="confirmReverse"></button></div>
    </form>
    <div class="dialog-actions" id="viewActions"></div>
</dialog>
<dialog id="billDialog" class="ncpos-dlg ncrv-dlg">
    <h2 id="billTitle" style="color:#741128"></h2>
    <div id="billBody"></div>
    <div class="dialog-actions"><button type="button" id="billClose"></button><button type="button" class="primary" id="billCollect"></button></div>
</dialog>
<dialog id="clearDialog" class="ncpos-dlg ncrv-dlg">
    <h2 id="clearTitle" style="color:#741128"></h2><p id="clearText"></p>
    <div class="dialog-actions"><button type="button" id="clearNo"></button><button type="button" class="primary" id="clearYes"></button></div>
</dialog>
@include('accounts.partials.print-preview')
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
    parties: @json($parties),
    moneyAccounts: @json($moneyAccounts),
    cheques: @json($cheques),
    cashUrl: @json($cashUrl),
    saved: @json($saved),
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

/* ---------- Dates: AD or BS, always posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
let showBS = false;
const dateLabel = ad => !ad ? '' : (showBS ? (bsOf(ad) || ad) : ad);
const dates = {};
document.querySelectorAll('[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const fire = () => value.dispatchEvent(new Event('change', {bubbles: true}));
    const api = { set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; }, get() { return value.value; }, mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; } };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); fire(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; fire(); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    dates[box.dataset.date] = api;
});

const METHODS = {cash: ['नगद', 'Cash'], bank: ['बैंक / अनलाइन', 'Bank / online'], cheque: ['चेक (साटिएको)', 'Cheque (cleared)'], online: ['बैंक / अनलाइन', 'Bank / online'], other: ['अन्य', 'Other']};
const STATE = {posted: ['सुरक्षित / लागू', 'Saved / posted'], draft: ['मस्यौदा', 'Draft'], reversed: ['उल्ट्याइएको', 'Reversed'], cancelled: ['रद्द गरिएको', 'Cancelled']};
const methodLabel = m => METHODS[m] ? t(METHODS[m][0], METHODS[m][1]) : (m || '');
const partyLabel = id => { const p = DATA.parties.find(p => String(p.id) === String(id)); return p ? p.name + (p.code ? ' · ' + p.code : '') : t('नगद कारोबार', 'Cash transaction'); };
const findInv = id => DATA.invoices.find(i => String(i.id) === String(id));
// Status of a bill as the reference shows it.
function billState(i) {
    if (i.due <= 0.004) return ['done', io('पूरा प्राप्त', 'Fully received', 'पूरा भुक्तानी', 'Fully paid')];
    if (i.overdue) return ['late', t('म्याद नाघेको', 'Overdue')];
    if (i.paid > 0.004) return ['part', io('आंशिक प्राप्त', 'Partly received', 'आंशिक भुक्तानी', 'Partly paid')];
    return ['', io('पाउन बाँकी', 'To receive', 'भुक्तानी हुन बाँकी', 'To pay')];
}

/* ---------- Top and figures ---------- */
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = io('लिन बाँकी', 'Receivables', 'तिर्न बाँकी', 'Payables');
    $('pageHint').textContent = io('व्यक्ति र बिलअनुसार बाँकी रकम तथा प्राप्तिको हिसाब', 'Outstanding amounts and collections by party and invoice', 'व्यक्ति र बिलअनुसार तिर्न बाँकी रकम तथा भुक्तानीको हिसाब', 'Outstanding amounts and payments by party and invoice');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const open = DATA.invoices.filter(i => i.due > 0.004), late = open.filter(i => i.overdue);
    const todays = DATA.records.filter(r => r.status === 'posted' && r.date === today()).reduce((n, r) => n + r.amount, 0);
    $('metrics').innerHTML = [
        [io('जम्मा लिन बाँकी', 'Total outstanding', 'जम्मा तिर्न बाँकी', 'Total payable'), open.reduce((n, i) => n + i.due, 0), t(open.length + ' बिल बाँकी', open.length + ' unpaid invoices')],
        [t('म्याद नाघेको', 'Overdue'), late.reduce((n, i) => n + i.due, 0), t(late.length + ' बिलको म्याद नाघेको', late.length + ' overdue invoices')],
        [io('आज प्राप्त रकम', 'Collected today', 'आज भुक्तानी', 'Paid today'), todays, io('पूरा चुक्ता बिलको प्राप्तिसहित', 'Includes collections on fully settled invoices', 'पूरा चुक्ता बिलको भुक्तानीसहित', 'Includes payments on fully settled bills')],
    ].map(([l, v, n]) => '<div class="metric"><div><label>' + esc(l) + '</label><small class="note">' + esc(n) + '</small></div><strong>' + money(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = io('लिन बाँकी रकम बुझ्नुहोस्', 'Collect outstanding payment', 'तिर्न बाँकी रकम तिर्नुहोस्', 'Pay an outstanding bill');
}
$('todayCalendar').onclick = () => { showBS = !showBS; render(); };

/* ---------- Saved: the confirmation with its receipt ---------- */
function paintSaved() {
    const r = DATA.saved && DATA.records.find(r => String(r.id) === String(DATA.saved));
    $('savedBox').hidden = !r;
    if (!r) return;
    $('savedBox').innerHTML = '<span><b>' + esc(r.number) + '</b> · ' + esc(io('प्राप्ति सुरक्षित भयो। बाँकी रकम र नगद/बैंकको हिसाब अद्यावधिक भयो।', 'Collection saved. The outstanding balance and cash/bank were updated.', 'भुक्तानी सुरक्षित भयो। बाँकी रकम र नगद/बैंकको हिसाब अद्यावधिक भयो।', 'Payment saved. The outstanding balance and cash/bank were updated.')) + '</span><span><button type="button" id="savedView">' + t('हेर्नुहोस्', 'View') + '</button> <button type="button" class="primary" id="savedPrint">' + t('रसिद प्रिन्ट', 'Print receipt') + '</button></span>';
    $('savedView').onclick = () => view(r); $('savedPrint').onclick = () => printReceipt(r);
}

/* ---------- The bills still owed ---------- */
const D = {q: '', party: '', status: 'out', period: 'all', from: '', to: ''};
function shownBills() {
    return DATA.invoices.filter(i => (!D.party || String(i.party) === D.party)
        && NCSearch.match([i.number, i.billNo, i.partyName, i.partyCode].join(' '), D.q)
        && (D.status === 'all' || (D.status === 'out' ? i.due > 0.004 : D.status === 'overdue' ? i.due > 0.004 && i.overdue : D.status === 'done' ? i.due <= 0.004 : D.status === 'part' ? i.due > 0.004 && i.paid > 0.004 && !i.overdue : i.due > 0.004 && i.paid <= 0.004 && !i.overdue))
        && (D.period === 'all' || (D.period === 'today' ? i.date === today() : D.period === 'month' ? i.date.slice(0, 7) === today().slice(0, 7) : (!D.from || i.date >= D.from) && (!D.to || i.date <= D.to))));
}
function paintOwed() {
    $('owedTitle').textContent = io('लिन बाँकी अभिलेख', 'Receivable records', 'तिर्न बाँकी अभिलेख', 'Payable records');
    $('dueSearch').placeholder = io('नाम, ग्राहक कोड वा बिल खोज्नुहोस्', 'Search name, customer code or invoice', 'नाम, आपूर्तिकर्ता कोड वा बिल खोज्नुहोस्', 'Search name, supplier code or bill');
    const fill = (el, list, v) => { el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('dueParty'), [['', io('सबै ग्राहक', 'All customers', 'सबै आपूर्तिकर्ता', 'All suppliers')], ...DATA.parties.map(p => [String(p.id), p.name + (p.code ? ' · ' + p.code : '')])], D.party);
    fill($('dueStatus'), [['all', t('सबै बिल — चुक्तासहित', 'All invoices — including settled')], ['out', t('बाँकी भएका मात्र', 'Outstanding only')], ['overdue', t('म्याद नाघेका मात्र', 'Overdue only')], ['open', io('पाउन बाँकी', 'To receive', 'भुक्तानी हुन बाँकी', 'To pay')], ['part', io('आंशिक प्राप्त', 'Partly received', 'आंशिक भुक्तानी', 'Partly paid')], ['done', io('पूरा प्राप्त', 'Fully received', 'पूरा भुक्तानी', 'Fully paid')]], D.status);
    fill($('duePeriod'), [['all', t('सबै अवधि', 'All dates')], ['today', t('आजका बिल', 'Today’s invoices')], ['month', t('यो महिनाका बिल', 'This month’s invoices')], ['custom', t('आफैँ मिति छान्ने', 'Choose dates')]], D.period);
    $('dueDates').hidden = D.period !== 'custom';
    $('dueReset').textContent = t('फिल्टर हटाउनुहोस्', 'Reset filters'); $('duePreview').textContent = t('प्रिभ्यु', 'Preview'); $('dueCsv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = shownBills();
    $('dueCount').textContent = t('मिल्ने बिल: ', 'Matching invoices: ') + list.length + ' · ' + io('लिन बाँकी: रु. ', 'Outstanding: Rs. ', 'तिर्न बाँकी: रु. ', 'Payable: Rs. ') + money(list.reduce((n, i) => n + i.due, 0));
    $('owedList').innerHTML = list.length ? list.map(i => { const [c, l] = billState(i); return '<article class="card-due"><div class="cd-top"><strong>' + esc(i.number) + (i.billNo ? ' · ' + esc(i.billNo) : '') + '</strong><span>' + esc(dateLabel(i.date)) + '</span></div>'
        + '<div class="cd-main"><div><b>' + esc(i.partyName || t('नगद कारोबार', 'Cash transaction')) + (i.partyCode ? ' · ' + esc(i.partyCode) : '') + '</b><span class="cd-detail">' + t('बिल: ', 'Invoice: ') + money(i.total) + ' · ' + io('प्राप्त: ', 'Received: ', 'भुक्तानी: ', 'Paid: ') + money(i.paid) + '</span><span class="cd-detail">' + t('तिर्ने म्याद: ', 'Due date: ') + esc(i.dueDate ? dateLabel(i.dueDate) : '—') + '</span></div>'
        + '<div class="cd-amt"><small>' + io('पाउनुपर्ने', 'Outstanding', 'तिर्नुपर्ने', 'Payable') + '</small><strong>' + money(i.due) + '</strong></div></div>'
        + '<div class="cd-bottom"><span class="badge ' + c + '">' + esc(l) + '</span><div>' + (i.due > 0.004 && DATA.can.post ? '<button type="button" class="primary" data-settle="' + i.id + '">' + io('रकम बुझ्नुहोस्', 'Collect payment', 'रकम तिर्नुहोस्', 'Pay') + '</button> ' : '') + '<button type="button" data-bill="' + i.id + '">' + t('हेर्नुहोस्', 'View') + '</button></div></div></article>'; }).join('')
        : '<p class="field-hint">' + t('मिल्ने बिल छैन।', 'No matching invoices.') + '</p>';
}
$('dueSearch').oninput = () => { D.q = $('dueSearch').value; paintOwed(); };
for (const [id, k] of [['dueParty', 'party'], ['dueStatus', 'status'], ['duePeriod', 'period'], ['dueFrom', 'from'], ['dueTo', 'to']]) $(id).onchange = () => { D[k] = $(id).value; paintOwed(); };
$('dueReset').onclick = () => { Object.assign(D, {q: '', party: '', status: 'all', period: 'all', from: '', to: ''}); $('dueSearch').value = ''; paintOwed(); };
$('owedList').onclick = e => { const s = e.target.closest('[data-settle]'), b = e.target.closest('[data-bill]'); if (s) settle(findInv(s.dataset.settle)); if (b) openBill(findInv(b.dataset.bill)); };
const dueHeads = () => [io('व्यक्ति / कोड', 'Party / code', 'आपूर्तिकर्ता / कोड', 'Supplier / code'), t('बिल', 'Invoice'), t('मिति', 'Date'), t('तिर्ने म्याद', 'Due date'), t('बिल रकम', 'Invoice amount'), io('प्राप्त', 'Collected', 'भुक्तानी', 'Paid'), t('बाँकी', 'Outstanding')];
const dueRows = () => shownBills().map(i => [(i.partyName || '') + (i.partyCode ? ' · ' + i.partyCode : ''), i.number, i.date, i.dueDate || '', i.total, i.paid, i.due]);
$('dueCsv').onclick = () => { const rows = dueRows(); if (!rows.length) return; csv([dueHeads(), ...rows], (IN ? 'receivables_' : 'payables_') + today() + '.csv'); };
$('duePreview').onclick = () => {
    const rows = dueRows(), title = io('लिन बाँकी विवरण', 'Receivables statement', 'तिर्न बाँकी विवरण', 'Payables statement');
    preview(title, '<h1>' + esc(title) + '</h1><p>' + t('मिति: ', 'Date: ') + esc(dateLabel(today())) + '</p>' + (rows.length ? '<table><thead><tr>' + dueHeads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows.map(r => '<tr>' + r.map((v, k) => '<td>' + esc(k >= 4 ? money(v) : k === 2 || k === 3 ? dateLabel(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody><tfoot><tr><td colspan="6"><b>' + io('जम्मा लिन बाँकी', 'Total outstanding', 'जम्मा तिर्न बाँकी', 'Total payable') + '</b></td><td><b>' + money(rows.reduce((n, r) => n + r[6], 0)) + '</b></td></tr></tfoot></table>' : '<p>' + t('मिल्ने बिल छैन।', 'No matching invoices.') + '</p>'));
};

/* ---------- A bill's balance and its collections ---------- */
function openBill(i) {
    const list = DATA.records.filter(r => String(r.invoiceId) === String(i.id)).sort((a, b) => (a.date || '').localeCompare(b.date || ''));
    $('billTitle').textContent = io('बिलको हिसाब र प्राप्ति इतिहास', 'Invoice balance and collection history', 'बिलको हिसाब र भुक्तानी इतिहास', 'Bill balance and payment history');
    $('billBody').innerHTML = '<p><b>' + esc(i.partyName || t('नगद कारोबार', 'Cash transaction')) + '</b><br>' + t('बिल: ', 'Invoice: ') + esc(i.number) + ' · ' + esc(dateLabel(i.date)) + (i.dueDate ? '<br>' + t('तिर्ने म्याद: ', 'Due date: ') + esc(dateLabel(i.dueDate)) : '') + ' · <a href="' + esc(i.show) + '">' + t('बिल खोल्नुहोस्', 'Open the bill') + '</a></p>'
        + '<div class="tot">' + [[t('बिल रकम', 'Invoice amount'), i.total], [io('खुद प्राप्त', 'Net collected', 'खुद भुक्तानी', 'Net paid'), i.paid], [io('लिन बाँकी', 'Outstanding', 'तिर्न बाँकी', 'Payable'), i.due]].map(([a, b]) => '<div><span>' + esc(a) + '</span><strong>' + money(b) + '</strong></div>').join('') + '</div>'
        + (list.length ? list.map(r => '<article><div><b>' + esc(r.number) + '</b> · ' + esc(dateLabel(r.date)) + '<br><small>' + esc(t(STATE[r.status][0], STATE[r.status][1])) + (r.status === 'reversed' || r.status === 'cancelled' ? ' · ' + t('कारण: ', 'Reason: ') + esc(r.reason || '') : '') + '</small></div><div><b>' + t('रु. ', 'Rs. ') + money(r.amount) + '</b> <button type="button" data-rec="' + esc(r.id) + '">' + (r.status === 'draft' ? t('मस्यौदा खोल्नुहोस्', 'Open draft') : r.status === 'cancelled' ? t('हेर्नुहोस्', 'View') : t('रसिद हेर्नुहोस्', 'View receipt')) + '</button></div></article>').join('')
            : '<p class="field-hint">' + io('यो बिलमा अझै प्राप्ति दर्ता भएको छैन।', 'No collections have been recorded for this invoice.', 'यो बिलमा अझै भुक्तानी दर्ता भएको छैन।', 'No payments have been recorded for this bill.') + '</p>')
        + '<p class="field-hint">' + io('मस्यौदा र उल्ट्याइएको अभिलेख खुद प्राप्तिमा जोडिँदैनन्।', 'Drafts and reversed records do not count as collected.', 'मस्यौदा र उल्ट्याइएको अभिलेख खुद भुक्तानीमा जोडिँदैनन्।', 'Drafts and reversed records do not count as paid.') + '</p>';
    $('billBody').onclick = e => { const b = e.target.closest('[data-rec]'); if (b) { $('billDialog').close(); const r = DATA.records.find(x => String(x.id) === b.dataset.rec); r.status === 'draft' ? loadDraft(r) : view(r); } };
    $('billClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('billCollect').textContent = io('बाँकी रकम बुझ्नुहोस्', 'Collect remaining amount', 'बाँकी रकम तिर्नुहोस्', 'Pay remaining amount');
    $('billCollect').hidden = !(i.due > 0.004 && DATA.can.post);
    $('billCollect').onclick = () => { $('billDialog').close(); settle(i); };
    $('billDialog').showModal();
}
$('billClose').onclick = () => $('billDialog').close();

/* ---------- The collection / payment form ---------- */
let method = 'cash';
const invoice = () => findInv($('invoice')?.value);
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
    if (!i) { $('after').textContent = ''; return; }
    $('invoiceInfo').innerHTML = '<dl><div><dt>' + t('बिलको रकम', 'Invoice amount') + '</dt><dd>' + money(i.total) + '</dd></div><div><dt>' + io('पहिले प्राप्त', 'Previously collected', 'पहिले भुक्तानी', 'Previously paid') + '</dt><dd>' + money(i.paid) + '</dd></div><div><dt>' + t('अहिले बाँकी', 'Outstanding now') + '</dt><dd>' + money(i.due) + '</dd></div></dl>'
        + '<div>' + t('पक्ष: ', 'Party: ') + esc(i.partyName || t('नगद कारोबार', 'Cash transaction')) + ' · ' + t('बिल मिति: ', 'Invoice date: ') + esc(dateLabel(i.date)) + (i.dueDate ? ' · ' + t('तिर्ने म्याद: ', 'Due date: ') + esc(dateLabel(i.dueDate)) : '') + '</div>';
    $('after').textContent = amount > i.due + 0.001 ? t('रकम बाँकीभन्दा बढी छ।', 'The amount exceeds the outstanding balance.') : amount ? t('यो रकमपछि बाँकी: रु. ', 'Balance after this: Rs. ') + money(round(i.due - amount)) : '';
}
const accountsFor = m => DATA.moneyAccounts.filter(a => (a.kind === 'cash') === (m === 'cash'));
function setMethod(m) {
    method = m; $('methodField').value = m;
    document.querySelectorAll('[data-method]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.method === m)));
    const v = $('moneyAccount').value, list = accountsFor(m);
    $('moneyAccount').innerHTML = (m === 'cash' ? '<option value="">' + t('नगद (सामान्य)', 'Cash (general)') + '</option>' : '<option value="">' + t('— खाता छान्नुहोस् —', '— Select account —') + '</option>')
        + list.map(a => '<option value="' + a.id + '"' + (a.complete ? '' : ' disabled') + '>' + esc(a.label + (a.complete ? '' : ' — ' + t('विवरण अधुरो', 'details incomplete'))) + '</option>').join('');
    if ([...$('moneyAccount').options].some(o => o.value === v && !o.disabled)) $('moneyAccount').value = v;
    const usable = list.filter(a => a.complete);
    $('noBank').hidden = m === 'cash' || usable.length > 0;
    $('noBank').textContent = t('बैंकको नाम, खातावाला र खाता नम्बर पूरा भएको खाता भेटिएन। पहिले “नगद तथा बैंक” मा सही बैंक खाता दर्ता गर्नुहोस्।', 'No bank account with complete bank name, account holder and number was found. Register it first in Cash & Bank.');
    const a = DATA.moneyAccounts.find(a => String(a.id) === $('moneyAccount').value);
    $('accountNote').textContent = m === 'cash'
        ? io('प्राप्ति सुरक्षित भएपछि यही नगद खाताको मौज्दात बढ्छ।', 'Once saved, this cash account’s balance goes up.', 'भुक्तानी सुरक्षित भएपछि यही नगद खाताको मौज्दात घट्छ।', 'Once saved, this cash account’s balance goes down.')
        : (a ? [a.details, a.holder].filter(Boolean).join(' · ') + ' — ' : '') + io('बैंकमा वास्तवमै जम्मा भएको रकम मात्र राख्नुहोस्। अनलाइन प्राप्ति पनि यही खातामा राख्न सकिन्छ।', 'Record only amounts actually credited to the bank. Online collections can use this account too.', 'बैंकबाट वास्तवमै गएको रकम मात्र राख्नुहोस्।', 'Record only amounts actually paid from the bank.');
    review(false);
}
function paintForm() {
    if (!$('entryForm')) return;
    $('purpose').textContent = io('माथिको “रकम बुझ्नुहोस्” ले यही फाराममा सम्बन्धित ग्राहक र बिल छानिदिन्छ। यहाँ सिधै खोल्दा ग्राहक र बिल छान्नुहोस्।', '“Collect payment” above opens this same form with the customer and invoice selected. When opening it directly, select the customer and invoice.', 'माथिको “रकम तिर्नुहोस्” ले यही फाराममा सम्बन्धित आपूर्तिकर्ता र बिल छानिदिन्छ। यहाँ सिधै खोल्दा आपूर्तिकर्ता र बिल छान्नुहोस्।', '“Pay” above opens this same form with the supplier and bill selected. When opening it directly, select the supplier and bill.');
    $('clearBtn').textContent = t('फाराम खाली गर्नुहोस्', 'Clear form');
    $('s1').textContent = io('ग्राहक र बिल', 'Customer and invoice', 'आपूर्तिकर्ता र बिल', 'Supplier and bill');
    $('s2').textContent = io('प्राप्त रकम र खाता', 'Amount received and account', 'भुक्तानी रकम र खाता', 'Payment amount and account');
    $('s3').textContent = t('थप विवरण र प्रमाण', 'Details and supporting document');
    $('lNumber').textContent = io('प्राप्ति नम्बर — स्वतः', 'Receipt number — automatic', 'भुक्तानी नम्बर — स्वतः', 'Payment number — automatic');
    $('lDate').textContent = io('रकम प्राप्त भएको मिति *', 'Date received *', 'रकम तिर्ने मिति *', 'Payment date *');
    $('hDate').textContent = t('आजको मितिमा मात्र सुरक्षित हुन्छ; अर्को मिति भए मस्यौदामा राख्नुहोस्।', 'Only today’s date can be posted; keep another date as a draft.');
    $('lParty').textContent = io('कसबाट रकम आयो?', 'Who paid?', 'कसलाई रकम तिर्ने?', 'Who is being paid?');
    $('partyFilter').options[0].textContent = io('सबै ग्राहक', 'All customers', 'सबै आपूर्तिकर्ता', 'All suppliers');
    $('hParty').textContent = io('नाम एउटै भए ग्राहक कोड हेर्नुहोस्।', 'Use the customer code if names match.', 'नाम एउटै भए आपूर्तिकर्ता कोड हेर्नुहोस्।', 'Use the supplier code if names match.');
    $('lInvoice').textContent = t('कुन बिलको रकम हो? *', 'Which invoice is being paid? *');
    $('hInvoice').textContent = t('माथिको बिलबाट खोल्दा यो आफैँ छानिन्छ। यो सूचीमा बाँकी भएको बिल मात्र आउँछ।', 'This is selected automatically when opened from an invoice above. Only unpaid invoices appear here.');
    $('lAmount').textContent = io('अहिले कति रकम प्राप्त भयो? (रु.) *', 'Amount received now (Rs.) *', 'अहिले कति रकम तिर्ने? (रु.) *', 'Amount paid now (Rs.) *');
    $('amount').placeholder = t('जस्तै: 5000', 'Example: 5000');
    $('fullBtn').textContent = t('पूरै बाँकी रकम राख्नुहोस्', 'Use full outstanding amount');
    $('hAmount').textContent = io('जति पाउनुभयो त्यति मात्र लेख्नुहोस्। आंशिक रकम पनि बुझ्न सकिन्छ।', 'Enter only the amount received. Partial collections are allowed.', 'जति तिर्नुभयो त्यति मात्र लेख्नुहोस्। आंशिक भुक्तानी पनि गर्न सकिन्छ।', 'Enter only the amount paid. Partial payments are allowed.');
    $('lHow').textContent = io('रकम कसरी प्राप्त भयो?', 'How was it received?', 'रकम कसरी तिरियो?', 'How was it paid?');
    document.querySelectorAll('[data-method]').forEach(b => b.textContent = methodLabel(b.dataset.method));
    $('hHow').textContent = io('नसाटिएको चेकलाई अहिले प्राप्त रकम नमान्नुहोस्। “नगद तथा बैंक” मा चेकको अवस्था दर्ता गर्नुहोस्।', 'Do not count an uncleared cheque as collected money. Record its clearing status in Cash & Bank.', 'नसाटिएको चेकलाई भुक्तानी नमान्नुहोस्।', 'Do not count an uncleared cheque as paid.');
    $('lAccount').textContent = io('रकम जम्मा हुने खाता *', 'Receiving account *', 'रकम जाने खाता *', 'Paying account *');
    $('example').textContent = io('उदाहरण: रु. १२,००० मध्ये रु. ५,००० प्राप्त भए बाँकी रु. ७,००० हुन्छ। नसाटिएको चेकलाई प्राप्त रकम नमान्नुहोस्।', 'Example: collecting Rs. 5,000 against Rs. 12,000 leaves Rs. 7,000 outstanding. Do not count an uncleared cheque as received.', 'उदाहरण: रु. १२,००० मध्ये रु. ५,००० तिरे बाँकी रु. ७,००० हुन्छ।', 'Example: paying Rs. 5,000 against Rs. 12,000 leaves Rs. 7,000 payable.');
    $('lReference').textContent = t('सन्दर्भ / बैंक कारोबार नम्बर', 'Reference / bank transaction number'); $('reference').placeholder = t('जस्तै: TXN-5821', 'Example: TXN-5821');
    $('hReference').textContent = t('बैंक/अनलाइनमा कारोबार नम्बर राख्नुहोस्। नगदमा आवश्यक भए मात्र।', 'Required for bank/online; optional for cash.');
    $('lNote').textContent = t('विवरण — आवश्यक भए', 'Description — if needed'); $('note').placeholder = io('जस्तै: बाँकी रकमको आंशिक प्राप्ति', 'Example: Partial collection of the balance', 'जस्तै: बाँकी रकमको आंशिक भुक्तानी', 'Example: Partial payment of the balance');
    $('lAttachment').textContent = t('प्रमाण — उपलब्ध भए', 'Supporting document — if available'); $('hAttachment').textContent = t('एउटा JPG, PNG वा PDF; अधिकतम १ MB।', 'One JPG, PNG or PDF up to 1 MB.');
    $('removeAttachment').textContent = t('× संलग्न हटाउनुहोस्', '× Remove attachment');
    $('linkTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्', 'Link a decision or agreement if needed');
    $('lMinute').textContent = t('निर्णय', 'Decision'); $('minute').options[0].textContent = t('— छैन —', '— None —');
    $('lAgreement').textContent = t('सम्झौता', 'Agreement'); $('agreement').options[0].textContent = t('— छैन —', '— None —');
    $('lRefNote').textContent = t('टिप्पणी', 'Note');
    $('laterTitle').textContent = t('पछि पूरा गर्ने हो?', 'Finish later?');
    $('laterHelp').textContent = t('मस्यौदा राख्दा बाँकी वा नगद/बैंकको हिसाब बदलिँदैन।', 'Drafts do not change outstanding or cash/bank balances.');
    $('draftBtn').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft');
    $('postBtn').textContent = $('review').hidden ? t('विवरण जाँच्नुहोस्', 'Review details') : io('प्राप्ति सुरक्षित गर्नुहोस्', 'Save the collection', 'भुक्तानी सुरक्षित गर्नुहोस्', 'Save the payment');
}
function review(show) {
    if (!$('review')) return;
    $('review').hidden = !show;
    if (show) {
        const i = invoice(), a = DATA.moneyAccounts.find(a => String(a.id) === $('moneyAccount').value), amount = Number($('amount').value);
        $('review').innerHTML = '<b>' + t('जाँच्नुहोस्:', 'Please check:') + '</b> ' + esc($('number').value) + ' · ' + esc(dateLabel(dates.date.get())) + ' · ' + esc(i.number + ' · ' + (i.partyName || '')) + ' · <b>' + t('रु. ', 'Rs. ') + money(amount) + '</b> · ' + esc(methodLabel(method)) + ' · ' + esc(a ? a.label : t('नगद (सामान्य)', 'Cash (general)'))
            + '<br>' + t('यसपछि बाँकी: रु. ', 'Balance after: Rs. ') + money(round(i.due - amount)) + '<br>' + t('सुरक्षित गरेपछि सच्याउन उल्ट्याउने प्रविष्टि चाहिन्छ।', 'Once saved, a correction needs a reversal.');
    }
    $('postBtn').textContent = $('review').hidden ? t('विवरण जाँच्नुहोस्', 'Review details') : io('प्राप्ति सुरक्षित गर्नुहोस्', 'Save the collection', 'भुक्तानी सुरक्षित गर्नुहोस्', 'Save the payment');
}
function check() {
    const errors = [], i = invoice(), amount = Number($('amount').value), d = dates.date.get();
    if (!i) errors.push({el: $('invoice'), msg: t('पहिले रकम बुझ्ने बिल छान्नुहोस्।', 'Select an invoice first.')});
    if (!d) errors.push({el: $('date'), msg: t('मिति राख्नुहोस्।', 'Enter the date.')});
    else if (d !== today()) errors.push({el: $('date'), msg: t('आजको मितिमा मात्र सुरक्षित गर्नुहोस्। अर्को मिति भए मस्यौदामा राख्नुहोस्।', 'Post with today’s date only. Keep another date as a draft.')});
    if (!(amount > 0)) errors.push({el: $('amount'), msg: t('रकम राख्नुहोस्।', 'Enter the amount.')});
    else if (i && amount > i.due + 0.001) errors.push({el: $('amount'), msg: t('रकम बाँकीभन्दा बढी छ।', 'The amount exceeds the outstanding balance.')});
    if (method !== 'cash' && !$('moneyAccount').value && accountsFor(method).length) errors.push({el: $('moneyAccount'), msg: t('वास्तविक बैंक विवरण पूरा भएको खाता छान्नुहोस्।', 'Select a registered bank account with complete details.')});
    if (method !== 'cash' && !accountsFor(method).some(a => a.complete)) errors.push({el: $('moneyAccount'), msg: $('noBank').textContent});
    if (method !== 'cash' && !$('reference').value.trim()) errors.push({el: $('reference'), msg: t('बैंक/अनलाइन कारोबार नम्बर राख्नुहोस्।', 'Enter the bank/online transaction reference.')});
    const f = $('attachment').files[0]; if (f && (f.size > 1024 * 1024 || !['image/png', 'image/jpeg', 'application/pdf'].includes(f.type))) errors.push({el: $('attachment'), msg: t('JPG, PNG वा PDF अधिकतम १ MB राख्नुहोस्।', 'Use JPG, PNG or PDF up to 1 MB.')});
    $('formErrors').innerHTML = errors.map(e => '<div>• ' + esc(e.msg) + '</div>').join('');
    if (window.NC && NC.issues) NC.issues($('entryForm'), errors);
    return !errors.length;
}
let keptFile = null;
function paintKept() { $('keptFile').textContent = keptFile && $('removeFlag').value !== '1' ? t('राखिएको: ', 'Kept: ') + keptFile : ''; $('removeAttachment').hidden = !($('attachment').files.length || (keptFile && $('removeFlag').value !== '1')); }
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('draftId').value = ''; $('draftFlag').value = '0'; $('removeFlag').value = '0'; keptFile = null; $('formErrors').textContent = '';
    dates.date.set(today()); $('linkFold').open = false; setMethod('cash'); fillInvoices(); review(false); paintKept();
}
function openForm(open) { $('entryForm').hidden = !open; $('begin').setAttribute('aria-expanded', String(open)); }
function settle(i) {
    if (!$('entryForm')) return;
    resetForm(); openForm(true);
    $('partyFilter').value = i.party || ''; fillInvoices(); $('invoice').value = i.id;
    $('amount').value = ''; info();
    $('entryForm').scrollIntoView({behavior: 'smooth', block: 'start'}); setTimeout(() => $('amount').focus(), 400);
}
if ($('entryForm')) {
    $('begin').onclick = () => openForm($('entryForm').hidden);
    $('partyFilter').onchange = () => { $('invoice').value = ''; $('amount').value = ''; fillInvoices(); review(false); };
    $('invoice').onchange = () => { $('amount').value = ''; const i = invoice(); if (i && i.party) { $('partyFilter').value = i.party; } info(); review(false); };
    $('amount').oninput = () => { info(); review(false); };
    $('fullBtn').onclick = () => { const i = invoice(); if (!i) { $('formErrors').innerHTML = '<div>• ' + t('पहिले रकम बुझ्ने बिल छान्नुहोस्।', 'Select an invoice first.') + '</div>'; $('invoice').focus(); return; } $('amount').value = i.due; info(); review(false); };
    document.querySelectorAll('[data-method]').forEach(b => b.onclick = () => setMethod(b.dataset.method));
    $('moneyAccount').onchange = () => setMethod(method);
    $('date').onchange = () => review(false);
    $('attachment').onchange = () => { paintKept(); review(false); };
    $('removeAttachment').onclick = () => { $('attachment').value = ''; if (keptFile) $('removeFlag').value = '1'; paintKept(); };
    $('clearBtn').onclick = () => { $('clearTitle').textContent = t('फाराम खाली गर्ने?', 'Clear the form?'); $('clearText').textContent = t('सुरक्षित नगरेको विवरण हट्छ।', 'Unsaved form details will be cleared.'); $('clearNo').textContent = t('राखिराख्नुहोस्', 'Keep editing'); $('clearYes').textContent = t('खाली गर्नुहोस्', 'Clear form'); $('clearYes').onclick = () => { $('clearDialog').close(); resetForm(); }; $('clearDialog').showModal(); };
    $('draftBtn').onclick = () => { $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => {
        if (!check()) return;
        if ($('review').hidden) { review(true); return; }
        $('draftFlag').value = '0'; $('entryForm').submit();
    };
}
$('clearNo').onclick = () => $('clearDialog').close();

/* ---------- Cheques still to clear ---------- */
function paintCheques() {
    if (!$('chequesFold')) return;
    $('chequesTitle').textContent = io('साटिन बाँकी चेक (प्राप्त)', 'Received cheques to clear', 'साटिन बाँकी चेक (दिएको)', 'Issued cheques to clear') + ' · ' + DATA.cheques.length;
    $('chequesList').innerHTML = (DATA.cheques.length ? '<table class="led"><thead><tr><th>' + t('बिल', 'Bill') + '</th><th>' + t('मिति', 'Date') + '</th><th>' + t('नाम', 'Party') + '</th><th>' + t('चेक नं.', 'Cheque no.') + '</th><th class="n">' + t('रकम', 'Amount') + '</th><th></th></tr></thead><tbody>'
        + DATA.cheques.map(c => '<tr><td>' + esc(c.number) + '</td><td>' + esc(dateLabel(c.date)) + '</td><td>' + esc(c.party || '') + '</td><td>' + esc(c.reference || '') + '</td><td class="n">' + money(c.amount) + '</td><td><a class="link-btn" href="' + esc(c.url) + '">' + t('साटियो / फिर्ता', 'Clear / return') + '</a></td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('साटिन बाँकी चेक छैन।', 'No cheques waiting to clear.') + '</p>')
        + (DATA.cashUrl ? '<p><a class="link-btn" href="' + esc(DATA.cashUrl) + '">' + t('नगद तथा बैंक खोल्नुहोस्', 'Open Cash & Bank') + '</a></p>' : '');
}

/* ---------- Records ---------- */
const F = {q: '', party: '', state: '', period: '', from: '', to: ''};
function inPeriod(d) { if (!F.period) return true; if (F.period === 'today') return d === today(); if (F.period === 'month') return (d || '').slice(0, 7) === today().slice(0, 7); return (!F.from || d >= F.from) && (!F.to || d <= F.to); }
function filtered() { return DATA.records.filter(r => NCSearch.match([r.number, r.party, r.invoice, r.note, r.reference].join(' '), F.q) && (!F.party || String(r.partyId) === F.party) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = io('प्राप्त रकम अभिलेख', 'Received amount records', 'भुक्तानी रकम अभिलेख', 'Payment records');
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नम्बर, नाम, बिल वा विवरण', 'Number, party, invoice or description');
    $('fPartyLabel').textContent = io('ग्राहक', 'Customer', 'आपूर्तिकर्ता', 'Supplier');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const fill = (el, list, v) => { el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fParty'), [['', io('सबै ग्राहक', 'All customers', 'सबै आपूर्तिकर्ता', 'All suppliers')], ...DATA.parties.map(p => [String(p.id), p.name + (p.code ? ' · ' + p.code : '')])], F.party);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, t(STATE[k][0], STATE[k][1])])], F.state);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All periods')], ['today', t('आज', 'Today')], ['month', t('यो महिना', 'This month')], ['custom', t('मिति छान्नुहोस्', 'Custom dates')]], F.period);
    $('fFromWrap').hidden = $('fToWrap').hidden = F.period !== 'custom';
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Reset filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('printList').textContent = t('प्रिभ्यु', 'Preview');
    const list = filtered(), posted = list.filter(r => r.status === 'posted');
    $('totals').innerHTML = [[t('अभिलेख', 'Records'), list.length], [io('प्राप्त रकम', 'Received amount', 'भुक्तानी रकम', 'Amount paid'), money(posted.reduce((n, r) => n + r.amount, 0))], [t('मस्यौदा', 'Drafts'), list.filter(r => r.status === 'draft').length]]
        .map(([l, v]) => '<div><small>' + esc(l) + '</small><strong>' + esc(v) + '</strong></div>').join('');
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + '</strong><small>' + esc(dateLabel(r.date)) + '</small></header>'
        + '<h4>' + esc(r.party || t('नगद कारोबार', 'Cash transaction')) + '</h4><small>' + esc([r.invoice ? t('बिल: ', 'Invoice: ') + r.invoice : '', methodLabel(r.method) + (r.account ? ' · ' + r.account : ''), r.reference].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + (r.status === 'draft' ? t('मस्यौदा रकम', 'Draft amount') : r.status === 'reversed' ? t('उल्ट्याइएको', 'Reversed') : r.status === 'cancelled' ? t('रद्द गरिएको', 'Cancelled') : io('प्राप्त रकम', 'Received', 'भुक्तानी रकम', 'Amount paid')) + '</small><strong' + (r.status === 'reversed' || r.status === 'cancelled' ? ' style="text-decoration:line-through"' : '') + '>' + money(r.amount) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'posted' ? 'paid' : r.status === 'reversed' || r.status === 'cancelled' ? 'overdue' : '') + '">' + esc(t(STATE[r.status][0], STATE[r.status][1])) + '</span><div><button type="button" data-view="' + esc(r.id) + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer></article>').join('') || '<p>' + io('मिल्ने प्राप्ति अभिलेख छैन।', 'No matching collection records.', 'मिल्ने भुक्तानी अभिलेख छैन।', 'No matching payment records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.records.find(r => String(r.id) === b.dataset.view)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fParty', 'party'], ['fState', 'state'], ['fPeriod', 'period'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
const rows = () => filtered().map(r => [r.number, r.date, r.party || '', r.invoice || '', methodLabel(r.method), r.account || '', r.reference || '', r.note || '', r.amount, t(STATE[r.status][0], STATE[r.status][1])]);
const heads = () => [t('नम्बर', 'Number'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('बिल', 'Invoice'), t('माध्यम', 'Method'), t('खाता', 'Account'), t('सन्दर्भ', 'Reference'), t('विवरण', 'Description'), t('रकम', 'Amount'), t('अवस्था', 'Status')];
function csv(table, name) {
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + table.map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = name; a.click();
}
$('csv').onclick = () => csv([heads(), ...rows()], DATA.side + '-' + today() + '.csv');
const pageHTML = (title, body) => '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px;color:#222}h1{font-size:20px;margin:0}h2{font-size:17px;margin:4px 0 12px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}.sign{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:48px;text-align:center;font-size:12.5px}.sign div{border-top:1px solid #777;padding-top:4px}.head{text-align:center;border-bottom:2px solid #741128;padding-bottom:8px;margin-bottom:12px}</style></head><body>' + body + '</body></html>';
function preview(title, body) { const html = pageHTML(title, body); if (window.NCPreview) NCPreview.open(null, html); else { const w = window.open('', '_blank'); if (w) { w.document.write(html); w.document.close(); } } }
$('printList').onclick = () => preview($('recordsTitle').textContent, '<h1>' + esc($('recordsTitle').textContent) + '</h1><p>' + esc(dateLabel(today())) + '</p><table><thead><tr>' + heads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.map((v, k) => '<td>' + esc(typeof v === 'number' ? money(v) : k === 1 ? dateLabel(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>');

/* ---------- The receipt ---------- */
function receiptBody(r) {
    const total = r.billTotal ?? 0, after = round(total - r.earlier - (r.status === 'posted' ? r.amount : 0));
    const title = r.status === 'reversed' ? io('प्राप्तिको उल्टो प्रविष्टि', 'Collection reversal', 'भुक्तानीको उल्टो प्रविष्टि', 'Payment reversal') : io('रकम प्राप्ति रसिद', 'Payment receipt', 'रकम भुक्तानी रसिद', 'Payment voucher');
    const line = (k, v) => '<tr><td>' + esc(k) + '</td><td>' + v + '</td></tr>';
    return '<div class="head"><h1>नेपाल कनेक्ट</h1><h2>' + esc(title) + '</h2></div><p><b>' + esc(r.number) + '</b> · ' + esc(dateLabel(r.date)) + '</p>'
        + '<p>' + t('व्यक्ति / संस्था: ', 'Party: ') + esc(r.party || t('नगद कारोबार', 'Cash transaction')) + '<br>' + t('स्रोत बिल: ', 'Source invoice: ') + esc(r.invoice || '—') + '</p><table><tbody>'
        + line(t('बिलको जम्मा रकम', 'Bill total'), money(total))
        + line(io('पहिले प्राप्त', 'Previously received', 'पहिले भुक्तानी', 'Previously paid'), money(r.earlier))
        + line(io('अहिले प्राप्त रकम (रु.)', 'Received now (Rs.)', 'अहिले भुक्तानी रकम (रु.)', 'Paid now (Rs.)'), '<b>' + money(r.amount) + '</b>')
        + line(t('यसपछि बाँकी', 'Balance after'), money(after))
        + line(io('जम्मा भएको खाता', 'Receiving account', 'रकम गएको खाता', 'Paying account'), esc(methodLabel(r.method) + (r.account ? ' · ' + r.account : '') + (r.accountDetails ? ' (' + r.accountDetails + ')' : '')))
        + line(t('सन्दर्भ नम्बर', 'Reference'), esc(r.reference || '—'))
        + line(t('अवस्था', 'Status'), esc(t(STATE[r.status][0], STATE[r.status][1])))
        + (r.minute ? line(t('निर्णय', 'Decision'), esc(r.minute)) : '') + (r.agreement ? line(t('सम्झौता', 'Agreement'), esc(r.agreement)) : '') + (r.refNote ? line(t('टिप्पणी', 'Note'), esc(r.refNote)) : '')
        + '</tbody></table>' + (r.note ? '<p>' + esc(r.note) + '</p>' : '') + (r.reason ? '<p>' + t('उल्ट्याउनुको कारण: ', 'Reversal reason: ') + esc(r.reason) + (r.reversedBy ? ' · ' + esc(r.reversedBy) : '') + '</p>' : '')
        + '<div class="sign"><div>' + t('तयार गर्ने', 'Prepared by') + (r.by ? '<br><small>' + esc(r.by) + '</small>' : '') + '</div><div>' + t('जाँच्ने / स्वीकृत गर्ने', 'Checked / approved by') + '</div><div>' + t('रकम बुझाउने', 'Paid by') + '</div><div>' + t('रकम बुझिलिने', 'Received by') + '</div></div>';
}
function printReceipt(r) { preview(r.number, receiptBody(r)); }
const ACT = {created: ['बनाइयो', 'Created'], updated: ['परिवर्तन', 'Changed'], deleted: ['उल्ट्याइयो / हटाइयो', 'Reversed / removed']};
function historyRows(list) { return list.length ? '<table class="led"><tbody>' + list.map(h => '<tr><td>' + esc(h.at) + '</td><td>' + esc(h.number ? h.number + ' · ' : '') + esc(t(...(ACT[h.action] || [h.action, h.action]))) + (h.changes ? '<br><small>' + esc(Object.entries(h.changes).map(([k, [a, b]]) => k + ': ' + (a ?? '—') + ' → ' + (b ?? '—')).join(' · ')) + '</small>' : '') + '</td><td>' + esc(h.by || '') + '</td></tr>').join('') + '</tbody></table>' : '<p class="field-hint">' + t('परिवर्तन छैन।', 'No changes.') + '</p>'; }
function paintHistory() {
    const all = DATA.records.flatMap(r => (r.history || []).map(h => ({...h, number: r.number}))).sort((a, b) => (b.at || '').localeCompare(a.at || ''));
    $('historyTitle').textContent = t('परिवर्तनको इतिहास · ', 'Change history · ') + all.length; $('historyList').innerHTML = historyRows(all);
}
function view(r) {
    const hist = r.history || [];
    const drafted = r.status === 'draft' || r.status === 'cancelled';
    $('viewContent').innerHTML = (drafted
        ? '<h2 style="color:#741128">' + esc(t(STATE[r.status][0], STATE[r.status][1]) + ' · ' + r.number) + '</h2><dl>' + [[t('मिति', 'Date'), dateLabel(r.date)], [t('पक्ष', 'Party'), r.party], [t('बिल', 'Invoice'), r.invoice], [t('मस्यौदा रकम', 'Draft amount'), r.amount ? t('रु. ', 'Rs. ') + money(r.amount) : ''], [t('तयार गर्ने', 'Prepared by'), r.by], [t('रद्द गर्ने', 'Cancelled by'), r.cancelledBy ? r.cancelledBy + ' · ' + (r.cancelledAt || '') : ''], [t('रद्दको कारण', 'Reason for cancelling'), r.reason]].filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>'
        : receiptBody(r) + '<p class="field-hint">' + t('तयार गर्ने: ', 'Prepared by: ') + esc([r.by, r.createdAt].filter(Boolean).join(' · ')) + (r.reversedBy ? ' · ' + t('उल्ट्याउने: ', 'Reversed by: ') + esc([r.reversedBy, r.reversedAt].filter(Boolean).join(' · ')) : '') + '</p>')
        + (r.file ? '<p><a href="' + esc(r.file.url) + '" target="_blank">📎 ' + esc(r.file.name) + '</a></p>' : '')
        + '<details><summary>' + t('परिवर्तनको इतिहास · ', 'Change history · ') + hist.length + '</summary>' + historyRows(hist) + '</details>';
    const actions = [...(!drafted ? [['print', t('रसिद प्रिन्ट', 'Print receipt')]] : []), ...(r.status === 'draft' && DATA.can.post ? [['open', t('खोलेर लागू गर्नुहोस्', 'Open and post')], ['cancel', t('मस्यौदा रद्द गर्नुहोस्', 'Cancel draft')]] : []), ...(r.status === 'posted' && DATA.can.reverse && r.reverse ? [['reverse', t('उल्ट्याउनुहोस्', 'Reverse')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = actions.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('');
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') { $('viewDialog').close(); printReceipt(r); }
        if (k === 'reverse' || k === 'cancel') {
            // The reason box: a reversal of a posted record, or a draft cancelled (kept as 'रद्द गरिएको').
            const cancel = k === 'cancel';
            $('reverseForm').action = cancel ? r.destroy : r.reverse; $('reverseMethod').disabled = !cancel;
            $('lReason').textContent = cancel ? t('रद्द गर्नुको कारण *', 'Reason for cancelling *') : t('उल्ट्याउनुको कारण *', 'Reason for reversal *');
            $('confirmReverse').textContent = cancel ? t('मस्यौदा रद्द गर्नुहोस्', 'Cancel the draft') : t('उल्ट्याउने पुष्टि गर्नुहोस्', 'Confirm reversal');
            $('reverseForm').hidden = false; $('viewActions').hidden = true; $('reason').focus();
        }
        if (k === 'open') { $('viewDialog').close(); loadDraft(r); }
    };
    $('lReason').textContent = t('उल्ट्याउनुको कारण *', 'Reason for reversal *'); $('cancelReverse').textContent = t('रद्द', 'Cancel'); $('confirmReverse').textContent = t('उल्ट्याउने पुष्टि गर्नुहोस्', 'Confirm reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };
function loadDraft(r) {
    if (!$('entryForm')) return;
    resetForm(); openForm(true); $('draftId').value = r.draftId;
    if (r.partyId) { $('partyFilter').value = r.partyId; }
    fillInvoices(); if (r.invoiceId) { $('invoice').value = r.invoiceId; }
    if (r.date) dates.date.set(r.date);
    $('amount').value = r.amount || ''; $('reference').value = r.reference || ''; $('note').value = r.note || '';
    $('minute').value = r.minuteId || ''; $('agreement').value = r.agreementId || ''; $('refNote').value = r.refNote || ''; $('linkFold').open = !!(r.minuteId || r.agreementId || r.refNote);
    setMethod(r.method === 'online' ? 'bank' : (r.method || 'cash')); if (r.moneyAccount) { $('moneyAccount').value = r.moneyAccount; setMethod(method); }
    keptFile = r.file ? r.file.name : null; paintKept();
    info(); $('entryForm').scrollIntoView({behavior: 'smooth', block: 'start'});
}

function render() { document.documentElement.lang = lang; paintTop(); paintSaved(); paintOwed(); paintForm(); paintCheques(); paintRecords(); paintHistory(); if ($('entryForm')) { setMethod(method); info(); } }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
resetForm();
render();
if ($('entryForm') && DATA.old && DATA.old.side !== undefined) {
    // Back with an error: the form as it was.
    openForm(true); if (DATA.old.draft_id) $('draftId').value = DATA.old.draft_id;
    fillInvoices(); if (DATA.old.invoice_id) $('invoice').value = DATA.old.invoice_id;
    for (const k of ['amount', 'reference', 'note']) if (DATA.old[k]) $(k).value = DATA.old[k];
    if (DATA.old.date) dates.date.set(DATA.old.date);
    if (DATA.old.minute_id) $('minute').value = DATA.old.minute_id; if (DATA.old.agreement_id) $('agreement').value = DATA.old.agreement_id; if (DATA.old.reference_note) $('refNote').value = DATA.old.reference_note;
    setMethod(DATA.old.method === 'online' ? 'bank' : (DATA.old.method || 'cash')); if (DATA.old.money_account_id) { $('moneyAccount').value = DATA.old.money_account_id; setMethod(method); }
    info();
}
})();
</script>
@endpush
