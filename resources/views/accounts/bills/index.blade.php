@extends('layout.master')
{{--
    Sales or Purchases ($side), as the Nepal Connect design has them: figures
    for today / this month / this fiscal year, the new-bill form, the bill
    records, and the owner's approval of corrections. Bills are checked and
    saved on the server (BillController); this page only gathers them.
--}}
@php
    $sales = $side === 'sales';
    $withPhoto = in_array($side, ['purchases', 'expenses'], true);
    // Income and Expenses: one source and amount with its tax, as in the reference (BillController::simple).
    $free = in_array($side, ['income', 'expenses'], true);
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=6" rel="stylesheet" />

<div class="ncpos ncbill" id="ncbill">
    <section class="pos-intro">
        <div>
            <h1 id="pageTitle"></h1>
            <p id="pageHint"></p>
            <div class="pos-intro-date"><span id="todayChip"></span><button type="button" id="todayCalendar"></button></div>
        </div>
        <div class="top-actions">
            <span class="mode-tag" id="modeTag"></span>
            <select id="language" aria-label="Language" data-no-search>
                <option value="ne">नेपाली</option>
                <option value="en">English</option>
            </select>
        </div>
    </section>

    <div class="wrapb">
        <div class="period-tabs" id="periodTabs">
            <button type="button" data-period="today" aria-pressed="true"></button>
            <button type="button" data-period="month" aria-pressed="false"></button>
            <button type="button" data-period="year" aria-pressed="false"></button>
        </div>
        <div class="metrics">
            <div class="metric"><label id="mTotalLabel"></label><strong id="mTotal"></strong><small id="mTotalHint"></small></div>
            <div class="metric received"><label id="mPaidLabel"></label><strong id="mPaid"></strong><small id="mPaidHint"></small></div>
            <div class="metric"><label id="mDueLabel"></label><strong id="mDue"></strong><small id="mDueHint"></small></div>
        </div>
        <p class="bill-hint" id="billHint"></p>
        <p class="bill-no" id="billNo"></p>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="beginBill" aria-expanded="false" aria-controls="billForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endif

        <form id="billForm" method="POST" action="{{ route('accounts.bills.store', $side) }}" enctype="multipart/form-data" hidden novalidate>
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="after" id="after" value="">
            <input type="hidden" name="correcting" id="correcting" value="">
            <input type="hidden" name="draft_id" id="draftId" value="">

            <section class="edit-banner" id="editBanner" hidden>
                <div class="edit-banner-top">
                    <strong><span id="editTitle"></span> <span id="editBill"></span></strong>
                    <button type="button" id="cancelEdit"></button>
                </div>
                <p class="hint" id="editHint"></p>
                <label for="reason" id="reasonLabel"></label>
                <input id="reason" name="reason" maxlength="300">
            </section>

            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="partySectionTitle"></h2><p id="partySectionSub"></p></div>
                <div class="fields">
                    <div>
                        <label for="partySearch" id="partyLabel"></label>
                        <div class="picker" id="partyPicker">
                            <input id="partySearch" type="search" autocomplete="off" role="combobox" aria-expanded="false">
                            <div class="picker-list" id="partyList" hidden></div>
                        </div>
                        <input type="hidden" name="party_id" id="partyId">
                        @if ($can['parties'])<button type="button" class="link-btn" id="addParty"></button>@endif
                        <div class="field-hint" id="partyInfo"></div>
                    </div>
                    <div>
                        <label for="dateAd" id="dateLabel"></label>
                        <div class="datepair" data-datepair="date">
                            <select data-no-search aria-label="Calendar"><option value="AD">ई.सं.</option><option value="BS">वि.सं.</option></select>
                            <input type="date" class="dp-ad" id="dateAd">
                            <input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१३">
                            <button type="button" class="date-clear" aria-label="Clear">×</button>
                            <input type="hidden" name="date" class="dp-value">
                        </div>
                    </div>
                </div>
                <div class="fields" style="margin-top:16px">
                    <div>
                        <label for="billNumber" id="refLabel"></label>
                        <input id="billNumber" name="bill_number" maxlength="60">
                    </div>
                    @if ($withPhoto)
                        <div>
                            <label for="billPhoto" id="photoLabel"></label>
                            <input type="file" id="billPhoto" name="bill_photo" accept="image/*">
                        </div>
                    @endif
                </div>
                <div style="margin-top:16px">
                    <label for="note" id="noteLabel"></label>
                    <textarea id="note" name="note" rows="2"></textarea>
                </div>
            </section>

            @if ($free)
            <input type="hidden" name="simple" value="1">
            <section class="bcard sale-section simple-amount">
                <div class="section-identity"><h2 id="amountTitle"></h2><p id="amountSub"></p></div>
                <div class="fields">
                    <div>
                        <label for="sSource" id="sSourceLabel"></label>
                        <select id="sSource" name="source" data-no-search></select>
                        @if ($can['items'])<button type="button" class="link-btn" id="sNewSource"></button>@endif
                        <p class="field-hint" id="sSourceHint"></p>
                    </div>
                    <div>
                        <label for="sAmount" id="sAmountLabel"></label>
                        <input id="sAmount" name="amount" type="number" min="0.01" step="0.01" inputmode="decimal">
                        <p class="field-hint" id="sAmountHint"></p>
                    </div>
                </div>
                <div class="fields" style="margin-top:14px">
                    <div>
                        <label for="sTaxMode" id="sTaxModeLabel"></label>
                        <select id="sTaxMode" name="tax_mode" data-no-search></select>
                    </div>
                    <div id="sRateWrap" hidden>
                        <label for="sRate" id="sRateLabel"></label>
                        <input id="sRate" name="tax_rate" type="number" min="0" max="100" step="0.001" inputmode="decimal" value="0">
                        <p class="field-hint" id="sRateHint"></p>
                    </div>
                </div>
                <p class="field-hint" id="sTaxHint"></p>
                <details id="sWithholding" class="fold" hidden>
                    <summary id="sWithholdingTitle"></summary>
                    <div class="fields" style="margin-top:10px">
                        <div><label for="sWhType" id="sWhTypeLabel"></label><select id="sWhType" name="withholding_type" data-no-search></select></div>
                        <div><label for="sWhRef" id="sWhRefLabel"></label><input id="sWhRef" name="withholding_reference" maxlength="100"></div>
                    </div>
                    <p class="field-hint" id="sWhHint"></p>
                </details>
            </section>
            @endif
            <section class="bcard sale-section" @if ($free) hidden @endif id="linesSection">
                <div class="section-identity"><h2 id="linesTitle"></h2><p id="linesSub"></p></div>
                <div style="overflow-x:auto">
                    <table class="lines-table">
                        <thead><tr><th id="thItem"></th>@if (in_array($side, ['sales', 'purchases'], true))<th id="thBatch"></th>@endif @if ($side === 'purchases')<th id="thExpiry"></th>@endif<th id="thQty"></th><th id="thUnit"></th><th id="thRate"></th><th class="num" id="thAmount"></th><th></th></tr></thead>
                        <tbody id="lines"></tbody>
                    </table>
                </div>
                <div class="rowtools">
                    <button type="button" id="addLine"></button>
                    @if ($can['items'])<button type="button" id="newItem"></button>@endif
                </div>
            </section>

            <section class="bcard sale-section" id="docsSection">
                <div class="section-identity"><h2 id="docsTitle"></h2><p id="docsSub"></p></div>
                <input type="file" name="new_attachments[0][file]" accept="image/*" id="doc0">
                <input type="file" name="new_attachments[1][file]" accept="image/*" style="margin-top:8px">
                <input type="file" name="new_attachments[2][file]" accept="image/*" style="margin-top:8px">
                <p class="field-hint" id="docsHint"></p>
            </section>

            <aside class="bcard summary-section">
                <div class="section-identity"><h2 id="sumTitle"></h2><p id="sumSub"></p></div>
                @if ($free)
                <div class="fields">
                    <div>
                        <label for="sState" id="sStateLabel"></label>
                        <select id="sState" name="receipt_state" data-no-search></select>
                    </div>
                </div>
                <input type="hidden" name="received" id="sReceived">
                <div class="simple-summary" id="sSummary"></div>
                @endif
                <div id="classicTotals" @if ($free) hidden @endif>
                <div class="sumrow"><span id="subtotalLabel"></span><b id="subtotal">0.00</b></div>
                <label for="discountInput" id="discountLabel"></label>
                <div class="inline">
                    <input id="discountInput" type="number" min="0" step="0.01" value="0">
                    <select id="discountType" data-no-search><option value="amount">रु.</option><option value="percent">%</option></select>
                </div>
                <input type="hidden" name="discount" id="discount" value="0">
                <input type="hidden" name="discount_type" value="amount">
                <div class="sumrow"><span id="discountAmountLabel"></span><span id="discountAmount">0.00</span></div>
                <div class="sumrow">
                    <label for="tax" id="taxLabel" style="margin:0!important"></label>
                    <select id="tax" name="tax_rate_id" data-no-search style="width:170px"></select>
                </div>
                <input type="hidden" name="tax_percent" id="taxPercent" value="0">
                <div class="sumrow"><span id="taxAmountLabel"></span><span id="taxAmount">0.00</span></div>
                <div class="sumrow total"><span id="totalLabel"></span><span id="total">रु. 0.00</span></div>
                </div>

                <div id="paySection">
                    <label for="paidNow" id="paidLabel" style="margin-top:14px"></label>
                    <div class="inline">
                        <input id="paidNow" name="paid_now" type="number" min="0" step="0.01">
                        <button type="button" id="fullPay" style="white-space:nowrap"></button>
                    </div>
                    <div class="balance" id="balanceBox"><span id="balanceLabel"></span><b id="balance">रु. 0.00</b></div>
                    <div id="dueWrap">
                        <label for="dueAd" id="dueLabel"></label>
                        <div class="datepair" data-datepair="due">
                            <select data-no-search aria-label="Calendar"><option value="AD">ई.सं.</option><option value="BS">वि.सं.</option></select>
                            <input type="date" class="dp-ad" id="dueAd">
                            <input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०९-१३">
                            <button type="button" class="date-clear" aria-label="Clear">×</button>
                            <input type="hidden" name="due_date" class="dp-value">
                        </div>
                        <small class="field-hint" id="dueHint"></small>
                    </div>
                    <div id="methodWrap" style="margin-top:12px">
                        <label for="method" id="methodLabel"></label>
                        <select id="method" name="method" data-no-search></select>
                        <div id="accountWrap" hidden style="margin-top:12px">
                            <label for="account" id="accountLabel"></label>
                            <select id="account" name="money_account_id" data-no-search></select>
                            @if ($can['settings'])<a class="link-btn" href="{{ route('accounts.money-accounts.index') }}" id="manageAccounts"></a>@endif
                        </div>
                        <label for="payRef" id="payRefLabel" style="margin-top:12px"></label>
                        <input id="payRef" name="payment_reference" maxlength="100">
                    </div>
                </div>

                <details class="nc-reference-fields" id="refs" style="margin:14px 0 0">
                    <summary id="refsTitle"></summary>
                    <div class="nc-ref-grid">
                        @if ($decisions !== null)
                            <div class="nc-ref-field">
                                <label for="refDecisionPicker" id="refDecisionLabel"></label>
                                <div class="nc-ref-row">
                                    <button type="button" class="nc-ref-select" id="refDecisionPicker"></button>
                                    <button type="button" class="nc-ref-view-button" id="refDecisionView"></button>
                                </div>
                                <input type="hidden" name="minute_id" id="minuteId">
                            </div>
                        @endif
                        <div class="nc-ref-field">
                            <label for="refNote" id="refNoteLabel"></label>
                            <textarea id="refNote" name="reference_note" maxlength="4000" rows="3"></textarea>
                        </div>
                    </div>
                </details>

                @if ($free && \App\Models\Office::uses('budgets'))
                <div class="budget-link" style="margin:14px 0 4px">
                    <label for="budgetProgram" id="budgetLabel"></label>
                    <select id="budgetProgram" name="budget_program" data-no-search></select>
                    <p class="field-hint" id="budgetHint"></p>
                </div>
                @endif
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <button type="submit" class="primary wide" id="save"></button>
                <button type="submit" class="wide" id="saveNew"></button>
                @if ($free)<button type="submit" class="wide" id="saveDraft" formaction="{{ route('accounts.bills.drafts.store', $side) }}" formnovalidate></button>@endif
                <button type="submit" class="link-wide" id="preview" formaction="{{ route('accounts.invoices.preview') }}" formtarget="_blank" formnovalidate></button>
            </aside>
        </form>

        {{-- Records --}}
        @if ($free)
        <details class="fold drafts-fold" id="draftFold">
            <summary id="draftTitle"></summary>
            <p class="field-hint" id="draftHelp"></p>
            <div id="draftList"></div>
        </details>
        @endif
        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-controls="records" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bottom-panels" id="records" hidden style="padding:22px;background:#fff;border:1px solid var(--line);border-radius:18px;position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStatusLabel"></span><select id="fStatus" data-no-search></select></label>
                <label><span id="fPeriodLabel"></span><select id="fPeriod" data-no-search></select></label>
                <label><span id="fPartyLabel"></span><select id="fParty" data-no-search></select></label>
                <label><span id="fCategoryLabel"></span><select id="fCategory" data-no-search></select></label>
                <div id="fDates" hidden style="display:grid;gap:12px">
                    <label><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                    <label><span id="fToLabel"></span><input type="date" id="fTo"></label>
                </div>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="printList"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
            <div class="archive-page"><button type="button" id="prev">‹</button><span id="pageNo"></span><button type="button" id="next">›</button></div>
        </section>

        <details class="fold" id="corrFold">
            <summary id="corrTitle"></summary>
            <div id="corrList"></div>
        </details>
        <details class="fold" id="histFold">
            <summary id="histTitle"></summary>
            <div id="histList"></div>
        </details>
        <details class="fold">
            <summary id="signTitle"></summary>
            <p class="field-hint" id="signText" style="font-size:14px"></p>
            @if ($can['settings'] && Auth::user()->isSuperAdmin())<a class="link-btn" href="{{ route('accounts.settings.edit') }}" id="signLink"></a>@endif
        </details>
    </div>
    <p id="notice" class="notice" hidden role="status"></p>
