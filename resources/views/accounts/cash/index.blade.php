@extends('layout.master')
{{--
    नगद / बैंक (Cash & bank), as in the Nepal Connect reference: cash, bank
    and total balances; the summary for today / this month / this fiscal
    year; "+ रकम स्थानान्तरण गर्नुहोस्" in three numbered steps with the
    transfer's own sums and an inline review (or kept as a draft); the daily
    cash count of a cash account; every cash and bank account with its own
    balance, ledger and details (added and edited here); cheques waiting to
    clear; the bank reconciliation that ticks off what the statement shows;
    and the records of every account's movements, filtered by account.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.nccash .step{display:flex;gap:9px;align-items:center;color:#741128;font-size:17px;margin:18px 0 10px}
.nccash .step span{display:inline-grid;place-items:center;min-width:26px;height:26px;border-radius:50%;background:#741128;color:#fff;font-size:14px;padding:0 6px}
.nccash .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.nccash .three button{width:100%}
.nccash .bar{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 10px;flex-wrap:wrap}
.nccash .bar h2{color:#741128;font-size:18px;margin:0}
.nccash table.led{width:100%;border-collapse:collapse;font-size:14px}
.nccash table.led th,.nccash table.led td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left;vertical-align:top}
.nccash table.led .n{text-align:right;white-space:nowrap}
.nccash table.led small{display:block;color:#85727a}
.nccash .scroll{max-height:460px;overflow:auto}
.nccash details.bcard{margin:14px 0}
.nccash details.bcard>summary{cursor:pointer;color:#741128;font-weight:700}
.nccash .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.nccash .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.nccash .summary-box{background:#faf4f6;border:1px solid #eadde3;border-radius:10px;padding:12px 16px;margin-top:12px}
.nccash .summary-box h3{font-size:16px;color:#741128;margin:0 0 8px}
.nccash .summary-box dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px;margin:0}
.nccash .summary-box dt{color:#85727a;font-size:12px;font-weight:600}.nccash .summary-box dd{margin:0;font-weight:700;color:#581e2b}
.nccash .summary-box .after dd{color:#287650}
.nccash .attention{color:#962938;font-weight:700;margin:8px 0 0}
.nccash .review{background:#fff8ec;border:1px solid #f0d9b5;border-radius:10px;padding:10px 14px;margin-top:12px}
.nccash .review h3{font-size:16px;margin:0 0 6px;color:#741128}
.nccash .review .acts{display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:8px}
.nccash .acc-tools{display:flex;gap:8px;flex-wrap:wrap;align-items:end}
.nccash .files{font-size:13px;color:#6c6068;margin-top:4px}
.nccash .files span{display:inline-flex;gap:4px;align-items:center;background:#f7eff2;border-radius:6px;padding:2px 6px;margin:2px}
.nccash .rec-lines td input{width:auto}
.nccash .rec-result{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px}
.nccash .rec-result div{background:#faf4f6;border-radius:8px;padding:8px 10px}
.nccash .rec-result small{display:block;color:#7d6972}
.nccash .rec-result .off{color:#962938}.nccash .rec-result .ok{color:#287650}
.nccash .totals{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:8px 0}
.nccash .totals div{background:#faf4f6;border-radius:8px;padding:8px 10px}.nccash .totals small{display:block;color:#7d6972}
.nccash .chips{display:flex;gap:6px;flex-wrap:wrap;margin:6px 0}.nccash .chips button{font-size:12px;padding:3px 8px;border-radius:14px}
.nccash .responsible{display:block;color:#287650;font-size:12px}
.nccash .incomplete{color:#962938;font-size:12px;display:block}
.nccash-dlg{width:min(96vw,640px)}
.nccash-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}.nccash-dlg dt{color:#741128;font-weight:600}.nccash-dlg dd{margin:0}
.nccash-dlg .fields{display:grid;grid-template-columns:1fr 1fr;gap:10px}.nccash-dlg .fields .full{grid-column:1/-1}
.nccash-dlg label{display:block;font-weight:600;color:#581e2b;margin-bottom:3px}
.nccash-dlg input,.nccash-dlg select,.nccash-dlg textarea{width:100%}
.nccash-dlg .err{color:#962938;font-weight:600}
@media(max-width:700px){.nccash table.led thead{display:none}.nccash table.led tr{display:block;border:1px solid #eadde3;border-radius:9px;margin-bottom:8px;padding:6px}.nccash table.led td{display:flex;justify-content:space-between;gap:8px;border:0;padding:3px 6px}.nccash table.led td:before{content:attr(data-l);color:#85727a;font-size:12px}.nccash .rec-result,.nccash .totals,.nccash-dlg .fields{grid-template-columns:1fr 1fr}}
.cash-summary{padding:16px 20px;margin:14px 0}
.cash-summary h2{font-size:17px;color:#4b1d29;margin:0 0 10px}
.cash-summary .sum-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:12px}
.cash-summary .sum-grid small{display:block;color:#5c4a52;font-weight:700}
.cash-summary .sum-grid strong{font-size:22px;color:#4b1d29}
.cash-context{background:#faf4f6;border:1px solid #eadde3;border-left:4px solid #741128;border-radius:10px;padding:12px 16px;margin:0 0 14px}
.cash-context p{margin:0 0 6px}
.cash-folds{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0;align-items:start}
.cash-folds>details{margin:0}
.cash-folds>details[open]{grid-column:1/-1}
.cash-folds summary{cursor:pointer;font-weight:700;color:#4b1d29;padding:6px 2px}
.count-figures{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px}
.count-figures div{background:#faf4f6;border-radius:8px;padding:8px 10px}
.count-figures small{display:block;color:#7d6972}
.count-figures .diff{grid-column:1/-1;font-weight:700}
#countHistoryTitle{font-size:15px;color:#4b1d29;margin:18px 0 8px}
.count-figures .diff.ok{color:#287650}.count-figures .diff.off{color:#962938}
@media(max-width:760px){.cash-folds,.cash-summary .sum-grid,.count-figures{grid-template-columns:1fr}}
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
        <section class="bcard cash-summary">
            <h2 id="sumTitle"></h2>
            <div class="period-tabs" id="sumTabs">
                <button type="button" data-period="today" aria-pressed="true"></button>
                <button type="button" data-period="month" aria-pressed="false"></button>
                <button type="button" data-period="year" aria-pressed="false"></button>
            </div>
            <div class="sum-grid" id="sumGrid"></div>
        </section>
        <div class="cash-context">
            <p id="ctxText"></p>
            <details><summary id="ctxHow"></summary><p id="ctxHowText"></p></details>
        </div>

        @if ($can['create'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.cash.transfer') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="voucher_id" id="voucherId">
                <section class="bcard customer-section">
                    <h2 class="step"><span id="n1"></span><b id="s1"></b></h2>
                    <div class="fields">
                        <div><label id="lNumber"></label><input id="number" readonly value="{{ $nextNumber }}"></div>
                        <div><label id="lDate"></label><div class="rdate" data-date="date"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="BS date"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value" id="date"></div></div>
                        <div><label for="amount" id="lAmount"></label><input type="number" id="amount" name="amount" min="0.01" step="0.01" inputmode="decimal"></div>
                    </div>

                    <h2 class="step"><span id="n2"></span><b id="s2"></b></h2>
                    <div class="fields">
                        <div><label for="from" id="lFrom"></label><select id="from" name="from"></select></div>
                        <div><label for="to" id="lTo"></label><select id="to" name="to"></select></div>
                        @if ($can['accounts'])<div><label id="lManage"></label><button type="button" id="addAccount" class="link-btn"></button></div>@endif
                    </div>
                    <div class="summary-box" id="orSummary"></div>

                    <h2 class="step"><span id="n3"></span><b id="s3"></b></h2>
                    <div class="fields">
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"></div>
                        <div><label for="narration" id="lNote"></label><textarea id="narration" name="narration" rows="2" maxlength="1000"></textarea></div>
                        <div style="grid-column:1/-1"><label for="files" id="lAttachment"></label><input type="file" id="files" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"><div class="files" id="filesInfo"></div><small class="field-hint" id="filesHelp"></small></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any() && ! isset($oldInput['statement_balance']) && ! isset($oldInput['counted']))@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="review" id="review" hidden></div>
                    <div class="three"><button type="button" class="primary" id="postBtn"></button><button type="button" id="draftBtn"></button><button type="button" id="clearBtn"></button></div>
                </section>
            </form>
        @endif

        <div class="cash-folds">
        <details class="bcard" id="countFold" @if (request()->boolean('count') || isset($oldInput['counted'])) open @endif>
            <summary id="countTitle"></summary>
            <p class="field-hint" id="countHelp"></p>
            @if ($can['create'])
            <form method="POST" action="{{ route('accounts.cash.count') }}" id="countForm">
                @csrf
                <div class="fields">
                    <div><label for="countAccount" id="lCountAccount"></label><select id="countAccount" name="account" data-no-search></select></div>
                    <div><label id="lCountDate"></label><div class="rdate" data-date="count"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value" id="countDate" value="{{ $oldInput['date'] ?? '' }}"></div></div>
                    <div><label for="counted" id="lCounted"></label><input type="number" id="counted" name="counted" min="0" step="0.01" inputmode="decimal" required value="{{ $oldInput['counted'] ?? '' }}"></div>
                </div>
                <div class="count-figures" id="countFigures"></div>
                <div style="margin-top:10px"><label for="countNote" id="lCountNote"></label><textarea id="countNote" name="note" rows="2" maxlength="500">{{ $oldInput['note'] ?? '' }}</textarea></div>
                @if ($errors->any() && isset($oldInput['counted']))<div class="form-errors">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
                <button class="primary" id="countSave" style="margin-top:10px"></button>
            </form>
            @endif
            <h3 id="countHistoryTitle"></h3>
            <div id="countHistory"></div>
        </details>
        <details class="bcard" id="accountsFold" @if (request()->has('accounts')) open @endif>
            <summary id="accountsTitle"></summary>
            <p class="field-hint" id="accountsHelp"></p>
            <div class="scroll" id="accountsTable"></div>
            @if ($can['accounts'])<button type="button" class="primary" id="newAccount" style="margin-top:10px"></button>@endif
        </details>
        <details class="bcard" id="chequesFold">
            <summary id="chequesTitle"></summary>
            <div id="chequesList"></div>
        </details>
        <details class="bcard" id="reconcile" @if (isset($oldInput['statement_balance'])) open @endif>
            <summary id="recTitle"></summary>
            <p class="field-hint" id="recHelp"></p>
            @if ($can['create'])
            <form method="POST" action="{{ route('accounts.cash.reconcile') }}" id="recForm" style="margin-top:10px">
                @csrf
                <div class="fields">
                    <div><label for="recAccount" id="lRecAccount"></label><select id="recAccount" name="account" data-no-search></select></div>
                    <div><label id="lRecDate"></label><div class="rdate" data-date="rec"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="statement_date" class="dp-value" id="recDate"></div></div>
                    <div><label for="recBalance" id="lRecBalance"></label><input type="number" step="0.01" id="recBalance" name="statement_balance" inputmode="decimal" value="{{ $oldInput['statement_balance'] ?? '' }}"></div>
                    <div><label for="recNote" id="lRecNote"></label><input id="recNote" name="note" maxlength="255"></div>
                </div>
                <div class="three" style="grid-template-columns:1fr"><button type="button" id="recLoad"></button></div>
                <div class="scroll rec-lines" id="recLines"></div>
                <div class="rec-result" id="recResult"></div>
                <div class="form-errors" id="recErrors">@if ($errors->any() && isset($oldInput['statement_balance']))@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <div class="three" style="grid-template-columns:1fr"><button type="button" class="primary" id="recSave"></button></div>
            </form>
            @endif
            <div id="recHistory" style="margin-top:12px"></div>
        </details>
        </div>

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fAccountLabel"></span><select id="fAccount" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fPeriodLabel"></span><select id="fPeriod" data-no-search></select></label>
                <label id="fFromWrap" hidden><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label id="fToWrap" hidden><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="chips" id="chips"></div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewList"></button></div>
            <div class="totals" id="totals"></div>
            <div class="scroll" id="results"></div>
        </section>

        <details class="bcard" id="historyFold">
            <summary id="historyTitle"></summary>
            <div class="scroll" id="historyList"></div>
        </details>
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

<dialog id="accountDialog" class="ncpos-dlg nccash-dlg">
    <form id="accountForm" novalidate>
        <h2 id="accTitle" style="color:#741128"></h2>
        <p class="field-hint" id="accSub"></p>
        <div class="fields">
            <div class="full"><label for="accName" id="lAccName"></label><input id="accName" maxlength="100" required></div>
            <div id="accKindWrap"><label for="accKind" id="lAccKind"></label><select id="accKind" data-no-search></select></div>
            <div id="accBankWrap" class="full"><div class="fields">
                <div><label for="accBank" id="lAccBank"></label><input id="accBank" maxlength="100"></div>
                <div><label for="accHolder" id="lAccHolder"></label><input id="accHolder" maxlength="100"></div>
                <div><label for="accNumber" id="lAccNumber"></label><input id="accNumber" maxlength="50"></div>
                <div><label for="accBankType" id="lAccBankType"></label><select id="accBankType" data-no-search></select></div>
            </div></div>
            <div id="accRespWrap" class="full"><label for="accResp" id="lAccResp"></label><select id="accResp" data-no-search></select><small class="field-hint" id="accRespHelp"></small></div>
        </div>
        <p class="field-hint" id="accNote"></p>
        <p class="err" id="accError" role="alert"></p>
        <div class="dialog-actions"><button type="button" id="accCancel"></button><button type="submit" class="primary" id="accSave"></button></div>
    </form>
</dialog>

@include('accounts.partials.print-preview')

<dialog id="clearDialog" class="ncpos-dlg nccash-dlg">
    <h2 id="clearTitle" style="color:#741128"></h2>
    <p id="clearText"></p>
    <div class="dialog-actions"><button type="button" id="clearNo"></button><button type="button" class="primary" id="clearYes"></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    accounts: @json($accounts),
    transfers: @json($transfers),
    reconciliations: @json($reconciliations),
    can: @json($can),
    old: @json($oldInput ?: null),
    summary: @json($summary),
    counts: @json($counts),
    cheques: @json($cheques),
    people: @json($people),
    history: @json($history),
    figuresUrl: @json($figuresUrl),
    accountsStore: @json($accountsStore),
    ledgerUrl: @json($ledgerUrl),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100,
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date()),
    refresh = el => window.Searchable && window.Searchable.refresh && window.Searchable.refresh(el);
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');

/* ---------- Dates: AD or BS, always posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
let showBS = false;
const dateLabel = ad => !ad ? '' : (showBS ? (bsOf(ad) || ad) : ad);
document.querySelectorAll('[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const fire = () => value.dispatchEvent(new Event('change', {bubbles: true}));
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return value.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
    };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); fire(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; fire(); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    if (value.value) api.set(value.value);
    dates[box.dataset.date] = api;
});

/* ---------- Accounts ---------- */
const STATE = {posted: ['हिसाबमा राखिएको', 'Recorded'], draft: ['मस्यौदा / अधुरो विवरण', 'Draft / unfinished'], reversed: ['उल्ट्याइएको मूल अभिलेख', 'Reversed original'], cancelled: ['रद्द', 'Cancelled']};
const GENERAL = {cash: ['नगद (सामान्य)', 'Cash (general)'], bank: ['बैंक (सामान्य)', 'Bank (general)'], digital: ['QR / वालेट (सामान्य)', 'QR / wallet (general)']};
const KIND = {cash: ['नगद', 'Cash'], bank: ['बैंक', 'Bank'], wallet: ['QR / वालेट', 'QR / wallet']};
const accName = a => !a ? '' : a.general ? t(...(GENERAL[a.key] || [a.name, a.name])) : a.name;
const byId = id => DATA.accounts.find(a => String(a.id) === String(id));
const isCash = a => a && a.kind === 'cash';
const nameOf = id => accName(byId(id));
const kindLabel = a => a ? t(...(KIND[a.kind] || KIND.bank)) : '';

/* ---------- Top, figures ---------- */
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('नगद / बैंक', 'Cash & Bank');
    $('pageHint').textContent = t('नगद र बैंकको मौज्दात, कारोबार तथा स्थानान्तरण एउटै ठाउँमा', 'Cash and bank balances, transactions and transfers in one place');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const A = DATA.accounts;
    // As in the reference: cash, bank (QR money is held in a bank), and the two together.
    const cashBal = A.filter(isCash).reduce((n, a) => n + a.balance, 0), bankBal = A.filter(a => !isCash(a)).reduce((n, a) => n + a.balance, 0);
    $('metrics').innerHTML = [[t('नगद मौज्दात', 'Cash balance'), cashBal, '<button type="button" class="link-btn" id="toCount">' + t('नगद मिलान हेर्नुहोस्', 'View cash count') + '</button>'], [t('बैंक मौज्दात', 'Bank balance'), bankBal, ''], [t('कुल मौज्दात', 'Total balance'), cashBal + bankBal, '']]
        .map(([l, v, extra]) => '<div class="metric"><label>' + esc(l) + '</label><strong>' + money(v) + '</strong><small>' + t('आजसम्मको मौज्दात', 'Balance to date') + '</small>' + extra + '</div>').join('');
    $('toCount').onclick = () => { $('countFold').open = true; $('countFold').scrollIntoView({behavior: 'smooth', block: 'start'}); };
    if ($('beginLabel')) $('beginLabel').textContent = t('रकम स्थानान्तरण गर्नुहोस्', 'Transfer money');
}
$('todayCalendar').onclick = () => { showBS = !showBS; render(); };

/* ---------- Summary, how-to, cash count, accounts, cheques ---------- */
let sumPeriod = 'today';
function paintExtras() {
    const labels = {today: t('आज', 'Today'), month: t('यो महिना', 'This month'), year: t('चालु आर्थिक वर्ष', 'This fiscal year')}, s = DATA.summary[sumPeriod];
    $('sumTitle').textContent = t('सबै खाताको सारांश', 'All accounts summary');
    document.querySelectorAll('#sumTabs button').forEach(b => { b.textContent = labels[b.dataset.period]; b.setAttribute('aria-pressed', String(b.dataset.period === sumPeriod)); });
    $('sumGrid').innerHTML = [[t('बाहिरबाट आएको रकम', 'Money in from outside'), s.in], [t('बाहिर गएको रकम', 'Money paid out'), s.out], [t('खाताबीच खुद स्थानान्तरण', 'Moved between accounts'), s.moved]]
        .map(([l, v]) => '<div><small>' + esc(l) + '</small><strong>' + money(v) + '</strong></div>').join('');
    $('ctxText').textContent = t('आम्दानी, खर्च र भौचरमा सुरक्षित भएका नगद तथा बैंक कारोबार यहाँ स्वतः देखिन्छन्। ती कारोबार फेरि नलेख्नुहोस्। नगद–बैंक वा बैंक–बैंक रकम सार्न तल स्थानान्तरण प्रयोग गर्नुहोस्।', 'Cash and bank postings from Income, Expense and Vouchers appear here automatically. Use the transfer form only to move money between your accounts.');
    $('ctxHow').textContent = t('कसरी प्रयोग गर्ने?', 'How to use this?');
    $('ctxHowText').textContent = t('उही कारोबार फेरि नलेख्नुहोस्। आफ्नै खाताबीच पैसा सार्न स्थानान्तरण; हातको पैसा जाँच्न नगद मिलान; बैंक विवरण मिलाउन बैंक हिसाब मिलान खोल्नुहोस्।', 'Do not enter the same transaction again. Use a transfer to move money between your own accounts, the cash count to check cash in hand, and bank reconciliation to match the bank statement.');

    // Daily cash count, of one cash account.
    $('countTitle').textContent = t('दैनिक नगद मिलान', 'Daily cash count');
    $('countHelp').textContent = t('हातमा गनेको नगद राख्नुहोस्। किताबको रकमसँग फरक स्वतः देखिन्छ।', 'Enter the cash counted in hand. The difference from the books shows by itself.');
    if ($('countForm')) {
        $('lCountAccount').textContent = t('नगद खाता *', 'Cash account *');
        const v = $('countAccount').value || (DATA.old && DATA.old.account) || '';
        $('countAccount').innerHTML = DATA.accounts.filter(isCash).map(a => '<option value="' + a.id + '">' + esc(accName(a)) + '</option>').join(''); if (v) $('countAccount').value = v;
        $('lCountDate').textContent = t('मिलान मिति *', 'Count date *'); $('lCounted').textContent = t('हातमा गनेको नगद (रु.) *', 'Cash counted in hand (Rs.) *');
        $('lCountNote').textContent = t('टिप्पणी / फरक पर्नुको कारण', 'Note / reason for any difference');
        $('countSave').textContent = t('नगद मिलान सुरक्षित गर्नुहोस्', 'Save cash count');
        if (!dates.count.get()) dates.count.set(today());
        paintCountFigures();
    }
    $('countHistoryTitle').textContent = t('पहिलेका नगद मिलान', 'Earlier cash counts');
    $('countHistory').innerHTML = DATA.counts.length ? '<table class="led"><thead><tr><th>' + t('मिति', 'Date') + '</th><th>' + t('खाता', 'Account') + '</th><th class="n">' + t('किताबअनुसार', 'Books') + '</th><th class="n">' + t('गनेको', 'Counted') + '</th><th class="n">' + t('फरक', 'Difference') + '</th><th>' + t('टिप्पणी', 'Note') + '</th></tr></thead><tbody>'
        + DATA.counts.map(c => '<tr><td>' + esc(dateLabel(c.date)) + '</td><td>' + esc(c.account) + '</td><td class="n">' + money(c.book) + '</td><td class="n">' + money(c.counted) + '</td><td class="n">' + money(c.difference) + '</td><td>' + esc([c.note, c.by].filter(Boolean).join(' · ')) + '</td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('अझै नगद मिलान सुरक्षित गरिएको छैन।', 'No cash count saved yet.') + '</p>';

    // Every cash and bank account, with its own balance.
    $('accountsTitle').textContent = t('नगद तथा बैंक खाताहरू', 'Cash and bank accounts');
    $('accountsHelp').textContent = t('यहाँ वा आम्दानी/खर्चमा दर्ता गरेको खाता एउटै साझा सूचीमा रहन्छ। QR बाट रकम सीधै बैंकमा आएको भए त्यही बैंकमा देखिन्छ।', 'Accounts registered here or in Income / Expense use one shared list. Money received by QR straight into a bank shows in that bank.');
    $('accountsTable').innerHTML = '<table class="led"><thead><tr><th>' + t('खाता / विवरण', 'Account / details') + '</th><th>' + t('प्रकार', 'Type') + '</th><th class="n">' + t('मौज्दात', 'Balance') + '</th><th></th></tr></thead><tbody>'
        + DATA.accounts.map(a => '<tr><td data-l="' + esc(t('खाता', 'Account')) + '"><span>' + esc(accName(a)) + '<small>' + esc(a.owner ? ([a.owner.bank, a.owner.number, a.owner.holder].filter(Boolean).join(' · ') || a.code) : a.code + ' · ' + t('खाता नछानिएका कारोबार', 'entries naming no account')) + '</small>'
            + (a.owner && a.owner.responsible ? '<span class="responsible">' + t('जिम्मेवार: ', 'Responsible: ') + esc(a.owner.responsible) + '</span>' : '')
            + (a.owner && !a.owner.complete ? '<span class="incomplete">' + t('बैंक विवरण अधुरो छ — पूरा गर्नुहोस्।', 'Bank details are incomplete — complete them.') + '</span>' : '')
            + (a.owner && !a.owner.active ? '<span class="incomplete">' + t('बन्द गरिएको', 'Switched off') + '</span>' : '') + '</span></td>'
            + '<td data-l="' + esc(t('प्रकार', 'Type')) + '">' + esc(kindLabel(a)) + '</td><td class="n" data-l="' + esc(t('मौज्दात', 'Balance')) + '">' + money(a.balance) + (a.balance < -0.004 ? '<small class="incomplete">' + (isCash(a) ? t('नगद ऋणात्मक छ।', 'Negative cash.') : t('ऋणात्मक मौज्दात — ओभरड्राफ्ट जाँच्नुहोस्।', 'Negative balance — verify an overdraft.')) + '</small>' : '') + '</td>'
            + '<td><button type="button" class="link-btn" data-ledger="' + a.id + '">' + t('लेजर', 'Ledger') + '</button>' + (a.owner && DATA.can.accounts ? ' <button type="button" class="link-btn" data-details="' + a.id + '">' + t('विवरण', 'Details') + '</button>' : '') + '</td></tr>').join('') + '</tbody></table>';
    if ($('newAccount')) $('newAccount').textContent = '＋ ' + t('नयाँ नगद / बैंक खाता', 'Add cash / bank account');

    // Cheques waiting to clear.
    $('chequesTitle').textContent = t('बिक्री / खरिदका साटिन बाँकी चेक', 'Sales / purchase cheques to clear') + ' · ' + DATA.cheques.length;
    $('chequesList').innerHTML = DATA.cheques.length ? '<table class="led"><thead><tr><th>' + t('बिल', 'Bill') + '</th><th>' + t('मिति', 'Date') + '</th><th>' + t('नाम', 'Party') + '</th><th>' + t('चेक नं.', 'Cheque no.') + '</th><th class="n">' + t('रकम', 'Amount') + '</th><th></th></tr></thead><tbody>'
        + DATA.cheques.map(c => '<tr><td>' + esc(c.number) + '</td><td>' + esc(dateLabel(c.date)) + '</td><td>' + esc(c.party || '') + '</td><td>' + esc(c.reference || '') + '</td><td class="n">' + (c.incoming ? '+' : '−') + money(c.amount) + '</td><td><a class="link-btn" href="' + esc(c.url) + '">' + t('साटियो / फिर्ता', 'Clear / return') + '</a></td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('साटिन बाँकी चेक छैन।', 'No cheques waiting to clear.') + '</p>';
}
document.querySelectorAll('#sumTabs button').forEach(b => b.onclick = () => { sumPeriod = b.dataset.period; paintExtras(); });
$('accountsTable').onclick = e => {
    const l = e.target.closest('[data-ledger]'), d = e.target.closest('[data-details]');
    if (l) { F.account = l.dataset.ledger; F.state = ''; F.period = ''; F.q = ''; $('fq').value = ''; $('records').hidden = false; paintRecords(); $('records').scrollIntoView({behavior: 'smooth', block: 'start'}); }
    if (d) openAccount(byId(d.dataset.details));
};
let figures = null;
async function paintCountFigures() {
    if (!$('countForm')) return;
    const d = dates.count.get(), acc = $('countAccount').value, k = d + '|' + acc;
    if (!figures || figures.k !== k) {
        try { const r = await fetch(DATA.figuresUrl + '?date=' + encodeURIComponent(d) + '&account=' + encodeURIComponent(acc), {headers: {Accept: 'application/json'}, credentials: 'same-origin'}); figures = r.ok ? {...await r.json(), k} : null; } catch (e) { figures = null; }
    }
    if (!figures) { $('countFigures').innerHTML = ''; return; }
    const counted = $('counted').value === '' ? null : Number($('counted').value), diff = counted === null ? null : round(counted - figures.book);
    $('countFigures').innerHTML = [[t('दिन सुरुको नगद', 'Cash at start of day'), figures.opening], [t('त्यस दिन प्राप्त नगद', 'Cash received that day'), figures.received], [t('त्यस दिन भुक्तानी नगद', 'Cash paid that day'), figures.paid], [t('किताबअनुसार अन्तिम नगद', 'Closing cash by the books'), figures.book]]
        .map(([l, v]) => '<div><small>' + esc(l) + '</small><strong>' + money(v) + '</strong></div>').join('')
        + (diff === null ? '' : '<div class="diff ' + (Math.abs(diff) < 0.005 ? 'ok' : 'off') + '">' + (Math.abs(diff) < 0.005 ? t('गनेको नगद किताबसँग मिल्यो।', 'The cash counted matches the books.') : t('फरक: रु. ', 'Difference: Rs. ') + money(diff) + ' — ' + t('कारण लेख्नुहोस्।', 'write the reason.')) + '</div>');
}
if ($('countForm')) {
    $('countDate').onchange = paintCountFigures; $('counted').oninput = paintCountFigures; $('countAccount').onchange = paintCountFigures;
    $('countForm').onsubmit = e => { if (figures && $('counted').value !== '' && Math.abs(Number($('counted').value) - figures.book) >= 0.005 && !$('countNote').value.trim()) { e.preventDefault(); $('countNote').focus(); $('countNote').setCustomValidity(t('फरक पर्नुको कारण लेख्नुहोस्।', 'Write the reason for the difference.')); $('countNote').reportValidity(); } };
    $('countNote').oninput = () => $('countNote').setCustomValidity('');
}

/* ---------- Adding / editing an account (posted as JSON) ---------- */
let editing = null;
function openAccount(a) {
    editing = a || null;
    const o = a?.owner;
    $('accTitle').textContent = o ? t('खाताको विवरण', 'Account details') : t('नयाँ नगद / बैंक खाता', 'New cash / bank account');
    $('accSub').textContent = o ? kindLabel(a) + ' · ' + a.code : '';
    $('lAccName').textContent = t('खाताको नाम *', 'Account name *'); $('lAccKind').textContent = t('प्रकार *', 'Type *');
    $('accKind').innerHTML = '<option value="cash">' + t('नगद', 'Cash') + '</option><option value="bank">' + t('बैंक', 'Bank') + '</option>' + (o && o.kind === 'wallet' ? '<option value="wallet">' + t('QR / वालेट', 'QR / wallet') + '</option>' : '');
    $('lAccBank').textContent = t('बैंकको नाम *', 'Bank name *'); $('lAccHolder').textContent = t('खातावालाको नाम *', 'Account holder *'); $('lAccNumber').textContent = t('खाता नम्बर *', 'Account number *');
    $('lAccBankType').textContent = t('बैंक खाताको प्रकार', 'Bank account type');
    $('accBankType').innerHTML = '<option value="current">' + t('चालु', 'Current') + '</option><option value="savings">' + t('बचत', 'Savings') + '</option><option value="other">' + t('अन्य', 'Other') + '</option>';
    $('lAccResp').textContent = t('जिम्मेवार व्यक्ति — ऐच्छिक', 'Responsible person — optional');
    $('accResp').innerHTML = '<option value="">' + t('— छान्नुहोस् —', '— Select —') + '</option>' + DATA.people.concat(o && o.responsible && !DATA.people.includes(o.responsible) ? [o.responsible] : []).map(p => '<option>' + esc(p) + '</option>').join('');
    $('accRespHelp').textContent = t('छाने पनि, खाली छोडे पनि खाता सुरक्षित हुन्छ। कर्मचारी/आधिकारिक व्यक्तिको साझा दर्ताबाट सूची आउँछ।', 'You can save with or without a responsible person. Names come from shared employee/owner registration.');
    $('accNote').textContent = o ? t('यसबाट पुरानो कारोबार, सुरु मौज्दात वा खाताको प्रकार बदलिँदैन।', 'Historical entries, opening balances and account type remain intact.')
        : t('पुरानो सुरु मौज्दात “सुरु मौज्दात” प्रक्रियाबाट राख्ने। यहाँ नयाँ खाताको सुरु रकम शून्य हुन्छ।', 'Use Opening Balances for historical balances. New accounts start at zero here.');
    $('accName').value = o ? o.name : ''; $('accKind').value = o ? o.kind : 'bank'; $('accKind').disabled = !!o;
    $('accBank').value = o?.bank || ''; $('accHolder').value = o?.holder || ''; $('accNumber').value = o?.number || ''; $('accBankType').value = o?.bankType || 'current'; $('accResp').value = o?.responsible || '';
    $('accCancel').textContent = t('बन्द गर्नुहोस्', 'Close'); $('accSave').textContent = o ? t('विवरण सुरक्षित गर्नुहोस्', 'Save details') : t('सुरक्षित गर्नुहोस्', 'Save');
    $('accError').textContent = ''; kindFields();
    $('accountDialog').showModal(); $('accName').focus();
}
function kindFields() { const k = $('accKind').value; $('accBankWrap').hidden = k !== 'bank'; $('accRespWrap').hidden = k !== 'cash'; }
$('accKind').onchange = kindFields;
$('accCancel').onclick = () => $('accountDialog').close();
if ($('addAccount')) $('addAccount').onclick = () => openAccount(null);
if ($('newAccount')) $('newAccount').onclick = () => openAccount(null);
$('accountForm').onsubmit = async e => {
    e.preventDefault();
    const k = $('accKind').value, name = $('accName').value.trim(), fail = (n, en, el) => { $('accError').textContent = t(n, en); el?.focus(); };
    if (!name) return fail('खाताको नाम राख्नुहोस्।', 'Enter an account name.', $('accName'));
    if (DATA.accounts.some(a => a.owner && a !== editing && a.owner.name.replace(/\s+/g, '').toLowerCase() === name.replace(/\s+/g, '').toLowerCase())) return fail('यो नामको खाता पहिले नै छ। सूचीबाट छान्नुहोस् वा फरक नाम राख्नुहोस्।', 'An account with this name already exists. Select it or use a distinct name.', $('accName'));
    if (k === 'bank' && (!$('accBank').value.trim() || !$('accHolder').value.trim() || !$('accNumber').value.trim())) return fail('बैंकको नाम, खातावाला र खाता नम्बर पूरा राख्नुहोस्।', 'Complete the bank name, account holder and account number.');
    const body = {kind: k, name, bank_name: $('accBank').value.trim(), holder: $('accHolder').value.trim(), account_number: $('accNumber').value.trim(), bank_account_type: k === 'bank' ? $('accBankType').value : '', responsible: k === 'cash' ? $('accResp').value : ''};
    if (editing) body._method = 'PUT';
    $('accSave').disabled = true;
    try {
        const r = await fetch(editing ? editing.owner.update : DATA.accountsStore, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': DATA.csrf}, body: JSON.stringify(body)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { $('accError').textContent = j.errors ? Object.values(j.errors).flat().join(' ') : (j.message || t('सुरक्षित हुन सकेन।', 'Could not save.')); return; }
        // Back with the new account in every list (the form keeps what was typed: it is a GET of the page, the transfer form is in the session draft below).
        sessionStorage.setItem('nccash-form', JSON.stringify(snapshot()));
        window.NC && NC.clean && NC.clean();
        location.href = location.pathname + '?accounts=1' + ($('entryForm') && !$('entryForm').hidden ? '&transfer=1' : '');
    } catch (err) { $('accError').textContent = t('सुरक्षित हुन सकेन।', 'Could not save.'); }
    finally { $('accSave').disabled = false; }
};

/* ---------- Transfer form ---------- */
let files = [];
const MAX_FILES = 10, MAX_EACH = 5 * 1024 * 1024, MAX_ALL = 12 * 1024 * 1024;
function paintForm() {
    if (!$('entryForm')) return;
    $('n1').textContent = t('१', '1'); $('n2').textContent = t('२', '2'); $('n3').textContent = t('३', '3');
    $('s1').textContent = t('स्थानान्तरणको विवरण', 'Transfer details'); $('s2').textContent = t('रकम कहाँबाट कहाँ सार्ने?', 'Move money between accounts'); $('s3').textContent = t('थप विवरण तथा प्रमाण', 'Details and documents');
    $('lNumber').textContent = t('कारोबार नम्बर — स्वतः', 'Transaction number — automatic');
    $('lDate').textContent = t('कारोबार मिति *', 'Transaction date *'); $('lAmount').textContent = t('कति रकम सार्ने? (रु.) *', 'Transfer amount (Rs.) *');
    $('lFrom').textContent = t('कहाँबाट रकम निकाल्ने? *', 'Where to withdraw from? *'); $('lTo').textContent = t('कहाँ रकम राख्ने? *', 'Where to put the money? *');
    if ($('lManage')) { $('lManage').textContent = t('खाता व्यवस्थापन', 'Account management'); $('addAccount').textContent = '＋ ' + t('नयाँ नगद / बैंक खाता', 'New cash / bank account'); }
    const opts = '<option value="">' + t('— खाता छान्नुहोस् —', '— Select account —') + '</option>' + DATA.accounts.filter(a => !a.owner || a.owner.active).map(a => '<option value="' + a.id + '">' + esc(accName(a) + ' · ' + kindLabel(a) + ' · ' + t('मौज्दात रु. ', 'Balance Rs. ') + money(a.balance)) + '</option>').join('');
    for (const id of ['from', 'to']) { const v = $(id).value; $(id).innerHTML = opts; $(id).value = v; refresh($(id)); }
    $('lReference').textContent = t('सन्दर्भ / बैंक कारोबार नम्बर', 'Reference / bank transaction number');
    $('lNote').textContent = t('विवरण — आवश्यक भए', 'Description — if needed'); $('narration').placeholder = t('जस्तै: नगद बैंकमा जम्मा', 'Example: Cash deposited into bank');
    $('lAttachment').textContent = t('प्रमाण कागजात — उपलब्ध भए', 'Supporting documents — if available');
    $('filesHelp').textContent = t('१० वटासम्म; प्रत्येक ५ MB र जम्मा १२ MB भित्र।', 'Up to 10 files; 5 MB each and 12 MB total.');
    $('postBtn').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('draftBtn').textContent = t('मस्यौदा राख्नुहोस्', 'Save draft'); $('clearBtn').textContent = t('फाराम खाली गर्नुहोस्', 'Clear form');
    paintFiles(); summary();
}
function paintFiles() {
    const kept = (editingDraft?.files || []).map(f => '<span>📎 ' + esc(f.name) + '</span>').join('');
    $('filesInfo').innerHTML = kept + files.map((f, i) => '<span>' + esc(f.name) + ' (' + (f.size / 1048576).toFixed(1) + ' MB) <button type="button" class="link-btn" data-drop="' + i + '" aria-label="' + esc(t('हटाउनुहोस्', 'Remove')) + '">×</button></span>').join('');
    const dt = new DataTransfer(); files.forEach(f => dt.items.add(f)); $('files').files = dt.files;
}
function summary() {
    const f = byId($('from').value), to = byId($('to').value), raw = $('amount').value, amount = round(Number(raw) || 0), valid = f && to && f !== to && raw !== '' && amount > 0;
    const rows = [[t('निकाल्ने खातामा अहिले', 'Source balance now'), f ? money(f.balance) : '—', ''], [t('राख्ने खातामा अहिले', 'Destination balance now'), to ? money(to.balance) : '—', ''], [t('सार्ने रकम', 'Transfer amount'), money(amount), '']];
    if (valid) rows.push([t('सारेपछि निकाल्ने खातामा बाँकी', 'Source balance after transfer'), money(round(f.balance - amount)), 'after'], [t('सारेपछि राख्ने खातामा जम्मा', 'Destination balance after transfer'), money(round(to.balance + amount)), 'after']);
    $('orSummary').innerHTML = '<h3>' + t('स्थानान्तरणको हिसाब', 'Transfer summary') + '</h3><dl>' + rows.map(([l, n, c]) => '<div class="' + c + '"><dt>' + esc(l) + '</dt><dd>' + n + '</dd></div>').join('') + '</dl>'
        + (f && to && f === to ? '<p class="attention">' + t('निकाल्ने र राख्ने खाता फरक छान्नुहोस्।', 'Choose different source and destination accounts.') + '</p>' : '')
        + (valid && isCash(f) && f.balance < amount ? '<p class="attention">' + t('नगद मौज्दात अपुग छ। सुरक्षित गर्न मिल्दैन।', 'Insufficient cash. This transfer cannot be posted.') + '</p>' : '')
        + '<p class="field-hint">' + t('आफ्नै खाताबीच रकम सर्छ; आम्दानी वा खर्च बढ्दैन।', 'Money moves between your own accounts; income and expense do not increase.') + '</p>';
}
let editingDraft = null;
function snapshot() { return $('entryForm') ? {date: dates.date.get(), amount: $('amount').value, from: $('from').value, to: $('to').value, reference: $('reference').value, narration: $('narration').value, voucher: $('voucherId').value} : null; }
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('voucherId').value = ''; files = []; editingDraft = null; $('formErrors').textContent = ''; $('review').hidden = true;
    dates.date.set(today()); paintForm();
    const cash = DATA.accounts.find(a => a.general && isCash(a)), bank = DATA.accounts.find(a => !isCash(a));
    if (cash) $('from').value = cash.id; if (bank) $('to').value = bank.id; refresh($('from')); refresh($('to')); summary();
}
function check(draft) {
    const errors = [], f = byId($('from').value), to = byId($('to').value), amount = Number($('amount').value), d = dates.date.get();
    if (!draft) {
        if (!d) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.')); else if (d > today()) errors.push(t('भविष्यको स्थानान्तरण मस्यौदामा राख्नुहोस्। भइसकेको कारोबार मात्र सुरक्षित गर्नुहोस्।', 'Keep future transfers as drafts. Post only completed transfers.'));
        if (!f || !to) errors.push(t('दुवै खाता छान्नुहोस्।', 'Choose both accounts.'));
        else if (f === to) errors.push(t('निकाल्ने र राख्ने खाता फरक छान्नुहोस्।', 'Choose different source and destination accounts.'));
        else if ([f, to].some(a => a.owner && !a.owner.complete)) errors.push(t('वास्तविक विवरणसहितको बैंक खाता छान्नुहोस्।', 'Select a bank account with its actual bank details.'));
        if (!(amount > 0)) errors.push(t('रकम राख्नुहोस्।', 'Enter the amount.')); else if (f && isCash(f) && amount > f.balance + 0.001) errors.push(t('नगद मौज्दात अपुग छ: रु. ', 'Insufficient cash: Rs. ') + money(f.balance));
    }
    if (files.length + (editingDraft?.files?.length || 0) > MAX_FILES) errors.push(t('१० वटासम्म फाइल मात्र।', 'Up to 10 files only.'));
    if (files.some(x => x.size > MAX_EACH)) errors.push(t('प्रत्येक फाइल ५ MB भित्र राख्नुहोस्।', 'Each file must be within 5 MB.'));
    if (files.reduce((n, x) => n + x.size, 0) > MAX_ALL) errors.push(t('जम्मा १२ MB भित्र राख्नुहोस्।', 'Keep the files within 12 MB in total.'));
    if (files.some(x => !['image/jpeg', 'image/png', 'image/webp', 'application/pdf'].includes(x.type))) errors.push(t('JPG, PNG, WEBP वा PDF मात्र।', 'JPG, PNG, WEBP or PDF only.'));
    $('formErrors').innerHTML = errors.map(e => '<div>• ' + esc(e) + '</div>').join('');
    return !errors.length;
}
function review() {
    const f = byId($('from').value), to = byId($('to').value), seen = JSON.stringify(snapshot());
    $('review').hidden = false;
    $('review').innerHTML = '<h3>' + t('विवरण पुष्टि गर्नुहोस्', 'Review transfer') + '</h3><p>' + esc(accName(f)) + ' → ' + esc(accName(to)) + '</p><p>' + esc($('number').value) + ' · ' + esc(dateLabel(dates.date.get())) + ' · ' + t('रु. ', 'Rs. ') + money($('amount').value) + ($('reference').value ? ' · ' + esc($('reference').value) : '') + '</p>'
        + '<p class="field-hint">' + t('सुरक्षित गरेपछि सच्याउन उल्ट्याउनुपर्छ।', 'Once saved, a correction needs a reversal.') + '</p><div class="acts"><button type="button" id="reviewBack">' + t('सच्याउनुहोस्', 'Go back') + '</button><button type="button" class="primary" id="reviewAccept">' + t('पुष्टि गरी सुरक्षित गर्नुहोस्', 'Confirm and save') + '</button></div>';
    $('reviewBack').onclick = () => { $('review').hidden = true; $('amount').focus(); };
    $('reviewAccept').onclick = () => {
        if (JSON.stringify(snapshot()) !== seen || !check(false)) { if (!$('formErrors').textContent) $('formErrors').innerHTML = '<div>• ' + t('विवरण बदलिएको छ। फेरि जाँच्नुहोस्।', 'Details changed. Review again.') + '</div>'; $('review').hidden = true; return; }
        $('draftFlag').value = '0'; $('reviewAccept').disabled = true; $('entryForm').submit();
    };
    $('review').scrollIntoView({block: 'nearest', behavior: 'smooth'});
}
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('entryForm').addEventListener('input', () => { $('review').hidden = true; summary(); });
    $('entryForm').addEventListener('change', () => { $('review').hidden = true; summary(); });
    $('files').onchange = () => { files = files.concat([...$('files').files]); paintFiles(); check(true); };
    $('filesInfo').onclick = e => { const b = e.target.closest('[data-drop]'); if (b) { files.splice(Number(b.dataset.drop), 1); paintFiles(); } };
    $('clearBtn').onclick = () => {
        $('clearTitle').textContent = t('फाराम खाली गर्ने?', 'Clear the form?'); $('clearText').textContent = t('सुरक्षित नगरेको विवरण हट्छ।', 'Unsaved form details will be cleared.');
        $('clearNo').textContent = t('राखिराख्नुहोस्', 'Keep editing'); $('clearYes').textContent = t('खाली गर्नुहोस्', 'Clear form'); $('clearDialog').showModal();
    };
    $('clearNo').onclick = () => $('clearDialog').close();
    $('clearYes').onclick = () => { $('clearDialog').close(); resetForm(); };
    $('draftBtn').onclick = () => { if (!check(true)) return; $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => { if (check(false)) review(); };
}

/* ---------- Reconciliation: tick what the statement shows ---------- */
let recon = null;
function banks() { return DATA.accounts.filter(a => !isCash(a)); }
function paintRecon() {
    $('recTitle').textContent = t('बैंक हिसाब मिलान', 'Bank reconciliation');
    $('recHelp').textContent = t('बैंक विवरणसँग मिलेका कारोबार छान्नुहोस् र अन्तिम मौज्दात मिलाउनुहोस्।', 'Match transactions against the bank statement and confirm its closing balance.');
    if ($('recForm')) {
        $('lRecAccount').textContent = t('बैंक खाता *', 'Bank account *'); $('lRecDate').textContent = t('बैंक विवरणको मिति *', 'Statement date *'); $('lRecBalance').textContent = t('बैंक विवरणको मौज्दात (रु.) *', 'Statement balance (Rs.) *'); $('lRecNote').textContent = t('टिप्पणी', 'Note');
        const v = $('recAccount').value || (DATA.old && DATA.old.account) || ''; $('recAccount').innerHTML = banks().map(a => '<option value="' + a.id + '">' + esc(accName(a)) + '</option>').join(''); if (v) $('recAccount').value = v;
        if (!dates.rec.get()) dates.rec.set(DATA.old?.statement_date || today());
        $('recLoad').textContent = t('कारोबार देखाउनुहोस्', 'Show transactions'); $('recSave').textContent = t('मिलान सुरक्षित गर्नुहोस्', 'Save reconciliation');
        if (recon) paintReconLines();
    }
    $('recHistory').innerHTML = DATA.reconciliations.length ? '<table class="led"><thead><tr><th>' + t('खाता', 'Account') + '</th><th>' + t('मिति', 'Date') + '</th><th class="n">' + t('बैंक विवरण', 'Statement') + '</th><th class="n">' + t('मिलान भएको', 'Matched') + '</th><th class="n">' + t('किताबी', 'Books') + '</th><th>' + t('टिप्पणी', 'Note') + '</th></tr></thead><tbody>'
        + DATA.reconciliations.map(r => '<tr><td>' + esc(nameOf(r.accountId) || r.account) + '</td><td>' + esc(dateLabel(r.date)) + '</td><td class="n">' + money(r.statement) + '</td><td class="n">' + (r.cleared === null ? '—' : money(r.cleared)) + '</td><td class="n">' + money(r.book) + '</td><td>' + esc([r.keys.length ? r.keys.length + ' ' + t('कारोबार मिलेको', 'matched') : '', r.note, r.by].filter(Boolean).join(' · ')) + '</td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('मिलान इतिहास छैन।', 'No reconciliations yet.') + '</p>';
}
function clearedBefore(accountId) { return new Set(DATA.reconciliations.filter(r => String(r.accountId) === String(accountId)).flatMap(r => r.keys)); }
function loadRecon() {
    const a = byId($('recAccount').value), d = dates.rec.get(), s = $('recBalance').value;
    $('recErrors').textContent = '';
    if (!a || !d || s === '') { $('recErrors').innerHTML = '<div>• ' + t('खाता, मिति र बैंक विवरणको मौज्दात राख्नुहोस्।', 'Enter the account, date and statement balance.') + '</div>'; return; }
    const before = clearedBefore(a.id), lines = a.lines.filter(l => l.date && l.date <= d).slice().reverse();
    recon = {account: a, date: d, statement: Number(s), lines, ids: new Set(lines.filter(l => before.has(l.key) || (DATA.old?.cleared || []).includes(l.key)).map(l => l.key))};
    paintReconLines();
}
function paintReconLines() {
    const r = recon;
    $('recLines').innerHTML = r.lines.length ? '<table class="led"><thead><tr><th>' + t('मिलेको', 'Matched') + '</th><th>' + t('मिति', 'Date') + '</th><th>' + t('विवरण', 'Particulars') + '</th><th class="n">' + t('रकम', 'Amount') + '</th></tr></thead><tbody>'
        + r.lines.map(l => '<tr><td><input type="checkbox" name="cleared[]" value="' + esc(l.key) + '" data-match="' + esc(l.key) + '"' + (r.ids.has(l.key) ? ' checked' : '') + '></td><td>' + esc(dateLabel(l.date)) + '</td><td>' + esc(l.label) + '<small>' + esc(l.group) + '</small></td><td class="n">' + money(l.debit - l.credit) + '</td></tr>').join('') + '</tbody></table>'
        : '<p class="field-hint">' + t('यो मितिसम्म कारोबार छैन।', 'No transactions up to this date.') + '</p>';
    reconResult();
}
function reconResult() {
    const r = recon; if (!r) return;
    const book = r.lines.length ? r.lines[r.lines.length - 1].balance : r.account.opening, opening = r.account.opening + r.account.lines.filter(l => !l.date).reduce((n, l) => n + l.debit - l.credit, 0);
    const cleared = round(opening + r.lines.filter(l => r.ids.has(l.key)).reduce((n, l) => n + l.debit - l.credit, 0)), diff = round(r.statement - cleared);
    r.difference = diff;
    $('recResult').innerHTML = [[t('किताबी मौज्दात', 'Book balance'), book, ''], [t('मिलान भएको मौज्दात', 'Matched balance'), cleared, ''], [t('मिलाउन बाँकी प्रभाव', 'Unmatched net effect'), round(book - cleared), ''], [t('फरक', 'Difference'), diff, Math.abs(diff) < 0.005 ? 'ok' : 'off']]
        .map(([l, v, c]) => '<div><small>' + esc(l) + '</small><strong class="' + c + '">' + money(v) + '</strong></div>').join('');
}
if ($('recForm')) {
    $('recLoad').onclick = loadRecon;
    const reset = () => { recon = null; $('recLines').innerHTML = ''; $('recResult').innerHTML = ''; };
    $('recAccount').onchange = reset; $('recBalance').oninput = () => { if (recon) { recon.statement = Number($('recBalance').value); reconResult(); } }; $('recDate').onchange = reset;
    $('recLines').onchange = e => { const k = e.target.dataset.match; if (!k) return; e.target.checked ? recon.ids.add(k) : recon.ids.delete(k); reconResult(); };
    $('recSave').onclick = () => {
        const fail = (n, en) => { $('recErrors').innerHTML = '<div>• ' + esc(t(n, en)) + '</div>'; };
        if (!recon) return fail('पहिले कारोबार देखाएर जाँच्नुहोस्।', 'Load and review transactions first.');
        reconResult();
        if (Math.abs(recon.difference) > 0.005) return fail('फरक शून्य भएपछि मात्र सुरक्षित गर्नुहोस्।', 'Resolve the difference before saving.');
        $('recForm').submit();
    };
}

/* ---------- Records: every account's movements ---------- */
const F = {q: '', account: '', state: '', period: '', from: '', to: ''};
const transferByUrl = Object.fromEntries(DATA.transfers.map(v => [v.show, v]));
function allRows() {
    // Posted lines of each account; a transfer shows once in "all accounts", per side for one account.
    const out = [], one = F.account ? byId(F.account) : null, seen = {};
    let pos = 0;
    // Lines come newest first; pos counts down so oldest-first order is kept within a day.
    for (const a of (one ? [one] : DATA.accounts)) for (const [i, l] of a.lines.entries()) {
        pos = a.lines.length - i;
        const v = l.transfer ? transferByUrl[l.url] : null;
        if (l.transfer && !one) {
            if (seen[l.url]) continue; seen[l.url] = 1;
            out.push({date: l.date, label: v ? v.number : l.label, sub: v ? (v.from || '') + ' → ' + (v.to || '') : l.label, url: l.url, voucher: v, account: '', in: 0, out: 0, transfer: v ? v.amount : Math.abs(l.debit - l.credit), net: 0, seq: pos, status: v ? v.status : 'posted'});
            continue;
        }
        out.push({date: l.date, label: v ? v.number : l.label, sub: l.group + (v ? ' · ' + (v.from || '') + ' → ' + (v.to || '') : ''), url: l.url, voucher: v, account: accName(a), in: l.transfer ? 0 : l.debit, out: l.transfer ? 0 : l.credit, transfer: l.transfer ? round(l.debit - l.credit) : 0, net: l.debit - l.credit, balance: one ? l.balance : null, seq: pos, status: v ? v.status : 'posted'});
    }
    // Running balance across all accounts, oldest first, from their openings.
    if (!one) {
        let run = DATA.accounts.reduce((n, a) => n + a.opening, 0);
        out.slice().sort((x, y) => (x.date || '').localeCompare(y.date || '') || x.seq - y.seq).forEach((r, i) => { run = round(run + r.net); r.balance = run; r.seq = i; });
    }
    // Drafts move nothing: listed without a balance.
    for (const v of DATA.transfers.filter(v => v.status === 'draft' && (!one || [String(v.fromId), String(v.toId)].includes(String(one.id)))))
        out.push({date: v.date, label: v.number, sub: (v.from || '—') + ' → ' + (v.to || '—'), voucher: v, account: '', in: 0, out: 0, transfer: v.amount, net: 0, balance: null, seq: 1e9, status: 'draft'});
    return out.sort((x, y) => (y.date || '').localeCompare(x.date || '') || (y.seq || 0) - (x.seq || 0));
}
function inPeriod(d) { if (!F.period) return true; if (F.period === 'today') return d === today(); if (F.period === 'month') return (d || '').slice(0, 7) === today().slice(0, 7); return (!F.from || d >= F.from) && (!F.to || d <= F.to); }
function filtered() { return allRows().filter(r => NCSearch.match([r.label, r.sub, r.account, r.voucher?.reference, r.voucher?.narration].join(' '), F.q) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
const recHeads = () => [t('नम्बर / विवरण', 'Number / particulars'), t('मिति', 'Date'), t('खाता', 'Account'), t('आएको', 'In'), t('गएको', 'Out'), t('स्थानान्तरण', 'Transfer'), t('मौज्दात', 'Balance'), t('अवस्था', 'Status')];
const stateLabel = s => t(...(STATE[s] || STATE.posted));
function paintRecords() {
    const title = F.account ? nameOf(F.account) + ' · ' + t('अभिलेख', 'Records') : t('सबै खाताको अभिलेख', 'All-account records');
    $('recordsTitle').textContent = t('नगद / बैंक अभिलेख', 'Cash / bank records') + ' — ' + title;
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नम्बर, खाता वा विवरण', 'Number, account or description');
    $('fAccountLabel').textContent = t('खाता', 'Account'); $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const fill = (el, list, v) => { el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fAccount'), [['', t('सबै खाता', 'All accounts')], ...DATA.accounts.map(a => [String(a.id), accName(a)])], F.account);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, stateLabel(k)])], F.state);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All periods')], ['today', t('आज', 'Today')], ['month', t('यो महिना', 'This month')], ['custom', t('मिति छान्नुहोस्', 'Custom dates')]], F.period);
    $('fFromWrap').hidden = $('fToWrap').hidden = F.period !== 'custom';
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('previewList').textContent = t('फिल्टर अनुसार प्रिभ्यु', 'Preview filtered list');
    const chips = [['q', F.q ? t('खोजी: ', 'Search: ') + F.q : ''], ['account', F.account ? nameOf(F.account) : ''], ['state', F.state ? stateLabel(F.state) : ''], ['period', F.period ? $('fPeriod').selectedOptions[0]?.textContent : '']].filter(([, v]) => v);
    $('chips').innerHTML = chips.map(([k, v]) => '<button type="button" data-chip="' + k + '">' + esc(v) + ' ×</button>').join('') + (chips.length ? '<button type="button" data-chip="all">' + t('सबै हटाउनुहोस्', 'Clear all') + '</button>' : '');
    const list = filtered(), posted = list.filter(r => r.status !== 'draft');
    $('totals').innerHTML = [[t('अभिलेख', 'Records'), list.length], [t('आएको', 'In'), money(posted.reduce((n, r) => n + r.in, 0))], [t('गएको', 'Out'), money(posted.reduce((n, r) => n + r.out, 0))], [t('स्थानान्तरण', 'Transfers'), money(posted.reduce((n, r) => n + Math.abs(r.transfer), 0))]]
        .map(([l, v]) => '<div><small>' + esc(l) + '</small><strong>' + esc(v) + '</strong></div>').join('');
    const h = recHeads();
    $('results').innerHTML = list.length ? '<table class="led"><thead><tr>' + h.map((x, i) => '<th class="' + (i >= 3 && i <= 6 ? 'n' : '') + '">' + esc(x) + '</th>').join('') + '<th></th></tr></thead><tbody>' + list.map((r, i) => '<tr>'
        + '<td data-l="' + esc(h[0]) + '"><span>' + esc(r.label) + '<small>' + esc(r.sub) + '</small></span></td><td data-l="' + esc(h[1]) + '">' + esc(dateLabel(r.date)) + '</td><td data-l="' + esc(h[2]) + '">' + esc(r.account || '—') + '</td>'
        + '<td class="n" data-l="' + esc(h[3]) + '">' + (r.in ? money(r.in) : '') + '</td><td class="n" data-l="' + esc(h[4]) + '">' + (r.out ? money(r.out) : '') + '</td><td class="n" data-l="' + esc(h[5]) + '">' + (r.transfer ? money(r.transfer) : '') + '</td><td class="n" data-l="' + esc(h[6]) + '">' + (r.balance === null || r.balance === undefined ? '—' : money(r.balance)) + '</td>'
        + '<td data-l="' + esc(h[7]) + '">' + esc(stateLabel(r.status)) + '</td><td>' + (r.voucher ? '<button type="button" class="link-btn" data-view="' + r.voucher.id + '">' + t('हेर्नुहोस्', 'View') + '</button>' : r.url ? '<a class="link-btn" href="' + esc(r.url) + '">' + t('हेर्नुहोस्', 'View') + '</a>' : '') + '</td></tr>').join('') + '</tbody></table>'
        : '<p>' + t('मिल्ने अभिलेख छैन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.transfers.find(r => String(r.id) === b.dataset.view)); };
$('chips').onclick = e => { const k = e.target.closest('[data-chip]')?.dataset.chip; if (!k) return; if (k === 'all') { $('fClear').click(); return; } F[k] = ''; if (k === 'q') $('fq').value = ''; if (k === 'period') F.from = F.to = ''; paintRecords(); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fAccount', 'account'], ['fState', 'state'], ['fPeriod', 'period'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
const rows = () => filtered().map(r => [r.label, r.date, r.account || '', r.in || '', r.out || '', r.transfer || '', r.balance ?? '', stateLabel(r.status), r.sub]);
$('csv').onclick = () => { const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"'; const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [[...recHeads(), t('विवरण', 'Particulars')], ...rows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'cash-bank-' + today() + '.csv'; a.click(); };
function printHTML(title, body) { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}</style>' + body); w.document.close(); setTimeout(() => w.print(), 300); }
function listHTML() { return '<h2>' + esc($('recordsTitle').textContent) + '</h2><p>' + esc(t('मिति: ', 'Date: ') + dateLabel(today())) + '</p><table><thead><tr>' + recHeads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.slice(0, 8).map((v, i) => '<td>' + esc(i >= 3 && i <= 6 && v !== '' ? money(v) : i === 1 ? dateLabel(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>'; }
// A4 preview of what the filters show (shared NCPreview: zoom, fit, print).
const pageHTML = (title, body) => '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}</style></head><body>' + body + '</body></html>';
$('previewList').onclick = () => window.NCPreview ? NCPreview.open(null, pageHTML($('recordsTitle').textContent, rows().length ? listHTML() : '<p>' + t('मिल्ने अभिलेख छैन।', 'No matching records.') + '</p>')) : printHTML($('recordsTitle').textContent, listHTML());

/* ---------- Change history ---------- */
const ACT = {created: ['थपियो', 'Added'], updated: ['परिवर्तन', 'Changed'], deleted: ['हटाइयो', 'Removed']};
function historyHTML(list) { return list.length ? '<table class="led"><tbody>' + list.map(h => '<tr><td>' + esc(h.at) + '</td><td>' + esc(t(...(ACT[h.action] || [h.action, h.action]))) + ' · ' + esc(h.label) + (h.changes ? '<small>' + esc(Object.entries(h.changes).map(([k, [a, b]]) => k + ': ' + (a ?? '—') + ' → ' + (b ?? '—')).join(' · ')) + '</small>' : '') + '</td><td>' + esc(h.by || '') + '</td></tr>').join('') + '</tbody></table>' : '<p class="field-hint">' + t('परिवर्तन छैन।', 'No changes.') + '</p>'; }
function paintHistory() { $('historyTitle').textContent = t('परिवर्तनको इतिहास · ', 'Change history · ') + DATA.history.length; $('historyList').innerHTML = historyHTML(DATA.history); }

/* ---------- A transfer: view, print, reverse, open a draft ---------- */
function view(r) {
    const list = [[t('मिति', 'Date'), dateLabel(r.date)], [t('कहाँबाट', 'From'), r.from], [t('कहाँ', 'To'), r.to], [t('रकम', 'Amount'), t('रु. ', 'Rs. ') + money(r.amount)], [t('सन्दर्भ', 'Reference'), r.reference], [t('विवरण', 'Description'), r.narration], [t('अवस्था', 'Status'), stateLabel(r.status)], [t('उल्ट्याइएको मूल अभिलेख', 'Reverses'), r.reversalOf], [t('उल्ट्याउनुको कारण', 'Reversal reason'), r.reason ? r.reason + (r.reversedBy ? ' · ' + r.reversedBy : '') : ''], [t('तयार गर्ने', 'Prepared by'), [r.by, r.createdAt].filter(Boolean).join(' · ')]];
    const hist = DATA.history.filter(h => h.id === 'Voucher:' + r.id);
    $('viewContent').innerHTML = '<h2 style="color:#741128">' + esc(t('रकम स्थानान्तरण', 'Transfer') + ' · ' + r.number) + '</h2><dl>' + list.filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>'
        + (r.files.length ? '<p>' + r.files.map(f => '<a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join('<br>') + '</p>' : '')
        + '<details><summary>' + t('परिवर्तनको इतिहास · ', 'Change history · ') + hist.length + '</summary>' + historyHTML(hist) + '</details>';
    const acts = [['print', t('प्रिन्ट', 'Print')], ...(r.status === 'draft' && DATA.can.create ? [['open', t('खोलेर पूरा गर्नुहोस्', 'Open and finish')], ['delete', t('मस्यौदा हटाउनुहोस्', 'Delete draft')]] : []), ...(r.reverse && DATA.can.delete ? [['reverse', t('उल्ट्याउनुहोस्', 'Reverse')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = acts.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('');
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') window.NCPreview ? NCPreview.open(null, pageHTML(r.number, $('viewContent').innerHTML)) : printHTML(r.number, $('viewContent').innerHTML);
        if (k === 'reverse') { $('reverseForm').hidden = false; $('reverseForm').action = r.reverse; $('viewActions').hidden = true; $('reason').focus(); }
        if (k === 'delete') { $('clearTitle').textContent = t('यो मस्यौदा हटाउने?', 'Delete this draft?'); $('clearText').textContent = r.number; $('clearNo').textContent = t('रद्द', 'Cancel'); $('clearYes').textContent = t('हटाउनुहोस्', 'Delete'); $('viewDialog').close(); $('clearDialog').showModal(); $('clearYes').onclick = () => { const f = document.createElement('form'); f.method = 'POST'; f.action = r.destroy; f.innerHTML = '<input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">'; document.body.append(f); f.submit(); }; }
        if (k === 'open') { $('viewDialog').close(); openDraft(r); }
    };
    $('lReason').textContent = t('उल्ट्याउनुको कारण *', 'Reason for reversal *'); $('cancelReverse').textContent = t('रद्द', 'Cancel'); $('confirmReverse').textContent = t('उल्ट्याउने पुष्टि गर्नुहोस्', 'Confirm reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
function openDraft(r) {
    resetForm(); $('entryForm').hidden = false; $('voucherId').value = r.id; editingDraft = r; $('number').value = r.number;
    dates.date.set(r.date || today()); if (r.fromId) $('from').value = r.fromId; if (r.toId) $('to').value = r.toId; refresh($('from')); refresh($('to'));
    $('amount').value = r.amount || ''; $('reference').value = r.reference || ''; $('narration').value = r.narration || ''; paintFiles(); summary();
    $('entryForm').scrollIntoView({behavior: 'smooth'});
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };

function render() { document.documentElement.lang = lang; paintTop(); paintExtras(); paintForm(); paintRecon(); paintRecords(); paintHistory(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
resetForm();
render();
const params = new URLSearchParams(location.search);
let kept = null; try { kept = JSON.parse(sessionStorage.getItem('nccash-form') || 'null'); sessionStorage.removeItem('nccash-form'); } catch (e) {}
if ($('entryForm') && DATA.old && DATA.old.from !== undefined) {
    $('entryForm').hidden = false; for (const k of ['amount', 'from', 'to', 'reference', 'narration']) if (DATA.old[k]) $(k).value = DATA.old[k];
    if (DATA.old.date) dates.date.set(DATA.old.date); if (DATA.old.voucher_id) $('voucherId').value = DATA.old.voucher_id; refresh($('from')); refresh($('to')); summary();
} else if ($('entryForm') && kept && params.get('transfer')) {
    // Back from adding an account: the transfer as it was typed.
    $('entryForm').hidden = false; for (const k of ['amount', 'from', 'to', 'reference', 'narration']) if (kept[k]) $(k).value = kept[k];
    if (kept.date) dates.date.set(kept.date); if (kept.voucher) $('voucherId').value = kept.voucher; refresh($('from')); refresh($('to')); summary();
}
if ($('recForm') && DATA.old && DATA.old.statement_balance !== undefined) loadRecon();
})();
</script>
@endpush
