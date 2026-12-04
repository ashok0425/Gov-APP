@extends('layout.master')
{{--
    भौचर (Vouchers), as in the Nepal Connect reference: today's figures,
    "+ new voucher" — pick receipt / payment / journal / transfer, read what
    belongs here and what does not, then 1. the number, date and party,
    2. where the money came from / went and why, and how much (the debit and
    credit are made from these; only a journal is written line by line),
    3. the description and documents, with a decision or agreement linked if
    needed — kept as a draft or reviewed and saved. Below: open advances and
    deposits (settled on their own page), the records (posted, drafts,
    reversed, cancelled) with view, signatures, print and reversal by reason,
    and the change history.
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
.ncvch .purpose{display:grid;grid-template-columns:1fr 1fr;gap:6px 14px;background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px 14px;margin:0 0 12px}
.ncvch .purpose h3{font-size:15px;color:#741128;margin:0 0 4px}.ncvch .purpose p{font-size:14px;margin:0;color:#48313a}
.ncvch .purpose .dup{grid-column:1/-1;background:#fff8ec;border-radius:8px;padding:6px 10px;color:#7a4b00}
.ncvch .step{display:flex;gap:9px;align-items:center;color:#741128;font-size:17px;margin:16px 0 10px}
.ncvch .step span{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#741128;color:#fff;font-size:14px}
.ncvch .note{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:13px;color:#581e2b;margin:6px 0}
.ncvch .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:6px}
.ncvch .rdate select{width:auto;min-width:70px}.ncvch .rdate .dp-clear{min-width:38px;padding:4px}
.ncvch .pick{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:6px;align-items:start}
.ncvch .linkbtn{border:1px dashed #b98a9a;background:#fff;color:#741128;border-radius:8px;padding:6px 10px;white-space:nowrap}
.ncvch .lines .row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr) minmax(0,1fr) 38px;gap:8px;margin-bottom:8px;align-items:center}
.ncvch .lines .head{font-size:13px;font-weight:700;color:#581e2b}
.ncvch .lines .row button{padding:4px;min-height:38px}
.ncvch .totals{background:#fffbfc;border:1px solid #eadde3;border-radius:9px;padding:8px 12px;font-size:15px}
.ncvch .totals .bad{color:#962938;font-weight:700}.ncvch .totals .ok{color:#287650;font-weight:700}
.ncvch details.fold{border:1px solid #eadde3;border-radius:10px;padding:8px 12px;margin:12px 0;background:#fff}
.ncvch details.fold>summary{cursor:pointer;color:#741128;font-weight:700}
.ncvch table.auto{width:100%;border-collapse:collapse;font-size:14px;margin:8px 0}.ncvch table.auto th,.ncvch table.auto td{border-bottom:1px solid #eadde3;padding:5px 8px;text-align:left}.ncvch table.auto .n{text-align:right}
.ncvch .review{background:#fff8ec;border:1px solid #f0d9b5;border-radius:10px;padding:10px 14px;margin-top:12px}
.ncvch .review h3{color:#741128;font-size:17px;margin:0 0 8px}
.ncvch .review dl{display:grid;grid-template-columns:34% 1fr;gap:4px 12px;margin:0}.ncvch .review dt{color:#741128;font-weight:600}.ncvch .review dd{margin:0}
.ncvch .review .amt{font-size:18px;font-weight:800;color:#741128}
.ncvch .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.ncvch .two{display:grid;grid-template-columns:1fr 1fr;gap:7px;margin-top:12px}
.ncvch .three button,.ncvch .two button{width:100%}
.ncvch .field-errors{background:#fff0f1;border:1px solid #efc2c8;border-left:4px solid #962938;color:#962938;border-radius:8px;padding:10px 12px;margin:10px 0;font-size:14px}
.ncvch .field-errors ul{margin:6px 0 0;padding-left:18px}.ncvch .field-errors li button{border:0;background:none;color:#962938;text-decoration:underline;padding:2px 0;min-height:0;text-align:left}
.ncvch .attention,.ncvch .attention+.select2 .select2-selection{border-color:#962938!important;box-shadow:0 0 0 2px #f3c4cb}
.ncvch .adv{border-top:1px solid #eadde3;padding:7px 0;display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:14px}
.ncvch details.audit{margin:14px 0}.ncvch .hist,.ncvch-dlg .hist{border-top:1px solid #eadde3;padding:6px 0;font-size:13px}
.ncvch-dlg{width:min(96vw,720px)}
.ncvch-dlg table{width:100%;border-collapse:collapse;font-size:14px}.ncvch-dlg th,.ncvch-dlg td{border-bottom:1px solid #eadde3;padding:6px 8px;text-align:left}.ncvch-dlg .n{text-align:right}
.ncvch-dlg dl{display:grid;grid-template-columns:34% 1fr;gap:4px 12px}.ncvch-dlg dt{color:#741128;font-weight:600}.ncvch-dlg dd{margin:0}
.ncvch-dlg label{display:block;font-weight:600;margin:8px 0 4px}.ncvch-dlg input,.ncvch-dlg select,.ncvch-dlg textarea{width:100%}
.ncvch-dlg details{margin:10px 0}.ncvch-dlg details label{display:inline-flex;gap:6px;align-items:center;font-weight:400;margin-right:14px}.ncvch-dlg details label input{width:auto}
.ncvch-dlg .signs{display:flex;justify-content:space-between;gap:12px;margin-top:40px;font-size:13px}.ncvch-dlg .signs span{flex:1;border-top:1px solid #999;text-align:center;padding-top:4px}
@media(max-width:700px){.ncvch .types{grid-template-columns:1fr 1fr}.ncvch .purpose{grid-template-columns:1fr}.ncvch .lines .row{grid-template-columns:1fr 1fr 38px}.ncvch .lines .row .acc{grid-column:1/-1}.ncvch .lines .head{display:none}}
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
            <form id="entryForm" method="POST" action="{{ route('accounts.vouchers.store') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="type" id="typeField" value="receipt">
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <input type="hidden" name="voucher_id" id="voucherId">
                <section class="bcard customer-section">
                    <div class="section-identity"><h2 id="formTitle"></h2></div>
                    <div class="types" id="types"></div>
                    <aside class="purpose" id="purpose" aria-live="polite"></aside>

                    <h2 class="step"><span>1</span><b id="s1"></b></h2>
                    <div class="fields">
                        <div><label id="lNumber" for="number"></label><input id="number" readonly></div>
                        <div><label id="lDate" for="dateAd"></label>
                            <div class="rdate" data-date="date" id="dateBox"><input type="date" class="dp-ad" id="dateAd"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><select class="dp-mode" data-no-search aria-label="AD / BS"><option value="AD"></option><option value="BS"></option></select><button type="button" class="dp-clear" aria-label="Clear">×</button><input type="hidden" name="date" class="dp-value" id="date"></div>
                        </div>
                        <div><label for="party" id="lParty"></label>
                            <div class="pick"><select id="party" name="party_id"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select>
                                @if (count($partyTypes))<button type="button" class="linkbtn" id="newParty"></button>@endif</div>
                        </div>
                    </div>

                    <h2 class="step"><span>2</span><b id="s2"></b></h2>
                    <div id="simple">
                        <div class="fields">
                            <div><label for="money" id="lMoney"></label><select id="money" name="money_account"></select>
                                <p class="field-hint" id="moneyNote"></p><p class="note" id="moneyEmpty" hidden></p></div>
                            <div><label for="other" id="lOther"></label>
                                <div class="pick"><select id="other" name="other_account"></select>@if ($can['accounts'])<button type="button" class="linkbtn" id="newAccount"></button>@endif</div>
                                <p class="field-hint" id="otherHint"></p></div>
                            <div><label for="amount" id="lAmount"></label><input type="number" min="0.01" step="0.01" id="amount" name="amount" inputmode="decimal"><small class="field-hint" id="amountHint"></small></div>
                        </div>
                        <details class="fold" id="autoFold"><summary id="autoTitle"></summary><p class="note" id="meaning1"></p><div id="autoLines"></div><p class="field-hint" id="autoNote"></p></details>
                    </div>
                    <div id="journal" hidden>
                        <details class="fold" open><summary id="linesTitle"></summary>
                            <p class="note" id="meaning2"></p>
                            <div class="lines">
                                <div class="row head"><span id="hAccount"></span><span id="hDebit"></span><span id="hCredit"></span><span></span></div>
                                <div id="lines"></div>
                                <button type="button" id="addLine"></button>
                                @if ($can['accounts'])<button type="button" class="linkbtn" style="margin-left:8px" id="newAccount2"></button>@endif
                            </div>
                            <div class="totals" id="totals" style="margin-top:10px"></div>
                        </details>
                    </div>

                    <h2 class="step"><span>3</span><b id="s3"></b></h2>
                    <div class="fields">
                        <div><label for="reference" id="lReference"></label><input id="reference" name="reference" maxlength="100" autocomplete="off"></div>
                        <div><label for="files" id="lFiles"></label><input type="file" id="files" name="files[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf"><small class="field-hint" id="keptFiles"></small></div>
                        <div style="grid-column:1/-1"><label for="narration" id="lNote"></label><textarea id="narration" name="narration" rows="2" maxlength="255"></textarea></div>
                    </div>

                    <details class="fold" id="linkFold"><summary id="linkTitle"></summary>
                        <div class="fields">
                            <div><label for="minute" id="lMinute"></label><div class="pick"><select id="minute" name="minute_id"><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}">{{ $d['label'] }}{{ $d['date'] ? ' · '.$d['date'] : '' }}</option>@endforeach</select><button type="button" class="linkbtn" id="viewMinute"></button></div></div>
                            <div><label for="agreement" id="lAgreement"></label><div class="pick"><select id="agreement" name="agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}{{ $a['date'] ? ' · '.$a['date'] : '' }}</option>@endforeach</select><button type="button" class="linkbtn" id="viewAgreement"></button></div></div>
                            <div style="grid-column:1/-1"><label for="referenceNote" id="lRefNote"></label><textarea id="referenceNote" name="reference_note" rows="2" maxlength="500"></textarea></div>
                        </div>
                        <p class="field-hint" id="linkHint"></p>
                    </details>

                    <div class="field-errors" id="fieldErrors" role="alert" tabindex="-1" hidden></div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="review" id="review" hidden></div>
                    <div class="three" id="mainButtons"><button type="button" id="clearBtn"></button><button type="button" id="draftBtn"></button><button type="button" class="primary" id="postBtn"></button></div>
                    <div class="two" id="reviewButtons" hidden><button type="button" id="backBtn"></button><button type="button" class="primary" id="saveBtn"></button></div>
                </section>
            </form>
        @endif

        @if ($advances !== null)
            <details class="fold bcard" id="advFold"><summary id="advTitle"></summary><div id="advBody"></div></details>
        @endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fTypeLabel"></span><select id="fType" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="printList"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>

        <details class="fold bcard audit" id="audit"><summary id="auditTitle"></summary><div id="auditBody"></div></details>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg ncvch-dlg">
    <div id="viewContent"></div>
    <details id="signSettings"><summary id="signTitle"></summary><div id="signBoxes"></div></details>
    <details id="viewHistory"><summary id="viewHistoryTitle"></summary><div id="viewHistoryBody"></div></details>
    <form id="reverseForm" method="POST" hidden>
        @csrf
        <p class="note" id="reverseHint"></p>
        <label for="reason" id="lReason"></label><textarea id="reason" name="reason" rows="2" maxlength="255" required style="width:100%"></textarea>
        <div class="dialog-actions"><button type="button" id="cancelReverse"></button><button type="submit" class="primary" id="confirmReverse"></button></div>
    </form>
    <div class="dialog-actions" id="viewActions"></div>
</dialog>

@include('accounts.partials.print-preview')

@if (count($partyTypes))
<dialog id="partyDialog" class="ncpos-dlg ncvch-dlg">
    <form id="partyForm" method="dialog">
        <h2 id="partyTitle" style="color:#741128"></h2>
        <label for="pName" id="lpName"></label><input id="pName" maxlength="255" required autocomplete="off">
        <label for="pCode" id="lpCode"></label><input id="pCode" maxlength="50" autocomplete="off"><small class="field-hint" id="pCodeNote"></small>
        <label for="pAddress" id="lpAddress"></label><input id="pAddress" maxlength="255" autocomplete="off">
        <label for="pPhone" id="lpPhone"></label><input id="pPhone" type="tel" maxlength="30" autocomplete="off">
        <label for="pPan" id="lpPan"></label><input id="pPan" maxlength="50" autocomplete="off">
        <div class="form-errors" id="partyErrors" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="partyCancel"></button><button type="submit" class="primary" id="partySave"></button></div>
    </form>
</dialog>
@endif

@if ($can['accounts'])
<dialog id="accountDialog" class="ncpos-dlg ncvch-dlg">
    <form id="accountForm" method="dialog">
        <h2 id="accountTitle" style="color:#741128"></h2>
        <label for="aName" id="laName"></label><input id="aName" maxlength="255" required autocomplete="off">
        <p class="note" id="aNote"></p>
        <label for="aType" id="laType"></label><select id="aType" data-no-search></select>
        <div class="form-errors" id="accountErrors" role="alert"></div>
        <div class="dialog-actions"><button type="button" id="accountCancel"></button><button type="submit" class="primary" id="accountSave"></button></div>
    </form>
</dialog>
@endif
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    history: @json($history),
    accounts: @json($accounts),
    parties: @json($parties),
    decisions: @json($decisions),
    agreements: @json($agreements),
    advances: @json($advances),
    advancesUrl: @json($advancesUrl),
    partyTypes: @json($partyTypes),
    nextParty: @json($nextParty),
    next: @json($next),
    can: @json($can),
    old: @json($oldInput ?: null),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    partyUrl: @json(route('accounts.parties.store')),
    accountUrl: @json(route('accounts.ledger.store')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, type = 'receipt', lines = [];
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100,
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date()),
    setSel = (el, v) => { if (!el) return; el.value = v ?? ''; window.Searchable?.refresh?.(el); },
    store = {get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }};
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const TYPES = {receipt: ['↓', 'प्राप्ति', 'Receipt'], payment: ['↑', 'भुक्तानी', 'Payment'], journal: ['≡', 'जर्नल', 'Journal'], contra: ['⇄', 'स्थानान्तरण', 'Transfer']};
// What belongs on each voucher and what does not (it is kept elsewhere in the books), from the reference.
const PURPOSE = {
    receipt: [['आधिकारिक व्यक्तिले नयाँ थपेको पूँजी, व्यवसायले लिएको नयाँ ऋण, फिर्ता दिने गरी पाएको धरौटी, पहिले दिएको सापटी फिर्ता आएको रकम।', 'New owner contributions, new business borrowings, refundable deposits received, repayments of loans previously given.'], ['पुरानो सुरु मौज्दात, बिक्रीको रकम, ग्राहकको बिलको बाँकी उठेको रकम, भाडा/ब्याज/कमिसनको आम्दानी, आफ्नै खाताबीच सारेको रकम।', 'Opening balances, sales receipts, outstanding invoice collections, rent/interest/commission income, transfers between your accounts.']],
    payment: [['लिएको ऋणको साँवा फिर्ता, प्राप्त धरौटी फिर्ता, आधिकारिक व्यक्तिले व्यक्तिगत प्रयोगका लागि निकालेको रकम, छुट्टै खरिद अभिलेख नराखिएको उपकरण वा सम्पत्ति किनेको रकम।', 'Loan principal repaid, deposits refunded, owner withdrawals for personal use, equipment or asset payments not recorded as a separate purchase.'], ['पुरानो भुक्तानी, बिक्री वा उत्पादनका लागि सामान खरिद, आपूर्तिकर्ताको बिलको बाँकी भुक्तानी, तलब/भाडा/बिजुली/ब्याज खर्च, आफ्नै खाताबीच सारेको रकम।', 'Historical payments, goods bought for resale or production, outstanding supplier invoice payments, salaries/rent/electricity/interest expenses, internal transfers.']],
    journal: [['सम्पत्तिको मूल्य घटेको हिसाब (ह्रासकट्टी), खर्च भएको तर तिर्न बाँकी हिसाब, अग्रिम तिरेको खर्चको समायोजन, गलत खातामा परेको रकम सच्याउने हिसाब।', 'Depreciation, accrued expenses, prepaid expense adjustments, reclassification of amounts posted to the wrong account.'], ['नयाँ बिक्री/खरिद, सामान्य आम्दानी/खर्च, ग्राहक वा आपूर्तिकर्ताको बिलको बाँकी उठाउने/तिर्ने रकम, आफ्नै खाताबीच स्थानान्तरण, पुरानो सुरु मौज्दात।', 'New sales/purchases, ordinary income/expenses, outstanding invoice settlements, internal transfers, opening balances.']],
    contra: [['व्यवसायको नगद आफ्नै बैंकमा जम्मा, बैंकबाट नगद निकासी, आफ्नै नगद/बैंक/वालेट खाताबीच सारिएको रकम।', 'Business cash deposited to your bank, cash withdrawn from your bank, transfers between your own cash/bank/wallet accounts.'], ['ग्राहक वा अरूबाट प्राप्त रकम, आपूर्तिकर्ता वा अरूलाई भुक्तानी, बिक्री/खरिद/आम्दानी/खर्च, आधिकारिक व्यक्तिको नयाँ लगानी वा व्यक्तिगत निकासी, पुरानो सुरु मौज्दात।', 'Receipts from customers or others, payments to suppliers or others, sales/purchases/income/expenses, owner contributions or personal withdrawals, opening balances.']],
};
const LABELS = {
    party: {receipt: ['कसबाट रकम आयो? *', 'Who did the money come from? *'], payment: ['कसलाई रकम दिनुभयो? *', 'Who did you pay? *'], journal: ['व्यक्ति / संस्था — सम्बन्धित भए छान्नुहोस्', 'Person / organization — if related'], contra: ['व्यक्ति / संस्था — सम्बन्धित भए छान्नुहोस्', 'Person / organization — if related']},
    money: {receipt: ['रकम कहाँ आयो? *', 'Money received into *'], payment: ['रकम कहाँबाट गयो? *', 'Money paid from *'], contra: ['रकम कहाँबाट निकाल्ने? *', 'Take money from *']},
    other: {receipt: ['रकम केबापत आयो? *', 'What was the money for? *'], payment: ['रकम केका लागि दिनुभयो? *', 'What did you pay for? *'], contra: ['रकम कहाँ राख्ने? *', 'Where should the money go? *']},
    hint: {receipt: ['रकमको कारण जनाउने खाता छान्नुहोस्: पूँजी, लिएको ऋण, प्राप्त धरौटी वा दिएको सापटी।', 'Choose the account that explains the money: capital, a loan taken, a deposit received or a loan given.'], payment: ['रकम दिएको कारण जनाउने खाता छान्नुहोस्: ऋण, धरौटी, आधिकारिक व्यक्तिको निकासी वा सम्पत्ति।', 'Choose the account that explains the payment: a loan, a deposit, an owner withdrawal or an asset.'], contra: ['रकम जम्मा हुने आफ्नै नगद वा बैंक खाता छान्नुहोस्।', 'Choose your own cash or bank account the money goes into.']},
};
const STATE = {posted: ['सुरक्षित / लागू', 'Posted'], draft: ['मस्यौदा', 'Draft'], reversed: ['उल्ट्याइएको', 'Reversed'], cancelled: ['रद्द गरिएको', 'Cancelled']};
const ATYPE = {asset: ['सम्पत्ति', 'Asset'], liability: ['दायित्व', 'Liability'], equity: ['पूँजी / कोष', 'Capital / fund'], income: ['आम्दानी', 'Income'], expense: ['खर्च', 'Expense']};
const typeName = k => TYPES[k] ? t(TYPES[k][1], TYPES[k][2]) : k;
const stateName = k => STATE[k] ? t(STATE[k][0], STATE[k][1]) : k;
const acc = id => DATA.accounts.find(a => String(a.id) === String(id));
const accName = id => { const a = acc(id); return a ? a.code + ' · ' + a.name : ''; };
const meaning = () => t('डेबिट (खाताको बायाँ पक्ष) र क्रेडिट (खाताको दायाँ पक्ष) लेखा राख्ने दुई पक्ष हुन्। यी सधैँ पैसा आएको/गएको भन्ने होइनन्। नगद/बैंकमा रकम बढ्दा डेबिट र घट्दा क्रेडिट हुन्छ; अन्य खातामा असर खाताको प्रकारअनुसार फरक हुन्छ। साधारण भौचरमा तल खाता र रकम भर्दा यो आफैँ मिल्छ।', 'Debit (left side of an account) and Credit (right side of an account) are the two sides of accounting. They do not always mean money in or money out. Cash/bank increases are debits; decreases are credits; for other accounts the effect depends on the account type. In a simple voucher this balances by itself when you fill in the accounts and amount.');

/* ---------- Dates: AD or BS, always posted as AD ---------- */
const dates = {};
document.querySelectorAll('[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return value.value; },
        mode(x) { ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.value = x; },
        paint() { mode.options[0].textContent = t('ई.सं.', 'AD'); mode.options[1].textContent = t('वि.सं.', 'BS'); },
        onchange: null,
    };
    const changed = () => api.onchange && api.onchange(value.value);
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); changed(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; changed(); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { jQuery(bs).NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onchange = () => api.mode(mode.value === 'BS' && window.NepaliFunctions ? 'BS' : 'AD');
    box.querySelector('.dp-clear').onclick = () => { api.set(''); changed(); };
    api.mode('AD'); api.paint();
    dates[box.dataset.date] = api;
});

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
    Object.values(dates).forEach(d => d.paint());
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- The voucher form ---------- */
const simple = () => type !== 'journal';
const pickText = () => t('खाता खोज्नुहोस् — रोज्नुहोस्', 'Search account — select');
function options(list, selected, first) { return '<option value="">' + esc(first) + '</option>' + list.map(a => '<option value="' + a.id + '"' + (String(a.id) === String(selected) ? ' selected' : '') + '>' + esc(a.code + ' · ' + a.name) + '</option>').join(''); }
const moneyList = () => DATA.accounts.filter(a => a.money);
// Receipt and payment: the balance-sheet account that explains the money (income and expenses have their own pages); transfer: another money account.
const otherList = () => type === 'contra' ? DATA.accounts.filter(a => a.money && String(a.id) !== String($('money').value)) : DATA.accounts.filter(a => !a.money && ['asset', 'liability', 'equity'].includes(a.type));
function fillSimple(keepValues) {
    const m = keepValues ? $('money').value : $('money').value || (moneyList().find(a => /cash|नगद/i.test(a.name)) || moneyList()[0] || {}).id || '', o = $('other').value;
    $('money').innerHTML = options(moneyList(), m, t('— वास्तविक खाता छान्नुहोस् —', '— Select a real account —'));
    $('other').innerHTML = options(otherList(), o, type === 'contra' ? t('— वास्तविक खाता छान्नुहोस् —', '— Select a real account —') : t('— छान्नुहोस् —', '— Select —'));
    setSel($('money'), m); setSel($('other'), otherList().some(a => String(a.id) === String(o)) ? o : '');
    $('moneyEmpty').hidden = moneyList().length > 0;
}
function autoLines() {
    const m = $('money').value, o = $('other').value, amt = round($('amount').value || 0);
    if (!simple()) return [];
    return type === 'receipt' ? [{account: m, debit: amt, credit: 0}, {account: o, debit: 0, credit: amt}] : [{account: o, debit: amt, credit: 0}, {account: m, debit: 0, credit: amt}];
}
function paintAuto() {
    const rows = autoLines();
    $('autoLines').innerHTML = '<table class="auto"><thead><tr><th>' + t('खाता', 'Account') + '</th><th class="n">' + t('डेबिट', 'Debit') + '</th><th class="n">' + t('क्रेडिट', 'Credit') + '</th></tr></thead><tbody>' + rows.map(l => '<tr><td>' + esc(accName(l.account) || '—') + '</td><td class="n">' + (l.debit ? money(l.debit) : '') + '</td><td class="n">' + (l.credit ? money(l.credit) : '') + '</td></tr>').join('') + '</tbody></table>';
}
function drawLines() {
    $('lines').innerHTML = lines.map((l, i) => '<div class="row"><select class="acc" name="lines[' + i + '][account]" data-i="' + i + '" data-k="account" aria-label="' + esc(t('खाता', 'Account')) + '">' + options(DATA.accounts, l.account, pickText()) + '</select>'
        + '<input type="number" min="0" step="0.01" name="lines[' + i + '][debit]" data-i="' + i + '" data-k="debit" value="' + (l.debit || '') + '" placeholder="0.00" inputmode="decimal" aria-label="' + esc(t('डेबिट (खाताको बायाँ पक्ष)', 'Debit (left side of the account)')) + '">'
        + '<input type="number" min="0" step="0.01" name="lines[' + i + '][credit]" data-i="' + i + '" data-k="credit" value="' + (l.credit || '') + '" placeholder="0.00" inputmode="decimal" aria-label="' + esc(t('क्रेडिट (खाताको दायाँ पक्ष)', 'Credit (right side of the account)')) + '">'
        + '<button type="button" data-rm="' + i + '" aria-label="Remove"' + (lines.length <= 2 ? ' disabled' : '') + '>×</button></div>').join('');
    $('lines').querySelectorAll('select,input').forEach(el => el.disabled = simple());
    if (window.Searchable) window.Searchable($('lines'));
    totals();
}
function totals() {
    const dr = round(lines.reduce((n, l) => n + Number(l.debit || 0), 0)), cr = round(lines.reduce((n, l) => n + Number(l.credit || 0), 0)), d = round(dr - cr);
    $('totals').innerHTML = t('डेबिट: ', 'Debit: ') + '<b>' + money(dr) + '</b> · ' + t('क्रेडिट: ', 'Credit: ') + '<b>' + money(cr) + '</b> · ' + t('फरक: ', 'Difference: ') + '<span class="' + (Math.abs(d) < 0.005 && dr > 0 ? 'ok' : 'bad') + '">' + money(d) + (Math.abs(d) < 0.005 && dr > 0 ? ' ✓' : '') + '</span>';
}
// Only the fields of the voucher's own kind are posted.
function modeFields() {
    $('simple').hidden = !simple(); $('journal').hidden = simple();
    $('simple').querySelectorAll('select,input').forEach(el => el.disabled = !simple());
    $('journal').querySelectorAll('select,input').forEach(el => el.disabled = simple());
}
function setType(k, keep) {
    type = k; $('typeField').value = k;
    document.querySelectorAll('#types [data-type]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.type === k)));
    if (!$('voucherId').value) $('number').value = DATA.next[k];
    if (!keep) { lines = [{account: '', debit: '', credit: ''}, {account: '', debit: '', credit: ''}]; }
    modeFields(); fillSimple(keep); drawLines(); paintAuto(); review(false); paintForm();
}
function paintForm() {
    if (!$('entryForm')) return;
    $('formTitle').textContent = t('नयाँ भौचर', 'New voucher');
    $('types').innerHTML = Object.entries(TYPES).map(([k, [ic, ne, en]]) => '<button type="button" data-type="' + k + '" aria-pressed="' + (k === type) + '"><span class="ic">' + ic + '</span><span><b>' + esc(t(ne, en)) + '</b><small>' + esc(t(en, ne)) + '</small></span></button>').join('');
    const p = PURPOSE[type];
    $('purpose').innerHTML = '<div><h3>' + t('यहाँ राख्ने रकम', 'Amounts to record here') + '</h3><p>' + esc(t(...p[0])) + '</p></div><div><h3>' + t('यहाँ नराख्ने रकम', 'Amounts not to record here') + '</h3><p>' + esc(t(...p[1])) + '</p></div><p class="dup">' + t('यहाँ भर्न लागेको कारोबार यस सफ्टवेयरको अर्को भागमा राखिसक्नुभएको छ भने यसमा नराख्नुहोस्। नत्र एउटै रकम दुईपटक हिसाबमा जोडिन्छ।', 'If this transaction is already recorded in another part of this software, do not enter it here. Otherwise, the amount will be counted twice.') + '</p>';
    $('s1').textContent = t('भौचर नम्बर र मिति', 'Voucher number and date'); $('s2').textContent = t('खाता छान्नुहोस् र रकम भर्नुहोस्', 'Choose accounts and enter the amount'); $('s3').textContent = t('कारोबारको विवरण लेख्नुहोस् र प्रमाण भए जोड्नुहोस्', 'Describe the transaction and attach evidence if available');
    $('lNumber').textContent = t('भौचर नम्बर — स्वतः', 'Voucher number — automatic'); $('lDate').textContent = t('कारोबार मिति *', 'Transaction date *');
    $('lParty').textContent = t(...LABELS.party[type]); $('party').options[0].textContent = t('नाम खोज्नुहोस् — रोज्नुहोस्', 'Search name — select');
    if ($('newParty')) $('newParty').textContent = t('＋ नयाँ पक्ष', '＋ New party');
    if (simple()) {
        $('lMoney').textContent = t(...LABELS.money[type]); $('lOther').textContent = t(...LABELS.other[type]); $('otherHint').textContent = t(...LABELS.hint[type]);
        $('moneyNote').textContent = t('यहाँ नयाँ नगद, बैंक वा वालेट खाता बन्दैन। त्यसका लागि “नगद तथा बैंक” मेनुमा खाता दर्ता गर्नुहोस्।', 'New cash, bank or wallet accounts are not created here. Register them in the “Cash & bank” menu.');
        $('moneyEmpty').textContent = t('नगद, बैंक वा वालेट खाता दर्ता भएको छैन। “नगद तथा बैंक” मेनुबाट पहिले वास्तविक खाता थप्नुहोस्।', 'No cash, bank or wallet account is registered. Add a real account from the “Cash & bank” menu first.');
        if ($('newAccount')) $('newAccount').hidden = type === 'contra';
    }
    $('lAmount').textContent = t('कति रकम? (रु.) *', 'How much? (Rs.) *'); $('amount').placeholder = t('जस्तै: 5000', 'e.g. 5000'); $('amountHint').textContent = t('खाता र रकम भर्नुहोस्। डेबिट–क्रेडिट आफैँ मिल्छ।', 'Fill in the accounts and amount. Debit and credit balance by themselves.');
    $('autoTitle').textContent = t('आफैँ तयार भएको डेबिट–क्रेडिट हेर्नुहोस्', 'See the debit–credit made for you'); $('autoNote').textContent = t('यो हेर्नका लागि मात्र हो। माथि छानेको खाता र रकमबाट हिसाब आफैँ तयार हुन्छ।', 'This is for viewing only. The entry is made from the accounts and amount chosen above.');
    $('meaning1').textContent = $('meaning2').textContent = meaning();
    $('linesTitle').textContent = t('लेखा पंक्ति भर्नुहोस्', 'Fill in the accounting lines');
    $('hAccount').textContent = t('खाता', 'Account'); $('hDebit').textContent = t('डेबिट (खाताको बायाँ पक्ष)', 'Debit (left side of the account)'); $('hCredit').textContent = t('क्रेडिट (खाताको दायाँ पक्ष)', 'Credit (right side of the account)');
    $('addLine').textContent = t('＋ पंक्ति थप्नुहोस्', '＋ Add line');
    for (const id of ['newAccount', 'newAccount2']) if ($(id)) $(id).textContent = t('＋ नयाँ खाता', '＋ New account');
    $('lReference').textContent = t('सन्दर्भ / बैंक कारोबार नं.', 'Reference / bank transaction no.'); $('lFiles').textContent = t('प्रमाण / संलग्न फाइल — ऐच्छिक', 'Evidence / attachment — optional');
    $('lNote').textContent = t('विवरण *', 'Description *');
    $('linkTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    $('lMinute').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Search meeting / decision'); $('lAgreement').textContent = t('सम्झौता खोज्नुहोस्', 'Search agreement');
    $('minute').options[0].textContent = $('agreement').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —');
    $('viewMinute').textContent = $('viewAgreement').textContent = t('हेर्नुहोस्', 'View');
    $('lRefNote').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Details of this reference — if any'); $('referenceNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।', 'e.g. Materials bought under item 3 of agreement no. 12.');
    $('linkHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may write only the details without choosing a decision or agreement, or leave all of it empty.');
    $('clearBtn').textContent = t('फाराम खाली गर्नुहोस्', 'Clear form'); $('draftBtn').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft'); $('postBtn').textContent = t('विवरण जाँच्नुहोस्', 'Review details');
    $('backBtn').textContent = t('फर्केर सच्याउनुहोस्', 'Go back and correct'); $('saveBtn').textContent = t('भौचर सुरक्षित गर्नुहोस्', 'Save voucher');
    totals(); paintAuto();
    if (!$('review').hidden) review(true);
}
function usableLines() { return (simple() ? autoLines() : lines).filter(l => l.account && (Number(l.debit) || Number(l.credit))); }
function review(show) {
    if (!$('review')) return;
    $('review').hidden = !show; $('mainButtons').hidden = show; $('reviewButtons').hidden = !show;
    if (!show) return;
    const use = usableLines(), total = round(use.reduce((n, l) => n + Number(l.debit || 0), 0)), files = [...$('files').files].map(f => f.name);
    const rows = [[t('भौचर प्रकार', 'Voucher type'), typeName(type)], [t('भौचर नम्बर', 'Voucher number'), $('number').value], [t('कारोबार मिति', 'Transaction date'), (bsOf(dates.date.get()) ? t('वि.सं. ', 'BS ') + bsOf(dates.date.get()) + ' · ' : '') + dates.date.get()], [t('व्यक्ति / संस्था', 'Party'), $('party').selectedOptions[0]?.value ? $('party').selectedOptions[0].textContent : ''], [t('विवरण', 'Description'), $('narration').value.trim()], [t('सन्दर्भ नम्बर', 'Reference'), $('reference').value.trim()], [t('संलग्न प्रमाण', 'Attachment'), files.join(', ')], [t('निर्णय', 'Decision'), $('minute').value ? $('minute').selectedOptions[0].textContent : ''], [t('सम्झौता', 'Agreement'), $('agreement').value ? $('agreement').selectedOptions[0].textContent : ''], [t('सन्दर्भको विवरण', 'Reference details'), $('referenceNote').value.trim()]].filter(([, v]) => v);
    $('review').innerHTML = '<h3>' + t('जाँचेर सुरक्षित गर्नुहोस्', 'Review and save') + '</h3><dl>' + rows.map(([a, b]) => '<dt>' + esc(a) + '</dt><dd>' + esc(b) + '</dd>').join('') + '<dt>' + t('जम्मा रकम (रु.)', 'Total amount (Rs.)') + '</dt><dd class="amt">' + money(total) + '</dd></dl>'
        + '<p class="note">' + use.map(l => esc(accName(l.account)) + ' — ' + (Number(l.debit) ? t('डेबिट', 'Debit') + ' ' + money(l.debit) : t('क्रेडिट', 'Credit') + ' ' + money(l.credit))).join('<br>') + '</p>'
        + '<p class="field-hint">' + t('सुरक्षित गरेपछि सच्याउन उल्टो प्रविष्टि गर्नुपर्छ।', 'Once saved, a correction needs a reversal entry.') + '</p>';
}
function check() {
    const items = [], need = (el, label) => items.push({el, message: label.replace(/\s*\*$/, '') + t(' — भर्नुहोस् / छान्नुहोस्।', ' — fill in / select.')});
    if (!dates.date.get()) need($('dateAd'), t('कारोबार मिति', 'Transaction date'));
    if (['receipt', 'payment'].includes(type) && !$('party').value) need($('party'), t(...LABELS.party[type]));
    if (simple()) {
        if (!$('money').value) need($('money'), t(...LABELS.money[type]));
        if (!$('other').value) need($('other'), t(...LABELS.other[type]));
        if (!(Number($('amount').value) > 0)) need($('amount'), t('कति रकम? (रु.)', 'How much? (Rs.)'));
        if ($('money').value && $('money').value === $('other').value) items.push({el: $('other'), message: t('एउटै खाताबाट एउटै खातामा रकम सार्न मिल्दैन।', 'Money cannot move from an account to itself.')});
    } else {
        const use = lines.filter(l => l.account && (Number(l.debit) || Number(l.credit))), dr = round(use.reduce((n, l) => n + Number(l.debit || 0), 0)), cr = round(use.reduce((n, l) => n + Number(l.credit || 0), 0));
        const first = $('lines').querySelector('select');
        if (use.length < 2) items.push({el: first, message: t('कम्तीमा दुई लेखा पंक्ति भर्नुहोस्।', 'Fill in at least two accounting lines.')});
        if (lines.some(l => Number(l.debit) > 0 && Number(l.credit) > 0)) items.push({el: first, message: t('एउटा पंक्तिमा डेबिट वा क्रेडिट मात्र राख्नुहोस्।', 'Each line takes a debit or a credit, not both.')});
        if (Math.abs(dr - cr) > 0.004 || dr <= 0) items.push({el: $('totals'), message: t('डेबिट र क्रेडिट बराबर हुनुपर्छ।', 'Debit and credit must be equal.')});
    }
    if (!$('narration').value.trim()) need($('narration'), t('विवरण', 'Description'));
    const files = [...$('files').files]; if (files.some(f => f.size > 5 * 1024 * 1024) || files.reduce((n, f) => n + f.size, 0) > 12 * 1024 * 1024) items.push({el: $('files'), message: t('प्रत्येक ५ MB र जम्मा १२ MB भित्र राख्नुहोस्।', 'Keep files to 5 MB each and 12 MB in all.')});
    // The shared validation summary (NC.issues): one link per field that opens and focuses it.
    if (window.NC && NC.issues) return NC.issues($('entryForm'), items.map(x => ({el: x.el, msg: x.message})));
    const box = $('fieldErrors');
    box.hidden = !items.length;
    box.innerHTML = items.length ? '<strong>' + t('विवरण अधुरो वा गलत छ। तलको सूचीमा थिचेर सच्याउनुहोस्:', 'Some details are missing or invalid. Select an item below to correct it:') + '</strong><ul>' + items.map(x => '<li>' + esc(x.message) + '</li>').join('') + '</ul>' : '';
    return !items.length;
}
function resetForm() {
    if (!$('entryForm')) return;
    $('entryForm').reset(); $('voucherId').value = ''; $('keptFiles').textContent = ''; $('formErrors').textContent = ''; $('fieldErrors').hidden = true; if (window.NC && NC.issues) NC.issues($('entryForm'), []);
    ['party', 'minute', 'agreement', 'money', 'other'].forEach(id => setSel($(id), ''));
    dates.date.set(today()); setType('receipt');
}
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('types').onclick = e => { const b = e.target.closest('[data-type]'); if (b) setType(b.dataset.type); };
    // Listeners, not onchange properties: select2's refresh (jQuery trigger) would call those again and loop.
    $('money').addEventListener('change', () => { fillSimple(true); paintAuto(); review(false); });
    $('other').addEventListener('change', () => { paintAuto(); review(false); });
    $('amount').oninput = () => { paintAuto(); review(false); };
    $('lines').oninput = $('lines').onchange = e => { const i = e.target.dataset.i, k = e.target.dataset.k; if (i === undefined) return; lines[i][k] = e.target.value; if (k !== 'account' && e.target.value) { const other = k === 'debit' ? 'credit' : 'debit'; if (Number(lines[i][other])) { lines[i][other] = ''; e.target.parentElement.querySelector('[data-k="' + other + '"]').value = ''; } } totals(); review(false); };
    $('lines').onclick = e => { const b = e.target.closest('[data-rm]'); if (b && lines.length > 2) { lines.splice(Number(b.dataset.rm), 1); drawLines(); } };
    $('addLine').onclick = () => { lines.push({account: '', debit: '', credit: ''}); drawLines(); };
    dates.date.onchange = () => review(false);
    $('clearBtn').onclick = () => { if (confirm(t('फाराम खाली गर्ने? नसुरक्षित विवरण हट्छ।', 'Clear the form? Unsaved information will be lost.'))) resetForm(); };
    $('draftBtn').onclick = () => { $('draftFlag').value = '1'; $('entryForm').submit(); };
    $('postBtn').onclick = () => { if (check()) { review(true); $('review').scrollIntoView({behavior: 'smooth', block: 'center'}); } };
    $('backBtn').onclick = () => review(false);
    $('saveBtn').onclick = () => { if (!check()) { review(false); return; } $('draftFlag').value = '0'; $('saveBtn').disabled = true; $('entryForm').submit(); };
    const linked = (sel, list) => () => { const x = list.find(r => String(r.id) === String(sel.value)); if (x) window.open(x.url, '_blank'); else alert(t('पहिले सूचीबाट छान्नुहोस्।', 'Select one from the list first.')); };
    $('viewMinute').onclick = linked($('minute'), DATA.decisions); $('viewAgreement').onclick = linked($('agreement'), DATA.agreements);
}

/* ---------- + New party / + New account, saved without leaving the form ---------- */
async function postJson(url, body) {
    const r = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': DATA.csrf}, body: JSON.stringify(body)});
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || t('सुरक्षित हुन सकेन।', 'Could not save.')));
    return data;
}
const partyType = () => type === 'receipt' && DATA.partyTypes.includes('customer') ? 'customer' : DATA.partyTypes.includes('supplier') ? 'supplier' : DATA.partyTypes[0];
if ($('partyDialog')) {
    $('newParty').onclick = () => {
        $('partyForm').reset(); $('partyErrors').textContent = '';
        $('partyTitle').textContent = t('＋ नयाँ पक्ष', '＋ New party'); $('lpName').textContent = t('व्यक्ति / संस्थाको नाम *', 'Person / organization name *'); $('lpCode').textContent = t('परिचय कोड', 'ID code');
        $('pCode').placeholder = DATA.nextParty[partyType()] || ''; $('pCodeNote').textContent = t('खाली छोडे सिस्टमले स्वतः बनाउँछ।', 'Left empty, the system makes one.');
        $('lpAddress').textContent = t('ठेगाना — उपलब्ध भए', 'Address — if available'); $('lpPhone').textContent = t('फोन / मोबाइल — उपलब्ध भए', 'Phone / mobile — if available'); $('lpPan').textContent = t('PAN नम्बर — उपलब्ध भए', 'PAN number — if available');
        $('partyCancel').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('partySave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        $('partyDialog').showModal(); $('pName').focus();
    };
    $('partyCancel').onclick = () => $('partyDialog').close();
    $('partyForm').onsubmit = async e => {
        e.preventDefault();
        if (!$('pName').value.trim()) { $('partyErrors').textContent = t('नाम लेख्नुहोस्।', 'Enter the name.'); return; }
        try {
            const kind = partyType(), p = await postJson(DATA.partyUrl, {type: kind, role: kind === 'supplier' ? 'other' : null, name: $('pName').value.trim(), code: $('pCode').value.trim() || null, address: $('pAddress').value.trim() || null, phone: $('pPhone').value.trim() || null, tax_number: $('pPan').value.trim() || null});
            $('party').insertAdjacentHTML('beforeend', '<option value="' + p.id + '">' + esc(p.label || p.name) + '</option>');
            setSel($('party'), p.id); $('party').dispatchEvent(new Event('change', {bubbles: true}));
            $('partyDialog').close(); review(false);
        } catch (err) { $('partyErrors').textContent = err.message; }
    };
}
if ($('accountDialog')) {
    const open = () => {
        $('accountForm').reset(); $('accountErrors').textContent = '';
        $('accountTitle').textContent = t('＋ नयाँ खाता', '＋ New account'); $('laName').textContent = t('खाताको नाम *', 'Account name *');
        $('aNote').textContent = t('खाता बनाउँदैमा रकम हिसाबमा जोडिँदैन। खाता बनाएपछि फारामबाट छान्नुहोस्; भौचर सुरक्षित भएपछि मात्र रकम चढ्छ। यो रकमको हिसाब छुट्टै चिनिने नाम राख्नुहोस्। जस्तै: आधिकारिक व्यक्तिको पूँजी, बैंकबाट लिएको ऋण, प्राप्त धरौटी वा कर्मचारीलाई दिएको सापटी। व्यक्ति/संस्थाको नाम माथि पक्षमा छान्ने हो; प्रत्येक व्यक्तिका लागि नयाँ लेखा खाता बनाउनुपर्दैन।', 'Creating an account adds no amount to the books. Pick it on the form afterwards; the amount posts only when the voucher is saved. Give it a name that tells this money apart, e.g. owner\'s capital, bank loan, deposit received or loan to staff. The person or organization is chosen as the party above; no ledger account is needed for each person.');
        $('laType').textContent = t('खाताको प्रकार', 'Account type');
        const kinds = [['asset', 'सम्पत्ति (जस्तै: दिएको सापटी)', 'Asset (e.g. a loan given)'], ['liability', 'दायित्व (जस्तै: लिएको ऋण, प्राप्त धरौटी)', 'Liability (e.g. a loan taken, a deposit received)'], ['equity', 'पूँजी / कोष (जस्तै: आधिकारिक व्यक्तिको लगानी)', 'Capital / fund (e.g. owner\'s investment)']]
            .concat(type === 'journal' ? [['income', 'आम्दानी', 'Income'], ['expense', 'खर्च', 'Expense']] : []);
        $('aType').innerHTML = kinds.map(([k, ne, en]) => '<option value="' + k + '">' + esc(t(ne, en)) + '</option>').join('');
        $('accountCancel').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('accountSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
        $('accountDialog').showModal(); $('aName').focus();
    };
    for (const id of ['newAccount', 'newAccount2']) if ($(id)) $(id).onclick = open;
    $('accountCancel').onclick = () => $('accountDialog').close();
    $('accountForm').onsubmit = async e => {
        e.preventDefault();
        if (!$('aName').value.trim()) { $('accountErrors').textContent = t('खाताको नाम लेख्नुहोस्।', 'Enter the account name.'); return; }
        try {
            const a = await postJson(DATA.accountUrl, {name: $('aName').value.trim(), type: $('aType').value});
            DATA.accounts.push(a); DATA.accounts.sort((x, y) => String(x.code).localeCompare(String(y.code)));
            if (simple()) { fillSimple(true); setSel($('other'), a.id); }
            else { const empty = lines.findIndex(l => !l.account); if (empty >= 0) lines[empty].account = a.id; else lines.push({account: a.id, debit: '', credit: ''}); drawLines(); }
            paintAuto(); $('accountDialog').close(); review(false);
            alert(t('नयाँ खाता बन्यो। सूचीबाट छान्नुहोस्।', 'Account created. Select it from the list.'));
        } catch (err) { $('accountErrors').textContent = err.message; }
    };
}

/* ---------- Open advances and deposits: settled on their own page ---------- */
function paintAdvances() {
    if (!$('advFold')) return;
    const list = DATA.advances || [], kinds = {given: ['दिएको पेश्की', 'Advance given'], received: ['लिएको पेश्की', 'Advance received'], 'deposit-given': ['दिएको धरौटी', 'Deposit given'], 'deposit-held': ['लिएको धरौटी', 'Deposit held']};
    $('advTitle').textContent = t('पेश्की / धरौटी तथा असुलीको कारोबार', 'Advance / deposit and recovery transactions') + ' · ' + list.length;
    $('advBody').innerHTML = '<p class="note">' + t('पेश्की वा धरौटी दिने/लिने, बाँकी फिर्ता र बिल/प्रमाणबाट फर्छ्योट “पेश्की / धरौटी” पृष्ठमा गर्नुहोस्; त्यहाँ गरेको कारोबार हिसाबमा आफैँ चढ्छ, यहाँ फेरि भौचर नबनाउनुहोस्।', 'Give or receive an advance or deposit, refund the balance and settle it with bills on the “Advances & deposits” page; what is done there posts to the books by itself, so do not make a voucher for it here again.') + '</p>'
        + (list.map(a => '<div class="adv"><span><b>' + esc(a.name) + '</b> · ' + esc(t(...(kinds[a.kind] || [a.kind, a.kind]))) + (a.party ? ' · ' + esc(a.party) : '') + ' · ' + esc(a.bs) + '</span><span>' + t('मूल रकम', 'Original amount') + ' ' + money(a.amount) + ' · <b>' + t('बाँकी', 'Remaining') + ' ' + money(a.unsettled) + '</b> <a href="' + esc(DATA.advancesUrl + '?record=' + a.id) + '">' + t('फर्छ्योट गर्नुहोस्', 'Settle') + ' →</a></span></div>').join('') || '<p class="field-hint">' + t('पहिले कार्यालय व्यवस्थापनमा सम्बन्धित अभिलेख दर्ता गर्नुहोस्।', 'First register the record in office management.') + '</p>')
        + '<p><a class="linkbtn" style="display:inline-block;margin-top:8px" href="' + esc(DATA.advancesUrl) + '">' + t('पेश्की / धरौटी पृष्ठ खोल्नुहोस्', 'Open the advances & deposits page') + ' →</a></p>';
}

/* ---------- Records ---------- */
// The shared period filter (accounts.partials.archive-period): all dates, today … last month (BS), or chosen dates.
const F = {q: '', type: '', state: ''}, period = NCPeriod.bind('f', () => paintRecords());
const inPeriod = d => period.test(d);
function filtered() { return DATA.records.filter(r => NCSearch.match([r.number, r.party, r.narration, r.reference, r.minute, r.agreement, ...r.lines.map(l => l.name)].join(' '), F.q) && (!F.type || r.type === F.type) && (!F.state || r.status === F.state) && inPeriod(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = t('भौचर अभिलेख', 'Voucher records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('भौचर खोज्नुहोस्', 'Search vouchers'); $('fq').placeholder = t('नम्बर, पक्ष, खाता वा विवरण', 'Number, party, account or description');
    $('fTypeLabel').textContent = t('भौचर प्रकार', 'Voucher type'); $('fStateLabel').textContent = t('अवस्था', 'Status'); 
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fType'), [['', t('सबै प्रकार', 'All types')], ...Object.keys(TYPES).map(k => [k, typeName(k)])]);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATE).map(k => [k, stateName(k)])]);
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Reset filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('printList').textContent = t('प्रिभ्यु', 'Preview');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('लागू रकम: ', 'Posted amount: ') + money(list.filter(r => r.status === 'posted' && !r.reversalOf).reduce((n, r) => n + r.amount, 0));
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + ' · ' + esc(typeName(r.type)) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.narration || r.lines.map(l => l.name).join(' / ')) + '</h4><small>' + esc([r.party, r.reference, r.minute, r.agreement, r.reversalOf ? t('उल्टो प्रविष्टि: ', 'Reverses: ') + r.reversalOf : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('रकम (रु.)', 'Amount (Rs.)') + '</small><strong>' + money(r.amount) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'posted' ? 'paid' : ['reversed', 'cancelled'].includes(r.status) ? 'overdue' : '') + '">' + esc(stateName(r.status)) + '</span><div><button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer></article>').join('') || '<p>' + t('मिल्ने अभिलेख छैन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-view]'); if (b) view(DATA.records.find(r => String(r.id) === b.dataset.view)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; $('filtersToggle').setAttribute('aria-expanded', String(!$('filters').hidden)); if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fType', 'type'], ['fState', 'state']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fType', 'fState'].forEach(id => $(id).value = ''); period.reset(); paintRecords(); };
const heads = () => [t('नम्बर', 'Number'), t('प्रकार', 'Type'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('विवरण', 'Description'), t('रकम', 'Amount'), t('अवस्था', 'Status')];
const rows = () => filtered().map(r => [r.number, typeName(r.type), r.bs || r.date, r.party || '', r.narration || '', r.amount, stateName(r.status)]);
$('csv').onclick = () => { const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"'; const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [heads(), ...rows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'vouchers-' + today() + '.csv'; a.click(); };
// Prints go through the shared A4 preview (NCPreview), as in the reference.
const sheet = (title, body) => '<!doctype html><html lang="' + lang + '"><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px;color:#222}h2{color:#741128}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;font-size:13px}.n{text-align:right}dl{display:grid;grid-template-columns:30% 1fr;gap:4px}dt{font-weight:700}.signs{display:flex;justify-content:space-between;gap:16px;margin-top:60px}.signs span{flex:1;border-top:1px solid #444;text-align:center;padding-top:4px;font-size:13px}button,.dialog-actions{display:none}</style><body>' + body + '</body></html>';
function printHTML(title, body) { NCPreview.open(null, sheet(title, body)); }
const listTable = () => '<p>' + t('अभिलेख: ', 'Records: ') + filtered().length + '</p><table><thead><tr>' + heads().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + rows().map(r => '<tr>' + r.map(v => '<td' + (typeof v === 'number' ? ' class="n"' : '') + '>' + esc(typeof v === 'number' ? money(v) : v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
$('printList').onclick = () => printHTML(t('भौचर अभिलेख — प्रिभ्यु', 'Voucher records — Preview'), '<h2>' + esc(t('भौचर अभिलेख', 'Voucher records')) + '</h2>' + (filtered().length ? listTable() : '<p>' + t('मिल्ने अभिलेख छैन।', 'No matching records.') + '</p>'));

/* ---------- Change history ---------- */
const ACTION = {created: ['नयाँ दर्ता', 'Created'], updated: ['परिवर्तन सुरक्षित', 'Change saved'], deleted: ['हटाइएको / रद्द', 'Removed / cancelled'], restored: ['फिर्ता ल्याइएको', 'Restored']};
const histHTML = list => list.map(h => '<div class="hist"><b>' + esc(ACTION[h.action] ? t(...ACTION[h.action]) : h.action) + '</b> · ' + esc(h.label || '') + ' · ' + esc((h.bs ? h.bs + ' ' : '') + (h.time || '').slice(11)) + (h.by ? ' · ' + esc(h.by) : '')
    + (h.changes ? '<br><small>' + Object.entries(h.changes).map(([f, [a, b]]) => esc(f) + ': ' + esc(a ?? '—') + ' → ' + esc(b ?? '—')).join(' · ') + '</small>' : '') + '</div>').join('') || '<p class="field-hint">' + t('अहिलेसम्म छैन।', 'None yet.') + '</p>';
function paintAudit() {
    $('auditTitle').textContent = t('परिवर्तनको इतिहास', 'Audit Trail') + ' · ' + DATA.history.length;
    $('auditBody').innerHTML = histHTML(DATA.history);
}

/* ---------- View, signatures, print, reversal ---------- */
const SIGNS = [['prepared', 'तयार गर्ने', 'Prepared by'], ['checked', 'जाँच्ने / स्वीकृत गर्ने', 'Checked / approved by'], ['paid', 'रकम बुझाउने', 'Paid by'], ['received', 'रकम बुझिलिने', 'Received by']];
let signs = Object.assign({prepared: true, checked: true, paid: false, received: false}, store.get('nc-voucher-signs') || {});
const signHTML = () => { const on = SIGNS.filter(([k]) => signs[k]); return on.length ? '<div class="signs">' + on.map(([, ne, en]) => '<span>' + esc(t(ne, en)) + '</span>').join('') + '</div>' : ''; };
function view(r) {
    const info = [[t('भौचर प्रकार', 'Voucher type'), typeName(r.type)], [t('कारोबार मिति', 'Transaction date'), r.bs + ' (' + r.date + ')'], [t('व्यक्ति / संस्था', 'Party'), r.party], [t('सन्दर्भ नम्बर', 'Reference'), r.reference], [t('विवरण', 'Description'), r.narration], [t('निर्णय', 'Decision'), r.minute], [t('सम्झौता', 'Agreement'), r.agreement], [t('सन्दर्भको विवरण', 'Reference details'), r.note], [t('अवस्था', 'Status'), stateName(r.status)], [t('उल्टो प्रविष्टि गरिएको भौचर', 'Reverses'), r.reversalOf], [t('उल्ट्याउनुको कारण', 'Reversal reason'), r.reason ? r.reason + (r.reversedBy ? ' · ' + r.reversedBy : '') : ''], [t('तयार गर्ने', 'Prepared by'), r.by]];
    const paint = () => {
        $('viewContent').innerHTML = '<h2 style="color:#741128">' + esc(typeName(r.type) + ' ' + t('भौचर', 'voucher') + ' · ' + r.number) + '</h2><dl>' + info.filter(([, v]) => v).map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v) + '</dd>').join('') + '</dl>'
            + '<table><thead><tr><th>' + t('खाता', 'Account') + '</th><th class="n">' + t('डेबिट', 'Debit') + '</th><th class="n">' + t('क्रेडिट', 'Credit') + '</th></tr></thead><tbody>' + r.lines.map(l => '<tr><td>' + esc((l.code ? l.code + ' · ' : '') + l.name) + '</td><td class="n">' + (l.debit ? money(l.debit) : '') + '</td><td class="n">' + (l.credit ? money(l.credit) : '') + '</td></tr>').join('')
            + '<tr><th>' + t('जम्मा', 'Total') + '</th><th class="n">' + money(r.lines.reduce((n, l) => n + l.debit, 0)) + '</th><th class="n">' + money(r.lines.reduce((n, l) => n + l.credit, 0)) + '</th></tr></tbody></table>'
            + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('') + signHTML();
    };
    paint();
    $('signTitle').textContent = t('हस्ताक्षर', 'Signatures');
    $('signBoxes').innerHTML = SIGNS.map(([k, ne, en]) => '<label><input type="checkbox" data-sign="' + k + '"' + (signs[k] ? ' checked' : '') + '>' + esc(t(ne, en)) + '</label>').join('');
    $('signBoxes').onchange = e => { const k = e.target.dataset.sign; if (!k) return; signs[k] = e.target.checked; store.set('nc-voucher-signs', signs); paint(); };
    const mine = DATA.history.filter(h => String(h.record) === String(r.id));
    $('viewHistoryTitle').textContent = t('यस कारोबारको परिवर्तनको इतिहास', 'Audit Trail for this transaction') + ' · ' + mine.length; $('viewHistoryBody').innerHTML = histHTML(mine); $('viewHistory').open = false;
    const acts = [...(r.status === 'posted' || r.status === 'reversed' ? [['print', t('प्रिन्ट', 'Print')]] : []), ...(r.status === 'draft' && DATA.can.create ? [['open', t('जाँचेर सुरक्षित गर्नुहोस्', 'Review and save')]] : []), ...(r.status === 'draft' && DATA.can.delete ? [['delete', t('मस्यौदा रद्द गर्नुहोस्', 'Cancel draft')]] : []), ...(r.reverse ? [['reverse', t('उल्टो प्रविष्टि', 'Reverse entry')]] : []), ['close', t('बन्द गर्नुहोस्', 'Close')]];
    $('viewActions').innerHTML = acts.map(([k, l]) => '<button type="button" data-act="' + k + '">' + esc(l) + '</button>').join('') + '<p class="form-errors" id="viewError" style="flex-basis:100%" hidden></p>';
    $('viewActions').onclick = e => {
        const k = e.target.closest('[data-act]')?.dataset.act;
        if (k === 'close') $('viewDialog').close();
        if (k === 'print') printHTML(r.number, $('viewContent').innerHTML);
        if (k === 'reverse') {
            if (!DATA.can.delete) { $('viewError').hidden = false; $('viewError').textContent = t('आधिकारिक व्यक्तिले मात्र कारणसहित उल्टो प्रविष्टि गर्न सक्नुहुन्छ।', 'Only the authorized person may post a reversal with a reason.'); return; }
            $('reverseForm').hidden = false; $('reverseForm').action = r.reverse; $('viewActions').hidden = true; $('reason').focus();
        }
        if (k === 'delete' && confirm(t('यो मस्यौदा रद्द गर्ने?', 'Cancel this draft?'))) { const f = document.createElement('form'); f.method = 'POST'; f.action = r.destroy; f.innerHTML = '<input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE">'; document.body.append(f); f.submit(); }
        if (k === 'open') { $('viewDialog').close(); openDraft(r); }
    };
    $('reverseHint').textContent = t('आधिकारिक व्यक्तिले मात्र कारणसहित उल्टो प्रविष्टि गर्न सक्नुहुन्छ। मूल भौचर हटाइँदैन; उल्टो रकमको नयाँ भौचर बन्छ।', 'Only the authorized person may post a reversal with a reason. The original voucher stays; a new voucher with the opposite amounts is posted.');
    $('lReason').textContent = t('उल्ट्याउनुको कारण *', 'Reversal reason *'); $('cancelReverse').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('confirmReverse').textContent = t('उल्टो प्रविष्टि सुरक्षित गर्नुहोस्', 'Post reversal');
    $('reverseForm').hidden = true; $('viewActions').hidden = false; $('reason').value = '';
    $('viewDialog').showModal();
}
$('cancelReverse').onclick = () => { $('reverseForm').hidden = true; $('viewActions').hidden = false; };
// A draft back in the form: the simple fields from its two lines, or the lines of a journal.
function openDraft(r) {
    resetForm(); $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('voucherId').value = r.id; $('number').value = r.number;
    type = r.type; setType(r.type, true);
    if (r.type === 'journal') { lines = r.lines.map(l => ({account: l.account, debit: l.debit || '', credit: l.credit || ''})); while (lines.length < 2) lines.push({account: '', debit: '', credit: ''}); drawLines(); }
    else {
        const isMoney = l => acc(l.account)?.money, m = r.type === 'receipt' ? r.lines.find(l => isMoney(l) && l.debit) : r.lines.find(l => isMoney(l) && l.credit), o = r.lines.find(l => l !== m);
        setSel($('money'), m ? m.account : ''); fillSimple(true); setSel($('other'), o ? o.account : ''); $('amount').value = m ? (m.debit || m.credit) : o ? (o.debit || o.credit) : '';
    }
    dates.date.set(r.date || today()); setSel($('party'), r.partyId || ''); $('reference').value = r.reference || ''; $('narration').value = r.narration || '';
    setSel($('minute'), r.minuteId || ''); setSel($('agreement'), r.agreementId || ''); $('referenceNote').value = r.note || ''; if (r.minuteId || r.agreementId || r.note) $('linkFold').open = true;
    $('keptFiles').textContent = r.files.length ? t('राखिएको: ', 'Kept: ') + r.files.map(f => f.name).join(', ') : '';
    paintAuto(); $('entryForm').scrollIntoView({behavior: 'smooth'});
}

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintAdvances(); paintRecords(); paintAudit(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
if ($('entryForm')) resetForm();
render();
if ($('entryForm') && DATA.old && DATA.old.type) {
    // Back with an error: the voucher as it was.
    $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); if (DATA.old.voucher_id) $('voucherId').value = DATA.old.voucher_id;
    type = DATA.old.type; setType(DATA.old.type, true);
    if (DATA.old.lines) { lines = Object.values(DATA.old.lines).map(l => ({account: l.account || '', debit: l.debit || '', credit: l.credit || ''})); while (lines.length < 2) lines.push({account: '', debit: '', credit: ''}); drawLines(); }
    if (DATA.old.money_account) { setSel($('money'), DATA.old.money_account); fillSimple(true); }
    if (DATA.old.other_account) setSel($('other'), DATA.old.other_account);
    for (const k of ['amount', 'reference', 'narration']) if (DATA.old[k]) $(k).value = DATA.old[k];
    if (DATA.old.reference_note) $('referenceNote').value = DATA.old.reference_note;
    if (DATA.old.date) dates.date.set(DATA.old.date);
    setSel($('party'), DATA.old.party_id || ''); setSel($('minute'), DATA.old.minute_id || ''); setSel($('agreement'), DATA.old.agreement_id || '');
    if (DATA.old.minute_id || DATA.old.agreement_id || DATA.old.reference_note) $('linkFold').open = true;
    paintAuto();
}
// select2 starts on window load, after this: keep the picks it shows in step.
window.addEventListener('load', () => setTimeout(() => ['party', 'money', 'other', 'minute', 'agreement'].forEach(id => setSel($(id), $(id)?.value)), 0));
})();
</script>
@endpush