</div>

{{-- Add a customer / supplier --}}
<dialog id="partyDialog" class="ncpos-dlg">
    <h2 id="pdTitle"></h2>
    <div class="dlg-fields">
        <div class="dlg-row">
            <div><label for="pdCode" id="pdCodeLabel"></label><input id="pdCode" maxlength="50"></div>
            <div><label for="pdName" id="pdNameLabel"></label><input id="pdName" maxlength="255"></div>
        </div>
        <div class="dlg-row">
            <div><label for="pdPhone" id="pdPhoneLabel"></label><input id="pdPhone" maxlength="30"></div>
            <div><label for="pdTax" id="pdTaxLabel"></label><input id="pdTax" maxlength="50"></div>
        </div>
        <div><label for="pdAddress" id="pdAddressLabel"></label><input id="pdAddress" maxlength="255"></div>
        <details><summary id="pdMore" style="cursor:pointer;color:#641920;font-weight:600"></summary>
            <div class="dlg-row" style="margin-top:10px">
                <div><label for="pdOpening" id="pdOpeningLabel"></label><input id="pdOpening" type="number" step="0.01" min="0"></div>
                <div><label for="pdLimit" id="pdLimitLabel"></label><input id="pdLimit" type="number" step="0.01" min="0"></div>
            </div>
        </details>
        <div class="form-errors" id="pdErrors"></div>
    </div>
    <div class="dialog-actions"><button type="button" id="pdCancel"></button><button type="button" class="primary" id="pdSave"></button></div>
</dialog>

{{-- Add an item --}}
<dialog id="itemDialog" class="ncpos-dlg">
    <h2 id="idTitle"></h2>
    <div class="dlg-fields">
        <div><label for="idName" id="idNameLabel"></label><input id="idName" maxlength="255"></div>
        <div class="dlg-row">
            <div><label for="idUnit" id="idUnitLabel"></label><input id="idUnit" maxlength="30" list="unitList"></div>
            <div><label for="idRate" id="idRateLabel"></label><input id="idRate" type="number" step="0.01" min="0"></div>
        </div>
        <div><label for="idCategory" id="idCategoryLabel"></label>
            <select id="idCategory" data-no-search>
                @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                <option value="">+ …</option>
            </select>
            <input id="idNewCategory" maxlength="255" hidden style="margin-top:8px">
        </div>
        <label class="dlg-check"><input type="checkbox" id="idStock" checked> <span id="idStockLabel"></span></label>
        <div class="form-errors" id="idErrors"></div>
    </div>
    <div class="dialog-actions"><button type="button" id="idCancel"></button><button type="button" class="primary" id="idSave"></button></div>
</dialog>
<datalist id="unitList">@foreach (\App\Models\Unit::names() as $unit)<option value="{{ $unit }}">@endforeach</datalist>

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
<dialog id="listPreview" class="ncpos-dlg" style="width:min(940px,94vw)"></dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    drafts: @json($drafts ?? []),
    programs: @json($programs ?? []),
    side: @json($side),
    type: @json($type),
    nextNumber: @json($nextNumber),
    metrics: @json($metrics),
    bills: @json($bills),
    items: @json($items),
    parties: @json($parties),
    taxes: @json($taxes),
    accounts: @json($accounts),
    decisions: @json($decisions),
    corrections: @json($corrections),
    can: @json($can),
    old: @json($oldInput ?: null),
    hasErrors: @json($errors->any()),
    openNew: @json(request()->boolean('new')),
    savedBill: @json(session('saved_bill')),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    csrf: @json(csrf_token()),
    routes: {
        store: @json(route('accounts.bills.store', $side)),
        correct: @json(url('accounts/bills')),
        parties: @json(route('accounts.parties.store')),
        items: @json(route('accounts.items.quick')),
    },
};
const SALES = DATA.side === 'sales';
// Other income and running expenses: lines are a typed description (or a picked heading), no batches.
const FREE = DATA.side === 'income' || DATA.side === 'expenses';
const INCOMING = DATA.side === 'sales' || DATA.side === 'income';

/* ---------- Income / Expenses: the reference's form ----------
   1. details (payer, date, documents) · 2. source, amount and tax · 3. what changed hands.
   The server (BillController::simple) works the same figures out again and keeps them. */
