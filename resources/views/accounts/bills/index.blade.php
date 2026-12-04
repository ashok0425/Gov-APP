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
    $signs = in_array($side, ['sales', 'purchases'], true) ? ['lines' => $settings->signKeys($side), 'url' => route('accounts.bills.signatures', $side), 'edit' => (bool) ($can['edit'] ?? false)] : null;
    $business = ['name' => $settings->business_name, 'address' => $settings->address, 'phone' => $settings->phone, 'pan' => $settings->tax_number, 'sign' => (bool) $settings->show_signature];
    $productsStore = \Illuminate\Support\Facades\Route::has('accounts.products.store') ? route('accounts.products.store') : null;
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=7" rel="stylesheet" />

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
        {{-- After a save: the bill at once, to view (and issue) or print. --}}
        <div class="saved-banner" id="savedBanner" hidden style="border-left:4px solid #2e7d32;background:#eef7ee;border-radius:12px;padding:12px 14px;margin:0 0 14px">
            <p id="savedText" style="margin:0 0 8px;font-weight:600"></p>
            <div class="inline"><button type="button" id="savedView"></button><button type="button" id="savedPrint"></button></div>
        </div>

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
            <input type="hidden" name="kind" value="{{ ['sales' => '', 'purchases' => 'purchase', 'income' => 'other', 'expenses' => 'expense'][$side] }}">
            <input type="hidden" name="side" value="{{ $side }}">
            <input type="hidden" name="issue" id="issueNow" value="">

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
                @if ($free)
                {{-- Income / Expenses, in the reference's order: source, its number, the date, who paid / was paid. --}}
                <div class="fields">
                    <div>
                        <label for="sSource" id="sSourceLabel"></label>
                        <select id="sSource" name="source" data-no-search></select>
                        @if ($can['items'])<button type="button" class="link-btn" id="sNewSource"></button>@endif
                        <p class="field-hint" id="sSourceHint"></p>
                    </div>
                    <div>
                        <label for="autoNumber" id="autoNumberLabel"></label>
                        <input id="autoNumber" readonly value="{{ $nextNumber }}">
                    </div>
                </div>
                <div class="fields" style="margin-top:16px">
                @else
                <div class="fields">
                @endif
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
                @if ($free)<details class="fold" id="moreFold" style="margin-top:16px"><summary id="moreTitle"></summary>
                    <div style="margin-top:10px">
                        <label for="sDescription" id="sDescriptionLabel"></label>
                        <input id="sDescription" name="description" maxlength="255">
                    </div>
                @endif
                <div class="fields" style="margin-top:16px">
                    <div>
                        <label for="billNumber" id="refLabel"></label>
                        <input id="billNumber" name="bill_number" maxlength="60">
                    </div>
                    @if ($withPhoto && ! $free)
                        <div>
                            <label for="billPhoto" id="photoLabel"></label>
                            <input type="file" id="billPhoto" name="bill_photo" accept="image/*">
                        </div>
                    @endif
                    @if ($free)
                        <div>
                            <label for="proofFile" id="proofLabel"></label>
                            <input type="file" id="proofFile" name="new_attachments[0][file]" accept="image/*,application/pdf">
                        </div>
                    @endif
                </div>
                <div style="margin-top:16px">
                    <label for="note" id="noteLabel"></label>
                    <textarea id="note" name="note" rows="2"></textarea>
                </div>
                @if ($free)</details>
                    <details class="fold" id="notIncomeFold" style="margin-top:12px"><summary id="notIncomeTitle"></summary><p class="field-hint" id="notIncomeText" style="font-size:14px"></p></details>
                @endif
            </section>

            @if ($free)
            <input type="hidden" name="simple" value="1">
            <section class="bcard sale-section simple-amount">
                <div class="section-identity"><h2 id="amountTitle"></h2><p id="amountSub"></p></div>
                <div class="fields">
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
                        <label for="sTaxPick" id="sRateLabel"></label>
                        {{-- From the office's tax rates ("＋ कर छान्नुहोस्"); typed only when the office has none. --}}
                        <select id="sTaxPick" data-no-search></select>
                        @if ($can['settings'] ?? false)<button type="button" class="link-btn" id="sNewTax" style="margin-top:6px"></button>@endif
                        <input id="sRate" name="tax_rate" type="number" min="0" max="100" step="0.001" inputmode="decimal" value="0" style="margin-top:8px">
                        <p class="field-hint" id="sRateHint"></p>
                    </div>
                    {{-- काटिएको कर (रु.), as in the reference: the amount on the deduction certificate; empty = rate × amount. --}}
                    <div id="sWithheldWrap" hidden>
                        <label for="sWithheld" id="sWithheldLabel"></label>
                        <input id="sWithheld" name="withheld_amount" type="number" min="0" step="0.01" inputmode="decimal">
                        <p class="field-hint" id="sWithheldHint"></p>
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

            @if (! $free)
            {{-- "प्रमाण छान्नुहोस्": up to 5 files, pictures or PDF, 5 MB each; spread over the upload slots. --}}
            <section class="bcard sale-section" id="docsSection">
                <div class="section-identity"><h2 id="docsTitle"></h2><p id="docsSub"></p></div>
                <label class="doc-pick-btn" for="docPick" id="docPickLabel"></label>
                <input type="file" id="docPick" multiple accept="image/*,application/pdf" style="max-width:100%">
                <div id="docSlots" hidden>@for ($i = 0; $i < 5; $i++)<input type="file" name="new_attachments[{{ $i }}][file]">@endfor</div>
                <ul class="field-hint" id="docList" style="margin:8px 0 0;padding-left:18px"></ul>
                <p class="field-hint" id="docsHint"></p>
            </section>
            @endif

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
                {{-- Discount and tax only when they apply: the heading says what is applied. --}}
                <details class="fold" id="adjFold" style="margin:8px 0">
                    <summary id="adjTitle"></summary>
                    <label for="discountInput" id="discountLabel" style="margin-top:10px"></label>
                    <div class="inline">
                        <input id="discountInput" type="number" min="0" step="0.01" value="0">
                        <select id="discountType" data-no-search><option value="amount">रु.</option><option value="percent">%</option></select>
                    </div>
                    <div class="sumrow"><span id="discountAmountLabel"></span><span id="discountAmount">0.00</span></div>
                    <label id="taxLabel" style="margin-top:10px"></label>
                    <div id="taxList"></div>
                    <button type="button" class="link-btn" id="addTax"></button>
                    <p class="field-hint" id="taxHint"></p>
                </details>
                {{-- कर सेटिङ / VAT, as in the reference: no tax or VAT 13% at a glance; the office's other rates under "अन्य कर". --}}
                <div class="sumrow"><label for="vatPick" id="vatLabel" style="margin:0"></label><select id="vatPick" name="vat" data-no-search style="width:auto;max-width:190px"></select></div>
                <input type="hidden" name="discount" id="discount" value="0">
                <input type="hidden" name="discount_type" value="amount">
                <input type="hidden" name="tax_percent" id="taxPercent" value="0">
                <input type="hidden" name="tax_amount" id="taxAmountField" value="">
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
                        @if ($agreements !== null)
                            <div class="nc-ref-field">
                                <label for="refAgreementPicker" id="refAgreementLabel"></label>
                                <div class="nc-ref-row">
                                    <button type="button" class="nc-ref-select" id="refAgreementPicker"></button>
                                    <button type="button" class="nc-ref-view-button" id="refAgreementView"></button>
                                </div>
                                <input type="hidden" name="agreement_id" id="agreementId">
                            </div>
                        @endif
                        <div class="nc-ref-field">
                            <label for="refNote" id="refNoteLabel"></label>
                            <textarea id="refNote" name="reference_note" maxlength="4000" rows="3"></textarea>
                        </div>
                    </div>
                </details>

                @if (($free || $side === 'purchases') && \App\Models\Office::uses('budgets'))
                <div class="budget-link" style="margin:14px 0 4px">
                    <label for="budgetProgram" id="budgetLabel"></label>
                    <select id="budgetProgram" name="budget_program" data-no-search></select>
                    <p class="field-hint" id="budgetHint"></p>
                </div>
                @endif
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                @if ($free)
                {{-- "विवरण पुष्टि गर्नुहोस्": what will be kept, checked once before saving. --}}
                <div class="confirm-box" id="confirmBox" hidden style="border:1px solid var(--line,#e5d5da);border-radius:14px;padding:14px;margin:10px 0;background:#fff8f9">
                    <strong id="confirmTitle"></strong>
                    <div id="confirmList" style="margin:8px 0"></div>
                    <div class="inline"><button type="button" id="confirmBack"></button><button type="button" class="primary" id="confirmGo"></button></div>
                </div>
                @endif
                <button type="submit" class="primary wide" id="save"></button>
                <button type="submit" class="wide" id="saveNew"></button>
                <button type="submit" class="wide" id="saveDraft" formaction="{{ route('accounts.bills.drafts.store', $side) }}" formnovalidate></button>
                <button type="submit" class="link-wide" id="preview" formaction="{{ route('accounts.invoices.preview') }}" formtarget="_blank" formnovalidate></button>
                @if ($free)<button type="button" class="link-wide" id="clearForm"></button>@endif
            </aside>
        </form>

        {{-- Records --}}
        <details class="fold drafts-fold" id="draftFold">
            <summary id="draftTitle"></summary>
            <p class="field-hint" id="draftHelp"></p>
            <div id="draftList"></div>
        </details>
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

        {{-- आधिकारिक व्यक्ति/साहु → सामान स्वीकृति: items priced below cost, waiting for the owner (sales and purchases). --}}
        @if (in_array($side, ['sales', 'purchases'], true) && \App\Models\Office::uses('inventory'))
            @include('accounts.partials.approval-requests', ['module' => 'stock'])
        @endif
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
            @if (in_array($side, ['sales', 'purchases'], true))<div id="signChecks" style="display:grid;gap:6px;margin:8px 0"></div><p class="field-hint" id="signStatus" role="status"></p>@endif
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
                <div><label for="pdDirection" id="pdDirectionLabel"></label><select id="pdDirection" data-no-search></select></div>
            </div>
            <div class="dlg-row" style="margin-top:10px">
                <div><label for="pdOpeningDate" id="pdOpeningDateLabel"></label><input id="pdOpeningDate" type="date"><small class="field-hint" data-bs-of="pdOpeningDate"></small></div>
                <div><label for="pdDueDate" id="pdDueDateLabel"></label><input id="pdDueDate" type="date"><small class="field-hint" data-bs-of="pdDueDate"></small></div>
            </div>
            <div class="dlg-row" style="margin-top:10px">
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
        <div class="dlg-row">
            <div><label for="idName" id="idNameLabel"></label><input id="idName" maxlength="255"></div>
            <div><label for="idCode" id="idCodeLabel"></label><input id="idCode" maxlength="60"></div>
        </div>
        <div class="dlg-row">
            <div><label for="idUnit" id="idUnitLabel"></label><input id="idUnit" maxlength="30" list="unitList"></div>
            <div><label for="idRate" id="idRateLabel"></label><input id="idRate" type="number" step="0.01" min="0"></div>
        </div>
        <div class="dlg-row" id="idOpeningRow">
            <div><label for="idOpening" id="idOpeningLabel"></label><input id="idOpening" type="number" step="0.001" min="0"></div>
            <div><label for="idAlert" id="idAlertLabel"></label><input id="idAlert" type="number" step="1" min="0" max="3650"></div>
        </div>
        <label class="dlg-check" id="idTrackWrap"><input type="checkbox" id="idTrack"> <span id="idTrackLabel"></span></label>
        <div class="dlg-row" id="idBatchRow" hidden>
            <div><label for="idBatch" id="idBatchLabel"></label><input id="idBatch" maxlength="60"></div>
            <div><label for="idExpiry" id="idExpiryLabel"></label><input id="idExpiry" type="date"><small class="field-hint" data-bs-of="idExpiry"></small></div>
        </div>
        <label class="dlg-check" id="idSellWrap"><input type="checkbox" id="idSell" checked> <span id="idSellLabel"></span></label>
        <div id="idPriceRow"><label for="idPrice" id="idPriceLabel"></label><input id="idPrice" type="number" step="0.01" min="0"><small class="field-hint" id="idPriceHint"></small></div>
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

{{-- Income / Expenses: a new source or heading is just its name. --}}
{{-- ＋ नयाँ कर बनाउनुहोस्, as in the reference: a tax made here goes in the office's tax list (settings) and is picked at once. --}}
@if ($free && ($can['settings'] ?? false))
<dialog id="taxDialog" class="ncpos-dlg">
    <h2 id="tdTitle"></h2>
    <div class="dlg-fields">
        <div><label for="tdName" id="tdNameLabel"></label><input id="tdName" maxlength="60"></div>
        <div><label for="tdRate" id="tdRateLabel"></label><input id="tdRate" type="number" min="0.001" max="100" step="0.001" inputmode="decimal"></div>
        <p class="field-hint" id="tdHint"></p>
        <div class="form-errors" id="tdErrors"></div>
    </div>
    <div class="dialog-actions"><button type="button" id="tdCancel"></button><button type="button" class="primary" id="tdSave"></button></div>
</dialog>
@endif
<dialog id="sourceDialog" class="ncpos-dlg">
    <h2 id="sdTitle"></h2>
    <div class="dlg-fields">
        <div><label for="sdName" id="sdNameLabel"></label><input id="sdName" maxlength="255"></div>
        <div class="form-errors" id="sdErrors"></div>
    </div>
    <div class="dialog-actions"><button type="button" id="sdCancel"></button><button type="button" class="primary" id="sdSave"></button></div>
</dialog>

{{-- A bill opened from the records: the bill itself and what can be done with it. --}}
<dialog id="billView" class="ncpos-dlg bill-view" style="width:min(900px,96vw);max-height:94vh;overflow:auto">
    <div class="invoice-security-note" id="bvNote" role="status" style="background:#fbf1f3;border:1px solid #ead3d9;border-radius:12px;padding:10px 14px;margin-bottom:12px"></div>
    <div id="bvBody"></div>
    <details class="fold" id="bvPayments" hidden><summary id="bvPaymentsTitle"></summary><div id="bvPaymentsList"></div></details>
    <details class="fold" id="bvHistory" hidden><summary id="bvHistoryTitle"></summary><div id="bvHistoryList"></div></details>
    <div id="bvSigns" hidden style="margin:10px 0"></div>
    <div class="dialog-actions" id="bvActions" style="flex-wrap:wrap"></div>
</dialog>

{{-- Purchases: what is still owed, paid from the bill. --}}
<dialog id="payDialog" class="ncpos-dlg">
    <form method="POST" id="payForm">
        @csrf
        <h2 id="pyTitle"></h2>
        <p id="pyParty" style="margin:0 0 4px"></p>
        <p id="pyDue" class="field-hint"></p>
        <div class="dlg-fields">
            <div><label for="pyAmount" id="pyAmountLabel"></label>
                <div class="inline"><input id="pyAmount" name="amount" type="number" min="0.01" step="0.01" required><button type="button" id="pyFull"></button></div></div>
            <div><label for="pyDate" id="pyDateLabel"></label><input id="pyDate" name="date" type="date" required><small class="field-hint" data-bs-of="pyDate"></small></div>
            <div><label for="pyMethod" id="pyMethodLabel"></label><select id="pyMethod" name="method" data-no-search required></select></div>
            <div id="pyAccountWrap" hidden><label for="pyAccount" id="pyAccountLabel"></label><select id="pyAccount" name="money_account_id" data-no-search></select></div>
            <div><label for="pyRef" id="pyRefLabel"></label><input id="pyRef" name="reference" maxlength="100"></div>
            <div><label for="pyNote" id="pyNoteLabel"></label><input id="pyNote" name="note" maxlength="255"></div>
            <div class="form-errors" id="pyErrors"></div>
        </div>
        <div class="dialog-actions"><button type="button" id="pyCancel"></button><button type="submit" class="primary" id="pySave"></button></div>
    </form>
</dialog>
<form method="POST" id="issueForm" hidden>@csrf</form>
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
    taxStore: @json(($can['settings'] ?? false) ? route('accounts.taxes.store') : null),
    accounts: @json($accounts),
    decisions: @json($decisions),
    agreements: @json($agreements),
    headings: @json($headings ?? []),
    business: @json($business),
    // बिलको हस्ताक्षर सेटिङ: the lines ticked for this side, and where a change is kept (sales and purchases).
    signs: @json($signs),
    issuedBill: @json(session('issued_bill')),
    openBill: @json(request()->integer('bill') ?: null),
    corrections: @json($corrections),
    can: @json($can),
    old: @json($oldInput ?: null),
    hasErrors: @json($errors->any()),
    openNew: @json(request()->boolean('new')),
    savedBill: @json(session('saved_bill')),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    csrf: @json(csrf_token()),
    categories: @json($categories),
    routes: {
        store: @json(route('accounts.bills.store', $side)),
        correct: @json(url('accounts/bills')),
        parties: @json(route('accounts.parties.store')),
        items: @json(route('accounts.items.quick')),
        itemList: @json(route('accounts.bills.items', $side)),
        products: @json($productsStore),
    },
};
const SALES = DATA.side === 'sales';
// Other income and running expenses: lines are a typed description (or a picked heading), no batches.
const FREE = DATA.side === 'income' || DATA.side === 'expenses';
const INCOMING = DATA.side === 'sales' || DATA.side === 'income';

/* ---------- Income / Expenses: the reference's form ----------
   1. details (source, number, date, payer, more details and proof) · 2. amount and tax · 3. what changed hands.
   The server (BillController::simple) works the same figures out again and keeps them. */
/* Headings only: goods kept in stock belong on Sales / Purchases. The reference's own headings come first. */
function simpleSources() {
    const own = DATA.items.filter(i => i.stock === null), names = new Set(own.map(i => key(i.name)));
    return [...DATA.headings.filter(h => !names.has(key(h.ne))).map(h => ({id: h.key, name: t(h.ne, h.en), categoryName: ''})), ...own];
}
function simpleTotals() {
    const net = round(Number($('sAmount').value || 0)), mode = $('sTaxMode').value, rate = mode === 'none' ? 0 : Number($('sRate').value || 0),
        calc = round(net * rate / 100), tax = mode === 'collected' ? calc : 0, gross = round(net + tax), state = $('sState').value,
        typed = mode === 'none' ? '' : $('sWithheld').value.trim(), withheld = state === 'due' ? 0 : mode === 'withheld' ? (typed !== '' ? round(Number(typed)) : calc) : (typed !== '' ? round(Number(typed)) : 0), payable = round(gross - withheld),
        paid = state === 'due' || !state ? 0 : state === 'received' ? payable : round(Number($('paidNow').value || 0));
    return {net, rate, calc, tax, gross, withheld, payable, paid, selfTax: mode === 'self' ? calc : 0, total: gross, subtotal: net, discount: 0, taxAmount: tax, balance: round(payable - paid)};
}
function paintSimple(v) {
    const mode = $('sTaxMode').value;
    $('sRateWrap').hidden = mode === 'none'; $('sRate').disabled = mode === 'none';
    // Picked from the office's tax list; typed only when there is none.
    $('sTaxPick').hidden = !DATA.taxes.length; $('sRate').hidden = !!DATA.taxes.length && $('sTaxPick').value !== 'other';
    $('sWithholding').hidden = mode !== 'withheld';
    $('sWithheldWrap').hidden = mode === 'none'; $('sWithheld').disabled = mode === 'none'; $('sWithheld').placeholder = mode === 'withheld' ? money(v.calc) : '0.00';
    // The reference has added tax and tax withheld side by side: a withheld amount with an added (or own) tax keeps its type and reference too.
    if (mode !== 'withheld') $('sWithholding').hidden = !(Number($('sWithheld').value) > 0);
    $('sWithheldHint').textContent = mode === 'withheld'
        ? t('प्रमाणपत्रमा लेखिएको रकम; खाली छोडे दरअनुसार गणना हुन्छ। प्राप्त/भुक्तानी नभएसम्म लागू हुँदैन।', 'The amount on the certificate; left empty it is worked out from the rate. Applies once money has changed hands.')
        : t('कर थपेसँगै केही कर काटिएको भए मात्र रकम लेख्नुहोस्; नभए खाली छोड्नुहोस्।', 'Only if some tax was also withheld; otherwise leave it empty.');
    $('sTaxHint').textContent = {
        withheld: INCOMING ? t('कर काट्ने व्यक्ति/संस्थाले नै दाखिला गर्छ। यहाँ तपाईंको नाममा काटिएको करको हिसाब राख्ने हो; फेरि तिर्ने होइन।', 'The payer deposits the tax. This records tax withheld in your name; it is not a second payment.')
            : t('तपाईंले काटेको कर कर कार्यालयमा दाखिला गर्नुपर्छ; त्यो रकम तिर्न बाँकी करमा रहन्छ।', 'Tax you deducted must be deposited with the tax office; it stays as tax payable.'),
        self: INCOMING ? t('यो आम्दानीबाट तपाईं आफैँ कर बुझाउनुहुन्छ। प्राप्त रकम बदलिँदैन; कर बुझाउँदा छुट्टै भुक्तानी हुन्छ।', 'You pay this tax from your income. The receipt is unchanged; remittance is a separate payment.')
            : t('भुक्तानी पाउनेले यो खर्चको कर आफैँ बुझाउँछ। तपाईंले तिर्ने रकम बदलिँदैन।', 'The payee pays the tax on this expense; what you pay is unchanged.'),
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
    $('partySectionTitle').textContent = inc ? t('१. आम्दानीको विवरण', '1. Income details') : t('१. खर्चको विवरण', '1. Expense details');
    $('partySectionSub').textContent = inc ? t('स्रोत, मिति र रकम दिने व्यक्ति/संस्था', 'Source, date and who paid') : t('शीर्षक, मिति र भुक्तानी पाउने व्यक्ति/संस्था', 'Heading, date and who was paid');
    $('amountTitle').textContent = t('२. रकम र करको हिसाब', '2. Amount and tax');
    $('amountSub').textContent = t('कर नघटाई जम्मा रकम लेख्नुहोस्; कर लागू भए मात्र छान्नुहोस्।', 'Enter the total before tax; choose tax only if it applies.');
    $('sumTitle').textContent = inc ? t('३. प्राप्तिको विवरण', '3. Has the money come in?') : t('३. रकम भुक्तानीको विवरण', '3. Has the money been paid?');
    $('sumSub').textContent = '';
    $('sSourceLabel').textContent = inc ? t('आम्दानीको स्रोत *', 'Income source *') : t('खर्चको शीर्षक *', 'Expense heading *');
    $('sSourceHint').textContent = inc ? t('उदाहरण: भाडाका लागि “भाडा आम्दानी” र कमिसनका लागि “कमिसन आम्दानी” छान्नुहोस्।', 'For rent choose Rental income; for dealer commission choose Commission income.')
        : t('उदाहरण: बिजुली, भाडा, मर्मत, इन्धन।', 'For example: electricity, rent, repairs, fuel.');
    if ($('sNewSource')) $('sNewSource').textContent = inc ? t('सूचीमा छैन? ＋ नयाँ स्रोत/शीर्षक थप्नुहोस्', 'Not listed? ＋ Add a source') : t('सूचीमा छैन? ＋ नयाँ शीर्षक थप्नुहोस्', 'Not listed? ＋ Add a heading');
    $('autoNumberLabel').textContent = inc ? t('आम्दानी कारोबार नम्बर — स्वतः', 'Income transaction no. — automatic') : t('खर्च कारोबार नम्बर — स्वतः', 'Expense transaction no. — automatic');
    if (!editing) $('autoNumber').value = DATA.nextNumber;
    const keep = $('sSource').value;
    $('sSource').innerHTML = '<option value="">' + (inc ? t('स्रोत छान्नुहोस्', 'Choose a source') : t('शीर्षक छान्नुहोस्', 'Choose a heading')) + '</option>' + simpleSources().map(i => '<option value="' + esc(i.id) + '">' + esc(i.name) + (i.categoryName ? ' — ' + esc(i.categoryName) : '') + '</option>').join('');
    $('sSource').value = keep;
    $('sAmountLabel').textContent = inc ? t('जम्मा आम्दानी रकम (रु.) *', 'Total income amount (Rs.) *') : t('जम्मा खर्च रकम (रु.) *', 'Total expense amount (Rs.) *');
    $('sAmount').placeholder = inc ? t('कर नघटाई जम्मा आम्दानी लेख्नुहोस्', 'Enter total income before withholding') : t('कर नघटाई जम्मा खर्च लेख्नुहोस्', 'Enter total expense before withholding');
    $('sAmountHint').textContent = t('कर कट्टी गर्नुअघि वा कर थप्नुअघिको रकम राख्नुहोस्।', 'Enter the amount before tax is deducted or added.');
    $('sTaxModeLabel').textContent = t('करको विवरण — लागू भए मात्र', 'Tax — only if it applies');
    const mode = $('sTaxMode').value || 'none';
    $('sTaxMode').innerHTML = [['none', t('अहिले कर राख्नु पर्दैन', 'No tax to record now')],
        ['withheld', t('भुक्तानी दिनेले कर काटेको छ', inc ? 'The payer withheld tax' : 'Tax was withheld on payment')],
        ['self', inc ? t('कर म आफैँ बुझाउँछु — आम्दानीबाट', 'I will pay tax from this income') : t('कर भुक्तानी पाउनेले आफैँ बुझाउँछ', 'The payee pays the tax')],
        ['collected', inc ? t('करको रकम पनि थपेर प्राप्त हुन्छ', 'Tax is collected in addition') : t('करको रकम पनि थपेर भुक्तानी हुन्छ', 'Tax is paid in addition')]]
        .map(([v, l]) => '<option value="' + v + '">' + esc(l) + '</option>').join('');
    $('sTaxMode').value = mode;
    $('sRateLabel').textContent = t('＋ कर छान्नुहोस् *', '＋ Choose the tax *');
    if ($('sNewTax')) $('sNewTax').textContent = t('＋ नयाँ कर बनाउनुहोस्', '＋ Create a tax');
    const pick = $('sTaxPick').value;
    $('sTaxPick').innerHTML = '<option value="">' + t('कर छान्नुहोस्', 'Choose a tax') + '</option>' + DATA.taxes.map(x => '<option value="' + x.id + '">' + esc(x.name + ' ' + x.rate + '%') + '</option>').join('') + '<option value="other">' + t('अन्य दर लेख्नुहोस्', 'Type another rate') + '</option>';
    $('sTaxPick').value = pick;
    $('sRate').placeholder = t('करको दर (%)', 'Tax rate (%)');
    $('sRateHint').textContent = t('करको रकम जम्मा रकमबाट स्वतः गणना हुन्छ।', 'Tax is calculated from the total.');
    $('sWithheldLabel').textContent = INCOMING ? t('दिने संस्थाले काटेको कर (रु.)', 'Tax withheld by payer (Rs.)') : t('काटिएको कर (रु.)', 'Tax withheld (Rs.)');
    $('sWithheldHint').textContent = t('प्रमाणपत्रमा लेखिएको रकम; खाली छोडे दरअनुसार गणना हुन्छ। प्राप्त/भुक्तानी नभएसम्म लागू हुँदैन।', 'The amount on the certificate; left empty it is worked out from the rate. Applies once money has changed hands.');
    $('sWithholdingTitle').textContent = t('करको प्रकार तथा प्रमाण', 'Tax classification and evidence');
    $('sWhTypeLabel').textContent = t('करको प्रकार', 'Tax classification');
    const wt = $('sWhType').value || 'advance';
    $('sWhType').innerHTML = '<option value="advance">' + t('अग्रिम कर कट्टी — मिलानयोग्य', 'Advance withholding — creditable') + '</option>' + (inc ? '<option value="final">' + t('अन्तिम कर कट्टी', 'Final withholding') + '</option>' : '');
    $('sWhType').value = inc ? wt : 'advance';
    $('sWhRefLabel').textContent = t('कर कट्टी प्रमाणपत्र / e-TDS सन्दर्भ', 'Withholding certificate / e-TDS reference');
    $('sWhRef').placeholder = t('उपलब्ध भएपछि राख्न सकिन्छ', 'May be added when available');
    $('sWhHint').textContent = t('प्रमाणको फोटो माथि “प्रमाण कागजात” मा राख्नुहोस्।', 'Add the certificate under the proof document above.');
    $('sStateLabel').textContent = inc ? t('प्राप्तिको अवस्था', 'Money received?') : t('भुक्तानीको अवस्था', 'Money paid?');
    const st = $('sState').value;
    $('sState').innerHTML = '<option value="">' + (inc ? t('प्राप्तिको अवस्था छान्नुहोस्', 'Select receipt status') : t('भुक्तानीको अवस्था छान्नुहोस्', 'Select payment status')) + '</option>'
        + [['received', inc ? t('सम्पूर्ण रकम प्राप्त', 'Received in full') : t('सम्पूर्ण रकम भुक्तानी', 'Paid in full')],
           ['partial', inc ? t('आंशिक रकम प्राप्त', 'Part received') : t('आंशिक रकम भुक्तानी', 'Part paid')],
           ['due', inc ? t('रकम प्राप्त हुन बाँकी', 'Earned, not yet received') : t('रकम तिर्न बाँकी', 'Expense incurred, but not yet paid')]]
            .map(([v, l]) => '<option value="' + v + '">' + esc(l) + '</option>').join('');
    $('sState').value = st;
    $('paidLabel').textContent = inc ? t('अहिले प्राप्त रकम (रु.) *', 'Amount received now (Rs.) *') : t('अहिले भुक्तानी रकम (रु.) *', 'Amount paid now (Rs.) *');
    $('paidNow').placeholder = t('पूरा छाने पूरा रकम भरिन्छ; शून्य राखे बाँकी हुन्छ', 'Full fills the whole amount; zero leaves it due');
    // Section 1, in the reference's words.
    $('partyLabel').textContent = inc ? t('भुक्तानी दिने व्यक्ति/संस्था *', 'Person / organization who paid *') : t('भुक्तानी पाउने व्यक्ति/संस्था *', 'Person / organization paid *');
    $('partySearch').placeholder = t('नाम छान्नुहोस्', 'Choose a name');
    if ($('addParty')) $('addParty').textContent = t('＋ नयाँ व्यक्ति/संस्था दर्ता', '＋ Register a person / organization');
    $('dateLabel').textContent = inc ? t('आम्दानी भएको मिति *', 'Date of income *') : t('खर्च भएको मिति *', 'Date of expense *');
    $('moreTitle').textContent = t('थप विवरण तथा प्रमाण', 'More details and proof');
    $('sDescriptionLabel').textContent = t('विवरण', 'Description');
    $('sDescription').placeholder = inc ? t('जस्तै: मंसिर महिनाको पसल भाडा', 'Example: shop rent for Mangsir') : t('जस्तै: मंसिर महिनाको बिजुली बिल', 'Example: electricity bill for Mangsir');
    $('refLabel').textContent = t('सन्दर्भ / बैंक कारोबार नम्बर', 'Reference / bank transaction no.');
    $('billNumber').placeholder = t('रसिद, भौचर वा बैंक कारोबार नम्बर', 'Receipt, voucher or bank transaction no.');
    $('proofLabel').textContent = t('प्रमाण कागजात', 'Proof document');
    $('noteLabel').textContent = t('कैफियत — ऐच्छिक', 'Note — optional');
    $('notIncomeTitle').textContent = inc ? t('आम्दानीमा समावेश नहुने रकम', 'Money that is not income') : t('खर्चमा समावेश नहुने रकम', 'Money that is not an expense');
    $('notIncomeText').textContent = inc
        ? t('ऋण लिएको रकम, पुँजी थपेको रकम, एउटा खाताबाट अर्को खातामा सारेको रकम, फिर्ता पाउने धरौटी र ग्राहकबाट पहिलेको उधारो उठाएको रकम आम्दानी होइनन्। यिनलाई सम्बन्धित ठाउँ (भौचर, लिन बाँकी, नगद तथा बैंक) मा राख्नुहोस्।', 'Loans taken, capital put in, transfers between your own accounts, refundable deposits and old credit collected from customers are not income. Record them where they belong (vouchers, receivables, cash & bank).')
        : t('ऋणको साँवा फिर्ता, मालिकले निकालेको रकम (drawings), आफ्नै खाताबीच सारेको रकम, फिर्ता पाउने धरौटी र सामान खरिद खर्च होइनन्। यिनलाई सम्बन्धित ठाउँ (भौचर, खरिद, नगद तथा बैंक) मा राख्नुहोस्।', 'Loan principal repaid, drawings, transfers between your own accounts, refundable deposits and goods bought are not expenses. Record them where they belong (vouchers, purchases, cash & bank).');
    if ($('clearForm')) $('clearForm').textContent = t('फाराम खाली गर्नुहोस्', 'Clear the form');
}
function resetSimple() {
    $('sSource').value = ''; $('sAmount').value = ''; $('sTaxMode').value = 'none'; $('sRate').value = 0; $('sTaxPick').value = '';
    $('sWhType').value = 'advance'; $('sWhRef').value = ''; $('sState').value = ''; $('paidNow').value = ''; $('sDescription').value = '';
    if ($('confirmBox')) $('confirmBox').hidden = true;
    paintTotals();
}
function pickTaxFor(rate) {
    const x = DATA.taxes.find(tx => Number(tx.rate) === Number(rate));
    $('sTaxPick').value = x ? String(x.id) : (Number(rate) > 0 ? 'other' : '');
}
function fillSimple(bill) {
    paintSimpleLabels();
    $('sSource').value = bill.lines[0]?.account_item_id || '';
    $('sDescription').value = bill.lines[0] && bill.lines[0].name !== (item(bill.lines[0].account_item_id)?.name) ? bill.lines[0].name : '';
    $('sAmount').value = bill.subtotal;
    $('sTaxMode').value = bill.taxMode || (Number(bill.tax_percent) > 0 ? 'collected' : 'none');
    $('sRate').value = bill.taxMode ? bill.taxRate : bill.tax_percent; pickTaxFor($('sRate').value);
    $('sWhType').value = bill.withholdingType || 'advance'; $('sWhRef').value = bill.withholdingRef || '';
    $('sWithheld').value = bill.withheld && ($('sTaxMode').value !== 'withheld' || Math.abs(bill.withheld - round(Number(bill.subtotal) * Number($('sRate').value || 0) / 100)) > 0.004) ? bill.withheld : '';
    $('sState').value = bill.receiptState || (bill.due <= 0 ? 'received' : bill.paid > 0 ? 'partial' : 'due');
    $('autoNumber').value = bill.number;
    paintTotals();
}
function restoreSimple(o) {
    paintSimpleLabels();
    $('sSource').value = o.source || ''; $('sAmount').value = o.amount || ''; $('sTaxMode').value = o.tax_mode || 'none'; $('sRate').value = o.tax_rate || 0; pickTaxFor($('sRate').value);
    $('sWhType').value = o.withholding_type || 'advance'; $('sWhRef').value = o.withholding_reference || ''; $('sDescription').value = o.description || ''; $('sWithheld').value = o.withheld_amount ?? '';
    $('sState').value = o.receipt_state || ''; $('paidNow').value = o.received || o.paid_now || ''; $('method').value = o.method || ''; $('payRef').value = o.payment_reference || '';
    paintTotals();
}
function simpleProblems() {
    const v = simpleTotals(), out = [];
    if (!$('sSource').value) out.push([INCOMING ? t('आम्दानीको स्रोत छान्नुहोस्।', 'Choose the income source.') : t('खर्चको शीर्षक छान्नुहोस्।', 'Choose the expense heading.'), 'sSource']);
    if (!$('partyId').value) out.push([INCOMING ? t('भुक्तानी दिने व्यक्ति/संस्था छान्नुहोस्।', 'Choose who paid.') : t('भुक्तानी पाउने व्यक्ति/संस्था छान्नुहोस्।', 'Choose who was paid.'), 'partySearch']);
    if (!datepairs.date.get()) out.push([t('मिति राख्नुहोस्।', 'Enter the date.'), 'dateAd']);
    if (!(v.net > 0)) out.push([t('जम्मा रकम लेख्नुहोस्।', 'Enter the amount.'), 'sAmount']);
    if ($('sTaxMode').value !== 'none' && $('sWithheld').value.trim() !== '' && !(Number($('sWithheld').value) > 0 && Number($('sWithheld').value) < v.gross)) out.push([t('काटिएको कर शून्यभन्दा बढी र जम्मा रकमभन्दा कम हुनुपर्छ।', 'The tax withheld is more than nothing and less than the total.'), 'sWithheld']);
    if ($('sTaxMode').value !== 'none' && !($('sTaxMode').value === 'withheld' && Number($('sWithheld').value) > 0) && !(Number($('sRate').value) > 0)) out.push([t('कर छान्नुहोस्।', 'Choose the tax.'), DATA.taxes.length ? 'sTaxPick' : 'sRate']);
    if (!editing && !$('sState').value) out.push([INCOMING ? t('प्राप्तिको अवस्था छान्नुहोस्।', 'Select the receipt status.') : t('भुक्तानीको अवस्था छान्नुहोस्।', 'Select the payment status.'), 'sState']);
    if (!editing && $('sState').value === 'partial' && !(v.paid > 0 && v.paid < v.payable)) out.push([t('आंशिक रकम शून्यभन्दा बढी र जम्मा रकमभन्दा कम हुनुपर्छ।', 'A part payment is more than nothing and less than the total.'), 'paidNow']);
    if (!editing && v.paid > 0 && !$('method').value) out.push([INCOMING ? t('प्राप्ति माध्यम छान्नुहोस्।', 'Pick how it was received.') : t('भुक्तानी माध्यम छान्नुहोस्।', 'Pick how it was paid.'), 'method']);
    if (!editing && v.paid > 0 && $('method').value && !$('accountWrap').hidden && !$('account').value && accountChoices().length) out.push([INCOMING ? t('रकम जम्मा भएको खाता छान्नुहोस्।', 'Pick the account the money went into.') : t('रकम तिरेको खाता छान्नुहोस्।', 'Pick the account it was paid from.'), 'account']);
    if (!editing && v.paid > 0 && ['cheque', 'other'].includes($('method').value) && !$('payRef').value.trim()) out.push([$('method').value === 'cheque' ? t('चेक नम्बर लेख्नुहोस्।', 'Enter the cheque number.') : t('अन्य माध्यमको नाम लेख्नुहोस्।', 'Name the other method.'), 'payRef']);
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

for (const id of ['partyDialog', 'itemDialog', 'refPicker', 'refView', 'listPreview', 'sourceDialog', 'billView', 'payDialog', 'issueForm']) document.body.append($(id));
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
/* A finished goods line folds into one summary line (the reference's "⌃ विवरण छोट्याउनुहोस्"); its fields stay in the form. */
function lineComplete(r) { return !FREE && !!r.item && Number(r.qty) > 0 && r.rate !== '' && Number(r.rate) >= 0; }
function foldDone() { rows.forEach(r => { if (lineComplete(r)) r.folded = true; }); }
function lineSummary(r, i) {
    const it = item(r.item) || {};
    return '<td class="nc-row-summary" colspan="8"><div class="nc-summary-layout"><button type="button" class="nc-summary-toggle" data-expand-row="' + i + '" aria-expanded="false" aria-label="' + esc(t('सामान सच्याउनुहोस्', 'Edit item')) + '">'
        + '<span class="nc-summary-main"><strong class="nc-summary-name">' + esc(r.name) + (it.code ? ' · ' + esc(it.code) : '') + '</strong>'
        + '<span class="nc-summary-detail">' + esc(r.qty) + ' ' + esc(r.unit || '') + ' × ' + money(Number(r.rate || 0)) + (r.batch ? ' · ' + esc(r.batch) : '') + '</span></span>'
        + '<span class="nc-summary-total">' + t('रु.', 'Rs.') + ' ' + money(lineAmount(r)) + '</span><span class="nc-summary-chevron" aria-hidden="true">⌄</span></button>'
        + (rows.length > 1 ? '<button type="button" class="nc-summary-remove" data-remove="' + i + '" aria-label="' + esc(t('सामान हटाउनुहोस्', 'Remove item')) + '">×</button>' : '') + '</div></td>';
}
function paintLines() {
    const tb = $('lines');
    tb.innerHTML = rows.map((r, i) => {
        const it = item(r.item), lots = SALES && it ? it.lots || [] : [];
        // Sales, as the reference's line: code • saleable stock • expiry of the batch it takes (picked, else the soonest).
        const lot = SALES && it && it.track ? (r.batch ? lots.find(l => l.batch === r.batch) : lots.find(l => l.expiry)) : null;
        const stock = SALES && it && it.stock !== null ? '<span class="line-stock ' + (Number(it.stock) < Number(r.qty || 0) ? 'low' : '') + '">' + esc([it.code ? t('कोड ', 'Code ') + it.code : '', t('बिक्रीयोग्य स्टक: ', 'Saleable stock: ') + it.stock + ' ' + (it.unit || ''), lot && lot.expiry ? t('म्याद ', 'Expiry ') + lot.expiry : ''].filter(Boolean).join(' • ')) + '</span>'
            // Purchases: the item's code and what is in stock now, as the reference's compact line has it.
            : DATA.side === 'purchases' && it ? '<span class="line-stock">' + esc([it.code, it.stock !== null ? t('हालको स्टक: ', 'In stock: ') + it.stock + ' ' + (it.unit || '') : ''].filter(Boolean).join(' · ')) + '</span>' : '';
        // Batch and expiry only for goods that track expiry (or a batch already written).
        const tracked = !it || it.track || r.batch || r.expiry;
        const batch = FREE ? '' : DATA.side === 'purchases' && !tracked ? '—' : SALES
            ? '<select name="lines[' + i + '][batch]" data-f="batch" data-no-search><option value="">' + t('स्वतः — छिटो म्याद पहिले', 'Auto — soonest expiry first') + '</option>' + lots.map(l => '<option value="' + esc(l.batch) + '"' + (l.batch === r.batch ? ' selected' : '') + '>' + esc(l.batch) + (l.expiry ? ' · ' + esc(l.expiry) : '') + ' · ' + l.quantity + '</option>').join('') + (r.batch && !lots.some(l => l.batch === r.batch) ? '<option value="' + esc(r.batch) + '" selected>' + esc(r.batch) + '</option>' : '') + '</select>'
            : '<input name="lines[' + i + '][batch]" data-f="batch" maxlength="60" value="' + esc(r.batch) + '">';
        const done = lineComplete(r);
        if (!done) r.folded = false;
        return '<tr class="' + (r.item ? 'filled' : '') + (done && r.folded ? ' nc-row-collapsed' : '') + '">'
            + '<td data-l="' + esc(S(t('सामान *', 'Item *'), t('सामान *', 'Item *'), t('स्रोत / विवरण *', 'Source / description *'), t('खर्च / विवरण *', 'Expense / description *'))) + '"><div class="picker"><input class="item-input" data-i="' + i + '" type="search" autocomplete="off" value="' + esc(r.name) + '" placeholder="' + esc(FREE ? t('स्रोत वा विवरण लेख्नुहोस्, वा छान्नुहोस्', 'Type a description, or pick a heading') : t('सामान खोज्नुहोस्', 'Search item')) + '"><div class="picker-list" hidden></div></div>'
            + '<input type="hidden" name="lines[' + i + '][id]" value="' + esc(r.id ?? '') + '"><input type="hidden" name="lines[' + i + '][account_item_id]" value="' + esc(r.item) + '"><input type="hidden" name="lines[' + i + '][description]" value="' + esc(r.name) + '">' + stock
            + (done ? '<button type="button" class="nc-row-collapse" data-collapse-row="' + i + '" aria-expanded="true">' + esc(t('⌃ विवरण छोट्याउनुहोस्', '⌃ Collapse details')) + '</button>' : '') + '</td>'
            + (FREE ? '' : '<td data-l="' + esc(t('ब्याच', 'Batch')) + '">' + batch + '</td>')
            + (DATA.side !== 'purchases' ? '' : '<td data-l="' + esc(t('म्याद', 'Expiry')) + '">' + (tracked ? '<input type="date" name="lines[' + i + '][expiry_date]" data-f="expiry" value="' + esc(r.expiry) + '">' : '—') + '</td>')
            + '<td data-l="' + esc(t('परिमाण *', 'Qty *')) + '"><input type="number" name="lines[' + i + '][quantity]" data-f="qty" min="0.001" step="0.001" value="' + esc(r.qty) + '" style="width:100px"></td>'
            + '<td data-l="' + esc(t('एकाइ', 'Unit')) + '" class="unit">' + esc(r.unit || '—') + '</td>'
            + '<td data-l="' + esc(S(t('बिक्रीदर (रु.) *', 'Rate (Rs.) *'), t('खरिददर (रु.) *', 'Rate (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *'), t('रकम (रु.) *', 'Amount (Rs.) *'))) + '"><input type="number" name="lines[' + i + '][rate]" data-f="rate" min="0" step="0.01" value="' + esc(r.rate) + '" style="width:120px"' + (SALES && r.item ? ' readonly title="' + esc(t('बिक्रीदर सामानको सूचीबाट आउँछ', 'The selling rate comes from the item')) + '"' : '') + '></td>'
            + '<td data-l="' + esc(t('जम्मा', 'Amount')) + '" class="num amt">' + money(lineAmount(r)) + '</td>'
            + '<td class="rm"><button type="button" class="remove" data-remove="' + i + '" aria-label="Remove">×</button></td>' + (done ? lineSummary(r, i) : '') + '</tr>';
    }).join('');
    tb.querySelectorAll('tr').forEach((tr, i) => {
        const input = tr.querySelector('.item-input');
        picker(input, tr.querySelector('.picker-list'), () => DATA.items.map(it => ({id: it.id, label: it.name, small: [it.code, it.categoryName].filter(Boolean).join(' · '), side: (it.stock !== null ? it.stock + ' ' + (it.unit || '') + ' · ' : '') + 'रु. ' + money(it.rate), search: [it.name, it.code, it.categoryName]})), r => {
            const it = item(r.id);
            // A sale is at the item's selling rate (read-only, as the reference has it).
            Object.assign(rows[i], {item: it.id, name: it.name, unit: it.unit || '', rate: SALES || rows[i].rate === '' || !rows[i].item ? it.rate : rows[i].rate, batch: ''});
            if (i === rows.length - 1 && DATA.side !== 'purchases') { foldDone(); rows[i].folded = false; rows.push(blankRow()); }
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
$('lines').addEventListener('change', e => { if (e.target.dataset.f === 'batch') { const i = [...$('lines').children].indexOf(e.target.closest('tr')); rows[i].batch = e.target.value; if (SALES) paintLines(); } });
$('lines').addEventListener('click', e => {
    const open = e.target.closest('[data-expand-row]'), fold = e.target.closest('[data-collapse-row]');
    if (open || fold) { const r = rows[Number((open || fold).dataset[open ? 'expandRow' : 'collapseRow'])]; if (r) { r.folded = !open; paintLines(); } return; }
    const b = e.target.closest('[data-remove]'); if (!b) return;
    rows.splice(Number(b.dataset.remove), 1); if (!rows.length) rows.push(blankRow()); paintLines();
});
$('addLine').onclick = () => { foldDone(); rows.push(blankRow()); paintLines(); $('lines').lastElementChild?.querySelector('.item-input')?.focus(); };

/* ---------- totals and payment ---------- */
/* Taxes on a sale or purchase: one or more of the office's rates, each on the net amount or compound (on the net plus the taxes before it). */
let taxRows = [];
/* VAT 13% with no 13% rate in the office's list: a plain 13% VAT on the net amount (BillController::meta does the same). */
let quickVat = false;
const vat13 = () => DATA.taxes.find(x => Number(x.rate) === 13);
function syncVat() {
    if (!$('vatPick')) return;
    const picked = taxRows.filter(r => r.id), one = picked.length === 1 && picked[0].basis !== 'compound' ? DATA.taxes.find(x => String(x.id) === String(picked[0].id)) : null;
    $('vatPick').value = quickVat ? '13' : !taxRows.length ? '0' : one && Number(one.rate) === 13 && taxRows.length === 1 ? '13' : (DATA.taxes.length ? 'other' : '0');
}
function paintVatOptions() {
    if (!$('vatPick')) return;
    $('vatLabel').textContent = t('कर सेटिङ / VAT', 'Tax / VAT');
    $('vatPick').innerHTML = '<option value="0">' + t('कर नलाग्ने (०%)', 'No tax (0%)') + '</option><option value="13">' + t('VAT १३%', 'VAT 13%') + '</option>'
        + (DATA.taxes.length ? '<option value="other">' + t('अन्य कर / धेरै कर…', 'Other / several taxes…') + '</option>' : '');
    syncVat();
}
if ($('vatPick')) $('vatPick').addEventListener('change', () => {
    const v = $('vatPick').value, x = vat13();
    quickVat = v === '13' && !x;
    if (v === '0') taxRows = [];
    if (v === '13') taxRows = x ? [{id: String(x.id), basis: 'net'}] : [];
    if (v === 'other') { $('adjFold').open = true; if (!taxRows.length) taxRows.push({id: '', basis: 'net'}); }
    paintTaxes(); paintTotals();
});
function paintTaxes() {
    $('taxList').innerHTML = taxRows.map((r, i) => '<div class="inline tax-row" style="margin-top:6px">'
        + '<select data-tax="' + i + '" name="taxes[' + i + '][id]" data-no-search><option value="">' + t('कर छान्नुहोस्', 'Choose a tax') + '</option>' + DATA.taxes.map(x => '<option value="' + x.id + '"' + (String(x.id) === String(r.id) ? ' selected' : '') + '>' + esc(x.name + ' ' + x.rate + '%') + '</option>').join('') + '</select>'
        + '<select data-basis="' + i + '" name="taxes[' + i + '][basis]" data-no-search><option value="net">' + t('खुद रकममा', 'On the net amount') + '</option><option value="compound"' + (r.basis === 'compound' ? ' selected' : '') + '>' + t('अघिल्लो करसहित (कम्पाउन्ड)', 'Compound (with taxes before)') + '</option></select>'
        + '<button type="button" class="remove" data-untax="' + i + '" aria-label="Remove">×</button></div>').join('');
    $('addTax').hidden = !DATA.taxes.length;
    if (taxRows.length) quickVat = false;
    syncVat();
}
$('taxList').addEventListener('change', e => {
    const i = e.target.dataset.tax ?? e.target.dataset.basis; if (i === undefined) return;
    taxRows[Number(i)][e.target.dataset.tax !== undefined ? 'id' : 'basis'] = e.target.value; paintTotals();
});
$('taxList').addEventListener('click', e => { const b = e.target.closest('[data-untax]'); if (b) { taxRows.splice(Number(b.dataset.untax), 1); paintTaxes(); paintTotals(); } });
$('addTax').onclick = () => { quickVat = false; taxRows.push({id: '', basis: 'net'}); paintTaxes(); $('taxList').lastElementChild?.querySelector('select')?.focus(); };
function totals() {
    if (FREE) return simpleTotals();
    const subtotal = round(rows.reduce((n, r) => n + lineAmount(r), 0)),
        input = Number($('discountInput').value || 0),
        discount = $('discountType').value === 'percent' ? round(subtotal * input / 100) : round(input),
        net = Math.max(0, round(subtotal - discount));
    let taxAmount = 0;
    const taxes = taxRows.map(r => DATA.taxes.find(x => String(x.id) === String(r.id)) ? {...DATA.taxes.find(x => String(x.id) === String(r.id)), basis: r.basis} : null).filter(Boolean);
    if (quickVat && !taxes.length) taxes.push({id: '', name: 'VAT', rate: 13, basis: 'net'});
    taxes.forEach(x => { x.amount = round((x.basis === 'compound' ? net + taxAmount : net) * Number(x.rate) / 100); taxAmount = round(taxAmount + x.amount); });
    const total = round(net + taxAmount),
        paid = Number($('paidNow').value || 0),
        cheque = $('method').value === 'cheque';
    return {subtotal, discount, net, taxes, taxAmount, total, paid, balance: round(total - (cheque ? 0 : Math.min(paid, total)))};
}
/* The office's accounts the money can go into / come from, for the method picked (cash names a cash account too: its own balance). */
function accountChoices() {
    const m = $('method').value, kind = m === 'wallet' ? 'wallet' : m === 'cash' ? 'cash' : ['bank', 'cheque'].includes(m) ? 'bank' : null;
    return kind ? DATA.accounts.filter(a => a.kind === kind) : [];
}
function paintTotals() {
    const v = totals();
    if (FREE) paintSimple(v);
    $('subtotal').textContent = money(v.subtotal);
    $('discountAmount').textContent = money(v.discount);
    $('discount').value = v.discount;
    if (!FREE) {
        const exact = v.taxes.length > 1 || v.taxes.some(x => x.basis === 'compound');
        $('taxPercent').value = v.taxes.length === 1 && !exact ? v.taxes[0].rate : (v.net > 0 ? round(v.taxAmount / v.net * 100) : 0);
        $('taxAmountField').value = exact ? v.taxAmount : '';
        // The fold's heading says what is applied.
        const applied = [v.discount > 0 ? t('छुट: रु. ', 'Discount: Rs. ') + money(v.discount) : '', v.taxAmount > 0 ? t('कर: रु. ', 'Tax: Rs. ') + money(v.taxAmount) : ''].filter(Boolean).join(' · ');
        $('adjTitle').textContent = applied || t('छुट वा कर लागू गर्नुपर्ने भए यहाँ खोल्नुहोस्', 'Open here if a discount or tax applies');
    }
    $('taxAmount').textContent = money(v.taxAmount);
    $('total').textContent = 'रु. ' + money(v.total);
    $('balance').textContent = 'रु. ' + money(v.balance);
    $('balanceBox').classList.toggle('clear', v.balance <= 0);
    $('dueWrap').hidden = v.balance <= 0;
    if ($('saveDraft')) $('saveDraft').hidden = !!editing;
    if (FREE) {
        // The amount received is always shown; typing it sets the state ("पूरा छाने पूरा रकम भरिन्छ; शून्य राखे बाँकी हुन्छ").
        $('balanceBox').hidden = true; $('fullPay').hidden = true; $('dueWrap').hidden = true;
        $('paidNow').closest('.inline').hidden = false; $('paidLabel').hidden = false;
        $('methodWrap').hidden = !(v.paid > 0);
    }
    const m = $('method').value, list = accountChoices(), need = list.length > 0 && v.paid > 0;
    $('accountWrap').hidden = !need;
    if (need) {
        const old = $('account').value;
        $('account').replaceChildren(new Option(t('खाता छान्नुहोस्', 'Select account'), ''));
        list.forEach(a => $('account').add(new Option(a.name, String(a.id))));
        // Cash goes to the cash account unless another is picked.
        $('account').value = list.some(a => String(a.id) === old) ? old : (m === 'cash' && list.length ? String(list[0].id) : '');
    }
}
for (const id of ['discountInput']) $(id).addEventListener('input', paintTotals);
$('paidNow').addEventListener('input', () => {
    if (FREE) {
        const payable = simpleTotals().payable, n = Number($('paidNow').value || 0);
        $('sState').value = $('paidNow').value === '' ? $('sState').value : n <= 0 ? 'due' : n >= payable ? 'received' : 'partial';
    }
    paintTotals();
});
if (FREE) $('sState').addEventListener('change', () => {
    const v = simpleTotals();
    if ($('sState').value === 'received') $('paidNow').value = v.payable;
    else if ($('sState').value === 'due') $('paidNow').value = 0;
});
$('discountType').addEventListener('change', paintTotals);
// The method names its own reference field (cheque number, the other method's name).
$('method').addEventListener('change', () => { paintLabels(); if (FREE) paintSimpleLabels(); });
$('fullPay').onclick = () => { $('paidNow').value = totals().total; paintTotals(); };

/* ---------- decision and reference description ---------- */
function decision(id) { return (DATA.decisions || []).find(d => String(d.id) === String(id)); }
function decisionLabel(d) { return [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · '); }
let refAgreement = '';
function agreement(id) { return (DATA.agreements || []).find(a => String(a.id) === String(id)); }
function paintRefs() {
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    $('refNoteLabel').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Description of this reference — optional');
    $('refNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।', 'Example: Materials purchased under clause 3 of agreement no. 12.');
    if ($('refDecisionPicker')) {
        const d = refDecision ? decision(refDecision) : null;
        $('minuteId').value = d ? d.id : '';
        $('refDecisionLabel').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision');
        $('refDecisionPicker').textContent = d ? decisionLabel(d) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
        $('refDecisionView').textContent = t('हेर्नुहोस्', 'View');
        $('refDecisionView').disabled = !d;
    }
    if ($('refAgreementPicker')) {
        const a = refAgreement ? agreement(refAgreement) : null;
        $('agreementId').value = a ? a.id : '';
        $('refAgreementLabel').textContent = t('सम्झौता खोज्नुहोस्', 'Find an agreement');
        $('refAgreementPicker').textContent = a ? decisionLabel(a) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
        $('refAgreementView').textContent = t('हेर्नुहोस्', 'View');
        $('refAgreementView').disabled = !a;
    }
}
/* One picker dialog for decisions and agreements. */
let refKind = 'decision';
function drawRefs() {
    const source = refKind === 'agreement' ? DATA.agreements || [] : DATA.decisions || [];
    const q = $('refPickerSearch').value, list = [{id: '', label: t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave blank —')}, ...source.map(d => ({id: String(d.id), label: decisionLabel(d), small: [d.bs, d.number].filter(Boolean).join(' · '), score: NCSearch.rank([d.title, d.number, d.date, d.bs, d.summary], q)})).filter(d => Number.isFinite(d.score)).sort((a, b) => a.score - b.score)];
    $('refPickerCount').textContent = t('भेटिएका: ', 'Found: ') + (list.length - 1);
    $('refPickerList').innerHTML = list.map(r => '<button type="button" data-ref="' + esc(r.id) + '">' + esc(r.label) + (r.small ? '<small>' + esc(r.small) + '</small>' : '') + '</button>').join('');
}
function openRefs(kind) {
    refKind = kind;
    $('refPickerTitle').textContent = kind === 'agreement' ? t('सम्झौता छान्नुहोस्', 'Choose an agreement') : t('बैठक / निर्णय छान्नुहोस्', 'Choose a meeting / decision');
    $('refPickerClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refPickerSearch').value = ''; drawRefs(); $('refPicker').showModal();
}
function viewRef(d) {
    if (!d) return;
    $('refViewTitle').textContent = decisionLabel(d);
    $('refViewText').textContent = [d.bs ? t('मिति (वि.सं.): ', 'Date (BS): ') + d.bs : '', d.summary || ''].filter(Boolean).join('\n\n');
    $('refViewClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refView').showModal();
}
$('refPickerSearch').oninput = drawRefs;
$('refPickerList').onclick = e => { const b = e.target.closest('[data-ref]'); if (b) { if (refKind === 'agreement') refAgreement = b.dataset.ref; else refDecision = b.dataset.ref; $('refPicker').close(); paintRefs(); } };
$('refPickerClose').onclick = () => $('refPicker').close();
$('refViewClose').onclick = () => $('refView').close();
if ($('refDecisionPicker')) { $('refDecisionPicker').onclick = () => openRefs('decision'); $('refDecisionView').onclick = () => viewRef(decision(refDecision)); }
if ($('refAgreementPicker')) { $('refAgreementPicker').onclick = () => openRefs('agreement'); $('refAgreementView').onclick = () => viewRef(agreement(refAgreement)); }

/* ---------- documents: one picker, up to 5 files (pictures or PDF), 5 MB each ---------- */
function paintDocs() {
    if (!$('docPick')) return;
    const files = [...$('docPick').files];
    $('docList').innerHTML = files.map(f => '<li>' + esc(f.name) + ' · ' + (f.size / 1048576).toFixed(2) + ' MB</li>').join('');
}
function docProblems() {
    if (!$('docPick')) return [];
    const files = [...$('docPick').files], out = [];
    if (files.length > 5) out.push([t('बढीमा ५ वटा प्रमाण मात्र राख्न मिल्छ।', 'Up to 5 files only.'), 'docPick']);
    files.forEach(f => { if (f.size > 5 * 1048576) out.push([f.name + ': ' + t('५ MB भन्दा ठूलो छ।', 'is over 5 MB.'), 'docPick']); if (!/^image\/|pdf$/.test(f.type)) out.push([f.name + ': ' + t('फोटो वा PDF मात्र।', 'pictures or PDF only.'), 'docPick']); });
    return out;
}
/* The picked files go out through the form's upload slots. */
function spreadDocs() {
    if (!$('docPick')) return;
    const files = [...$('docPick').files].slice(0, 5), slots = $('docSlots').querySelectorAll('input');
    slots.forEach((slot, i) => { const dt = new DataTransfer(); if (files[i]) dt.items.add(files[i]); slot.files = dt.files; });
}
if ($('docPick')) $('docPick').onchange = paintDocs;

/* ---------- the form: open, fill, correct ---------- */
function openForm(open) {
    $('billForm').hidden = !open;
    $('beginBill')?.setAttribute('aria-expanded', String(open));
}
$('beginBill') && ($('beginBill').onclick = () => { if (editing) { resetForm(); } openForm($('billForm').hidden); if (!$('billForm').hidden) $('partySearch').focus(); });
function resetForm() {
    editing = null;
    $('correcting').value = ''; $('issueNow').value = '';
    $('billForm').action = DATA.routes.store;
    $('editBanner').hidden = true; $('reason').value = '';
    setParty(''); datepairs.date.set(today()); datepairs.due.set('');
    $('billNumber').value = ''; $('note').value = ''; $('discountInput').value = 0; $('discountType').value = 'amount';
    taxRows = []; quickVat = false; if (!FREE) paintTaxes();
    $('paidNow').value = ''; $('method').value = ''; $('payRef').value = '';
    $('refNote').value = ''; refDecision = ''; refAgreement = '';
    rows = [blankRow()];
    $('draftId').value = '';
    if ($('budgetProgram')) $('budgetProgram').value = '';
    if (FREE) resetSimple();
    if ($('docPick')) { $('docPick').value = ''; paintDocs(); }
    $('paySection').hidden = false; if ($('docsSection')) $('docsSection').hidden = false;
    paintRefs(); paintLines(); paintLabels();
}
/* A bill not issued yet is corrected directly (no reason, payment still open); an issued one through a correction request. */
function startCorrection(bill) {
    editing = bill;
    const saved = bill.stage === 'saved';
    $('correcting').value = bill.id;
    $('billForm').action = DATA.routes.correct + '/' + bill.id + (saved ? '/update' : '/correct');
    $('editBanner').hidden = false;
    $('reason').closest('section').querySelectorAll('#reason, #reasonLabel').forEach(x => x.hidden = saved);
    setParty(bill.party_id || ''); datepairs.date.set(bill.date); datepairs.due.set(bill.due_date || '');
    $('billNumber').value = bill.bill_number || ''; $('note').value = bill.note || '';
    $('discountInput').value = bill.discount; $('discountType').value = 'amount';
    taxRows = (bill.taxes || []).filter(x => x.id).map(x => ({id: String(x.id), basis: x.basis || 'net'}));
    if (!taxRows.length && Number(bill.tax_percent) > 0) { const tx = DATA.taxes.find(x => Number(x.rate) === Number(bill.tax_percent)); if (tx) taxRows = [{id: String(tx.id), basis: 'net'}]; }
    quickVat = !taxRows.length && Number(bill.tax_percent) === 13;
    if (!FREE) paintTaxes();
    $('refNote').value = bill.referenceNote || ''; refDecision = bill.minute_id ? String(bill.minute_id) : ''; refAgreement = bill.agreementId ? String(bill.agreementId) : '';
    if ($('budgetProgram')) $('budgetProgram').value = bill.budget || '';
    rows = bill.lines.map(l => ({id: l.id, item: l.account_item_id || '', name: l.name, qty: l.qty, rate: l.rate, batch: l.batch || '', expiry: l.expiry || '', unit: l.unit || ''}));
    if (FREE) { fillSimple(bill); $('draftId').value = ''; }
    if (saved) {
        // Not booked yet: what will be paid when it is issued stays editable.
        const p = bill.pay || {};
        $('paySection').hidden = false; $('paidNow').value = p.amount ?? 0;
        $('method').value = p.amount > 0 ? (bill.method === 'credit' ? '' : bill.method) : '';
        $('payRef').value = p.reference || '';
        if ($('docsSection')) $('docsSection').hidden = false;
        paintTotals();
        if (p.account_id) $('account').value = p.account_id;
    } else {
        // Money already taken is recorded separately; a correction changes the bill only.
        $('paySection').hidden = true; $('paidNow').value = ''; if ($('docsSection')) $('docsSection').hidden = true;
    }
    paintRefs(); paintLines(); paintLabels();
    openForm(true);
    $('editBanner').scrollIntoView({behavior: 'smooth', block: 'start'});
}
$('cancelEdit').onclick = () => { resetForm(); openForm(false); };
$('saveNew').onclick = () => { $('after').value = 'new'; };
$('save').onclick = () => { $('after').value = ''; };
/* Every problem at once, as the reference lists them; each one takes you to its field. */
function billProblems() {
    const v = totals(), out = [], filled = rows.filter(r => r.item || r.name), cust = SALES ? t('ग्राहक', 'customer') : t('आपूर्तिकर्ता', 'supplier');
    if (!filled.length) out.push([t('कम्तीमा एउटा सामान थप्नुहोस्।', 'Add at least one item.'), $('lines').querySelector('.item-input')]);
    rows.forEach((r, i) => {
        if (!r.item && !r.name) return;
        const it = item(r.item), tr = $('lines').children[i];
        if (r.folded && tr) { r.folded = false; tr.classList.remove('nc-row-collapsed'); }
        if (!(Number(r.qty) > 0)) out.push([t('पङ्क्ति ', 'Row ') + (i + 1) + ': ' + t('परिमाण लेख्नुहोस्।', 'enter the quantity.'), tr?.querySelector('[data-f=qty]')]);
        if (SALES && it && it.stock !== null) {
            const asked = rows.filter(x => String(x.item) === String(r.item)).reduce((n, x) => n + Number(x.qty || 0), 0);
            if (asked > Number(it.stock) + 0.0005) out.push([t('पङ्क्ति ', 'Row ') + (i + 1) + ': ' + t('उपलब्ध स्टकभन्दा बढी बेच्न मिल्दैन', 'cannot sell more than the stock available'), tr?.querySelector('[data-f=qty]')]);
        }
    });
    if (editing && editing.stage !== 'saved') {
        if (!$('reason').value.trim()) out.push([t('सच्याउनुको कारण लेख्नुहोस्।', 'Write why the bill is being corrected.'), $('reason')]);
        return out;
    }
    if ($('paidNow').value === '') out.push([SALES ? t('प्राप्त रकम लेख्नुहोस् वा "पूरा रकम" थिच्नुहोस्।', 'Enter the amount received or press "Full amount".') : t('भुक्तानी रकम लेख्नुहोस् वा "पूरा रकम" थिच्नुहोस्।', 'Enter the amount paid or press "Full amount".'), $('paidNow')]);
    if ((v.paid + 0.001 < v.total || $('method').value === 'cheque') && !$('partyId').value) out.push([SALES ? t('उधारो बिक्रीका लागि ग्राहक छान्नुहोस्।', 'Choose the customer for a credit sale.') : t('उधारो खरिदका लागि आपूर्तिकर्ता छान्नुहोस्।', 'Choose the supplier for a credit purchase.'), $('partySearch')]);
    if (v.paid > 0 && !$('method').value) out.push([SALES ? t('प्राप्ति माध्यम छान्नुहोस्।', 'Choose how it was received.') : t('भुक्तानी माध्यम छान्नुहोस्।', 'Choose how it was paid.'), $('method')]);
    if (v.paid > 0 && !$('accountWrap').hidden && !$('account').value) out.push([t('खाता छान्नुहोस्।', 'Choose the account.'), $('account')]);
    if (v.paid > 0 && $('method').value === 'cheque' && !$('payRef').value.trim()) out.push([t('चेक नम्बर लेख्नुहोस्।', 'Enter the cheque number.'), $('payRef')]);
    if (v.paid > v.total + 0.001) out.push([t('बिलको कुलभन्दा बढी रकम लेखियो।', 'The amount is more than the bill total.'), $('paidNow')]);
    taxRows.forEach((r, i) => { if (!r.id) out.push([t('कर छान्नुहोस् वा हटाउनुहोस्।', 'Choose the tax or remove it.'), $('taxList').querySelectorAll('select[data-tax]')[i]]); });
    return out;
}
$('billForm').addEventListener('submit', e => {
    if (e.submitter && e.submitter.id === 'preview') return;
    if (e.submitter && e.submitter.id === 'saveDraft') {
        // Kept as it is, unchecked: a sale or purchase keeps its lines; income/expenses their simple fields.
        if (FREE) {
            $('lines').querySelectorAll('input,select').forEach(x => x.disabled = true);
            $('sReceived').value = $('sState').value === 'partial' ? $('paidNow').value : '';
        }
        return;
    }
    if (FREE) {
        const problems = simpleProblems();
        if (editing && !$('reason').value.trim()) problems.push([t('सच्याउनुको कारण लेख्नुहोस्।', 'Write why the bill is being corrected.'), 'reason']);
        if (problems.length) { e.preventDefault(); showErrors(problems); return; }
        // "विवरण पुष्टि गर्नुहोस्": once, before it is kept.
        if (!confirmed && !editing) { e.preventDefault(); confirmSubmitter = e.submitter; showConfirm(); return; }
        confirmed = false;
        $('lines').querySelectorAll('input,select').forEach(x => x.disabled = true);
        $('sReceived').value = $('sState').value === 'partial' ? $('paidNow').value : '';
        return;
    }
    const problems = [...billProblems(), ...docProblems()];
    if (problems.length) { e.preventDefault(); showErrors(problems); return; }
    spreadDocs();
    // Blank rows are not sent.
    $('lines').querySelectorAll('tr').forEach((tr, i) => { if (!rows[i].item && !rows[i].name) tr.querySelectorAll('input,select').forEach(x => x.disabled = true); });
});
/* The list of problems: "विवरण अधुरो वा गलत छ…", each a link to its field (the shared summary when the layout has it). */
function showErrors(list) {
    const items = list.map(x => Array.isArray(x) ? {msg: x[0], el: typeof x[1] === 'string' ? $(x[1]) : x[1]} : {msg: x, el: null});
    // The layout's shared summary ("विवरण अधुरो वा गलत छ…") when it is there; else the page's own list.
    if (window.NC && NC.issues && items.every(x => x.el)) { $('formErrors').innerHTML = ''; NC.issues($('billForm'), items.map(x => ({el: x.el, msg: x.msg}))); return; }
    $('formErrors').innerHTML = '<strong>' + esc(t('विवरण अधुरो वा गलत छ। तल थिचेर सच्याउनुहोस्:', 'Some details are missing or wrong. Click to correct:')) + '</strong>'
        + items.map((x, i) => '<div><a href="#" data-issue="' + i + '">' + esc(x.msg) + '</a></div>').join('');
    $('formErrors').querySelectorAll('[data-issue]').forEach(a => a.onclick = ev => {
        ev.preventDefault(); const el = items[Number(a.dataset.issue)].el; if (!el) return;
        for (let p = el.parentElement; p; p = p.parentElement) { if (p.tagName === 'DETAILS') p.open = true; if (p.hidden) p.hidden = false; }
        el.scrollIntoView({block: 'center', behavior: 'smooth'}); setTimeout(() => el.focus(), 300);
    });
    $('formErrors').scrollIntoView({block: 'center', behavior: 'smooth'});
}
/* Income / Expenses: the confirmation step. */
let confirmed = false, confirmSubmitter = null;
function showConfirm() {
    const v = simpleTotals(), src = $('sSource').selectedOptions[0]?.textContent || '', who = party($('partyId').value)?.name || '';
    const rowsOut = [[INCOMING ? t('आम्दानीको स्रोत', 'Income source') : t('खर्चको शीर्षक', 'Expense heading'), src], [t('मिति', 'Date'), datepairs.date.get() + (bsOf(datepairs.date.get()) ? ' (' + bsOf(datepairs.date.get()) + ')' : '')],
        [INCOMING ? t('भुक्तानी दिने', 'Paid by') : t('भुक्तानी पाउने', 'Paid to'), who], [t('जम्मा रकम', 'Amount'), 'रु. ' + money(v.total)],
        [INCOMING ? t('प्राप्त रकम', 'Received') : t('भुक्तानी रकम', 'Paid'), 'रु. ' + money(v.paid)], [t('बाँकी', 'Due'), 'रु. ' + money(v.balance)]];
    if (v.paid > 0) rowsOut.push([t('खाता', 'Account'), $('account').selectedOptions[0]?.textContent || $('method').selectedOptions[0]?.textContent || '']);
    $('confirmTitle').textContent = t('विवरण पुष्टि गर्नुहोस्', 'Confirm the details');
    $('confirmList').innerHTML = rowsOut.map(([l, x]) => '<div class="sumrow"><span>' + esc(l) + '</span><b>' + esc(x) + '</b></div>').join('');
    $('confirmBack').textContent = t('सच्याउनुहोस्', 'Correct');
    $('confirmGo').textContent = t('पुष्टि गरी सुरक्षित गर्नुहोस्', 'Confirm and save');
    $('confirmBox').hidden = false; $('confirmBox').scrollIntoView({block: 'center', behavior: 'smooth'});
}
if ($('confirmBox')) {
    $('confirmBack').onclick = () => { $('confirmBox').hidden = true; $('sSource').focus(); };
    $('confirmGo').onclick = () => { confirmed = true; $('confirmBox').hidden = true; $('billForm').requestSubmit(confirmSubmitter && confirmSubmitter.form ? confirmSubmitter : $('save')); };
}
if ($('clearForm')) $('clearForm').onclick = () => { resetForm(); $('formErrors').innerHTML = ''; };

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
    if ($('docsTitle')) {
        $('docsTitle').textContent = t('प्रमाण कागजात — ऐच्छिक', 'Proof documents — optional');
        $('docsSub').textContent = t('बिलसँग राखिने फोटो वा PDF', 'Pictures or PDFs kept with the bill');
        $('docPickLabel').textContent = t('प्रमाण छान्नुहोस्', 'Choose proof files');
        $('docsHint').textContent = t('बढीमा ५ फाइल · फोटो वा PDF · प्रति फाइल ५ MB सम्म', 'Up to 5 files · pictures or PDF · 5 MB each');
    }
    if (!FREE) {
    $('sumTitle').textContent = S(t('बिक्रीको हिसाब', 'Sale summary'), t('खरिदको हिसाब', 'Purchase summary'));
    $('sumSub').textContent = S(t('छुट, कर, प्राप्त रकम र लिन बाँकी रकम', 'Discount, tax, received and receivable'), t('छुट, कर, भुक्तानी र तिर्न बाँकी रकम', 'Discount, tax, paid and payable'));
    }
    $('subtotalLabel').textContent = t('उपजम्मा', 'Subtotal'); $('discountLabel').textContent = t('छुट', 'Discount');
    $('discountAmountLabel').textContent = t('छुट रकम', 'Discount amount'); $('taxLabel').textContent = t('कर — लागू भए मात्र', 'Tax — only if it applies');
    $('addTax').textContent = t('＋ कर छान्नुहोस्', '＋ Choose a tax');
    if (!FREE) paintVatOptions();
    $('taxHint').textContent = DATA.taxes.length ? t('आधिकारिक व्यक्तिले स्वीकृत गरेका कर मात्र देखिन्छन्। कम्पाउन्ड कर अघिल्लो करसहितको रकममा लाग्छ।', 'Only the approved tax rates are listed. A compound tax is charged on the amount with the taxes before it.') : t('कर दर सेटिङमा कर थपिएको छैन।', 'No tax rates have been set up.');
    if (!FREE) paintTaxes();
    $('taxAmountLabel').textContent = t('कर रकम', 'Tax amount'); $('totalLabel').textContent = t('कुल', 'Total');
    if (!FREE) $('paidLabel').textContent = S(t('प्राप्त रकम *', 'Received now *'), t('भुक्तानी गरिएको रकम *', 'Paid now *'));
    if (!FREE) $('paidNow').placeholder = t('उधारो भए ० लेख्नुहोस्', 'Write 0 if all on credit');
    $('fullPay').textContent = t('पूरा रकम', 'Full amount');
    $('balanceLabel').textContent = S(t('लिन बाँकी रकम', 'Still to collect'), t('तिर्न बाँकी रकम', 'Still to pay'));
    $('dueLabel').textContent = S(t('रकम बुझ्ने अन्तिम मिति', 'Receipt due date'), t('भुक्तानी गर्ने अन्तिम मिति', 'Payment due date'));
    $('dueHint').textContent = t('ऐच्छिक · मिति भरेमा बिलमा पनि देखिन्छ।', 'Optional · shown on the bill when filled.');
    $('methodLabel').textContent = S(t('प्राप्ति माध्यम *', 'Received by *'), t('भुक्तानी माध्यम *', 'Paid by *'));
    const m = $('method').value;
    // Income / Expenses name the methods as the reference does.
    const methods = FREE
        ? [['cash', t('नगद', 'Cash')], ['bank', t('बैंकमा जम्मा', 'Bank deposit')], ['wallet', t('QR / अनलाइन', 'QR / online')], ['cheque', t('चेक', 'Cheque')], ['other', t('अन्य माध्यम', 'Other method')]]
        : [['cash', t('नगद', 'Cash')], ['bank', t('बैंक', 'Bank')], ['wallet', t('डिजिटल वालेट', 'Digital wallet')], ['cheque', t('चेक', 'Cheque')], ['other', t('अन्य', 'Other')]];
    $('method').innerHTML = [['', S(t('प्राप्ति माध्यम छान्नुहोस्', 'Choose how'), t('भुक्तानी माध्यम छान्नुहोस्', 'Choose how'))], ...methods].map(([v, n]) => '<option value="' + v + '">' + n + '</option>').join('');
    $('method').value = m;
    $('accountLabel').textContent = S(t('रकम प्राप्त हुने खाता *', 'Account received into *'), t('रकम तिर्ने खाता *', 'Account paid from *'), t('रकम जम्मा भएको खाता *', 'Account the money went into *'), t('रकम तिरेको खाता *', 'Account paid from *'));
    if ($('manageAccounts')) $('manageAccounts').textContent = FREE ? t('＋ नयाँ खाता खोल्नुहोस्', '＋ Open a new account') : t('खाताहरू मिलाउनुहोस्', 'Manage accounts');
    const mm = $('method').value;
    $('payRefLabel').textContent = mm === 'cheque' ? t('चेक नम्बर *', 'Cheque number *') : mm === 'other' && FREE ? t('अन्य माध्यमको नाम *', 'Name of the other method *') : t('कारोबार / चेक नम्बर — ऐच्छिक', 'Transaction / cheque no. — optional');
    $('payRef').placeholder = t('रसिद, कारोबार नम्बर वा छोटो विवरण', 'Receipt, transaction no. or a short note');
    const savedEdit = editing && editing.stage === 'saved';
    $('save').textContent = savedEdit ? t('सच्याइएको बिल सुरक्षित गर्नुहोस्', 'Save the corrected bill')
        : editing ? (DATA.can.approve ? t('सच्याइएको बिल सुरक्षित गर्नुहोस्', 'Save the corrected bill') : t('संशोधन अनुरोध पठाउनुहोस्', 'Send the correction request')) : t('सुरक्षित गर्नुहोस् / Save', 'Save');
    $('saveNew').hidden = !!editing;
    $('saveNew').textContent = t('सुरक्षित गरी अर्को', 'Save & new');
    $('preview').textContent = t('◉ बिल प्रिभ्यु', '◉ Preview the bill');
    $('editTitle').textContent = savedEdit ? t('जारी गर्न बाँकी बिल सच्याउँदै:', 'Correcting a bill not issued yet:') : t('बिल सच्याउँदै:', 'Correcting bill:');
    $('editBill').textContent = editing ? editing.number : '';
    $('cancelEdit').textContent = t('सच्याउने काम रद्द गर्नुहोस्', 'Cancel the correction');
    $('editHint').textContent = savedEdit ? t('जारी गर्न बाँकी। कारण नलेखी सच्याउन मिल्छ। जारी भएपछि मात्र स्टक र हिसाब लागू हुन्छ।', 'Not issued yet. You can correct it freely. Stock and accounts apply on issue.')
        : DATA.can.approve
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
/* The BS date under a date field in a dialog. */
document.querySelectorAll('[data-bs-of]').forEach(small => { const input = $(small.dataset.bsOf); input.addEventListener('input', () => { small.textContent = input.value ? t('वि.सं. ', 'BS ') + bsOf(input.value) : ''; }); });
function paintBsHints(root) { root.querySelectorAll('[data-bs-of]').forEach(small => { const v = $(small.dataset.bsOf).value; small.textContent = v ? t('वि.सं. ', 'BS ') + bsOf(v) : ''; }); }
if ($('addParty')) {
    $('addParty').onclick = () => {
        $('pdTitle').textContent = S(t('नयाँ ग्राहक', 'Add a customer'), t('नयाँ आपूर्तिकर्ता', 'Add a supplier'), t('नयाँ व्यक्ति/संस्था दर्ता', 'Register a person / organization'), t('नयाँ व्यक्ति/संस्था दर्ता', 'Register a person / organization'));
        $('pdCodeLabel').textContent = S(t('ग्राहक ID — खाली छोडे स्वतः', 'Customer ID — automatic if blank'), t('आपूर्तिकर्ता ID — खाली छोडे स्वतः', 'Supplier ID — automatic if blank'), t('कोड — खाली छोडे स्वतः', 'Code — automatic if blank'));
        $('pdNameLabel').textContent = t('नाम *', 'Name *'); $('pdPhoneLabel').textContent = t('फोन', 'Phone');
        $('pdTaxLabel').textContent = t('प्यान / भ्याट नम्बर', 'PAN / VAT no.'); $('pdAddressLabel').textContent = t('ठेगाना', 'Address');
        $('pdMore').textContent = t('पुरानो बाँकी (सुरु मौज्दात) — भए मात्र', 'Old balance (opening) — only if any');
        $('pdOpeningLabel').textContent = t('सुरु बाँकी रकम', 'Opening balance');
        $('pdDirectionLabel').textContent = t('बाँकीको प्रकार', 'Balance type');
        $('pdDirection').innerHTML = INCOMING
            ? '<option value="due">' + t('ग्राहकबाट लिनुपर्ने', 'Owed by the customer') + '</option><option value="advance">' + t('ग्राहकको अग्रिम रकम', "Customer's advance") + '</option>'
            : '<option value="due">' + t('आपूर्तिकर्तालाई तिर्नुपर्ने', 'Owed to the supplier') + '</option><option value="advance">' + t('आपूर्तिकर्ताबाट लिनुपर्ने', 'Owed by the supplier') + '</option>';
        $('pdOpeningDateLabel').textContent = t('सुरु मिति', 'Start date');
        $('pdDueDateLabel').textContent = t('पुरानो बाँकीको अन्तिम मिति — ऐच्छिक', 'Last date for the old balance — optional');
        $('pdLimitLabel').textContent = t('उधारो सीमा', 'Credit limit'); $('pdCancel').textContent = t('रद्द', 'Cancel'); $('pdSave').textContent = t('सुरक्षित गरी प्रयोग', 'Save and use');
        ['pdCode', 'pdName', 'pdPhone', 'pdTax', 'pdAddress', 'pdOpening', 'pdLimit', 'pdDueDate'].forEach(id => $(id).value = '');
        $('pdOpeningDate').value = today(); paintBsHints($('partyDialog'));
        $('pdLimit').closest('.dlg-row').hidden = FREE;
        $('pdErrors').textContent = ''; $('partyDialog').showModal(); $('pdName').focus();
    };
    $('pdCancel').onclick = () => $('partyDialog').close();
    $('pdSave').onclick = async () => {
        if (!$('pdName').value.trim()) { $('pdErrors').textContent = t('नाम लेख्नुहोस्।', 'Enter the name.'); $('pdName').focus(); return; }
        const body = new FormData();
        body.append('type', INCOMING ? 'customer' : 'supplier'); body.append('status', '1');
        [['code', 'pdCode'], ['name', 'pdName'], ['phone', 'pdPhone'], ['tax_number', 'pdTax'], ['address', 'pdAddress'], ['opening_balance', 'pdOpening'], ['credit_limit', 'pdLimit']].forEach(([n, id]) => body.append(n, $(id).value));
        if (Number($('pdOpening').value) > 0) {
            body.append('opening_direction', $('pdDirection').value); body.append('opening_date', $('pdOpeningDate').value);
            if ($('pdDueDate').value) body.append('opening_due_date', $('pdDueDate').value);
        }
        try {
            const p = await post(DATA.routes.parties, body);
            DATA.parties.push({id: p.id, name: p.name, code: p.code || $('pdCode').value, phone: $('pdPhone').value, address: $('pdAddress').value, pan: $('pdTax').value});
            setParty(p.id); $('partyDialog').close(); notify(t('सुरक्षित भयो: ', 'Saved: ') + p.name);
        } catch (e) { $('pdErrors').textContent = e.message; }
    };
}

/* ---------- add an item (Sales / Purchases): the reference's fields ---------- */
function paintItemDialog() {
    const keep = $('idStock').checked, track = keep && $('idTrack').checked;
    $('idOpeningRow').hidden = !keep; $('idTrackWrap').hidden = !keep;
    $('idAlert').closest('div').hidden = !track; $('idBatchRow').hidden = !track || !(Number($('idOpening').value) > 0);
    $('idPriceRow').hidden = !$('idSell').checked;
    const cost = Number($('idRate').value || 0), price = Number($('idPrice').value || 0);
    $('idPriceHint').textContent = $('idSell').checked && cost > 0 && price > cost
        ? t('लागतभन्दा प्रतिएकाइ रु. ', 'Rs. ') + money(price - cost) + t(' बढी छ', ' a unit above cost')
        : $('idSell').checked && price > 0 && price < cost ? t('बिक्रीदर लागतभन्दा कम छ।', 'The selling rate is below cost.') : '';
}
if ($('newItem')) {
    ['idStock', 'idTrack', 'idSell'].forEach(id => $(id).onchange = paintItemDialog);
    ['idOpening', 'idRate', 'idPrice'].forEach(id => $(id).oninput = paintItemDialog);
    $('idCategory').onchange = () => { $('idNewCategory').hidden = $('idCategory').value !== ''; };
    $('newItem').onclick = () => {
        $('idTitle').textContent = t('नयाँ सामान', 'Add an item'); $('idNameLabel').textContent = t('सामानको नाम *', 'Item name *');
        $('idCodeLabel').textContent = t('कोड — खाली छोडे स्वतः', 'Code — automatic if blank');
        $('idUnitLabel').textContent = t('एकाइ *', 'Unit *'); $('idRateLabel').textContent = t('लागत दर (रु.)', 'Cost rate (Rs.)');
        $('idOpeningLabel').textContent = t('सुरु मौज्दात — भए मात्र', 'Opening stock — only if any');
        $('idAlertLabel').textContent = t('म्याद सकिनुअघि सूचना (दिन)', 'Alert days before expiry');
        $('idTrackLabel').textContent = t('म्याद ट्र्याक गर्ने', 'Track expiry');
        $('idBatchLabel').textContent = t('सुरु मौज्दातको ब्याच', 'Opening batch'); $('idExpiryLabel').textContent = t('म्याद सकिने मिति', 'Expiry date');
        $('idSellLabel').textContent = t('बिक्रीका लागि उपलब्ध', 'Available for sale');
        $('idPriceLabel').textContent = t('बिक्रीदर (रु.) *', 'Selling rate (Rs.) *');
        $('idCategoryLabel').textContent = t('वर्ग *', 'Category *'); $('idNewCategory').placeholder = t('नयाँ वर्गको नाम', 'New category name');
        $('idStockLabel').textContent = t('स्टकमा राख्ने', 'Keep in stock'); $('idCancel').textContent = t('रद्द', 'Cancel'); $('idSave').textContent = t('सुरक्षित गरी प्रयोग', 'Save and use');
        ['idName', 'idCode', 'idUnit', 'idRate', 'idNewCategory', 'idOpening', 'idAlert', 'idBatch', 'idExpiry', 'idPrice'].forEach(id => $(id).value = '');
        $('idStock').checked = true; $('idTrack').checked = false; $('idSell').checked = true;
        $('idCategory').onchange(); paintItemDialog(); paintBsHints($('itemDialog'));
        $('idErrors').textContent = ''; $('itemDialog').showModal(); $('idName').focus();
    };
    $('idCancel').onclick = () => $('itemDialog').close();
    $('idSave').onclick = async () => {
        const name = $('idName').value.trim(), sell = $('idSell').checked, errs = [];
        if (!name) errs.push(t('सामानको नाम लेख्नुहोस्।', 'Enter the item name.'));
        if (!$('idUnit').value.trim()) errs.push(t('एकाइ लेख्नुहोस्।', 'Enter the unit.'));
        if (sell && !(Number($('idPrice').value) > 0)) errs.push(t('बिक्रीका लागि उपलब्ध सामानको बिक्रीदर लेख्नुहोस्।', 'Enter the selling rate for an item available for sale.'));
        if ($('idTrack').checked && Number($('idOpening').value) > 0 && !$('idExpiry').value) errs.push(t('सुरु मौज्दातको म्याद सकिने मिति राख्नुहोस्।', 'Enter the expiry date of the opening stock.'));
        if (errs.length) { $('idErrors').innerHTML = errs.map(x => '<div>' + esc(x) + '</div>').join(''); return; }
        try {
            if (DATA.can.products && DATA.routes.products) {
                // Made the products page's way (one product, its buying and selling items), then picked from the refreshed list.
                const body = new FormData(), opening = Number($('idOpening').value || 0);
                body.append('name', name); body.append('sku', $('idCode').value.trim()); body.append('unit', $('idUnit').value.trim());
                body.append('category', $('idCategory').value ? $('idCategory').selectedOptions[0].textContent : $('idNewCategory').value);
                body.append('cost', $('idRate').value || 0); body.append('price', sell ? $('idPrice').value : 0);
                ['keep_stock', 'track_expiry', 'sellable', 'has_opening'].forEach(f => body.append(f + '_sent', '1'));
                if ($('idStock').checked) body.append('keep_stock', '1');
                if ($('idStock').checked && $('idTrack').checked) { body.append('track_expiry', '1'); body.append('expiry_alert_days', $('idAlert').value || ''); }
                if (sell) body.append('sellable', '1');
                if ($('idStock').checked && opening > 0) { body.append('has_opening', '1'); body.append('opening', opening); body.append('opening_batch', $('idBatch').value); body.append('opening_expiry', $('idExpiry').value); }
                const made = await post(DATA.routes.products, body).catch(e => { if (!/JSON|Unexpected/.test(e.message)) throw e; return {}; });
                // Priced below cost by someone who may not approve: kept, but on sale only once the owner approves it.
                if (made && made.pending && SALES) { $('itemDialog').close(); notify(made.message); return; }
                const list = await (await fetch(DATA.routes.itemList, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})).json();
                DATA.items = list;
                const it = list.find(i => key(i.name) === key(name));
                if (!it) throw Error(S(t('यो सामान बिक्रीका लागि उपलब्ध छैन।', 'This item is not available for sale.'), t('सामान सुरक्षित भयो तर खरिद सूचीमा भेटिएन।', 'Saved, but not found in the purchase list.')));
                useItem(it);
            } else {
                const body = new FormData();
                body.append('type', DATA.type); body.append('name', name); body.append('unit', $('idUnit').value); body.append('rate', SALES ? ($('idPrice').value || 0) : ($('idRate').value || 0));
                if ($('idCategory').value) body.append('account_category_id', $('idCategory').value); else body.append('new_category', $('idNewCategory').value);
                body.append('keep_stock', $('idStock').checked ? '1' : '0');
                if (!SALES && sell) { body.append('also_sell', '1'); body.append('sell_rate', $('idPrice').value || 0); }
                const it = await post(DATA.routes.items, body);
                const row = {id: it.id, name, code: $('idCode').value || null, unit: $('idUnit').value, rate: Number(it.rate || 0), category: it.category.id, categoryName: it.category.name, stock: $('idStock').checked ? 0 : null, lots: [], track: false};
                DATA.items.push(row); useItem(row);
            }
            $('itemDialog').close(); notify(t('सुरक्षित भयो: ', 'Saved: ') + name);
        } catch (e) { $('idErrors').textContent = e.message; }
    };
}
function useItem(it) {
    const i = rows.findIndex(r => !r.item && !r.name), at = i === -1 ? rows.push(blankRow()) - 1 : i;
    Object.assign(rows[at], {item: it.id, name: it.name, unit: it.unit || '', rate: Number(it.rate || 0)});
    if (at === rows.length - 1 && DATA.side !== 'purchases') rows.push(blankRow());
    paintLines();
}

/* ---------- Income / Expenses: ＋ नयाँ कर बनाउनुहोस् ---------- */
if ($('sNewTax') && $('taxDialog')) {
    $('sNewTax').onclick = () => {
        $('tdTitle').textContent = t('नयाँ कर बनाउनुहोस्', 'Create a tax'); $('tdNameLabel').textContent = t('करको नाम *', 'Tax name *'); $('tdRateLabel').textContent = t('करको दर (%) *', 'Tax rate (%) *');
        $('tdName').placeholder = t('जस्तै: TDS वा घरबहाल कर', 'Example: TDS or rental tax');
        $('tdHint').textContent = t('यो कर संस्थाको कर सूचीमा थपिन्छ र आम्दानी तथा खर्च दुवैमा छान्न मिल्छ।', 'It is added to the tax list of the office and can be picked on income and expenses alike.');
        $('tdCancel').textContent = t('रद्द गर्नुहोस्', 'Cancel'); $('tdSave').textContent = t('सुरक्षित गरी छान्नुहोस्', 'Save and pick');
        $('tdName').value = ''; $('tdRate').value = ''; $('tdErrors').textContent = ''; $('taxDialog').showModal(); $('tdName').focus();
    };
    $('tdCancel').onclick = () => $('taxDialog').close();
    $('tdSave').onclick = async () => {
        const name = $('tdName').value.trim(), rate = Number($('tdRate').value);
        if (!name || !(rate > 0 && rate <= 100)) { $('tdErrors').textContent = t('करको नाम र ० भन्दा बढी, १०० सम्मको दर राख्नुहोस्।', 'Enter the tax name and a rate above 0, up to 100.'); return; }
        const body = new FormData(); body.append('name', name); body.append('rate', rate); body.append('applies_to', 'both'); body.append('status', '1');
        try {
            const tax = await post(DATA.taxStore, body);
            DATA.taxes.push({id: tax.id, name: tax.name, rate: Number(tax.rate)}); DATA.taxes.sort((a, b) => a.name.localeCompare(b.name));
            paintSimpleLabels(); $('sTaxPick').value = String(tax.id); $('sRate').value = tax.rate; paintTotals();
            $('taxDialog').close(); notify(t('कर बनाइयो: ', 'Tax created: ') + name + ' ' + tax.rate + '%');
        } catch (e) { $('tdErrors').textContent = e.message; }
    };
}

/* ---------- Income / Expenses: a new source or heading is just its name ---------- */
if ($('sNewSource')) {
    $('sNewSource').onclick = () => {
        $('sdTitle').textContent = INCOMING ? t('नयाँ आम्दानी स्रोत', 'New income source') : t('नयाँ खर्च शीर्षक', 'New expense heading');
        $('sdNameLabel').textContent = INCOMING ? t('स्रोतको नाम *', 'Source name *') : t('शीर्षकको नाम *', 'Heading name *');
        $('sdCancel').textContent = t('रद्द', 'Cancel'); $('sdSave').textContent = t('सुरक्षित गरी छान्नुहोस्', 'Save and choose');
        $('sdName').value = ''; $('sdErrors').textContent = ''; $('sourceDialog').showModal(); $('sdName').focus();
    };
    $('sdCancel').onclick = () => $('sourceDialog').close();
    $('sdSave').onclick = async () => {
        const name = $('sdName').value.trim();
        if (!name) { $('sdErrors').textContent = t('नाम लेख्नुहोस्।', 'Enter the name.'); return; }
        const body = new FormData();
        body.append('type', DATA.type); body.append('name', name); body.append('rate', 0); body.append('keep_stock', '0');
        // Filed under the office's first heading category, or one named for the page.
        const cat = DATA.categories?.[0];
        if (cat) body.append('account_category_id', cat.id); else body.append('new_category', INCOMING ? 'अन्य आम्दानी' : 'सञ्चालन खर्च');
        try {
            const it = await post(DATA.routes.items, body);
            DATA.items.push({id: it.id, name, code: null, unit: '', rate: 0, category: it.category.id, categoryName: it.category.name, stock: null, lots: []});
            paintSimpleLabels(); $('sSource').value = String(it.id); paintTotals();
            $('sourceDialog').close(); notify(t('सुरक्षित भयो: ', 'Saved: ') + name);
        } catch (e) { $('sdErrors').textContent = e.message; }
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
        today: [today(), today()],
        this_week: [iso(ws), iso(+ws + 6 * day)], last_week: [iso(+ws - 7 * day), iso(+ws - day)],
        this_month: [today().slice(0, 8) + '01', today()], last_month: (() => { const s = new Date(now.getFullYear(), now.getMonth() - 1, 1), e = new Date(now.getFullYear(), now.getMonth(), 0); return [iso(s - s.getTimezoneOffset() * 60000), iso(e - e.getTimezoneOffset() * 60000)]; })(),
        custom: [F.from, F.to],
    }[F.period] || ['', ''];
    return (!ranges[0] || d >= ranges[0]) && (!ranges[1] || d <= ranges[1]);
}
const issued = b => b.stage !== 'saved';
function statusMatch(b) {
    if (!F.status) return true;
    if (FREE) return {posted: true, corrected: b.corrected}[F.status] ?? false;
    return {
        saved: !issued(b), cheque: issued(b) && b.cheque > 0, due: issued(b) && b.due > 0, overdue: issued(b) && b.status === 'overdue',
        partial: issued(b) && b.paid > 0 && b.due > 0, paid: issued(b) && b.due <= 0,
    }[F.status] ?? true;
}
function filtered() {
    // Income / Expenses: drafts and cancelled unfinished entries are records too, under their own status.
    if (FREE && (F.status === 'draft' || F.status === 'cancelled')) return [];
    return DATA.bills.filter(b => NCSearch.match([b.number, b.party, b.bill_number, ...b.lines.map(l => l.name)].join(' '), F.q)
        && statusMatch(b)
        && (!F.party || String(b.party_id || '') === F.party)
        && (!F.category || b.lines.some(l => String(l.category) === F.category))
        && inPeriod(b.date));
}
function statusLabel(b) {
    if (!issued(b)) return t('जारी गर्न बाँकी', 'Awaiting issue');
    if (FREE) return b.corrected ? t('सच्चाएर फिर्ता गरिएको', 'Corrected') : t('हिसाबमा राखिएको', 'Recorded');
    return b.due <= 0 ? S(t('रकम प्राप्त भएको', 'Received'), t('भुक्तानी भएको', 'Paid')) : b.status === 'overdue' ? t('म्याद नाघेको', 'Overdue') : b.paid > 0 ? S(t('आंशिक प्राप्ति', 'Part received'), t('आंशिक भुक्तानी', 'Part paid')) : S(t('लिनुपर्ने', 'To collect'), t('तिर्नुपर्ने', 'To pay'));
}
function paintFilters() {
    $('recordsTitle').textContent = S(t('बिक्री व्यवस्थापन अभिलेख', 'Sales records'), t('खरिद व्यवस्थापन अभिलेख', 'Purchase records'), t('आम्दानी अभिलेख', 'Income records'), t('खर्चहरू अभिलेख', 'Expense records')) + ' · ' + DATA.bills.length;
    $('fqLabel').textContent = S(t('बिल वा ग्राहक', 'Bill or customer'), t('बिल वा आपूर्तिकर्ता', 'Bill or supplier'), t('नम्बर, स्रोत वा नाम', 'Number, source or name'), t('नम्बर, शीर्षक वा नाम', 'Number, heading or name'));
    $('fq').placeholder = t('नम्बर वा नाम खोज्नुहोस्', 'Search number or name');
    $('fStatusLabel').textContent = t('अवस्था', 'Status'); $('fPeriodLabel').textContent = t('अवधि', 'Period');
    $('fPartyLabel').textContent = S(t('ग्राहक', 'Customer'), t('आपूर्तिकर्ता', 'Supplier'), t('भुक्तानी दिने', 'Paid by'), t('भुक्तानी पाउने', 'Paid to')); $('fCategoryLabel').textContent = t('वर्ग', 'Category');
    $('fFromLabel').textContent = t('देखि (ई.सं.)', 'From (AD)'); $('fToLabel').textContent = t('सम्म (ई.सं.)', 'To (AD)');
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('printList').textContent = t('फिल्टरअनुसार प्रिन्ट', 'Print what is filtered');
    $('filtersToggle').setAttribute('aria-label', t('खोजी खोल्नुहोस्', 'Open search'));
    const fill = (el, opts) => { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fStatus'), FREE
        ? [['', t('सबै विवरण', 'All entries')], ['posted', t('हिसाबमा राखिएको', 'Recorded')], ['draft', t('मस्यौदा/अधुरो विवरण', 'Draft / unfinished')], ['corrected', t('सच्चाएर फिर्ता गरिएको', 'Corrected')], ['cancelled', t('अधुरो विवरण हटाइएको', 'Unfinished entry cancelled')]]
        : [['', t('सबै', 'All')], ['due', S(t('लिनुपर्ने', 'To collect'), t('तिर्नुपर्ने', 'To pay'))], ['overdue', t('म्याद नाघेको', 'Overdue')], ['paid', S(t('रकम प्राप्त भएको', 'Received'), t('भुक्तानी भएको', 'Paid'))], ['partial', S(t('आंशिक प्राप्ति', 'Part received'), t('आंशिक भुक्तानी', 'Part paid'))], ['saved', t('जारी गर्न बाँकी', 'Awaiting issue')], ['cheque', t('चेक साटिन बाँकी', 'Cheque to clear')]]);
    fill($('fPeriod'), FREE
        ? [['', t('सबै', 'All')], ['today', t('आज', 'Today')], ['this_month', t('यो महिना', 'This month')], ['custom', t('मिति', 'Dates')]]
        : [['', t('सबै अवधि', 'All time')], ['today', t('आज', 'Today')], ['this_week', t('यो हप्ता', 'This week')], ['last_week', t('गत हप्ता', 'Last week')], ['this_month', t('यो महिना', 'This month')], ['last_month', t('गत महिना', 'Last month')], ['custom', t('मिति छान्नुहोस्', 'Pick dates')]]);
    fill($('fParty'), [['', S(t('सबै ग्राहक', 'All customers'), t('सबै आपूर्तिकर्ता', 'All suppliers'), t('सबै भुक्तानी दिने', 'All payers'), t('सबै भुक्तानी पाउने', 'All payees'))], ...[...new Map(DATA.bills.filter(b => b.party_id).map(b => [String(b.party_id), b.party])).entries()]]);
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
function draftCards() {
    const list = DATA.drafts.filter(d => d.status === F.status && NCSearch.match(draftSummary(d), F.q));
    return list.map(d => '<article class="archive-card"><header><strong>' + esc(d.status === 'draft' ? t('मस्यौदा', 'Draft') : t('हटाइएको', 'Cancelled')) + '</strong><small>' + esc(d.at || '') + '</small></header>'
        + '<h4>' + esc(draftSummary(d)) + '</h4>' + (d.reason ? '<small>' + esc(d.reason) + '</small>' : '')
        + '<footer><span class="badge-pos">' + esc(d.status === 'draft' ? t('मस्यौदा/अधुरो विवरण', 'Draft / unfinished') : t('अधुरो विवरण हटाइएको', 'Unfinished entry cancelled')) + '</span>'
        + (d.status === 'draft' && DATA.can.create ? '<div><button type="button" data-open-draft="' + d.id + '">' + t('विवरण पूरा गर्नुहोस्', 'Open and complete') + '</button></div>' : '') + '</footer></article>').join('');
}
function paintRecords() {
    paintFilters();
    if (FREE && (F.status === 'draft' || F.status === 'cancelled')) {
        const n = DATA.drafts.filter(d => d.status === F.status).length;
        $('count').textContent = t('अभिलेख: ', 'Records: ') + n; $('pageNo').parentElement.hidden = true;
        $('results').innerHTML = draftCards() || '<p>' + t('मिल्ने विवरण भेटिएन।', 'No matching entries.') + '</p>';
        return;
    }
    const list = filtered(), size = 20, pages = Math.max(1, Math.ceil(list.length / size)), counted = list.filter(issued);
    page = Math.min(page, pages - 1);
    const sum = k => counted.reduce((n, b) => n + Number(b[k] || 0), 0);
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('जम्मा ', 'Total ') + 'रु. ' + money(sum('total')) + ' · ' + S(t('प्राप्त ', 'Received '), t('भुक्तानी ', 'Paid ')) + 'रु. ' + money(sum('paid')) + ' · ' + t('बाँकी ', 'Due ') + 'रु. ' + money(sum('due'));
    $('pageNo').textContent = (page + 1) + ' / ' + pages; $('pageNo').parentElement.hidden = pages <= 1;
    $('prev').disabled = page === 0; $('next').disabled = page >= pages - 1;
    $('results').innerHTML = list.slice(page * size, page * size + size).map(b => '<article class="archive-card"><header><strong>' + esc(b.number) + (b.source === 'pos' ? ' · POS' : '') + '</strong><small>' + esc(b.date) + ' · ' + esc(b.bs) + '</small></header>'
        + '<h4>' + esc(b.party || walkIn()) + (b.bill_number ? ' · ' + esc(b.bill_number) : '') + '</h4>' + (b.partyCode ? '<small>' + esc(b.partyCode) + '</small><br>' : '') + '<small>' + esc(b.lines.map(l => l.name + (FREE ? '' : ' ' + l.qty + (l.unit ? ' ' + l.unit : '') + (l.batch ? ' (' + l.batch + ')' : ''))).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + S(t('जम्मा बिक्री', 'Total'), t('जम्मा खरिद', 'Total'), t('जम्मा', 'Total')) + '</small><strong>' + money(b.total) + '</strong></div><div><small>' + S(t('प्राप्त रकम', 'Received'), t('भुक्तानी रकम', 'Paid')) + '</small><strong>' + money(issued(b) ? b.paid : (b.paidNow || 0)) + '</strong></div><div><small>' + S(t('लिन बाँकी', 'Due'), t('तिर्न बाँकी', 'Due')) + '</small><strong>' + money(issued(b) ? b.due : b.total - (b.paidNow || 0)) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (!issued(b) ? 'saved' : b.due <= 0 ? 'paid' : b.status === 'overdue' ? 'overdue' : '') + '">' + esc(statusLabel(b)) + '</span>' + (b.pending ? ' <span class="badge-state">' + t('सच्याउने अनुरोध स्वीकृति बाँकी', 'Correction awaiting approval') + '</span>' : '')
        + '<div><button type="button" data-view="' + b.id + '">' + t('हेर्नुहोस्', 'View') + '</button></div></footer>' + chequeBox(b) + '</article>').join('')
        || '<p>' + t('मिल्ने बिल भेटिएन।', 'No matching bills.') + '</p>';
}
$('results').addEventListener('click', e => { const c = e.target.closest('[data-confirm]'); if (c && !confirm(c.dataset.confirm)) e.preventDefault(); });
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'); if (v) { const bill = DATA.bills.find(x => String(x.id) === v.dataset.view); if (bill) openView(bill); return; }
    const d = e.target.closest('[data-open-draft]'); if (d) { $('draftList')?.querySelector('[data-complete="' + d.dataset.openDraft + '"]')?.click(); }
};

/* ---------- बिलको हस्ताक्षर सेटिङ: the signature lines, chosen once for the office ---------- */
const SIGNS = DATA.signs, B_SIGN = () => !!DATA.business.sign;
const SIGN_NAMES = () => SALES
    ? {prepared: t('तयार गर्ने', 'Prepared by'), approved: t('स्वीकृत गर्ने', 'Approved by'), goods: t('सामान बुझ्ने', 'Goods received by'), fundsReceived: t('रकम बुझ्ने', 'Amount received by'), fundsPaid: t('रकम बुझाउने', 'Amount paid by')}
    : {prepared: t('तयार गर्ने', 'Prepared by'), approved: t('स्वीकृत गर्ने', 'Approved by'), goods: t('सामान बुझ्ने', 'Goods received by'), fundsReceived: t('भुक्तानी गर्ने', 'Paid by'), fundsPaid: t('रकम बुझ्ने', 'Payment received by')};
/* The lines a bill prints: the ones ticked, the money lines only once something was received or paid. */
function signLabels(paid) {
    const names = SIGN_NAMES(), keys = SIGNS ? SIGNS.lines : Object.keys(names);
    return keys.filter(k => paid || !['fundsReceived', 'fundsPaid'].includes(k)).map(k => names[k]);
}
function paintSigns() {
    if (!SIGNS || !$('signChecks')) return;
    const names = SIGN_NAMES();
    $('signChecks').innerHTML = Object.keys(names).map(k => '<label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" data-sign="' + k + '"' + (SIGNS.lines.includes(k) ? ' checked' : '') + (SIGNS.edit ? '' : ' disabled') + ' style="width:18px;min-height:18px">' + esc(names[k]) + '</label>').join('');
}
if ($('signChecks')) $('signChecks').addEventListener('change', async e => {
    const box = e.target.closest('[data-sign]'); if (!box) return;
    const before = SIGNS.lines.slice(), lines = [...$('signChecks').querySelectorAll('[data-sign]:checked')].map(x => x.dataset.sign), body = new FormData();
    lines.forEach(k => body.append('lines[]', k));
    try { SIGNS.lines = (await post(SIGNS.url, body)).lines || lines; $('signStatus').textContent = t('हस्ताक्षर सेटिङ सुरक्षित भयो।', 'Signature settings saved.'); }
    catch (err) { SIGNS.lines = before; paintSigns(); $('signStatus').textContent = t('सेटिङ सुरक्षित भएन: ', 'Settings could not be saved: ') + err.message; }
});

/* ---------- a bill opened from the records: in the page, as the reference has it ---------- */
const METHOD_NAMES = () => ({cash: t('नगद', 'Cash'), bank: t('बैंक', 'Bank'), online: t('अनलाइन', 'Online'), wallet: t('डिजिटल वालेट', 'Digital wallet'), cheque: t('चेक', 'Cheque'), other: t('अन्य', 'Other'), credit: t('उधारो', 'Credit'), tds: t('कर कट्टी', 'Tax withheld'), tds_final: t('अन्तिम कर कट्टी', 'Final withholding')});
function billDoc(b) {
    const B = DATA.business, head = '<div class="official-bill-header" style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;border-bottom:2px solid #641920;padding-bottom:10px;margin-bottom:12px">'
        + '<div><strong style="font-size:18px;color:#641920">' + esc(B.name || '') + '</strong><br><small>' + esc([B.address, B.phone].filter(Boolean).join(' · ')) + (B.pan ? '<br>' + t('प्यान नं.: ', 'PAN: ') + esc(B.pan) : '') + '</small></div>'
        + '<div style="text-align:right"><strong>' + esc(S(t('बिक्री बिल', 'Sales invoice'), t('खरिद अभिलेख', 'Purchase record'))) + '</strong><br><small>' + S(t('बिल नं.: ', 'Invoice no.: '), t('खरिद नं.: ', 'Purchase no.: ')) + '<b>' + esc(b.number) + '</b><br>' + esc(statusLabel(b)) + '<br>' + t('मिति: ', 'Date: ') + esc(b.date) + ' (AD) · ' + esc(b.bs) + '</small></div></div>';
    const who = '<p style="margin:0 0 6px">' + S(t('ग्राहक: ', 'Customer: '), t('आपूर्तिकर्ता: ', 'Supplier: ')) + '<b>' + esc(b.party || walkIn()) + '</b>' + (b.partyCode ? ' · ' + esc(b.partyCode) : '') + (b.partyPan ? ' · ' + t('प्यान ', 'PAN ') + esc(b.partyPan) : '') + (b.bill_number ? '<br>' + S(t('अर्डर/सन्दर्भ नं.: ', 'Order / reference: '), t('आपूर्तिकर्ताको बिल नं.: ', "Supplier's bill no.: ")) + esc(b.bill_number) : '') + '</p>';
    const lines = '<table class="lines-table" style="width:100%"><thead><tr><th>' + t('सामान', 'Item') + '</th><th>' + t('परिमाण', 'Qty') + '</th><th>' + t('दर', 'Rate') + '</th><th class="num">' + t('रकम', 'Amount') + '</th></tr></thead><tbody>'
        + b.lines.map(l => '<tr><td>' + esc(l.name) + (l.batch ? '<br><small>' + t('ब्याच ', 'Batch ') + esc(l.batch) + (l.expiry ? ' · ' + esc(l.expiry) : '') + '</small>' : '') + '</td><td>' + l.qty + ' ' + esc(l.unit || '') + '</td><td>' + money(l.rate) + '</td><td class="num">' + money(l.amount) + '</td></tr>').join('') + '</tbody></table>';
    const paid = issued(b) ? b.paid : (b.paidNow || 0), due = round(b.total - paid);
    const sums = [[t('उपजम्मा', 'Subtotal'), b.subtotal], ...(b.discount > 0 ? [[t('छुट', 'Discount'), b.discount]] : []), ...(b.tax > 0 ? [[b.taxName || t('कर', 'Tax'), b.tax]] : []),
        [t('कुल', 'Total'), b.total], [S(t('प्राप्त रकम', 'Received'), t('भुक्तानी रकम', 'Paid')) + ' (' + (METHOD_NAMES()[b.method] || b.method || '') + ')', paid], [S(t('लिन बाँकी रकम', 'Still to collect'), t('तिर्न बाँकी रकम', 'Still to pay')), due]];
    const signLines = signLabels(paid > 0);
    const signs = B.sign && signLines.length ? '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:40px">' + signLines.map(x => '<div style="flex:1 1 110px;border-top:1px solid #888;text-align:center;font-size:12px;padding-top:4px">' + esc(x) + '</div>').join('') + '</div>' : '';
    const extra = [b.agreement ? t('सम्झौता: ', 'Agreement: ') + b.agreement : '', b.budgetLabel ? t('बजेट / कार्यक्रम: ', 'Budget / programme: ') + b.budgetLabel : '', b.referenceNote, b.note].filter(Boolean);
    const files = (b.files || []).length ? '<p><small>' + t('प्रमाण: ', 'Proof: ') + b.files.map(f => '<a href="' + esc(f.url) + '" target="_blank">' + esc(f.name) + '</a>').join(' · ') + '</small></p>' : '';
    return head + who + lines + '<div style="margin-top:10px">' + sums.map(([l, n], i) => '<div class="sumrow' + (i === sums.length - 1 ? ' total' : '') + '"><span>' + esc(l) + '</span><b>' + money(n) + '</b></div>').join('') + '</div>'
        + extra.map(x => '<p style="margin:6px 0"><small>' + esc(x) + '</small></p>').join('') + files + signs;
}
/* Income / Expenses: "आम्दानी विवरण · INC-0001" — the entry's own details. */
function entryDoc(b) {
    const line = b.lines[0] || {}, src = item(line.account_item_id)?.name || line.name;
    const rows = [[t('मिति', 'Date'), b.date + ' (AD) · ' + b.bs], [INCOMING ? t('आम्दानीको स्रोत', 'Income source') : t('खर्चको शीर्षक', 'Expense heading'), src],
        [INCOMING ? t('भुक्तानी दिने व्यक्ति/संस्था', 'Paid by') : t('भुक्तानी पाउने व्यक्ति/संस्था', 'Paid to'), b.party || '—'],
        ...(line.name && line.name !== src ? [[t('विवरण', 'Description'), line.name]] : []),
        [t('जम्मा', 'Total'), 'रु. ' + money(b.total)], [INCOMING ? t('प्राप्त', 'Received') : t('भुक्तानी', 'Paid'), 'रु. ' + money(b.paid)], [t('बाँकी', 'Due'), 'रु. ' + money(b.due)],
        [t('खाता', 'Account'), b.account || (METHOD_NAMES()[b.method] || '—')], [t('सन्दर्भ', 'Reference'), b.bill_number || b.reference || '—'],
        [t('अवस्था', 'Status'), statusLabel(b) + ' · ' + (b.due <= 0 ? (INCOMING ? t('सम्पूर्ण रकम प्राप्त', 'Received in full') : t('सम्पूर्ण रकम भुक्तानी', 'Paid in full')) : b.paid > 0 ? (INCOMING ? t('आंशिक रकम प्राप्त', 'Part received') : t('आंशिक रकम भुक्तानी', 'Part paid')) : (INCOMING ? t('रकम प्राप्त हुन बाँकी', 'Not yet received') : t('रकम तिर्न बाँकी', 'Not yet paid')))]];
    if (b.withheld > 0) rows.push([INCOMING ? t('भुक्तानी दिनेले काटेको कर', 'Tax withheld by the payer') : t('काटेको कर (TDS)', 'Tax deducted (TDS)'), 'रु. ' + money(b.withheld)]);
    if (b.budgetLabel) rows.push([t('बजेट / कार्यक्रम', 'Budget / programme'), b.budgetLabel]);
    if (b.agreement) rows.push([t('सम्झौता', 'Agreement'), b.agreement]);
    const files = (b.files || []).length ? '<p><small>' + t('प्रमाण: ', 'Proof: ') + b.files.map(f => '<a href="' + esc(f.url) + '" target="_blank">' + esc(f.name) + '</a>').join(' · ') + '</small></p>' : '';
    return '<h2 style="color:#641920;margin:0 0 10px">' + esc((INCOMING ? t('आम्दानी विवरण', 'Income details') : t('खर्च विवरण', 'Expense details')) + ' · ' + b.number) + '</h2>'
        + '<table class="lines-table" style="width:100%"><tbody>' + rows.map(([l, x]) => '<tr><th style="text-align:left;width:40%">' + esc(l) + '</th><td>' + esc(x) + '</td></tr>').join('') + '</tbody></table>' + files;
}
let viewing = null;
function openView(b) {
    viewing = b;
    const saved = !issued(b), en = lang === 'en';
    $('bvNote').textContent = saved ? t('जारी गर्न बाँकी। कारण नलेखी सच्याउन मिल्छ। जारी भएपछि मात्र स्टक र हिसाब लागू हुन्छ।', 'Not issued yet. You can correct it freely. Stock and accounts apply on issue.')
        : b.pending ? t('सच्याउने अनुरोध आधिकारिक व्यक्ति/साहुको स्वीकृतिको पर्खाइमा छ।', 'A correction request is awaiting owner approval.')
        : FREE ? t('हिसाबमा राखिएको विवरण सच्याउन कारण र स्वीकृति चाहिन्छ।', 'A recorded entry is corrected with a reason and approval.') : t('जारी भएको बिल सच्याउन कारण र स्वीकृति चाहिन्छ।', 'Issued invoice. Corrections require a reason and approval.');
    $('bvBody').innerHTML = FREE ? entryDoc(b) : billDoc(b);
    // Payment records (issued bills).
    const pays = b.payments || [];
    $('bvPayments').hidden = saved || !pays.length || FREE;
    $('bvPaymentsTitle').textContent = S(t('रकम प्राप्ति अभिलेख', 'Receipt records'), t('भुक्तानी अभिलेख', 'Payment records')) + ' · ' + pays.length;
    $('bvPaymentsList').innerHTML = pays.map(p => '<div class="sumrow"><span>' + esc([p.date, p.bs, METHOD_NAMES()[p.method] || p.method, p.account, p.reference, p.note].filter(Boolean).join(' · ')) + '</span><b>' + money(p.amount) + '</b></div>').join('');
    // The bill's own history of corrections ("संशोधन इतिहास").
    const hist = DATA.corrections.filter(c => String(c.bill_id) === String(b.id));
    $('bvHistory').hidden = !hist.length;
    $('bvHistoryTitle').textContent = t('संशोधन इतिहास', 'Revision history') + ' · ' + hist.length;
    $('bvHistoryList').innerHTML = hist.map(corrCard).join('');
    // Income / Expenses: the signatures to print.
    $('bvSigns').hidden = !FREE;
    if (FREE) {
        const signs = [['prepared', t('तयार गर्ने', 'Prepared by')], ['checked', t('जाँच्ने / स्वीकृत गर्ने', 'Checked / approved by')], ['paid', t('रकम बुझाउने', 'Paid by')], ['received', t('रकम बुझिलिने', 'Received by')]];
        $('bvSigns').innerHTML = '<strong>' + t('प्रिन्टमा हस्ताक्षर', 'Signatures on the print') + '</strong><div class="inline" style="flex-wrap:wrap;gap:12px;margin-top:6px">' + signs.map(([k, l]) => '<label class="dlg-check"><input type="checkbox" data-sign="' + k + '" checked> ' + esc(l) + '</label>').join('') + '</div>';
    }
    const A = [];
    if (saved && DATA.can.create) A.push('<button type="button" class="primary" data-act="issue">' + t('बिल जारी गर्नुहोस्', 'Issue invoice') + '</button>');
    if (!saved) A.push('<button type="button" class="primary" data-act="print">' + t('प्रिन्ट', 'Print') + '</button>');
    if (!saved && !FREE && b.returns && DATA.can.returns) A.push('<a href="' + esc(b.returns) + '"><button type="button">' + t('यो बिलको फिर्ता', 'Return from this bill') + '</button></a>');
    if (!saved && DATA.side === 'purchases' && b.due > 0 && DATA.can.create) A.push('<button type="button" data-act="pay">' + t('बाँकी रकम तिर्नुहोस्', 'Pay the balance') + '</button>');
    if (!saved && !FREE && b.due > 0 && DATA.can.receivables) A.push('<a href="' + esc(b.dues) + '"><button type="button">' + (SALES ? t('लिन बाँकी ↗', 'Receivables ↗') : t('तिर्न बाँकी ↗', 'Payables ↗')) + '</button></a>');
    if (saved && DATA.can.create) A.push('<button type="button" data-act="edit">' + t('बिल सच्याउनुहोस्', 'Correct invoice') + '</button>');
    if (saved && DATA.can.create) A.push('<button type="button" class="danger" data-act="discard">' + t('मस्यौदा हटाउनुहोस्', 'Delete draft') + '</button>');
    if (!saved && DATA.can.edit && b.source !== 'pos') A.push('<button type="button" data-act="edit"' + (b.pending ? ' disabled' : '') + '>' + (FREE ? t('सच्याउन अनुरोध', 'Request a correction') : t('सच्याउने अनुरोध', 'Correction request')) + '</button>');
    A.push('<button type="button" data-act="close">' + t('बन्द गर्नुहोस्', 'Close') + '</button>');
    $('bvActions').innerHTML = A.join('');
    $('billView').showModal();
}
$('bvActions').onclick = e => {
    const b = viewing, act = e.target.closest('[data-act]')?.dataset.act; if (!b || !act) return;
    if (act === 'close') return $('billView').close();
    if (act === 'print') {
        const signs = [...$('bvSigns').querySelectorAll('[data-sign]:checked')].map(x => x.dataset.sign).join(',');
        const url = b.print + (FREE ? (b.print.includes('?') ? '&' : '?') + 'sign=' + encodeURIComponent(signs) : '');
        return window.NCPreview ? NCPreview.open(url) : window.open(url, '_blank');
    }
    if (act === 'issue') {
        $('issueForm').action = DATA.routes.correct + '/' + b.id + '/issue';
        return $('issueForm').submit();
    }
    if (act === 'discard') {
        if (!confirm(t('यो मस्यौदा हटाउने?', 'Delete this draft?'))) return;
        $('issueForm').action = DATA.routes.correct + '/' + b.id + '/discard';
        return $('issueForm').submit();
    }
    if (act === 'edit') { $('billView').close(); return startCorrection(b); }
    if (act === 'pay') { $('billView').close(); return openPay(b); }
};

/* ---------- Purchases: "बाँकी रकम तिर्नुहोस्" ---------- */
function openPay(b) {
    $('payForm').action = DATA.routes.correct + '/' + b.id + '/pay';
    $('pyTitle').textContent = t('तिर्न बाँकी रकमको भुक्तानी · ', 'Paying the balance · ') + b.number;
    $('pyParty').textContent = b.party || walkIn();
    $('pyDue').textContent = t('तिर्न बाँकी: रु. ', 'Still to pay: Rs. ') + money(b.due) + ' · ' + t('थप तिर्न मिल्ने: रु. ', 'Can still pay: Rs. ') + money(b.due);
    $('pyAmountLabel').textContent = t('अहिले तिर्ने रकम *', 'Amount paid now *'); $('pyFull').textContent = t('पूरा बाँकी', 'Full balance');
    $('pyDateLabel').textContent = t('भुक्तानी मिति *', 'Payment date *'); $('pyMethodLabel').textContent = t('भुक्तानी माध्यम *', 'Payment method *');
    $('pyAccountLabel').textContent = t('रकम तिर्ने खाता *', 'Account paid from *');
    $('pyRefLabel').textContent = t('कारोबार सन्दर्भ — ऐच्छिक', 'Transaction reference — optional'); $('pyNoteLabel').textContent = t('कैफियत — ऐच्छिक', 'Note — optional');
    $('pyCancel').textContent = t('बन्द गर्नुहोस्', 'Close'); $('pySave').textContent = t('भुक्तानी सुरक्षित गर्नुहोस्', 'Save the payment');
    $('pyMethod').innerHTML = '<option value="">' + t('भुक्तानी माध्यम छान्नुहोस्', 'Choose the method') + '</option>' + [['cash', t('नगद', 'Cash')], ['bank', t('बैंक', 'Bank')], ['wallet', t('डिजिटल वालेट', 'Digital wallet')], ['cheque', t('चेक', 'Cheque')], ['other', t('अन्य', 'Other')]].map(([v, n]) => '<option value="' + v + '">' + n + '</option>').join('');
    $('pyAmount').value = ''; $('pyAmount').max = b.due; $('pyDate').value = today(); $('pyDate').max = today(); $('pyRef').value = ''; $('pyNote').value = ''; $('pyErrors').textContent = '';
    paintBsHints($('payDialog')); paintPayAccount();
    $('payDialog').showModal(); $('pyAmount').focus();
    $('pyFull').onclick = () => { $('pyAmount').value = b.due; };
}
function paintPayAccount() {
    // Cash names the office's cash account too, when it keeps one (its own balance; paying out more than it holds is refused).
    const m = $('pyMethod').value, kind = m === 'wallet' ? 'wallet' : m === 'cash' ? 'cash' : ['bank', 'cheque'].includes(m) ? 'bank' : null, list = kind ? DATA.accounts.filter(a => a.kind === kind) : [];
    $('pyAccountWrap').hidden = !kind || (kind === 'cash' && !list.length);
    $('pyAccountWrap').dataset.optional = kind === 'cash' ? '1' : '';
    $('pyAccount').innerHTML = '<option value="">' + (kind === 'cash' ? t('नगद (सामान्य)', 'Cash (general)') : t('खाता छान्नुहोस्', 'Select account')) + '</option>' + list.map(a => '<option value="' + a.id + '">' + esc(a.name) + '</option>').join('');
    $('pyRefLabel').textContent = m === 'cheque' ? t('चेक नम्बर *', 'Cheque number *') : t('कारोबार सन्दर्भ — ऐच्छिक', 'Transaction reference — optional');
}
$('pyMethod').onchange = paintPayAccount;
$('pyCancel').onclick = () => $('payDialog').close();
$('payForm').addEventListener('submit', e => {
    const errs = [];
    if (!(Number($('pyAmount').value) > 0)) errs.push(t('अहिले तिर्ने रकम लेख्नुहोस्।', 'Enter the amount.'));
    if (viewing && Number($('pyAmount').value) > viewing.due + 0.001) errs.push(t('तिर्न बाँकीभन्दा बढी तिर्न मिल्दैन।', 'More than the balance cannot be paid.'));
    if (!$('pyMethod').value) errs.push(t('भुक्तानी माध्यम छान्नुहोस्।', 'Choose the method.'));
    if (!$('pyAccountWrap').hidden && !$('pyAccountWrap').dataset.optional && !$('pyAccount').value) errs.push(t('खाता छान्नुहोस्।', 'Choose the account.'));
    if ($('pyMethod').value === 'cheque' && !$('pyRef').value.trim()) errs.push(t('चेक नम्बर लेख्नुहोस्।', 'Enter the cheque number.'));
    if (errs.length) { e.preventDefault(); $('pyErrors').innerHTML = errs.map(x => '<div>' + esc(x) + '</div>').join(''); }
});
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
    $('signText').textContent = SIGNS ? (B_SIGN()
            ? t('एकपटक छान्नुहोस्। नयाँ बिल र सच्याएको बिलमा यही सेटिङ आफैँ लागू हुन्छ। प्राप्त/भुक्तानी भइसकेको बिलमा मात्रै रकमको हस्ताक्षर लाइन देखिन्छ।', 'Choose once. It applies to new and corrected bills by itself. The money lines appear only once something was received or paid.')
            : t('संस्थाको सेटिङमा बिलमा हस्ताक्षर देखाउने बन्द छ; खोलेपछि यी लाइन छापिन्छन्।', 'Signatures on bills are off in the organization setup; once on, these lines print.'))
        : t('छापिने बिलमा हस्ताक्षर देखाउने वा नदेखाउने, सर्त र तलको टिप्पणी संस्थाको सेटिङबाट मिलाउनुहोस्।', 'Whether printed bills show a signature, their terms and footer note are set in the organization setup.');
    paintSigns();
    if ($('signLink')) $('signLink').textContent = t('संस्थाको सेटिङ खोल्नुहोस् →', 'Open organization setup →');
    if (pending.length && DATA.can.approve) $('corrFold').open = true;
}

/* ---------- language ---------- */
function render() { document.documentElement.lang = lang; paintTop(); paintLabels(); if (FREE) paintSimpleLabels(); paintDraftsAndBudget(); paintLines(); if (FREE) paintTotals(); paintRecords(); paintCorrections(); }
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
    if (!FREE) {
        const o = d.data, who = o.party_id ? party(o.party_id)?.name : '';
        const lines = (o.lines || []).map(l => item(l.account_item_id)?.name || l.description).filter(Boolean);
        const total = (o.lines || []).reduce((n, l) => n + Number(l.quantity || 0) * Number(l.rate || 0), 0);
        return [o.date, who, lines.slice(0, 3).join(', ') + (lines.length > 3 ? ' …' : ''), total ? 'रु. ' + money(total) : ''].filter(Boolean).join(' · ') || t('विवरण अधुरो', 'Details incomplete');
    }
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
if ($('draftList')) $('draftList').onclick = e => {
    const c = e.target.closest('[data-complete]');
    if (c) {
        const d = DATA.drafts.find(x => String(x.id) === c.dataset.complete); if (!d) return;
        resetForm();
        const o = d.data;
        if (FREE) {
            setParty(o.party_id || ''); datepairs.date.set(o.date || today()); datepairs.due.set(o.due_date || '');
            $('billNumber').value = o.bill_number || ''; $('note').value = o.note || ''; $('refNote').value = o.reference_note || '';
            restoreSimple(o);
            if ($('budgetProgram')) $('budgetProgram').value = o.budget_program || '';
            if (o.money_account_id) $('account').value = o.money_account_id;
        } else {
            restoreBill(o);
        }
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
    for (const id of ['sAmount', 'sRate', 'sWithheld']) $(id).addEventListener('input', paintTotals);
    for (const id of ['sTaxMode', 'sState', 'sWhType']) $(id).addEventListener('change', paintTotals);
    $('sTaxPick').addEventListener('change', () => { const x = DATA.taxes.find(tx => String(tx.id) === $('sTaxPick').value); if (x) $('sRate').value = x.rate; else if (!$('sTaxPick').value) $('sRate').value = 0; paintTotals(); });
}
/* A sale or purchase form filled back from what was sent (after an error, or from a draft). */
function restoreBill(o) {
    setParty(o.party_id || ''); datepairs.date.set(o.date || today()); datepairs.due.set(o.due_date || '');
    $('billNumber').value = o.bill_number || ''; $('note').value = o.note || ''; $('discountInput').value = o.discount || 0;
    taxRows = (Array.isArray(o.taxes) ? o.taxes : Object.values(o.taxes || {})).filter(x => x && x.id).map(x => ({id: String(x.id), basis: x.basis || 'net'}));
    if (!taxRows.length && o.tax_rate_id) taxRows = [{id: String(o.tax_rate_id), basis: 'net'}];
    quickVat = !taxRows.length && String(o.vat) === '13'; paintTaxes();
    $('paidNow').value = o.paid_now ?? ''; $('method').value = o.method || ''; $('payRef').value = o.payment_reference || '';
    $('refNote').value = o.reference_note || ''; refDecision = o.minute_id || ''; refAgreement = o.agreement_id || '';
    if ($('budgetProgram')) $('budgetProgram').value = o.budget_program || '';
    rows = (Array.isArray(o.lines) ? o.lines : Object.values(o.lines || {})).map(l => { const it = item(l.account_item_id); return {id: l.id || null, item: l.account_item_id || '', name: l.description || it?.name || '', qty: l.quantity, rate: l.rate, batch: l.batch || '', expiry: l.expiry_date || '', unit: it?.unit || ''}; });
    rows.push(blankRow());
    paintRefs(); paintLines(); paintTotals();
    if (o.money_account_id) $('account').value = o.money_account_id;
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
    restoreBill(old);
    $('draftId').value = old.draft_id || '';
    openForm(true);
    $('formErrors').scrollIntoView({block: 'center'});
} else if (DATA.openNew) {
    openForm(true);
}
render();
/* After a save: "बिल सुरक्षित भयो — जारी गर्न बाँकी छ" with View and Print, as the reference has it. */
function paintSaved() {
    const b = DATA.savedBill ? DATA.bills.find(x => x.id === DATA.savedBill) : null;
    if (!b) return;
    $('savedBanner').hidden = false;
    $('savedText').textContent = b.number + ' · ' + (!issued(b) ? t('बिल सुरक्षित भयो — जारी गर्न बाँकी छ।', 'Invoice saved — awaiting issue.') : String(DATA.issuedBill) === String(b.id) ? t('बिल जारी भयो।', 'Invoice issued.') : t('सुरक्षित भयो।', 'Saved.'));
    $('savedView').textContent = '◉ ' + t('हेर्नुहोस्', 'View'); $('savedPrint').textContent = '⎙ ' + t('प्रिन्ट', 'Print');
    $('savedPrint').hidden = !issued(b);
    $('savedView').onclick = () => openView(b);
    $('savedPrint').onclick = () => window.NCPreview ? NCPreview.open(b.print) : window.open(b.print, '_blank');
}
paintSaved();
$('language').addEventListener('change', paintSaved);
// Opened from a link (the bill page's "correct" button): the bill, at once.
if (DATA.openBill) { const b = DATA.bills.find(x => String(x.id) === String(DATA.openBill)); if (b) openView(b); }
})();
</script>
@endpush