/* Headings only: goods kept in stock belong on Sales / Purchases. */
function simpleSources() { return DATA.items.filter(i => i.stock === null); }
function simpleTotals() {
    const net = round(Number($('sAmount').value || 0)), mode = $('sTaxMode').value, rate = mode === 'none' ? 0 : Number($('sRate').value || 0),
        calc = round(net * rate / 100), tax = mode === 'collected' ? calc : 0, gross = round(net + tax), state = $('sState').value,
        withheld = mode === 'withheld' && state !== 'due' ? calc : 0, payable = round(gross - withheld),
        paid = state === 'due' || !state ? 0 : state === 'received' ? payable : round(Number($('paidNow').value || 0));
    return {net, rate, calc, tax, gross, withheld, payable, paid, selfTax: mode === 'self' ? calc : 0, total: gross, subtotal: net, discount: 0, taxAmount: tax, balance: round(payable - paid)};
}
function paintSimple(v) {
    const mode = $('sTaxMode').value;
    $('sRateWrap').hidden = mode === 'none'; $('sRate').disabled = mode === 'none';
    $('sWithholding').hidden = mode !== 'withheld';
    $('sTaxHint').textContent = {
        withheld: INCOMING ? t('कर काट्ने व्यक्ति/संस्थाले नै दाखिला गर्छ। यहाँ तपाईंको नाममा काटिएको करको हिसाब राख्ने हो; फेरि तिर्ने होइन।', 'The payer deposits the tax. This records tax withheld in your name; it is not a second payment.')
            : t('तपाईंले काटेको कर कर कार्यालयमा दाखिला गर्नुपर्छ; त्यो रकम तिर्न बाँकी करमा रहन्छ।', 'Tax you deducted must be deposited with the tax office; it stays as tax payable.'),
        self: INCOMING ? t('यो आम्दानीबाट तपाईं आफैँ कर बुझाउनुहुन्छ। प्राप्त रकम बदलिँदैन; कर बुझाउँदा छुट्टै भुक्तानी हुन्छ।', 'You pay this tax from your income. The receipt is unchanged; remittance is a separate payment.')
            : t('यो खर्चसँग सम्बन्धित कर तपाईं आफैँ बुझाउनुहुन्छ। कर बुझाउँदा छुट्टै भुक्तानी हुन्छ।', 'You pay the tax on this expense yourself; remittance is a separate payment.'),
        collected: INCOMING ? t('करको रकम आम्दानीमा थपेर लिनुभएको हो। त्यो रकम आम्दानी नभई बुझाउनुपर्ने करमा रहन्छ।', 'The tax collected on top is a liability to remit, not additional income.')
            : t('करको रकम खर्चमा थपेर तिरिएको हो।', 'The tax is paid on top of the expense.'),
    }[mode] || '';
    const rows = [[INCOMING ? t('जम्मा आम्दानी', 'Total income') : t('जम्मा खर्च', 'Total expense'), v.net]];
    if (v.tax) rows.push([t('थपिएको कर', 'Tax added'), v.tax]);
    if (v.withheld) rows.push([INCOMING ? t('भुक्तानी दिनेले काटेको कर', 'Tax withheld by the payer') : t('काटेको कर (TDS)', 'Tax deducted (TDS)'), v.withheld]);
    if (v.selfTax) rows.push([t('आफैँ बुझाउने कर', 'Tax to pay yourself'), v.selfTax]);
    rows.push([INCOMING ? t('अहिले प्राप्त रकम', 'Received now') : t('अहिले भुक्तानी रकम', 'Paid now'), v.paid]);
    rows.push([INCOMING ? t('प्राप्त हुन बाँकी', 'Still to receive') : t('तिर्न बाँकी', 'Still to pay'), v.balance]);
    $('sSummary').innerHTML = '<div class="sumrow"><strong>' + t('हिसाबको सारांश', 'Summary') + '</strong></div>' + rows.map(([l, n]) => '<div class="sumrow"><span>' + esc(l) + '</span><b>' + money(n) + '</b></div>').join('');
}
function paintSimpleLabels() {
    const inc = INCOMING;
    $('partySectionTitle').textContent = inc ? t('१. आम्दानीको विवरण', '1. What earned this income?') : t('१. खर्चको विवरण', '1. What was this expense?');
    $('amountTitle').textContent = inc ? t('२. रकम र करको हिसाब', '2. Amount and tax') : t('२. रकम र करको हिसाब', '2. Amount and tax');
    $('amountSub').textContent = t('कर नघटाई जम्मा रकम लेख्नुहोस्; कर लागू भए मात्र छान्नुहोस्।', 'Enter the total before tax; choose tax only if it applies.');
    $('sumTitle').textContent = inc ? t('३. प्राप्तिको विवरण', '3. Has the money come in?') : t('३. रकम भुक्तानीको विवरण', '3. Has the money been paid?');
    $('sumSub').textContent = '';
    $('sSourceLabel').textContent = inc ? t('आम्दानीको स्रोत *', 'Income source *') : t('खर्चको शीर्षक *', 'Expense heading *');
    $('sSourceHint').textContent = inc ? t('उदाहरण: भाडाका लागि “भाडा आम्दानी” र कमिसनका लागि “कमिसन आम्दानी” छान्नुहोस्।', 'For rent choose Rental income; for dealer commission choose Commission income.')
        : t('उदाहरण: बिजुली, भाडा, मर्मत, इन्धन।', 'For example: electricity, rent, repairs, fuel.');
    if ($('sNewSource')) $('sNewSource').textContent = inc ? t('＋ नयाँ स्रोत', '＋ New source') : t('＋ नयाँ शीर्षक', '＋ New heading');
    const keep = $('sSource').value;
    $('sSource').innerHTML = '<option value="">' + (inc ? t('स्रोत छान्नुहोस्', 'Choose a source') : t('शीर्षक छान्नुहोस्', 'Choose a heading')) + '</option>' + simpleSources().map(i => '<option value="' + i.id + '">' + esc(i.name) + (i.categoryName ? ' — ' + esc(i.categoryName) : '') + '</option>').join('');
    $('sSource').value = keep;
    $('sAmountLabel').textContent = inc ? t('जम्मा आम्दानी रकम (रु.) *', 'Total income amount (Rs.) *') : t('जम्मा खर्च रकम (रु.) *', 'Total expense amount (Rs.) *');
    $('sAmount').placeholder = inc ? t('कर नघटाई जम्मा आम्दानी लेख्नुहोस्', 'Enter total income before withholding') : t('कर नघटाई जम्मा खर्च लेख्नुहोस्', 'Enter total expense before withholding');
    $('sAmountHint').textContent = t('कर कट्टी गर्नुअघि वा कर थप्नुअघिको रकम राख्नुहोस्।', 'Enter the amount before tax is deducted or added.');
    $('sTaxModeLabel').textContent = t('करको अवस्था', 'Tax handling');
    const mode = $('sTaxMode').value || 'none';
    $('sTaxMode').innerHTML = [['none', t('अहिले कर राख्नु पर्दैन', 'No tax to record now')],
        ['withheld', inc ? t('भुक्तानी दिनेले कर काटेको छ', 'The payer withheld tax') : t('भुक्तानी गर्दा मैले कर काटेको छु', 'I withheld tax when paying')],
        ['self', inc ? t('कर म आफैँ बुझाउँछु — आम्दानीबाट', 'I will pay tax from this income') : t('कर म आफैँ बुझाउँछु — खर्चबाट', 'I will pay tax from this expense')],
        ['collected', inc ? t('करको रकम पनि थपेर प्राप्त हुन्छ', 'Tax is collected in addition') : t('करको रकम पनि थपेर भुक्तानी हुन्छ', 'Tax is paid in addition')]]
        .map(([v, l]) => '<option value="' + v + '">' + esc(l) + '</option>').join('');
    $('sTaxMode').value = mode;
    $('sRateLabel').textContent = t('करको दर (%) *', 'Tax rate (%) *');
    $('sRateHint').textContent = t('लागू दर लेख्नुहोस्। करको रकम जम्मा रकमबाट स्वतः गणना हुन्छ।', 'Enter the applicable rate. Tax is calculated from the total.');
    $('sWithholdingTitle').textContent = t('करको प्रकार तथा प्रमाण', 'Tax classification and evidence');
    $('sWhTypeLabel').textContent = t('करको प्रकार', 'Tax classification');
    const wt = $('sWhType').value || 'advance';
    $('sWhType').innerHTML = '<option value="advance">' + t('अग्रिम कर कट्टी — मिलानयोग्य', 'Advance withholding — creditable') + '</option>' + (inc ? '<option value="final">' + t('अन्तिम कर कट्टी', 'Final withholding') + '</option>' : '');
    $('sWhType').value = inc ? wt : 'advance';
    $('sWhRefLabel').textContent = t('कर कट्टी प्रमाणपत्र / e-TDS सन्दर्भ', 'Withholding certificate / e-TDS reference');
    $('sWhRef').placeholder = t('उपलब्ध भएपछि राख्न सकिन्छ', 'May be added when available');
    $('sWhHint').textContent = t('प्रमाणको फोटो तल “कागजात” मा राख्नुहोस्।', 'Add the certificate photo under documents below.');
    $('sStateLabel').textContent = inc ? t('प्राप्तिको अवस्था', 'Money received?') : t('भुक्तानीको अवस्था', 'Money paid?');
    const st = $('sState').value;
    $('sState').innerHTML = '<option value="">' + (inc ? t('प्राप्तिको अवस्था छान्नुहोस्', 'Select receipt status') : t('भुक्तानीको अवस्था छान्नुहोस्', 'Select payment status')) + '</option>'
        + [['received', inc ? t('पूर्ण रकम प्राप्त भयो', 'Received in full') : t('पूर्ण रकम भुक्तानी भयो', 'Paid in full')],
           ['partial', inc ? t('आंशिक रकम प्राप्त भयो', 'Part received, part still due') : t('आंशिक रकम भुक्तानी भयो', 'Part paid, part still due')],
           ['due', inc ? t('रकम प्राप्त हुन बाँकी', 'Earned, not yet received') : t('रकम तिर्न बाँकी', 'Expense incurred, but not yet paid')]]
            .map(([v, l]) => '<option value="' + v + '">' + esc(l) + '</option>').join('');
    $('sState').value = st;
    $('paidLabel').textContent = inc ? t('अहिले प्राप्त रकम (रु.) *', 'Amount received now (Rs.) *') : t('अहिले भुक्तानी रकम (रु.) *', 'Amount paid now (Rs.) *');
}
function resetSimple() {
    $('sSource').value = ''; $('sAmount').value = ''; $('sTaxMode').value = 'none'; $('sRate').value = 0;
    $('sWhType').value = 'advance'; $('sWhRef').value = ''; $('sState').value = ''; $('paidNow').value = '';
    paintTotals();
}
function fillSimple(bill) {
    paintSimpleLabels();
    $('sSource').value = bill.lines[0]?.account_item_id || '';
    $('sAmount').value = bill.subtotal;
    $('sTaxMode').value = bill.taxMode || (Number(bill.tax_percent) > 0 ? 'collected' : 'none');
    $('sRate').value = bill.taxMode ? bill.taxRate : bill.tax_percent;
    $('sWhType').value = bill.withholdingType || 'advance'; $('sWhRef').value = bill.withholdingRef || '';
    $('sState').value = bill.receiptState || (bill.due <= 0 ? 'received' : bill.paid > 0 ? 'partial' : 'due');
    paintTotals();
}
function restoreSimple(o) {
    paintSimpleLabels();
    $('sSource').value = o.source || ''; $('sAmount').value = o.amount || ''; $('sTaxMode').value = o.tax_mode || 'none'; $('sRate').value = o.tax_rate || 0;
    $('sWhType').value = o.withholding_type || 'advance'; $('sWhRef').value = o.withholding_reference || '';
    $('sState').value = o.receipt_state || ''; $('paidNow').value = o.received || o.paid_now || ''; $('method').value = o.method || ''; $('payRef').value = o.payment_reference || '';
    paintTotals();
}
function simpleProblems() {
    const v = simpleTotals(), out = [];
    if (!$('sSource').value) out.push(INCOMING ? t('आम्दानीको स्रोत छान्नुहोस्।', 'Choose the income source.') : t('खर्चको शीर्षक छान्नुहोस्।', 'Choose the expense heading.'));
    if (!(v.net > 0)) out.push(t('जम्मा रकम लेख्नुहोस्।', 'Enter the amount.'));
    if ($('sTaxMode').value !== 'none' && !(Number($('sRate').value) > 0)) out.push(t('करको दर लेख्नुहोस्।', 'Enter the tax rate.'));
    if (!editing && !$('sState').value) out.push(INCOMING ? t('प्राप्तिको अवस्था छान्नुहोस्।', 'Select the receipt status.') : t('भुक्तानीको अवस्था छान्नुहोस्।', 'Select the payment status.'));
    if (!editing && $('sState').value === 'partial' && !(v.paid > 0 && v.paid < v.payable)) out.push(t('आंशिक रकम शून्यभन्दा बढी र जम्मा रकमभन्दा कम हुनुपर्छ।', 'A part payment is more than nothing and less than the total.'));
    if (!editing && v.paid > 0 && !$('method').value) out.push(INCOMING ? t('प्राप्ति माध्यम छान्नुहोस्।', 'Pick how it was received.') : t('भुक्तानी माध्यम छान्नुहोस्।', 'Pick how it was paid.'));
    return out;
}

const NCSearch = window.NCSearch;
const $ = id => document.getElementById(id);
let lang = DATA.lang, period = 'today', rows = [], editing = null, refDecision = '', page = 0;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100,
    key = v => String(v || '').normalize('NFC').toLowerCase().trim(),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const S = (sale, purchase, income, expense) => DATA.side === 'income' ? (income ?? sale) : DATA.side === 'expenses' ? (expense ?? purchase) : SALES ? sale : purchase;

for (const id of ['partyDialog', 'itemDialog', 'refPicker', 'refView', 'listPreview']) document.body.append($(id));
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');

function notify(s, bad = false) {
    const n = $('notice');
    n.hidden = false; n.className = 'notice' + (bad ? ' bad' : ''); n.textContent = (bad ? '! ' : '✓ ') + s;
    clearTimeout(notify.timer); notify.timer = setTimeout(() => n.hidden = true, bad ? 8000 : 5000);
}
$('notice').onclick = () => $('notice').hidden = true;

function item(id) { return DATA.items.find(i => String(i.id) === String(id)); }
function party(id) { return DATA.parties.find(p => String(p.id) === String(id)); }

/* ---------- dates: AD or BS, posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) {
    try {
        const v = window.NepaliFunctions ? NepaliFunctions.ConvertToNumber(String(bs)).trim() : String(bs).trim();
        const m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return '';
        const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2);
        const ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD');
        return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : '';
    } catch (e) { return ''; }
}
const datepairs = {};
document.querySelectorAll('[data-datepair]').forEach(box => {
    const sel = box.querySelector('select'), ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), value = box.querySelector('.dp-value');
    const api = {
        get: () => value.value,
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; value.dispatchEvent(new Event('change')); },
        mode(m) { sel.value = m; ad.hidden = m !== 'AD'; bs.hidden = m !== 'BS'; },
    };
    sel.onchange = () => api.mode(sel.value);
    ad.onchange = ad.oninput = () => { value.value = ad.value; bs.value = bsOf(ad.value); value.dispatchEvent(new Event('change')); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; value.dispatchEvent(new Event('change')); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    box.querySelector('.date-clear').onclick = () => api.set('');
    datepairs[box.dataset.datepair] = api;
    api.mode('AD');
});

/* ---------- top of the page ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', ad = today(),
        parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()),
        get = k => parts.find(x => x.type === k)?.value || '', convert = x => en ? String(x) : String(x).replace(/[0-9]/g, n => '०१२३४५६७८९'[n]),
        monthsNe = ['बैशाख','जेठ','असार','साउन','भदौ','असोज','कार्तिक','मंसिर','पुस','माघ','फागुन','चैत'],
        monthsEn = ['Baisakh','Jestha','Ashadh','Shrawan','Bhadra','Ashwin','Kartik','Mangsir','Poush','Magh','Falgun','Chaitra'];
    const bd = showBS ? bsOf(ad) : '';
    $('pageTitle').textContent = S(t('बिक्री व्यवस्थापन', 'Sales management'), t('खरिद व्यवस्थापन', 'Purchase management'), t('आम्दानी', 'Income'), t('खर्चहरू', 'Expenses'));
    $('pageHint').textContent = S(t('बिक्री बिल, प्राप्त रकम र लिन बाँकी रकमको व्यवस्थापन।', 'Manage sales invoices, receipts and outstanding amounts.'), t('खरिद बिल, भुक्तानी र तिर्न बाँकी रकमको व्यवस्थापन।', 'Manage purchase bills, payments and amounts payable.'), t('रकम आएको विवरण तीन सजिलो खण्डमा राख्नुहोस्।', 'Record money that came in, in three simple parts.'), t('खर्च, भुक्तानी र तिर्न बाँकी रकमको व्यवस्थापन।', 'Manage expenses, payments and amounts payable.'));
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd ? (() => { const [y, mo, da] = bd.split('-').map(Number); return convert(y) + ' – ' + (en ? monthsEn : monthsNe)[mo - 1] + ' – ' + convert(da); })() : get('year') + ' – ' + get('month') + ' – ' + get('day')) + ' – ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('modeTag').textContent = S(t('बिक्री', 'Sales'), t('खरिद', 'Purchases'), t('आम्दानी', 'Income'), t('खर्च', 'Expenses'));
    $('language').value = lang;
    paintMetrics();
    $('billHint').textContent = S(t('बिक्री बिल, प्राप्त रकम र लिन बाँकीको हिसाब।', 'Sales bills, money received and amounts to collect.'), t('खरिद बिल, भुक्तानी र आपूर्तिकर्ताको बाँकी हिसाब।', 'Purchase bills, payments and what suppliers are owed.'), t('भाडा, ब्याज, कमिसन वा अन्य आम्दानी यहाँ राख्नुहोस्। सामान बिक्रीको रकम र पहिलेको उधारो उठाएको रकम यहाँ नराख्नुहोस्।', 'Record rent, interest, commission or other income here; not sales, and not credit collected later.'), t('भाडा, बिजुली, पानी, यातायात जस्ता चालु खर्च यहाँ राख्नुहोस्। सामान खरिद खरिद व्यवस्थापनमा राख्नुहोस्।', 'Record running costs such as rent, electricity, water or transport here; goods bought go under Purchases.'));
    $('billNo').textContent = t('बिल नं.: ', 'Bill no.: ') + DATA.nextNumber;
    if ($('beginLabel')) $('beginLabel').textContent = S(t('नयाँ बिक्री दर्ता गर्नुहोस्', 'Record a new sale'), t('नयाँ खरिद दर्ता गर्नुहोस्', 'Record a new purchase'), t('आम्दानी थप्नुहोस्', 'Add income'), t('खर्च थप्नुहोस्', 'Add an expense'));
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
function paintMetrics() {
    if (FREE) return paintSimpleMetrics();
    const m = DATA.metrics[period], when = {today: t('आजका', "Today's"), month: t('यस महिनाका', "This month's"), year: t('यस आर्थिक वर्षका', "This fiscal year's")}[period];
    const labels = {today: t('आज', 'Today'), month: t('यो महिना', 'This month'), year: t('चालु आर्थिक वर्ष', 'This fiscal year')};
    document.querySelectorAll('#periodTabs button').forEach(b => { b.textContent = labels[b.dataset.period]; b.setAttribute('aria-pressed', String(b.dataset.period === period)); });
    $('mTotalLabel').textContent = S(t('जम्मा बिक्री', 'Total sales'), t('जम्मा खरिद', 'Total purchases'), t('जम्मा आम्दानी', 'Total income'), t('जम्मा खर्च', 'Total expenses')) + ' · ' + m.count + ' ' + t('बिलहरू', 'bills');
    $('mTotal').textContent = 'रु. ' + money(m.total);
    $('mTotalHint').textContent = t('छुट र करपछिको कुल बिल रकम', 'Bill total after discount and tax');
    $('mPaidLabel').textContent = S(t('प्राप्त रकम', 'Received'), t('भुक्तानी रकम', 'Paid'));
    $('mPaid').textContent = 'रु. ' + money(m.paid);
    $('mPaidHint').textContent = when + ' ' + S(t('बिक्री बिलहरूमा प्राप्त रकम', 'sales bills: amount received'), t('खरिद बिलहरूमा भुक्तानी गरिएको रकम', 'purchase bills: amount paid'), t('आम्दानीमा प्राप्त रकम', 'income: amount received'), t('खर्चमा भुक्तानी गरिएको रकम', 'expenses: amount paid'));
    $('mDueLabel').textContent = S(t('लिन बाँकी', 'Receivable'), t('तिर्न बाँकी', 'Payable'));
    $('mDue').textContent = 'रु. ' + money(m.due);
    $('mDueHint').textContent = when + ' ' + S(t('बिक्री बिलहरूमा लिनुपर्ने बाँकी रकम', 'sales bills: still to collect'), t('खरिद बिलहरूमा तिर्नुपर्ने बाँकी रकम', 'purchase bills: still to pay'), t('आम्दानीमा लिन बाँकी रकम', 'income: still to collect'), t('खर्चमा तिर्न बाँकी रकम', 'expenses: still to pay'));
}
document.querySelectorAll('#periodTabs button').forEach(b => b.onclick = () => { period = b.dataset.period; paintMetrics(); });

/* ---------- a picker: type, Nepali or Roman ---------- */
function picker(input, list, rowsFor, choose) {
    let open = false;
    function draw() {
        const q = input.value, found = rowsFor().map(r => ({...r, score: NCSearch.rank(r.search, q)})).filter(r => Number.isFinite(r.score)).sort((a, b) => a.score - b.score).slice(0, 60);
        list.innerHTML = found.map((r, i) => '<button type="button" data-i="' + i + '"><span>' + esc(r.label) + (r.small ? '<small>' + esc(r.small) + '</small>' : '') + '</span>' + (r.side ? '<small>' + esc(r.side) + '</small>' : '') + '</button>').join('') || '<p>' + t('भेटिएन।', 'Nothing found.') + '</p>';
        list.querySelectorAll('button').forEach(b => { b.onmousedown = e => e.preventDefault(); b.onclick = () => { choose(found[Number(b.dataset.i)]); close(); }; });
        list.hidden = false; input.setAttribute('aria-expanded', 'true'); open = true;
    }
    function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); open = false; }
    input.addEventListener('focus', () => { input.select?.(); draw(); });
    input.addEventListener('input', draw);
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') close();
        else if (e.key === 'ArrowDown') { e.preventDefault(); if (!open) draw(); list.querySelector('button')?.focus(); }
        else if (e.key === 'Enter' && open) { e.preventDefault(); list.querySelector('button')?.click(); }
    });
    list.addEventListener('keydown', e => {
        const b = [...list.querySelectorAll('button')], i = b.indexOf(document.activeElement);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); b[(i + (e.key === 'ArrowDown' ? 1 : -1) + b.length) % b.length]?.focus(); }
        if (e.key === 'Escape') { close(); input.focus(); }
    });
    input.addEventListener('blur', () => setTimeout(() => { if (!list.contains(document.activeElement)) close(); }, 150));
    return {close};
}

/* ---------- customer / supplier ---------- */
function walkIn() { return S(t('नगद बिक्री / Cash sale', 'Cash sale / walk-in'), t('नगद खरिद / Cash purchase', 'Cash purchase'), t('नगद आम्दानी', 'Cash income'), t('नगद खर्च', 'Cash expense')); }
function setParty(id) {
    const p = id ? party(id) : null;
    $('partyId').value = p ? p.id : '';
    $('partySearch').value = p ? p.name + (p.code ? ' · ' + p.code : '') : '';
    $('partyInfo').textContent = p ? [p.phone, p.address].filter(Boolean).join(' · ') || p.name : walkIn();
}
picker($('partySearch'), $('partyList'), () => [{id: '', label: walkIn(), search: [walkIn()]}, ...DATA.parties.map(p => ({id: p.id, label: p.name, small: [p.code, p.phone].filter(Boolean).join(' · '), search: [p.name, p.code, p.phone]}))], r => setParty(r.id));
$('partySearch').addEventListener('blur', () => setTimeout(() => setParty($('partyId').value), 200));

/* ---------- item lines ---------- */
function blankRow() { return {id: null, item: '', name: '', qty: 1, rate: '', batch: '', expiry: '', unit: ''}; }
function lineAmount(r) { return round(Number(r.qty || 0) * Number(r.rate || 0)); }
function paintLines() {
    const tb = $('lines');
    tb.innerHTML = rows.map((r, i) => {
        const it = item(r.item), lots = SALES && it ? it.lots || [] : [];
        const stock = SALES && it && it.stock !== null ? '<span class="line-stock ' + (Number(it.stock) < Number(r.qty || 0) ? 'low' : '') + '">' + t('बिक्रीयोग्य स्टक: ', 'Saleable stock: ') + it.stock + ' ' + esc(it.unit || '') + '</span>' : '';
        const batch = FREE ? '' : SALES
            ? '<select name="lines[' + i + '][batch]" data-f="batch" data-no-search><option value="">' + t('स्वतः — छिटो म्याद पहिले', 'Auto — soonest expiry first') + '</option>' + lots.map(l => '<option value="' + esc(l.batch) + '"' + (l.batch === r.batch ? ' selected' : '') + '>' + esc(l.batch) + (l.expiry ? ' · ' + esc(l.expiry) : '') + ' · ' + l.quantity + '</option>').join('') + (r.batch && !lots.some(l => l.batch === r.batch) ? '<option value="' + esc(r.batch) + '" selected>' + esc(r.batch) + '</option>' : '') + '</select>'
            : '<input name="lines[' + i + '][batch]" data-f="batch" maxlength="60" value="' + esc(r.batch) + '">';
        return '<tr class="' + (r.item ? 'filled' : '') + '">'
            + '<td data-l="' + esc(S(t('सामान *', 'Item *'), t('सामान *', 'Item *'), t('स्रोत / विवरण *', 'Source / description *'), t('खर्च / विवरण *', 'Expense / description *'))) + '"><div class="picker"><input class="item-input" data-i="' + i + '" type="search" autocomplete="off" value="' + esc(r.name) + '" placeholder="' + esc(FREE ? t('स्रोत वा विवरण लेख्नुहोस्, वा छान्नुहोस्', 'Type a description, or pick a heading') : t('सामान खोज्नुहोस्', 'Search item')) + '"><div class="picker-list" hidden></div></div>'
            + '<input type="hidden" name="lines[' + i + '][id]" value="' + esc(r.id ?? '') + '"><input type="hidden" name="lines[' + i + '][account_item_id]" value="' + esc(r.item) + '"><input type="hidden" name="lines[' + i + '][description]" value="' + esc(r.name) + '">' + stock + '</td>'
            + (FREE ? '' : '<td data-l="' + esc(t('ब्याच', 'Batch')) + '">' + batch + '</td>')
            + (DATA.side !== 'purchases' ? '' : '<td data-l="' + esc(t('म्याद', 'Expiry')) + '"><input type="date" name="lines[' + i + '][expiry_date]" data-f="expiry" value="' + esc(r.expiry) + '"></td>')
            + '<td data-l="' + esc(t('परिमाण *', 'Qty *')) + '"><input type="number" name="lines[' + i + '][quantity]" data-f="qty" min="0.001" step="0.001" value="' + esc(r.qty) + '" style="width:100px"></td>'
            + '<td data-l="' + esc(t('एकाइ', 'Unit')) + '" class="unit">' + esc(r.unit || '—') + '</td>'
            + '<td data-l="' + esc(S(t('बिक्रीदर (रु.) *', 'Rate (Rs.) *'), t('खरिददर (रु.) *', 'Rate (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *'))) + '"><input type="number" name="lines[' + i + '][rate]" data-f="rate" min="0" step="0.01" value="' + esc(r.rate) + '" style="width:120px"></td>'
            + '<td data-l="' + esc(t('जम्मा', 'Amount')) + '" class="num amt">' + money(lineAmount(r)) + '</td>'
            + '<td class="rm"><button type="button" class="remove" data-remove="' + i + '" aria-label="Remove">×</button></td></tr>';
    }).join('');
    tb.querySelectorAll('tr').forEach((tr, i) => {
        const input = tr.querySelector('.item-input');
        picker(input, tr.querySelector('.picker-list'), () => DATA.items.map(it => ({id: it.id, label: it.name, small: [it.code, it.categoryName].filter(Boolean).join(' · '), side: (it.stock !== null ? it.stock + ' ' + (it.unit || '') + ' · ' : '') + 'रु. ' + money(it.rate), search: [it.name, it.code, it.categoryName]})), r => {
            const it = item(r.id);
            Object.assign(rows[i], {item: it.id, name: it.name, unit: it.unit || '', rate: rows[i].rate === '' || !rows[i].item ? it.rate : rows[i].rate, batch: ''});
            if (i === rows.length - 1) rows.push(blankRow());
            paintLines();
            $('lines').querySelectorAll('tr')[i]?.querySelector('[data-f=qty]')?.focus();
        });
        input.addEventListener('blur', () => setTimeout(() => {
            if (input.value === rows[i].name) return;
            if (!input.value.trim()) { Object.assign(rows[i], {item: '', name: ''}); paintLines(); }
            else if (FREE) { Object.assign(rows[i], {item: '', name: input.value.trim()}); if (i === rows.length - 1) rows.push(blankRow()); paintLines(); }
            else input.value = rows[i].name;
        }, 200));
    });
    paintTotals();
}
$('lines').addEventListener('input', e => {
    const f = e.target.dataset.f, tr = e.target.closest('tr'); if (!f || !tr) return;
    const i = [...$('lines').children].indexOf(tr);
    rows[i][f] = e.target.value;
    tr.querySelector('.amt').textContent = money(lineAmount(rows[i]));
    paintTotals();
});
$('lines').addEventListener('change', e => { if (e.target.dataset.f === 'batch') { const i = [...$('lines').children].indexOf(e.target.closest('tr')); rows[i].batch = e.target.value; } });
$('lines').addEventListener('click', e => {
    const b = e.target.closest('[data-remove]'); if (!b) return;
    rows.splice(Number(b.dataset.remove), 1); if (!rows.length) rows.push(blankRow()); paintLines();
});
$('addLine').onclick = () => { rows.push(blankRow()); paintLines(); $('lines').lastElementChild?.querySelector('.item-input')?.focus(); };

/* ---------- totals and payment ---------- */
function totals() {
    if (FREE) return simpleTotals();
    const subtotal = round(rows.reduce((n, r) => n + lineAmount(r), 0)),
        input = Number($('discountInput').value || 0),
        discount = $('discountType').value === 'percent' ? round(subtotal * input / 100) : round(input),
        tax = DATA.taxes.find(x => String(x.id) === $('tax').value),
        taxAmount = round(Math.max(0, subtotal - discount) * Number(tax?.rate || 0) / 100),
        total = round(Math.max(0, subtotal - discount) + taxAmount),
        paid = Number($('paidNow').value || 0),
        cheque = $('method').value === 'cheque';
    return {subtotal, discount, tax, taxAmount, total, paid, balance: round(total - (cheque ? 0 : Math.min(paid, total)))};
}
function paintTotals() {
    const v = totals();
    if (FREE) paintSimple(v);
    $('subtotal').textContent = money(v.subtotal);
    $('discountAmount').textContent = money(v.discount);
    $('discount').value = v.discount;
    $('taxPercent').value = v.tax ? v.tax.rate : 0;
    $('taxAmount').textContent = money(v.taxAmount);
    $('total').textContent = 'रु. ' + money(v.total);
    $('balance').textContent = 'रु. ' + money(v.balance);
    $('balanceBox').classList.toggle('clear', v.balance <= 0);
    $('dueWrap').hidden = v.balance <= 0;
    if ($('saveDraft')) $('saveDraft').hidden = !!editing;
    if (FREE) { $('balanceBox').hidden = true; $('fullPay').hidden = true; $('paidNow').closest('.inline').hidden = $('sState').value !== 'partial'; $('paidLabel').hidden = $('sState').value !== 'partial'; $('methodWrap').hidden = $('sState').value === 'due' || !$('sState').value; }
    const m = $('method').value, need = ['bank', 'wallet', 'cheque'].includes(m) && v.paid > 0;
    $('accountWrap').hidden = !need;
    if (need) {
        const old = $('account').value, list = DATA.accounts.filter(a => a.kind === (m === 'wallet' ? 'wallet' : 'bank'));
        $('account').replaceChildren(new Option(t('खाता छान्नुहोस्', 'Select account'), ''));
        list.forEach(a => $('account').add(new Option(a.name, String(a.id))));
        $('account').value = list.some(a => String(a.id) === old) ? old : '';
    }
}
for (const id of ['discountInput', 'paidNow']) $(id).addEventListener('input', paintTotals);
for (const id of ['discountType', 'tax', 'method']) $(id).addEventListener('change', paintTotals);
$('fullPay').onclick = () => { $('paidNow').value = totals().total; paintTotals(); };

/* ---------- decision and reference description ---------- */
function decision(id) { return (DATA.decisions || []).find(d => String(d.id) === String(id)); }
function decisionLabel(d) { return [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · '); }
function paintRefs() {
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    $('refNoteLabel').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Description of this reference — optional');
    $('refNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।', 'Example: Materials purchased under clause 3 of agreement no. 12.');
    if (!$('refDecisionPicker')) return;
    const d = refDecision ? decision(refDecision) : null;
    $('minuteId').value = d ? d.id : '';
    $('refDecisionLabel').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision');
    $('refDecisionPicker').textContent = d ? decisionLabel(d) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
    $('refDecisionView').textContent = t('हेर्नुहोस्', 'View');
    $('refDecisionView').disabled = !d;
}
if ($('refDecisionPicker')) {
    const draw = () => {
        const q = $('refPickerSearch').value, list = [{id: '', label: t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave blank —')}, ...(DATA.decisions || []).map(d => ({id: String(d.id), label: decisionLabel(d), small: [d.bs, d.number].filter(Boolean).join(' · '), score: NCSearch.rank([d.title, d.number, d.date, d.bs, d.summary], q)})).filter(d => Number.isFinite(d.score)).sort((a, b) => a.score - b.score)];
        $('refPickerCount').textContent = t('भेटिएका: ', 'Found: ') + (list.length - 1);
        $('refPickerList').innerHTML = list.map(r => '<button type="button" data-ref="' + esc(r.id) + '">' + esc(r.label) + (r.small ? '<small>' + esc(r.small) + '</small>' : '') + '</button>').join('');
    };
    $('refDecisionPicker').onclick = () => { $('refPickerTitle').textContent = t('बैठक / निर्णय छान्नुहोस्', 'Choose a meeting / decision'); $('refPickerClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refPickerSearch').value = ''; draw(); $('refPicker').showModal(); };
    $('refPickerSearch').oninput = draw;
    $('refPickerList').onclick = e => { const b = e.target.closest('[data-ref]'); if (b) { refDecision = b.dataset.ref; $('refPicker').close(); paintRefs(); } };
    $('refPickerClose').onclick = () => $('refPicker').close();
    $('refDecisionView').onclick = () => { const d = decision(refDecision); if (!d) return; $('refViewTitle').textContent = decisionLabel(d); $('refViewText').textContent = [d.bs ? t('मिति (वि.सं.): ', 'Date (BS): ') + d.bs : '', d.summary || ''].filter(Boolean).join('\n\n'); $('refViewClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refView').showModal(); };
    $('refViewClose').onclick = () => $('refView').close();
}

/* ---------- the form: open, fill, correct ---------- */
function openForm(open) {
    $('billForm').hidden = !open;
    $('beginBill')?.setAttribute('aria-expanded', String(open));
}
$('beginBill') && ($('beginBill').onclick = () => { if (editing) { resetForm(); } openForm($('billForm').hidden); if (!$('billForm').hidden) $('partySearch').focus(); });
function resetForm() {
    editing = null;
    $('correcting').value = '';
    $('billForm').action = DATA.routes.store;
    $('editBanner').hidden = true; $('reason').value = '';
    setParty(''); datepairs.date.set(today()); datepairs.due.set('');
    $('billNumber').value = ''; $('note').value = ''; $('discountInput').value = 0; $('discountType').value = 'amount';
    $('tax').value = ''; $('paidNow').value = ''; $('method').value = ''; $('payRef').value = '';
    $('refNote').value = ''; refDecision = '';
    rows = [blankRow()];
    $('draftId').value = '';
    if (FREE) { resetSimple(); if ($('budgetProgram')) $('budgetProgram').value = ''; }
    $('paySection').hidden = false; $('docsSection').hidden = false;
    paintRefs(); paintLines(); paintLabels();
}
function startCorrection(bill) {
    editing = bill;
    $('correcting').value = bill.id;
    $('billForm').action = DATA.routes.correct + '/' + bill.id + '/correct';
    $('editBanner').hidden = false;
    setParty(bill.party_id || ''); datepairs.date.set(bill.date); datepairs.due.set(bill.due_date || '');
    $('billNumber').value = bill.bill_number || ''; $('note').value = bill.note || '';
    $('discountInput').value = bill.discount; $('discountType').value = 'amount';
    const tax = DATA.taxes.find(x => Number(x.rate) === Number(bill.tax_percent));
    $('tax').value = tax ? String(tax.id) : '';
    $('refNote').value = bill.referenceNote || ''; refDecision = bill.minute_id ? String(bill.minute_id) : '';
    rows = bill.lines.map(l => ({id: l.id, item: l.account_item_id || '', name: l.name, qty: l.qty, rate: l.rate, batch: l.batch || '', expiry: l.expiry || '', unit: l.unit || ''}));
    if (FREE) { fillSimple(bill); $('draftId').value = ''; if ($('budgetProgram')) $('budgetProgram').value = bill.budget || ''; }
    // Money already taken is recorded separately; a correction changes the bill only.
    $('paySection').hidden = true; $('paidNow').value = ''; $('docsSection').hidden = true;
    paintRefs(); paintLines(); paintLabels();
    openForm(true);
    $('editBanner').scrollIntoView({behavior: 'smooth', block: 'start'});
}
$('cancelEdit').onclick = () => { resetForm(); openForm(false); };
$('saveNew').onclick = () => { $('after').value = 'new'; };
$('save').onclick = () => { $('after').value = ''; };
$('billForm').addEventListener('submit', e => {
    if (e.submitter && e.submitter.id === 'preview') return;
    if (FREE && e.submitter && e.submitter.id === 'saveDraft') {
        $('lines').querySelectorAll('input,select').forEach(x => x.disabled = true);
        $('sReceived').value = $('sState').value === 'partial' ? $('paidNow').value : '';
        return;
    }
    if (FREE) {
        const problems = simpleProblems();
        if (editing && !$('reason').value.trim()) problems.push(t('सच्याउनुको कारण लेख्नुहोस्।', 'Write why the bill is being corrected.'));
        if (problems.length) { e.preventDefault(); showErrors(problems); return; }
        $('lines').querySelectorAll('input,select').forEach(x => x.disabled = true);
        $('sReceived').value = $('sState').value === 'partial' ? $('paidNow').value : '';
        return;
    }
    const filled = rows.filter(r => r.item || r.name);
    if (!filled.length) { e.preventDefault(); showErrors([t('कम्तीमा एउटा सामान थप्नुहोस्।', 'Add at least one item.')]); return; }
    if (editing && !$('reason').value.trim()) { e.preventDefault(); showErrors([t('सच्याउनुको कारण लेख्नुहोस्।', 'Write why the bill is being corrected.')]); $('reason').focus(); return; }
    // Blank rows are not sent.
    $('lines').querySelectorAll('tr').forEach((tr, i) => { if (!rows[i].item && !rows[i].name) tr.querySelectorAll('input,select').forEach(x => x.disabled = true); });
});
function showErrors(list) { $('formErrors').innerHTML = list.map(m => '<div>' + esc(m) + '</div>').join(''); $('formErrors').scrollIntoView({block: 'center', behavior: 'smooth'}); }

function paintLabels() {
    $('partySectionTitle').textContent = S(t('ग्राहकको विवरण', 'Customer details'), t('आपूर्तिकर्ताको विवरण', 'Supplier details'), t('रकम दिनेको विवरण', 'Who paid'), t('भुक्तानी पाउनेको विवरण', 'Who was paid'));
    $('partySectionSub').textContent = S(t('ग्राहक तथा बिक्री बिलको जानकारी', 'Customer and sales bill details'), t('आपूर्तिकर्ता तथा खरिद बिलको जानकारी', 'Supplier and purchase bill details'), t('रकम दिने व्यक्ति वा संस्था — ऐच्छिक', 'The person or organization that paid; optional'), t('भुक्तानी पाउने व्यक्ति वा संस्था — ऐच्छिक', 'The person or organization paid; optional'));
    $('partyLabel').textContent = S(t('ग्राहक', 'Customer'), t('आपूर्तिकर्ता', 'Supplier'), t('रकम दिने', 'Paid by'), t('भुक्तानी पाउने', 'Paid to'));
    $('partySearch').placeholder = S(t('नाम वा ग्राहक ID लेखेर खोज्नुहोस्', 'Search by name or customer ID'), t('नाम वा आपूर्तिकर्ता ID लेखेर खोज्नुहोस्', 'Search by name or supplier ID'));
    if ($('addParty')) $('addParty').textContent = S(t('＋ नयाँ ग्राहक थप्नुहोस्', '＋ Add a customer'), t('＋ नयाँ आपूर्तिकर्ता थप्नुहोस्', '＋ Add a supplier'));
    if (!$('partyId').value) $('partyInfo').textContent = walkIn();
    $('dateLabel').textContent = t('बिल मिति', 'Bill date');
    $('refLabel').textContent = S(t('ग्राहकको अर्डर/सन्दर्भ नं.', 'Customer order / reference no.'), t('आपूर्तिकर्ताको बिल नं.', "Supplier's bill no."), t('रसिद / सन्दर्भ नं.', 'Receipt / reference no.'), t('बिल / सन्दर्भ नं.', 'Bill / reference no.'));
    $('billNumber').placeholder = S(t('अर्डर वा सन्दर्भ नम्बर', 'Order or reference number'), t('आपूर्तिकर्ताको बिल नम्बर', "Supplier's bill number"), t('रसिद वा सन्दर्भ नम्बर', 'Receipt or reference number'), t('बिल वा सन्दर्भ नम्बर', 'Bill or reference number'));
    if ($('photoLabel')) $('photoLabel').textContent = t('बिलको फोटो — ऐच्छिक', 'Photo of the bill — optional');
    $('noteLabel').textContent = t('कैफियत — ऐच्छिक', 'Note — optional');
    $('note').placeholder = S(t('बिक्री अभिलेखमा देखिने थप विवरण', 'More detail shown on the sales record'), t('खरिद अभिलेखमा देखिने थप विवरण', 'More detail shown on the purchase record'), t('आम्दानी अभिलेखमा देखिने थप विवरण', 'More detail shown on the income record'), t('खर्च अभिलेखमा देखिने थप विवरण', 'More detail shown on the expense record'));
    $('linesTitle').textContent = S(t('बिक्री विवरण', 'Sale details'), t('खरिद विवरण', 'Purchase details'), t('आम्दानी विवरण', 'Income details'), t('खर्च विवरण', 'Expense details'));
    $('linesSub').textContent = S(t('बेचिने सामान, परिमाण, बिक्रीदर र रकम भर्ने भाग', 'Items sold, quantity, rate and amount'), t('किनिएको सामान, ब्याच, म्याद, परिमाण र दर', 'Items bought, batch, expiry, quantity and rate'), t('आम्दानीको स्रोत, विवरण र रकम', 'Source, description and amount'), t('खर्च शीर्षक, विवरण र रकम', 'Expense heading, description and amount'));
    $('thItem').textContent = S(t('सामान *', 'Item *'), t('सामान *', 'Item *'), t('आम्दानीको स्रोत / विवरण *', 'Income source / description *'), t('खर्च शीर्षक / विवरण *', 'Expense heading / description *'));
    if ($('thBatch')) $('thBatch').textContent = t('ब्याच', 'Batch');
    if ($('thExpiry')) $('thExpiry').textContent = t('म्याद', 'Expiry');
    $('thQty').textContent = t('परिमाण *', 'Qty *'); $('thUnit').textContent = t('एकाइ', 'Unit');
    $('thRate').textContent = S(t('बिक्रीदर (रु.) *', 'Rate (Rs.) *'), t('खरिददर (रु.) *', 'Rate (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *')); $('thAmount').textContent = t('जम्मा', 'Amount');
    $('addLine').textContent = t('＋ पङ्क्ति थप्नुहोस्', '＋ Add a row');
    if ($('newItem')) $('newItem').textContent = t('＋ नयाँ सामान', '＋ New item');
    $('docsTitle').textContent = t('कागजात / फोटो — ऐच्छिक', 'Documents / photos — optional');
    $('docsSub').textContent = t('बिलसँग राखिने फोटो', 'Pictures kept with the bill');
    $('docsHint').textContent = t('बढीमा ३ फोटो · प्रति फोटो ५ MB सम्म', 'Up to 3 pictures · 5 MB each');
    $('sumTitle').textContent = S(t('बिक्रीको हिसाब', 'Sale summary'), t('खरिदको हिसाब', 'Purchase summary'), t('आम्दानीको हिसाब', 'Income summary'), t('खर्चको हिसाब', 'Expense summary'));
    $('sumSub').textContent = S(t('छुट, कर, प्राप्त रकम र लिन बाँकी रकम', 'Discount, tax, received and receivable'), t('छुट, कर, भुक्तानी र तिर्न बाँकी रकम', 'Discount, tax, paid and payable'));
    $('subtotalLabel').textContent = t('उपजम्मा', 'Subtotal'); $('discountLabel').textContent = t('छुट', 'Discount');
    $('discountAmountLabel').textContent = t('छुट रकम', 'Discount amount'); $('taxLabel').textContent = t('कर सेटिङ / VAT', 'Tax / VAT');
    const tax = $('tax').value;
    $('tax').replaceChildren(new Option(t('कर नलाग्ने (०%)', 'No tax (0%)'), ''));
    DATA.taxes.forEach(x => $('tax').add(new Option(x.name + ' ' + x.rate + '%', String(x.id))));
    $('tax').value = tax;
    $('taxAmountLabel').textContent = t('कर रकम', 'Tax amount'); $('totalLabel').textContent = t('कुल', 'Total');
    $('paidLabel').textContent = S(t('प्राप्त रकम', 'Received now'), t('भुक्तानी गरिएको रकम', 'Paid now'));
    $('fullPay').textContent = t('पूरा रकम', 'Full amount');
    $('balanceLabel').textContent = S(t('लिन बाँकी रकम', 'Still to collect'), t('तिर्न बाँकी रकम', 'Still to pay'));
    $('dueLabel').textContent = S(t('रकम बुझ्ने अन्तिम मिति', 'Receipt due date'), t('भुक्तानी गर्ने अन्तिम मिति', 'Payment due date'));
    $('dueHint').textContent = t('ऐच्छिक · मिति भरेमा बिलमा पनि देखिन्छ।', 'Optional · shown on the bill when filled.');
    $('methodLabel').textContent = S(t('प्राप्ति माध्यम', 'Received by'), t('भुक्तानी माध्यम', 'Paid by'));
    const m = $('method').value;
    $('method').innerHTML = [['', S(t('प्राप्ति माध्यम छान्नुहोस्', 'Choose how'), t('भुक्तानी माध्यम छान्नुहोस्', 'Choose how'))], ['cash', t('नगद', 'Cash')], ['bank', t('बैंक', 'Bank')], ['wallet', t('डिजिटल वालेट', 'Digital wallet')], ['cheque', t('चेक', 'Cheque')], ['other', t('अन्य', 'Other')]].map(([v, n]) => '<option value="' + v + '">' + n + '</option>').join('');
    $('method').value = m;
    $('accountLabel').textContent = S(t('रकम प्राप्त हुने खाता *', 'Account received into *'), t('रकम तिर्ने खाता *', 'Account paid from *'));
    if ($('manageAccounts')) $('manageAccounts').textContent = t('खाताहरू मिलाउनुहोस्', 'Manage accounts');
    $('payRefLabel').textContent = t('कारोबार / चेक नम्बर — ऐच्छिक', 'Transaction / cheque no. — optional');
    $('payRef').placeholder = t('रसिद, कारोबार नम्बर वा छोटो विवरण', 'Receipt, transaction no. or a short note');
    $('save').textContent = editing ? (DATA.can.approve ? t('सच्याइएको बिल सुरक्षित गर्नुहोस्', 'Save the corrected bill') : t('स्वीकृतिका लागि पठाउनुहोस्', 'Send for approval')) : t('सुरक्षित गर्नुहोस् / Save', 'Save');
    $('saveNew').hidden = !!editing;
    $('saveNew').textContent = t('सुरक्षित गरी अर्को', 'Save & new');
    $('preview').textContent = t('◉ बिल प्रिभ्यु', '◉ Preview the bill');
    $('editTitle').textContent = t('बिल सच्याउँदै:', 'Correcting bill:');
    $('editBill').textContent = editing ? editing.number : '';
    $('cancelEdit').textContent = t('सच्याउने काम रद्द गर्नुहोस्', 'Cancel the correction');
    $('editHint').textContent = DATA.can.approve
        ? t('तपाईं आधिकारिक व्यक्ति हुनुहुन्छ: परिवर्तन यही बिल नम्बरमा तुरुन्त सुरक्षित हुन्छ र पुरानो विवरण इतिहासमा रहन्छ।', 'You approve corrections: the change is saved on this bill at once and the old details stay in the history.')
        : t('परिवर्तन आधिकारिक व्यक्ति/साहुले स्वीकृत गरेपछि मात्र लागू हुन्छ। पुरानो विवरण इतिहासमा रहन्छ।', 'The change applies once the owner approves it. The old details stay in the history.');
    $('reasonLabel').textContent = t('सच्याउनुको कारण *', 'Reason for the correction *');
    $('reason').placeholder = t('के सच्याउनुभएको हो, छोटकरीमा लेख्नुहोस्', 'Say briefly what was corrected');
    paintRefs(); paintTotals();
}

/* ---------- add customer / supplier ---------- */
async function post(url, body) {
    const res = await fetch(url, {method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': DATA.csrf}, body, credentials: 'same-origin'});
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw Error(json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || t('सुरक्षित गर्न सकिएन।', 'Could not save.')));
    return json;
}
if ($('addParty')) {
    $('addParty').onclick = () => {
        $('pdTitle').textContent = S(t('नयाँ ग्राहक', 'Add a customer'), t('नयाँ आपूर्तिकर्ता', 'Add a supplier'));
        $('pdCodeLabel').textContent = S(t('ग्राहक ID — ऐच्छिक', 'Customer ID — optional'), t('आपूर्तिकर्ता ID — ऐच्छिक', 'Supplier ID — optional'));
        $('pdNameLabel').textContent = t('नाम *', 'Name *'); $('pdPhoneLabel').textContent = t('फोन', 'Phone');
        $('pdTaxLabel').textContent = t('PAN / VAT नम्बर', 'PAN / VAT no.'); $('pdAddressLabel').textContent = t('ठेगाना', 'Address');
        $('pdMore').textContent = t('थप विवरण', 'More details'); $('pdOpeningLabel').textContent = t('सुरु मौज्दात', 'Opening balance');
        $('pdLimitLabel').textContent = t('उधारो सीमा', 'Credit limit'); $('pdCancel').textContent = t('रद्द', 'Cancel'); $('pdSave').textContent = t('सुरक्षित गरी प्रयोग', 'Save and use');
        ['pdCode', 'pdName', 'pdPhone', 'pdTax', 'pdAddress', 'pdOpening', 'pdLimit'].forEach(id => $(id).value = '');
        $('pdErrors').textContent = ''; $('partyDialog').showModal(); $('pdName').focus();
    };
    $('pdCancel').onclick = () => $('partyDialog').close();
    $('pdSave').onclick = async () => {
        const body = new FormData();
        body.append('type', INCOMING ? 'customer' : 'supplier'); body.append('status', '1');
        [['code', 'pdCode'], ['name', 'pdName'], ['phone', 'pdPhone'], ['tax_number', 'pdTax'], ['address', 'pdAddress'], ['opening_balance', 'pdOpening'], ['credit_limit', 'pdLimit']].forEach(([n, id]) => body.append(n, $(id).value));
        try {
            const p = await post(DATA.routes.parties, body);
            DATA.parties.push({id: p.id, name: p.name, code: $('pdCode').value, phone: $('pdPhone').value, address: $('pdAddress').value});
            setParty(p.id); $('partyDialog').close(); notify(t('सुरक्षित भयो: ', 'Saved: ') + p.name);
        } catch (e) { $('pdErrors').textContent = e.message; }
    };
}

/* ---------- add an item ---------- */
if ($('newItem')) {
    $('idCategory').onchange = () => { $('idNewCategory').hidden = $('idCategory').value !== ''; };
    $('newItem').onclick = () => {
        $('idTitle').textContent = t('नयाँ सामान', 'Add an item'); $('idNameLabel').textContent = t('सामानको नाम *', 'Item name *');
        $('idUnitLabel').textContent = t('एकाइ *', 'Unit *'); $('idRateLabel').textContent = S(t('बिक्रीदर (रु.)', 'Selling rate (Rs.)'), t('लागत दर (रु.) *', 'Cost rate (Rs.) *'));
        $('idCategoryLabel').textContent = t('वर्ग *', 'Category *'); $('idNewCategory').placeholder = t('नयाँ वर्गको नाम', 'New category name');
        $('idStockLabel').textContent = t('स्टकमा राख्ने', 'Keep in stock'); $('idCancel').textContent = t('रद्द', 'Cancel'); $('idSave').textContent = t('सुरक्षित गरी प्रयोग', 'Save and use');
        ['idName', 'idUnit', 'idRate', 'idNewCategory'].forEach(id => $(id).value = ''); $('idCategory').onchange();
        $('idErrors').textContent = ''; $('itemDialog').showModal(); $('idName').focus();
    };
    $('idCancel').onclick = () => $('itemDialog').close();
    $('idSave').onclick = async () => {
        const body = new FormData();
        body.append('type', DATA.type); body.append('name', $('idName').value); body.append('unit', $('idUnit').value); body.append('rate', $('idRate').value || 0);
        if ($('idCategory').value) body.append('account_category_id', $('idCategory').value); else body.append('new_category', $('idNewCategory').value);
        body.append('keep_stock', $('idStock').checked ? '1' : '0');
        try {
            const it = await post(DATA.routes.items, body);
            DATA.items.push({id: it.id, name: $('idName').value, code: null, unit: $('idUnit').value, rate: Number(it.rate || 0), category: it.category.id, categoryName: it.category.name, stock: $('idStock').checked && !SALES ? 0 : null, lots: []});
            const i = rows.findIndex(r => !r.item), at = i === -1 ? rows.push(blankRow()) - 1 : i;
            Object.assign(rows[at], {item: it.id, name: $('idName').value, unit: $('idUnit').value, rate: Number(it.rate || 0)});
            if (at === rows.length - 1) rows.push(blankRow());
            paintLines(); $('itemDialog').close(); notify(t('सुरक्षित भयो: ', 'Saved: ') + $('idName').value);
        } catch (e) { $('idErrors').textContent = e.message; }
    };
}

/* ---------- records ---------- */
const F = {q: '', status: '', period: '', party: '', category: '', from: '', to: ''};
function inPeriod(d) {
    if (!F.period) return true;
    const now = new Date(today() + 'T00:00:00'), day = 86400000, iso = x => new Date(x).toISOString().slice(0, 10);
    const dow = (now.getDay() + 1) % 7; // weeks start on Sunday
    const ws = new Date(now - dow * day);
    const ranges = {
        this_week: [iso(ws), iso(+ws + 6 * day)], last_week: [iso(+ws - 7 * day), iso(+ws - day)],
        this_month: [today().slice(0, 8) + '01', today()], last_month: (() => { const s = new Date(now.getFullYear(), now.getMonth() - 1, 1), e = new Date(now.getFullYear(), now.getMonth(), 0); return [iso(s - s.getTimezoneOffset() * 60000), iso(e - e.getTimezoneOffset() * 60000)]; })(),
        custom: [F.from, F.to],
    }[F.period] || ['', ''];
    return (!ranges[0] || d >= ranges[0]) && (!ranges[1] || d <= ranges[1]);
}
function filtered() {
    return DATA.bills.filter(b => NCSearch.match([b.number, b.party, b.bill_number, ...b.lines.map(l => l.name)].join(' '), F.q)
        && (!F.status || (F.status === 'cheque' ? b.cheque > 0 : F.status === 'due' ? b.due > 0 : F.status === 'overdue' ? b.status === 'overdue' : b.due <= 0))
        && (!F.party || String(b.party_id || '') === F.party)
        && (!F.category || b.lines.some(l => String(l.category) === F.category))
        && inPeriod(b.date));
}
function statusLabel(b) { return b.due <= 0 ? t('चुक्ता', 'Settled') : b.status === 'overdue' ? t('म्याद नाघेको', 'Overdue') : b.paid > 0 ? S(t('आंशिक प्राप्त', 'Part received'), t('आंशिक भुक्तानी', 'Part paid')) : S(t('लिन बाँकी', 'To collect'), t('तिर्न बाँकी', 'To pay')); }
function paintFilters() {
    $('recordsTitle').textContent = S(t('बिक्री व्यवस्थापन अभिलेख', 'Sales records'), t('खरिद व्यवस्थापन अभिलेख', 'Purchase records'), t('आम्दानी अभिलेख', 'Income records'), t('खर्च अभिलेख', 'Expense records')) + ' · ' + DATA.bills.length;
    $('fqLabel').textContent = S(t('बिल वा ग्राहक', 'Bill or customer'), t('बिल वा आपूर्तिकर्ता', 'Bill or supplier'));
    $('fq').placeholder = t('नम्बर वा नाम खोज्नुहोस्', 'Search number or name');
    $('fStatusLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period');
    $('fPartyLabel').textContent = S(t('ग्राहक', 'Customer'), t('आपूर्तिकर्ता', 'Supplier')); $('fCategoryLabel').textContent = t('वर्ग', 'Category');
    $('fFromLabel').textContent = t('देखि (ई.सं.)', 'From (AD)'); $('fToLabel').textContent = t('सम्म (ई.सं.)', 'To (AD)');
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('printList').textContent = t('फिल्टरअनुसार प्रिन्ट', 'Print what is filtered');
    $('filtersToggle').setAttribute('aria-label', t('खोजी खोल्नुहोस्', 'Open search'));
    const fill = (el, opts) => { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fStatus'), [['', t('सबै', 'All')], ['due', S(t('लिन बाँकी', 'To collect'), t('तिर्न बाँकी', 'To pay'))], ['overdue', t('म्याद नाघेको', 'Overdue')], ['paid', t('चुक्ता', 'Settled')], ['cheque', t('चेक साटिन बाँकी', 'Cheque to clear')]]);
    fill($('fPeriod'), [['', t('सबै अवधि', 'All time')], ['this_week', t('यो हप्ता', 'This week')], ['last_week', t('गत हप्ता', 'Last week')], ['this_month', t('यो महिना', 'This month')], ['last_month', t('गत महिना', 'Last month')], ['custom', t('मिति छान्नुहोस्', 'Pick dates')]]);
    fill($('fParty'), [['', S(t('सबै ग्राहक', 'All customers'), t('सबै आपूर्तिकर्ता', 'All suppliers'))], ...[...new Map(DATA.bills.filter(b => b.party_id).map(b => [String(b.party_id), b.party])).entries()]]);
    const cats = new Map(); DATA.items.forEach(i => i.category && cats.set(String(i.category), i.categoryName));
    fill($('fCategory'), [['', t('सबै वर्ग', 'All categories')], ...cats.entries()]);
}
/* A cheque taken on the bill waits until it clears, comes back, or is cancelled (as in the reference). */
function chequeBox(b) {
    if (b.cheque > 0) {
        return '<div class="cheque-box"><span class="badge-state">' + t('चेक साटिन बाँकी', 'Cheque to clear') + ': रु. ' + money(b.cheque) + (b.reference ? ' · ' + esc(b.reference) : '') + '</span>'
            + (DATA.can.edit ? '<form method="POST" action="' + esc(DATA.routes.correct + '/' + b.id + '/cheque') + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '">'
                + '<input type="date" name="date" value="' + today() + '" max="' + today() + '" aria-label="' + esc(t('चेक साटिएको मिति', 'Date cleared')) + '">'
                + '<button name="state" value="cleared">' + t('चेक साटियो', 'Cheque cleared') + '</button>'
                + '<button name="state" value="returned" data-confirm="' + esc(t('चेक फिर्ता आयो? रकम बाँकीमै रहन्छ।', 'Cheque returned? The amount stays due.')) + '">' + t('चेक फिर्ता आयो', 'Cheque returned') + '</button>'
                + '<button name="state" value="cancelled" data-confirm="' + esc(t('चेक रद्द गर्ने? रकम बाँकीमै रहन्छ।', 'Cancel the cheque? The amount stays due.')) + '">' + t('चेक रद्द भयो', 'Cheque cancelled') + '</button></form>' : '')
            + '</div>';
    }
    const done = {cleared: t('चेक साटियो', 'Cheque cleared'), returned: t('चेक फिर्ता आयो', 'Cheque returned'), cancelled: t('चेक रद्द भयो', 'Cheque cancelled')}[b.chequeStatus];
    return done ? '<div class="cheque-box"><span class="badge-state">' + done + '</span></div>' : '';
}
function paintRecords() {
    paintFilters();
    const list = filtered(), size = 20, pages = Math.max(1, Math.ceil(list.length / size));
    page = Math.min(page, pages - 1);
    const sum = k => list.reduce((n, b) => n + Number(b[k] || 0), 0);
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('जम्मा ', 'Total ') + 'रु. ' + money(sum('total')) + ' · ' + S(t('प्राप्त ', 'Received '), t('भुक्तानी ', 'Paid ')) + 'रु. ' + money(sum('paid')) + ' · ' + t('बाँकी ', 'Due ') + 'रु. ' + money(sum('due'));
    $('pageNo').textContent = (page + 1) + ' / ' + pages; $('pageNo').parentElement.hidden = pages <= 1;
    $('prev').disabled = page === 0; $('next').disabled = page >= pages - 1;
    $('results').innerHTML = list.slice(page * size, page * size + size).map(b => '<article class="archive-card"><header><strong>' + esc(b.number) + (b.source === 'pos' ? ' · POS' : '') + '</strong><small>' + esc(b.date) + ' · ' + esc(b.bs) + '</small></header>'
        + '<h4>' + esc(b.party || walkIn()) + (b.bill_number ? ' · ' + esc(b.bill_number) : '') + '</h4><small>' + esc(b.lines.map(l => l.name + ' ' + l.qty + (l.unit ? ' ' + l.unit : '') + (l.batch ? ' (' + l.batch + ')' : '')).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('जम्मा', 'Total') + '</small><strong>' + money(b.total) + '</strong></div><div><small>' + S(t('प्राप्त', 'Received'), t('भुक्तानी', 'Paid')) + '</small><strong>' + money(b.paid) + '</strong></div><div><small>' + t('बाँकी', 'Due') + '</small><strong>' + money(b.due) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (b.due <= 0 ? 'paid' : b.status === 'overdue' ? 'overdue' : '') + '">' + esc(statusLabel(b)) + '</span>' + (b.pending ? ' <span class="badge-state">' + t('सच्याउने अनुरोध स्वीकृति बाँकी', 'Correction awaiting approval') + '</span>' : '')
        + '<div><a href="' + esc(b.show) + '"><button type="button">' + t('हेर्नुहोस्', 'View') + '</button></a> <a href="' + esc(b.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a>'
        + (DATA.can.edit && !b.pending && b.source !== 'pos' ? ' <button type="button" data-correct="' + b.id + '">' + t('सच्याउनुहोस्', 'Correct') + '</button>' : '') + '</div></footer>' + chequeBox(b) + '</article>').join('')
        || '<p>' + t('मिल्ने बिल भेटिएन।', 'No matching bills.') + '</p>';
}
$('results').addEventListener('click', e => { const c = e.target.closest('[data-confirm]'); if (c && !confirm(c.dataset.confirm)) e.preventDefault(); });
$('results').onclick = e => { const b = e.target.closest('[data-correct]'); if (b) { const bill = DATA.bills.find(x => String(x.id) === b.dataset.correct); if (bill) startCorrection(bill); } };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; $('filtersToggle').setAttribute('aria-expanded', String(!$('filters').hidden)); if (!$('filters').hidden) $('fq').focus(); };
$('fq').oninput = () => { F.q = $('fq').value; page = 0; paintRecords(); };
for (const [id, k] of [['fStatus', 'status'], ['fPeriod', 'period'], ['fParty', 'party'], ['fCategory', 'category'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; $('fDates').hidden = F.period !== 'custom'; page = 0; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fStatus', 'fPeriod', 'fParty', 'fCategory', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); $('fDates').hidden = true; paintRecords(); };
$('prev').onclick = () => { page = Math.max(0, page - 1); paintRecords(); };
$('next').onclick = () => { page++; paintRecords(); };
function tableModel() {
    return {
        title: S(t('बिक्री बिल अभिलेख', 'Sales bills'), t('खरिद बिल अभिलेख', 'Purchase bills'), t('आम्दानी अभिलेख', 'Income records'), t('खर्च अभिलेख', 'Expense records')),
        headers: [t('बिल नं.', 'Bill no.'), t('मिति (AD)', 'Date (AD)'), t('मिति (वि.सं.)', 'Date (BS)'), S(t('ग्राहक', 'Customer'), t('आपूर्तिकर्ता', 'Supplier')), t('सामान', 'Items'), t('जम्मा', 'Total'), S(t('प्राप्त', 'Received'), t('भुक्तानी', 'Paid')), t('बाँकी', 'Due'), t('अवस्था', 'Status')],
        rows: filtered().map(b => [b.number, b.date, b.bs, b.party || walkIn(), b.lines.map(l => l.name + ' ' + l.qty).join(' · '), money(b.total), money(b.paid), money(b.due), statusLabel(b)]),
    };
}
$('csv').onclick = () => {
    const m = tableModel(), cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v)) ? "'" + v : v).replace(/"/g, '""') + '"';
    const blob = new Blob(['﻿' + [m.headers, ...m.rows].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'}), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = DATA.side + '-' + today() + '.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};
$('printList').onclick = () => {
    const m = tableModel(), html = '<h2>' + esc(m.title) + '</h2><p>' + t('अभिलेख: ', 'Records: ') + m.rows.length + '</p><table><thead><tr>' + m.headers.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + m.rows.map(r => '<tr>' + r.map(v => '<td>' + esc(v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
    const d = $('listPreview');
    d.innerHTML = html + '<div class="archive-actions"><button type="button" id="lpPrint">' + t('प्रिन्ट', 'Print') + '</button><button type="button" id="lpClose">' + t('बन्द गर्नुहोस्', 'Close') + '</button></div>';
    $('lpClose').onclick = () => d.close();
    $('lpPrint').onclick = () => { let area = $('posArchivePrint'); if (!area) { area = document.createElement('div'); area.id = 'posArchivePrint'; document.body.append(area); } area.innerHTML = html; d.close(); document.body.classList.add('pos-archive-print'); window.print(); };
    d.showModal();
};
window.addEventListener('afterprint', () => document.body.classList.remove('pos-archive-print'));

/* ---------- the owner's corrections, and the history ---------- */
function corrCard(c) {
    const lines = list => (list || []).map(l => esc(l.name) + ' × ' + l.qty + ' @ ' + money(l.rate)).join('<br>');
    const state = {pending: t('स्वीकृति बाँकी', 'Awaiting approval'), approved: t('स्वीकृत', 'Approved'), rejected: t('अस्वीकृत', 'Rejected')}[c.status];
    return '<div class="corr"><header><strong>' + esc(c.bill) + '</strong><span class="badge-state ' + c.status + '">' + state + '</span></header>'
        + '<small>' + t('अनुरोध: ', 'Asked by: ') + esc(c.by || '—') + ' · ' + esc(c.at) + '</small><p style="margin:8px 0">' + t('कारण: ', 'Reason: ') + esc(c.reason) + '</p>'
        + '<div class="changes"><div><b>' + t('पहिले', 'Before') + ' · रु. ' + money(c.before.total) + '</b>' + lines(c.before.lines) + '</div><div><b>' + t('पछि', 'After') + ' · रु. ' + money(c.afterTotal) + '</b>' + lines(c.afterLines) + '</div></div>'
        + (c.status !== 'pending' ? '<small>' + t('निर्णय: ', 'Decided by: ') + esc(c.decidedBy || '—') + ' · ' + esc(c.decidedAt || '') + (c.note ? ' · ' + esc(c.note) : '') + '</small>' : '')
        + (c.status === 'pending' && DATA.can.approve ? '<form method="POST" action="' + esc(c.approve) + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input name="note" maxlength="300" placeholder="' + esc(t('टिप्पणी — ऐच्छिक', 'Note — optional')) + '"><button class="approve">' + t('स्वीकृत गर्नुहोस्', 'Approve') + '</button><button class="reject" formaction="' + esc(c.reject) + '">' + t('अस्वीकृत गर्नुहोस्', 'Reject') + '</button></form>' : '')
        + '</div>';
}
function paintCorrections() {
    const pending = DATA.corrections.filter(c => c.status === 'pending'), done = DATA.corrections.filter(c => c.status !== 'pending');
    $('corrTitle').textContent = t('सच्याउने अनुरोध र निर्णय · ', 'Correction requests and decisions · ') + pending.length;
    $('corrList').innerHTML = pending.map(corrCard).join('') || '<p class="field-hint">' + t('स्वीकृति बाँकी अनुरोध छैन।', 'No requests waiting.') + '</p>';
    $('histTitle').textContent = t('परिवर्तनको इतिहास · ', 'Change history · ') + done.length;
    $('histList').innerHTML = done.map(corrCard).join('') || '<p class="field-hint">' + t('अहिलेसम्म कुनै परिवर्तन छैन।', 'No changes yet.') + '</p>';
    $('signTitle').textContent = t('बिलको हस्ताक्षर सेटिङ', 'Signature on bills');
    $('signText').textContent = t('छापिने बिलमा हस्ताक्षर देखाउने वा नदेखाउने, सर्त र तलको टिप्पणी संस्थाको सेटिङबाट मिलाउनुहोस्।', 'Whether printed bills show a signature, their terms and footer note are set in the organization setup.');
    if ($('signLink')) $('signLink').textContent = t('संस्थाको सेटिङ खोल्नुहोस् →', 'Open organization setup →');
    if (pending.length && DATA.can.approve) $('corrFold').open = true;
}

/* ---------- language ---------- */
function render() { document.documentElement.lang = lang; paintTop(); paintLabels(); if (FREE) { paintSimpleLabels(); paintDraftsAndBudget(); } paintLines(); if (FREE) paintTotals(); paintRecords(); paintCorrections(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

/* ---------- Income / Expenses: top figures, drafts, budget programme (reference) ---------- */
function paintSimpleMetrics() {
    const m = DATA.metrics[period], open = DATA.drafts.filter(d => d.status === 'draft').length;
    const labels = {today: t('आज', 'Today'), month: t('यो महिना', 'This month'), year: t('चालु आर्थिक वर्ष', 'This fiscal year')};
    document.querySelectorAll('#periodTabs button').forEach(b => { b.textContent = labels[b.dataset.period]; b.setAttribute('aria-pressed', String(b.dataset.period === period)); });
    const amount = {today: t('आजको रकम', 'Today’s amount'), month: t('यो महिनाको रकम', 'This month’s amount'), year: t('यो आर्थिक वर्षको रकम', 'This fiscal year’s amount')}[period];
    const count = {today: t('आजको कारोबार', 'Today’s transactions'), month: t('यो महिनाको कारोबार', 'This month’s transactions'), year: t('यो आर्थिक वर्षको कारोबार', 'This fiscal year’s transactions')}[period];
    $('mTotalLabel').textContent = amount;
    $('mTotal').textContent = 'रु. ' + money(m.net);
    $('mTotalHint').textContent = INCOMING ? t('करबाहेकको आम्दानी; प्राप्त हुन बाँकी रकमसमेत।', 'Excludes added tax; includes earned amounts still due.') : t('करबाहेकको खर्च; तिर्न बाँकी रकमसमेत।', 'Excludes added tax; includes amounts still to pay.');
    $('mPaidLabel').textContent = count;
    $('mPaid').textContent = m.count;
    $('mPaidHint').textContent = t('यस अवधिको मितिमा हिसाबमा राखिएका विवरण।', 'Entries recorded with a date in this period.');
    $('mDueLabel').textContent = t('मस्यौदा/अधुरो विवरण', 'Draft / unfinished');
    $('mDue').textContent = open;
    $('mDueHint').textContent = t('पछि पूरा गर्न राखिएका विवरण।', 'Details kept for completion later.');
}
function draftSummary(d) {
    const src = DATA.items.find(i => String(i.id) === String(d.data.source)), who = d.data.party_id ? party(d.data.party_id)?.name : '';
    return [d.data.date, src?.name, who, d.data.amount ? 'रु. ' + money(d.data.amount) : ''].filter(Boolean).join(' · ') || t('विवरण अधुरो', 'Details incomplete');
}
function paintDraftsAndBudget() {
    if ($('saveDraft')) $('saveDraft').textContent = t('मस्यौदा राख्नुहोस्', 'Keep for later');
    if ($('budgetProgram')) {
        const keep = $('budgetProgram').value;
        $('budgetLabel').textContent = t('सम्बन्धित बजेट / कार्यक्रम — भए मात्र', 'Budget / program (if related)');
        $('budgetProgram').innerHTML = '<option value="">' + t('बजेटसँग सम्बन्धित छैन', 'Not linked to a budget') + '</option>' + DATA.programs.map(p => '<option value="' + esc(p.key) + '">' + esc(p.label) + '</option>').join('');
        $('budgetProgram').value = keep;
        $('budgetHint').textContent = t('यो कारोबार सम्बन्धित कार्यक्रमको भए मात्र छान्नुहोस्। नभए खाली छोड्नुहोस्।', 'Choose only for a program-related transaction. Unrelated transactions remain unlinked.');
    }
    if (!$('draftFold')) return;
    const open = DATA.drafts.filter(d => d.status === 'draft'), gone = DATA.drafts.filter(d => d.status === 'cancelled');
    $('draftTitle').textContent = t('मस्यौदा / अधुरो विवरण', 'Draft / unfinished') + ' · ' + open.length;
    $('draftHelp').textContent = t('“मस्यौदा / अधुरो विवरण” ले रकमको हिसाब बदल्दैन। “अधुरो विवरण हटाइएको” पुरानो कामको इतिहासका लागि देखिन्छ।', 'Draft / unfinished entries do not affect balances. Cancelled unfinished entries remain for history.');
    $('draftList').innerHTML = open.map(d => '<article><strong>' + esc(draftSummary(d)) + '</strong><p class="field-hint">' + esc([d.by, d.at].filter(Boolean).join(' · ')) + '</p>'
            + (DATA.can.create ? '<div class="acts"><button type="button" data-complete="' + d.id + '">' + t('विवरण पूरा गर्नुहोस्', 'Open and complete') + '</button><button type="button" data-cancel-draft="' + d.id + '">' + t('अधुरो विवरण हटाउनुहोस्', 'Cancel unfinished entry') + '</button></div>' : '') + '</article>').join('')
        + gone.map(d => '<article><strong>' + esc(draftSummary(d)) + '</strong> <span class="badge-state rejected">' + t('अधुरो विवरण हटाइएको', 'Unfinished entry cancelled') + '</span><p>' + esc(d.reason || '') + '</p><p class="field-hint">' + esc([d.cancelledBy, d.at].filter(Boolean).join(' · ')) + '</p></article>').join('')
        || '<p class="field-hint">' + t('मस्यौदा छैन।', 'No drafts.') + '</p>';
}
if (FREE && $('draftList')) $('draftList').onclick = e => {
    const c = e.target.closest('[data-complete]');
    if (c) {
        const d = DATA.drafts.find(x => String(x.id) === c.dataset.complete); if (!d) return;
        resetForm();
        const o = d.data;
        setParty(o.party_id || ''); datepairs.date.set(o.date || today()); datepairs.due.set(o.due_date || '');
        $('billNumber').value = o.bill_number || ''; $('note').value = o.note || ''; $('refNote').value = o.reference_note || '';
        restoreSimple(o);
        if ($('budgetProgram')) $('budgetProgram').value = o.budget_program || '';
        if (o.money_account_id) $('account').value = o.money_account_id;
        $('draftId').value = d.id;
        openForm(true);
        $('billForm').scrollIntoView({behavior: 'smooth', block: 'start'});
        return;
    }
    const x = e.target.closest('[data-cancel-draft]');
    if (x) {
        const d = DATA.drafts.find(y => String(y.id) === x.dataset.cancelDraft); if (!d) return;
        const box = x.closest('.acts');
        box.innerHTML = '<form method="POST" action="' + esc(d.cancel) + '"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input name="reason" required maxlength="500" placeholder="' + esc(t('अधुरो विवरण हटाउनुको कारण', 'Why cancel this unfinished entry?')) + '"><button>' + t('हटाउनुहोस्', 'Cancel entry') + '</button><button type="button" data-keep>' + t('नहटाउनुहोस्', 'Keep it') + '</button></form>';
        box.querySelector('[data-keep]').onclick = () => paintDraftsAndBudget();
        box.querySelector('input').focus();
    }
};

/* Income / Expenses: the simple form's own fields. */
if (FREE) {
    for (const id of ['sAmount', 'sRate']) $(id).addEventListener('input', paintTotals);
    for (const id of ['sTaxMode', 'sState', 'sWhType']) $(id).addEventListener('change', paintTotals);
    if ($('sNewSource')) $('sNewSource').onclick = () => $('newItem')?.click();
}
/* ---------- start ---------- */
resetForm();
const old = DATA.old;
if (FREE && old && old.simple) {
    const bill = old.correcting ? DATA.bills.find(b => String(b.id) === String(old.correcting)) : null;
    if (bill) { startCorrection(bill); $('reason').value = old.reason || ''; }
    setParty(old.party_id || ''); datepairs.date.set(old.date || today()); datepairs.due.set(old.due_date || '');
    $('billNumber').value = old.bill_number || ''; $('note').value = old.note || ''; $('refNote').value = old.reference_note || '';
    restoreSimple(old);
    $('draftId').value = old.draft_id || '';
    if ($('budgetProgram')) $('budgetProgram').value = old.budget_program || '';
    if (old.money_account_id) $('account').value = old.money_account_id;
    openForm(true);
    $('formErrors').scrollIntoView({block: 'center'});
} else if (old && old.lines) {
    // The form came back with an error: put it back as it was (on the bill being corrected, if any).
    const bill = old.correcting ? DATA.bills.find(b => String(b.id) === String(old.correcting)) : null;
    if (bill) { startCorrection(bill); $('reason').value = old.reason || ''; }
    setParty(old.party_id || ''); datepairs.date.set(old.date || today()); datepairs.due.set(old.due_date || '');
    $('billNumber').value = old.bill_number || ''; $('note').value = old.note || ''; $('discountInput').value = old.discount || 0;
    $('tax').value = old.tax_rate_id || ''; $('paidNow').value = old.paid_now || ''; $('method').value = old.method || ''; $('payRef').value = old.payment_reference || '';
    $('refNote').value = old.reference_note || ''; refDecision = old.minute_id || '';
    rows = (old.lines || []).map(l => { const it = item(l.account_item_id); return {id: l.id || null, item: l.account_item_id || '', name: l.description || it?.name || '', qty: l.quantity, rate: l.rate, batch: l.batch || '', expiry: l.expiry_date || '', unit: it?.unit || ''}; });
    rows.push(blankRow());
    paintRefs(); paintLines(); paintTotals();
    if (old.money_account_id) $('account').value = old.money_account_id;
    openForm(true);
    $('formErrors').scrollIntoView({block: 'center'});
} else if (DATA.openNew) {
    openForm(true);
}
render();
if (DATA.savedBill) { const b = DATA.bills.find(x => x.id === DATA.savedBill); if (b) notify(b.number + ' · ' + t('सुरक्षित भयो', 'saved')); }
})();
</script>
@endpush
