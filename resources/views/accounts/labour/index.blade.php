@extends('layout.master')
{{--
    Staff, attendance and pay on one page, as the Nepal Connect design has
    it ("कर्मचारी, हाजिरी / तलब"): figures, the staff form (with drafts), the
    day's attendance and the month sheet, and the staff records. Leave, the
    salary paid and the voucher keep their own pages, linked from here.
--}}
@php
    $owedTotal = collect($unpaid)->sum('amount');
    $staffData = $staff->map(fn ($w) => [
        'id' => $w->id, 'name' => $w->name, 'work' => $w->work, 'phone' => $w->phone, 'address' => $w->address, 'note' => $w->note,
        'pay_type' => $w->isMonthly() ? 'monthly' : 'daily', 'rate' => (float) $w->rate,
        'joined_on' => ($w->joined_on ?? $w->created_at)?->toDateString(), 'joined_bs' => bs_date($w->joined_on ?? $w->created_at),
        'weekly_off' => $w->weekly_off, 'weekly_off_name' => $w->weekly_off_name,
        'leave_allowance' => $w->leave_allowance, 'leave_period' => $w->leave_period, 'leave_left' => $w->leave_allowance ? $w->leaveLeft() : null,
        'status' => (bool) $w->status, 'minute_id' => $w->minute_id,
        'owed' => $unpaid[$w->id]['amount'] ?? 0, 'owed_days' => $unpaid[$w->id]['days'] ?? 0, 'owed_months' => $unpaid[$w->id]['months'] ?? null,
        'update' => route('accounts.labour.workers.update', $w), 'pay' => route('accounts.labour.pay', $w),
        'destroy' => route('accounts.labour.workers.destroy', $w), 'leaves' => route('accounts.labour.leaves', ['worker' => $w->id]),
    ])->values();
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=1" rel="stylesheet" />

<div class="ncpos ncbill" id="ncstaff">
    <section class="pos-intro">
        <div>
            <h1 id="pageTitle"></h1>
            <p id="pageHint"></p>
            <div class="pos-intro-date"><span id="todayChip"></span><button type="button" id="todayCalendar"></button></div>
        </div>
        <div class="top-actions">
            <select id="language" aria-label="Language" data-no-search>
                <option value="ne">नेपाली</option>
                <option value="en">English</option>
            </select>
        </div>
    </section>

    <div class="wrapb">
        <div class="metrics">
            <div class="metric"><label id="mAllLabel"></label><strong>{{ $staff->count() }}</strong></div>
            <div class="metric received"><label id="mActiveLabel"></label><strong>{{ $staff->where('status', true)->count() }}</strong></div>
            <div class="metric"><label id="mOwedLabel"></label><strong>{{ number_format($owedTotal, 2) }}</strong></div>
        </div>

        @can('labour:create')
            <button type="button" class="begin-bill" id="beginStaff" aria-expanded="false" aria-controls="staffForm">
                <span class="plus" aria-hidden="true">＋</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endcan

        <form id="staffForm" method="POST" action="{{ route('accounts.labour.workers.store') }}" hidden>
            @csrf
            <input type="hidden" name="_method" id="formMethod" value="POST">
            <input type="hidden" name="editing" id="editing" value="">
            <section class="edit-banner" id="editBanner" hidden>
                <div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div>
            </section>
            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="formTitle"></h2><p id="formSub"></p></div>
                <div class="fields">
                    <div><label for="fName" id="fNameLabel"></label><input id="fName" name="name" maxlength="255" required></div>
                    <div>
                        <label for="joinAd" id="fDateLabel"></label>
                        <div class="datepair" data-datepair="joined">
                            <select data-no-search aria-label="Calendar"><option value="AD">ई.सं.</option><option value="BS">वि.सं.</option></select>
                            <input type="date" class="dp-ad" id="joinAd">
                            <input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१३">
                            <button type="button" class="date-clear" aria-label="Clear">×</button>
                            <input type="hidden" name="joined_on" class="dp-value">
                        </div>
                        <small class="field-hint" id="fDateHint"></small>
                    </div>
                </div>
                <div class="fields" style="margin-top:16px">
                    <div><label for="fWork" id="fWorkLabel"></label><input id="fWork" name="work" maxlength="255"></div>
                    <div><label for="fPay" id="fPayLabel"></label><select id="fPay" name="pay_type" data-no-search required></select></div>
                </div>
                <div class="fields" style="margin-top:16px">
                    <div><label for="fRate" id="fRateLabel"></label><input id="fRate" name="rate" type="number" step="0.01" min="0" required><small class="field-hint" id="fPerDay"></small></div>
                    <div><label for="fPhone" id="fPhoneLabel"></label><input id="fPhone" name="phone" maxlength="30"></div>
                </div>
                <div style="margin-top:16px"><label for="fAddress" id="fAddressLabel"></label><textarea id="fAddress" name="address" rows="2" maxlength="255"></textarea></div>
                <div style="margin-top:16px"><label for="fNote" id="fNoteLabel"></label><textarea id="fNote" name="note" rows="2" maxlength="4000"></textarea></div>
                <details style="margin-top:16px">
                    <summary id="fMore" style="cursor:pointer;color:#641920;font-weight:700"></summary>
                    <div class="fields" style="margin-top:12px">
                        <div><label for="fOff" id="fOffLabel"></label>
                            <select id="fOff" name="weekly_off" data-no-search><option value=""></option>@foreach (\App\Models\Worker::dayNames() as $i => $day)<option value="{{ $i }}">{{ $day }}</option>@endforeach</select></div>
                        <div><label for="fLeave" id="fLeaveLabel"></label>
                            <div class="inline"><input id="fLeave" name="leave_allowance" type="number" min="0" max="366" step="1"><select id="fLeavePeriod" name="leave_period" data-no-search style="flex:0 0 120px;width:120px"></select></div></div>
                    </div>
                    <label class="dlg-check" id="fStatusWrap" hidden style="margin-top:12px;display:flex;gap:8px;align-items:center"><input type="hidden" name="status" value="0"><input type="checkbox" id="fStatus" name="status" value="1" style="width:auto;min-height:0"> <span id="fStatusLabel"></span></label>
                </details>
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
                                <small class="field-hint" id="refDailyHint"></small>
                            </div>
                        @endif
                    </div>
                </details>
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <div class="cart-actions" style="grid-template-columns:repeat(3,1fr);padding:14px 0 0">
                    <button type="submit" class="primary" id="save"></button>
                    <button type="button" id="saveDraft"></button>
                    <button type="button" id="printForm"></button>
                </div>
            </section>
        </form>

        {{-- Drafts: kept on this device until saved or thrown away --}}
        <details class="fold" id="draftFold"><summary id="draftTitle"></summary><div id="draftList"></div></details>

        @if ($dayWork)
            {{-- The day's attendance --}}
            <button type="button" class="nc-archive-toggle" data-fold="attendance" aria-expanded="true"><span class="nc-fold-label" id="attTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
            <section class="panel bcard" id="attendance">
                <div class="inline" style="justify-content:space-between;margin-bottom:12px">
                    <div class="inline">
                        <a href="{{ route('accounts.labour.index', ['date' => $date->copy()->subDay()->toDateString()]) }}"><button type="button">‹</button></a>
                        <strong style="color:#741128">{{ bs_date($date) }} · {{ $date->toDateString() }}</strong>
                        @if ($date->lt(today()))<a href="{{ route('accounts.labour.index', ['date' => $date->copy()->addDay()->toDateString()]) }}"><button type="button">›</button></a>@endif
                    </div>
                    <form method="GET" class="inline"><input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()" style="width:170px"></form>
                </div>
                @if ($workers->isEmpty())
                    <p class="field-hint" id="attEmpty"></p>
                @else
                    <form method="POST" action="{{ route('accounts.labour.mark') }}" id="attendanceForm">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                        <table class="lines-table">
                            <thead><tr><th data-t="worker"></th><th class="num" data-t="rate"></th><th data-t="present" style="text-align:center"></th><th data-t="half" style="text-align:center"></th><th data-t="absent" style="text-align:center"></th><th></th></tr></thead>
                            <tbody>
                                @foreach ($workers as $worker)
                                    @php
                                        $mark = $marks->get($worker->id);
                                        $value = $mark ? (string) ($mark->days + 0) : '0';
                                        $paid = $mark?->is_paid;
                                        $leave = $onLeave->get($worker->id);
                                    @endphp
                                    <tr class="{{ $value !== '0' ? 'filled' : '' }}">
                                        <td><strong>{{ $worker->name }}</strong>@if ($worker->work)<small class="line-stock" style="color:#8a7981">{{ $worker->work }}</small>@endif</td>
                                        <td class="num">{{ number_format($mark?->rate ?? $worker->rate, 2) }}</td>
                                        @foreach (['1', '0.5', '0'] as $option)
                                            <td style="text-align:center"><input type="radio" name="marks[{{ $worker->id }}]" value="{{ $option }}" style="width:22px;height:22px;min-height:0" @checked($value === $option) @disabled($paid || $leave) data-mark="{{ $option }}"></td>
                                        @endforeach
                                        <td>
                                            @if ($leave)<span class="badge-state" data-t="{{ $leave->paid ? 'leavePaid' : 'leaveUnpaid' }}"></span><input type="hidden" name="marks[{{ $worker->id }}]" value="0">
                                            @elseif ($paid)<span class="badge-state approved" data-t="paid"></span><input type="hidden" name="marks[{{ $worker->id }}]" value="{{ $value }}">@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @can('labour:create')
                            <div class="rowtools"><button type="button" id="allPresent" data-t="allPresent"></button><button class="primary" data-t="saveAttendance" style="background:#741128;color:#fff"></button></div>
                        @endcan
                    </form>
                @endif
            </section>

            {{-- The month sheet --}}
            <details class="fold">
                <summary><span data-t="sheet"></span> — {{ $monthLabel }}</summary>
                <div class="inline" style="margin:10px 0">
                    <a href="{{ route('accounts.labour.index', ['date' => $previousMonth->toDateString()]) }}"><button type="button" data-t="prevMonth"></button></a>
                    @if ($nextMonth)<a href="{{ route('accounts.labour.index', ['date' => $nextMonth->toDateString()]) }}"><button type="button" data-t="nextMonth"></button></a>@endif
                </div>
                <div style="overflow-x:auto">
                    <table class="table table-sm table-bordered acc-sheet mb-2" style="font-size:13px">
                        <thead><tr><th data-t="worker"></th>@for ($d = 1; $d <= $daysInMonth; $d++)<th class="text-center">{{ $d }}</th>@endfor<th class="num" data-t="days"></th><th class="num" data-t="unpaid"></th></tr></thead>
                        <tbody>
                            @forelse ($sheetWorkers as $worker)
                                @php $days = $sheet->get($worker->id, collect()); @endphp
                                <tr>
                                    <td class="text-nowrap">{{ $worker->name }}</td>
                                    @for ($d = 1; $d <= $daysInMonth; $d++)
                                        @php $day = $days->get($d); $leaveDay = $leaveSheet->get($worker->id)[$d] ?? null; @endphp
                                        @if (! $day && ! $leaveDay && $worker->isDayOff($month->copy()->addDays($d - 1)))
                                            <td class="text-center table-secondary text-muted" title="{{ __('Day off') }}">–</td>
                                        @elseif ($leaveDay && ! $day)
                                            <td class="text-center table-warning" title="{{ __('Leave') }}{{ $leaveDay->reason ? ': '.$leaveDay->reason : '' }}">{{ $leaveDay->days < 1 ? 'L½' : 'L' }}</td>
                                        @else
                                            <td class="text-center {{ $day ? ($day->is_paid ? 'acc-sheet-paid' : 'acc-sheet-due') : '' }}">@if ($day){{ $day->days == 1 ? '✓' : '½' }}@endif</td>
                                        @endif
                                    @endfor
                                    <td class="num">{{ $days->sum('days') + 0 }}</td>
                                    <td class="num text-danger">{{ isset($unpaid[$worker->id]) ? number_format($unpaid[$worker->id]['amount'], 2) : '' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $daysInMonth + 3 }}" class="text-center text-muted" data-t="noAttendance"></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <small class="field-hint" data-t="legend"></small>
            </details>
        @endif

        {{-- Records --}}
        <button type="button" class="nc-archive-toggle" data-fold="records" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bcard" id="records" hidden style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fTypeLabel"></span><select id="fType" data-no-search></select></label>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>

        {{-- The other staff pages --}}
        <a class="nc-archive-toggle" href="{{ route('accounts.labour.leaves') }}"><span class="nc-fold-label" id="linkLeave"></span><span class="nc-fold-arrow" aria-hidden="true">→</span></a>
        <a class="nc-archive-toggle" href="{{ route('accounts.labour.payroll') }}"><span class="nc-fold-label" id="linkPayroll"></span><span class="nc-fold-arrow" aria-hidden="true">→</span></a>
        <a class="nc-archive-toggle" href="{{ route('accounts.labour.voucher', ['status' => 'due']) }}" target="_blank"><span class="nc-fold-label" id="linkVoucher"></span><span class="nc-fold-arrow" aria-hidden="true">🖨</span></a>
    </div>
    <p id="notice" class="notice" hidden role="status"></p>
</div>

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
<dialog id="printDialog" class="ncpos-dlg"></dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    staff: @json($staffData),
    decisions: @json($decisions),
    dayWork: @json($dayWork),
    monthDays: @json($monthDays),
    leavePeriods: @json(collect(\App\Models\Worker::LEAVE_PERIODS)->values()),
    can: @json(['create' => auth()->user()->can('labour:create'), 'edit' => auth()->user()->can('labour:edit'), 'delete' => auth()->user()->can('labour:delete')]),
    old: @json($oldInput ?: null),
    store: @json(route('accounts.labour.workers.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const NCSearch = window.NCSearch, $ = id => document.getElementById(id);
let lang = DATA.lang, editing = null, refDecision = '';
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const DRAFTS = 'nc-staff-drafts-' + location.pathname;

for (const id of ['refPicker', 'refView', 'printDialog']) document.body.append($(id));
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function notify(s) { const n = $('notice'); n.hidden = false; n.className = 'notice'; n.textContent = '✓ ' + s; clearTimeout(notify.t); notify.t = setTimeout(() => n.hidden = true, 5000); }
$('notice').onclick = () => $('notice').hidden = true;

/* ---------- date: AD or BS, posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const joined = (() => {
    const box = document.querySelector('[data-datepair=joined]'), sel = box.querySelector('select'), ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), value = box.querySelector('.dp-value');
    const api = { set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; }, mode(m) { sel.value = m; ad.hidden = m !== 'AD'; bs.hidden = m !== 'BS'; }, get: () => value.value };
    sel.onchange = () => api.mode(sel.value);
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    box.querySelector('.date-clear').onclick = () => api.set('');
    api.mode('AD');
    return api;
})();

/* ---------- top ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', ad = today(), bd = showBS ? bsOf(ad) : '',
        parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()),
        get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('कर्मचारी, हाजिरी / तलब', 'Staff, attendance & pay');
    $('pageHint').textContent = t('कर्मचारी विवरण, हाजिरी र हाजिरीअनुसार तलब गणना।', 'Staff details, attendance and pay worked out from it.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    $('mAllLabel').textContent = t('जम्मा अभिलेख', 'All staff'); $('mActiveLabel').textContent = t('सक्रिय / खुला', 'Active'); $('mOwedLabel').textContent = t('सम्बन्धित बक्यौता (रु.)', 'Wages owed (Rs.)');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता', 'New staff');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- the staff form ---------- */
function payTypes() { return [['', t('— छान्नुहोस् —', '— Choose —')], ['monthly', t('मासिक तलब', 'Monthly salary')], ...(DATA.dayWork || (editing && editing.pay_type === 'daily') ? [['daily', t('दैनिक ज्याला', 'Daily wage')]] : [])]; }
function paintForm() {
    $('formTitle').textContent = editing ? t('कर्मचारी विवरण सच्याउनुहोस्', 'Edit staff details') : t('नयाँ कर्मचारी दर्ता', 'Register staff');
    $('formSub').textContent = t('कर्मचारीको विवरण, तलब प्रकार र दर', 'Staff details, pay type and rate');
    $('fNameLabel').textContent = t('कर्मचारीको नाम *', 'Employee name *'); $('fName').placeholder = t('कर्मचारी वा कामदारको पूरा नाम लेख्नुहोस्।', 'Enter the staff member’s full name.');
    $('fDateLabel').textContent = t('मिति *', 'Date *'); $('fDateHint').textContent = t('तलब सुरु हुने मिति। AD/BS बाट फेरेर हेर्न सकिन्छ।', 'The date pay starts from. Switch AD/BS to see either.');
    $('fWorkLabel').textContent = t('पद / काम समूह', 'Position / work group'); $('fWork').placeholder = t('पद वा कामको समूह लेख्नुहोस्। जस्तै: लेखापाल, चौकीदार वा ज्यालादारी।', 'e.g. Accountant, guard or daily worker.');
    $('fPayLabel').textContent = t('तलब प्रकार *', 'Pay type *');
    const pv = $('fPay').value; $('fPay').innerHTML = payTypes().map(([v, n]) => '<option value="' + v + '">' + esc(n) + '</option>').join(''); $('fPay').value = pv;
    $('fRateLabel').textContent = $('fPay').value === 'daily' ? t('दैनिक ज्याला *', 'Daily wage *') : t('आधारभूत तलब / दैनिक दर *', 'Base salary / daily rate *');
    $('fRate').placeholder = t('भत्ता र कट्टीअघिको मासिक आधारभूत तलब राख्नुहोस्।', 'Monthly base salary before allowances and deductions.');
    $('fPerDay').textContent = $('fPay').value === 'monthly' && Number($('fRate').value) > 0 ? t('दिनको हिसाबमा: रु. ', 'Per day: Rs. ') + money(Number($('fRate').value) / DATA.monthDays) : '';
    $('fPhoneLabel').textContent = t('फोन', 'Phone'); $('fPhone').placeholder = t('सम्पर्क गर्न मिल्ने फोन वा मोबाइल नम्बर राख्नुहोस्।', 'A phone or mobile number to reach them.');
    $('fAddressLabel').textContent = t('ठेगाना', 'Address'); $('fAddress').placeholder = t('ठेगाना लेख्नुहोस्। जस्तै: नगरपालिका, वडा र टोल।', 'e.g. Municipality, ward and street.');
    $('fNoteLabel').textContent = t('विवरण / प्रयोजन', 'Description / purpose'); $('fNote').placeholder = t('यो दर्ता केका लागि हो, छोटकरीमा लेख्नुहोस्।', 'Say briefly what this record is for.');
    $('fMore').textContent = t('थप विवरण: साप्ताहिक बिदा र बिदा सुविधा', 'More: weekly day off and leave allowance');
    $('fOffLabel').textContent = t('साप्ताहिक बिदा', 'Weekly day off'); $('fOff').options[0].textContent = t('— छैन —', '— None —');
    $('fLeaveLabel').textContent = t('तलबी बिदा (दिन)', 'Paid leave (days)');
    const lp = $('fLeavePeriod').value; $('fLeavePeriod').innerHTML = DATA.leavePeriods.map(p => '<option value="' + p + '">' + (p === 'year' ? t('प्रति वर्ष', 'a year') : t('प्रति महिना', 'a month')) + '</option>').join(''); $('fLeavePeriod').value = lp || 'month';
    $('fStatusLabel').textContent = t('सक्रिय', 'Active'); $('fStatusWrap').hidden = !editing;
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('saveDraft').textContent = t('मस्यौदामा राख्नुहोस्', 'Save as draft'); $('printForm').textContent = t('प्रिन्ट', 'Print');
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + editing.name : '';
    $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    paintRefs();
}
$('fPay').onchange = paintForm; $('fRate').oninput = paintForm;
function openForm(open) { $('staffForm').hidden = !open; $('beginStaff')?.setAttribute('aria-expanded', String(open)); }
function fill(w) {
    $('fName').value = w.name || ''; joined.set(w.joined_on || today()); $('fWork').value = w.work || '';
    paintForm(); $('fPay').value = w.pay_type || ''; $('fRate').value = w.rate ?? ''; $('fPhone').value = w.phone || '';
    $('fAddress').value = w.address || ''; $('fNote').value = w.note || ''; $('fOff').value = w.weekly_off ?? '';
    $('fLeave').value = w.leave_allowance || ''; $('fLeavePeriod').value = w.leave_period || 'month'; $('fStatus').checked = w.status !== false;
    refDecision = w.minute_id ? String(w.minute_id) : '';
    paintForm();
}
function resetForm() {
    editing = null; $('editing').value = ''; $('editBanner').hidden = true;
    $('staffForm').action = DATA.store; $('formMethod').value = 'POST';
    fill({joined_on: today(), status: true});
}
function startEdit(w) {
    editing = w; $('editing').value = w.id; $('editBanner').hidden = false;
    $('staffForm').action = w.update; $('formMethod').value = 'PUT';
    fill(w); openForm(true); $('editBanner').scrollIntoView({behavior: 'smooth', block: 'start'});
}
$('beginStaff') && ($('beginStaff').onclick = () => { if (editing) resetForm(); openForm($('staffForm').hidden); if (!$('staffForm').hidden) $('fName').focus(); });
$('cancelEdit').onclick = () => { resetForm(); openForm(false); };
$('staffForm').addEventListener('submit', e => {
    const errs = [];
    if (!$('fName').value.trim()) errs.push(t('कर्मचारीको नाम लेख्नुहोस्।', 'Enter the name.'));
    if (!$('fPay').value) errs.push(t('तलब प्रकार छान्नुहोस्।', 'Choose the pay type.'));
    if ($('fRate').value === '') errs.push(t('तलब वा दर राख्नुहोस्।', 'Enter the salary or rate.'));
    if ($('fPay').value === 'daily' && $('minuteId') && !$('minuteId').value) errs.push(t('दैनिक ज्यालादारी निर्णय (माइन्युट) अनुसार मात्र राखिन्छ: निर्णय जोड्नुहोस्।', 'Daily workers are taken on under a decision: link one.'));
    if (errs.length) { e.preventDefault(); $('formErrors').innerHTML = errs.map(m => '<div>' + esc(m) + '</div>').join(''); if ($('fPay').value === 'daily') $('refs').open = true; }
});

/* ---------- decision ---------- */
function decision(id) { return (DATA.decisions || []).find(d => String(d.id) === String(id)); }
function decisionLabel(d) { return [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · '); }
function paintRefs() {
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    if (!$('refDecisionPicker')) return;
    const d = refDecision ? decision(refDecision) : null;
    $('minuteId').value = d ? d.id : '';
    $('refDecisionLabel').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision');
    $('refDecisionPicker').textContent = d ? decisionLabel(d) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
    $('refDecisionView').textContent = t('हेर्नुहोस्', 'View'); $('refDecisionView').disabled = !d;
    $('refDailyHint').textContent = t('दैनिक ज्यालादारीका लागि निर्णय अनिवार्य।', 'Required for daily workers.');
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
    $('refDecisionView').onclick = () => { const d = decision(refDecision); if (!d) return; $('refViewTitle').textContent = decisionLabel(d); $('refViewText').textContent = [d.bs, d.summary].filter(Boolean).join('\n\n'); $('refViewClose').textContent = t('बन्द गर्नुहोस्', 'Close'); $('refView').showModal(); };
    $('refViewClose').onclick = () => $('refView').close();
}

/* ---------- drafts (this device) and print ---------- */
function formValues() { return {name: $('fName').value, joined_on: joined.get(), work: $('fWork').value, pay_type: $('fPay').value, rate: $('fRate').value, phone: $('fPhone').value, address: $('fAddress').value, note: $('fNote').value, weekly_off: $('fOff').value, leave_allowance: $('fLeave').value, leave_period: $('fLeavePeriod').value, minute_id: refDecision}; }
function drafts() { try { return JSON.parse(localStorage.getItem(DRAFTS) || '[]'); } catch (e) { return []; } }
function paintDrafts() {
    const list = drafts();
    $('draftTitle').textContent = t('मस्यौदा · ', 'Drafts · ') + list.length;
    $('draftList').innerHTML = list.map((d, i) => '<div class="corr"><header><strong>' + esc(d.values.name || t('नाम नभएको', 'No name')) + '</strong><small>' + esc(d.at) + '</small></header><small>' + esc([d.values.work, d.values.phone].filter(Boolean).join(' · ')) + '</small><form onsubmit="return false"><button type="button" data-open="' + i + '">' + t('खोल्नुहोस्', 'Open') + '</button><button type="button" class="reject" data-drop="' + i + '">×</button></form></div>').join('') || '<p class="field-hint">' + t('मस्यौदा छैन।', 'No drafts.') + '</p>';
}
$('saveDraft').onclick = () => { const list = drafts(); list.unshift({at: new Date().toISOString().slice(0, 16).replace('T', ' '), values: formValues()}); localStorage.setItem(DRAFTS, JSON.stringify(list.slice(0, 30))); resetForm(); openForm(false); paintDrafts(); notify(t('मस्यौदामा राखियो (यही उपकरणमा)।', 'Saved as a draft (on this device).')); };
$('draftList').onclick = e => {
    const o = e.target.closest('[data-open]'), d = e.target.closest('[data-drop]'), list = drafts();
    if (o) { const v = list[Number(o.dataset.open)].values; resetForm(); fill(v); list.splice(Number(o.dataset.open), 1); localStorage.setItem(DRAFTS, JSON.stringify(list)); openForm(true); paintDrafts(); }
    if (d) { list.splice(Number(d.dataset.drop), 1); localStorage.setItem(DRAFTS, JSON.stringify(list)); paintDrafts(); }
};
$('printForm').onclick = () => {
    const v = formValues(), rows = [[t('कर्मचारीको नाम', 'Name'), v.name], [t('मिति', 'Date'), v.joined_on + (v.joined_on ? ' (' + bsOf(v.joined_on) + ')' : '')], [t('पद / काम समूह', 'Position'), v.work], [t('तलब प्रकार', 'Pay type'), v.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary')], [t('तलब / दर', 'Rate'), v.rate ? 'रु. ' + money(v.rate) : ''], [t('फोन', 'Phone'), v.phone], [t('ठेगाना', 'Address'), v.address], [t('विवरण', 'Description'), v.note]];
    const html = '<h2>' + esc(t('कर्मचारी दर्ता', 'Staff registration')) + '</h2><table>' + rows.map(([k, x]) => '<tr><th>' + esc(k) + '</th><td>' + esc(x || '—') + '</td></tr>').join('') + '</table>';
    const d = $('printDialog');
    d.innerHTML = html + '<div class="archive-actions"><button type="button" id="pdPrint">' + t('प्रिन्ट', 'Print') + '</button><button type="button" id="pdClose">' + t('बन्द गर्नुहोस्', 'Close') + '</button></div>';
    $('pdClose').onclick = () => d.close();
    $('pdPrint').onclick = () => { let area = $('posArchivePrint'); if (!area) { area = document.createElement('div'); area.id = 'posArchivePrint'; document.body.append(area); } area.innerHTML = html; d.close(); document.body.classList.add('pos-archive-print'); window.print(); };
    d.showModal();
};
window.addEventListener('afterprint', () => document.body.classList.remove('pos-archive-print'));

/* ---------- attendance labels ---------- */
function paintAttendance() {
    const L = {worker: t('कर्मचारी', 'Staff'), rate: t('दैनिक दर', 'Daily rate'), present: t('उपस्थित', 'Present'), half: t('आधा दिन', 'Half day'), absent: t('अनुपस्थित', 'Absent'),
        paid: t('भुक्तानी भइसकेको', 'Paid'), leavePaid: t('बिदामा (तलबी)', 'On leave (paid)'), leaveUnpaid: t('बिदामा (बेतलबी)', 'On leave (unpaid)'), allPresent: t('✓ सबै उपस्थित', '✓ Everyone present'),
        saveAttendance: t('हाजिरी सुरक्षित गर्नुहोस्', 'Save attendance'), sheet: t('मासिक हाजिरी पाना', 'Attendance sheet'), prevMonth: t('‹ अघिल्लो महिना', '‹ Previous month'), nextMonth: t('अर्को महिना ›', 'Next month ›'),
        days: t('दिन', 'Days'), unpaid: t('तिर्न बाँकी', 'Unpaid'), noAttendance: t('अहिलेसम्म हाजिरी छैन।', 'No attendance yet.'),
        legend: t('✓ उपस्थित · ½ आधा दिन · L बिदा · – साप्ताहिक बिदा · हरियो: भुक्तानी भइसकेको · रातो: तिर्न बाँकी', '✓ present · ½ half day · L leave · – day off · green: paid · red: still owed')};
    document.querySelectorAll('[data-t]').forEach(el => { if (L[el.dataset.t]) el.textContent = L[el.dataset.t]; });
    if ($('attTitle')) $('attTitle').textContent = t('आजको हाजिरी', 'Attendance for the day');
    if ($('attEmpty')) $('attEmpty').textContent = t('दैनिक ज्यालादारी कर्मचारी छैनन्। माथिबाट दर्ता गर्नुहोस्।', 'No daily workers yet. Register them above.');
}
$('allPresent') && ($('allPresent').onclick = () => document.querySelectorAll('#attendanceForm input[data-mark="1"]:not(:disabled)').forEach(r => r.checked = true));

/* ---------- records ---------- */
const F = {q: '', state: '', type: ''};
function owedText(w) { return w.owed > 0 ? 'रु. ' + money(w.owed) + ' · ' + (w.owed_months ? w.owed_months + ' ' + t('महिना', 'months') : w.owed_days + ' ' + t('दिन', 'days')) : t('बाँकी छैन', 'Nothing owed'); }
function paintRecords() {
    $('recordsTitle').textContent = t('कर्मचारी अभिलेख · ', 'Staff records · ') + DATA.staff.length;
    $('fqLabel').textContent = t('नाम, पद वा फोन', 'Name, position or phone'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fTypeLabel').textContent = t('तलब प्रकार', 'Pay type');
    const fill = (el, opts) => { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै', 'All')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')], ['owed', t('तिर्न बाँकी भएका', 'Owed pay')]]);
    fill($('fType'), [['', t('सबै', 'All')], ['monthly', t('मासिक तलब', 'Monthly salary')], ['daily', t('दैनिक ज्याला', 'Daily wage')]]);
    $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = DATA.staff.filter(w => NCSearch.match([w.name, w.work, w.phone, w.address].join(' '), F.q) && (!F.type || w.pay_type === F.type) && (!F.state || (F.state === 'active' ? w.status : F.state === 'inactive' ? !w.status : w.owed > 0)));
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('तिर्न बाँकी: रु. ', 'Owed: Rs. ') + money(list.reduce((n, w) => n + Number(w.owed), 0));
    $('results').innerHTML = list.map(w => '<article class="archive-card"><header><strong>' + esc(w.name) + '</strong><small>' + esc(w.joined_bs || '') + '</small></header>'
        + '<h4>' + esc([w.work, w.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary')].filter(Boolean).join(' · ')) + '</h4>'
        + '<small>' + esc([w.phone, w.address, w.weekly_off_name ? t('बिदा: ', 'Day off: ') + w.weekly_off_name : '', w.leave_left !== null ? t('बाँकी बिदा: ', 'Leave left: ') + w.leave_left : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + (w.pay_type === 'daily' ? t('दैनिक दर', 'Daily rate') : t('मासिक तलब', 'Monthly salary')) + '</small><strong>' + money(w.rate) + '</strong></div><div><small>' + t('तिर्न बाँकी', 'Owed') + '</small><strong>' + money(w.owed) + '</strong></div><div><small>' + t('अवस्था', 'Status') + '</small><strong>' + (w.status ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (w.owed > 0 ? 'overdue' : 'paid') + '">' + esc(owedText(w)) + '</span><div>'
        + (DATA.can.edit ? '<button type="button" data-edit="' + w.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
        + '<a href="' + esc(w.leaves) + '"><button type="button">' + t('बिदा', 'Leave') + '</button></a> '
        + (DATA.can.create && w.owed > 0 ? '<form method="POST" action="' + esc(w.pay) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('तिर्नुहुन्छ? ', 'Pay? ') + w.name + ' · रु. ' + money(w.owed))) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><button style="background:#287650;border-color:#287650;color:#fff">' + t('तलब भुक्तानी', 'Pay') + '</button></form> ' : '')
        + (DATA.can.delete ? '<form method="POST" action="' + esc(w.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + w.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('मिल्ने अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-edit]'); if (b) startEdit(DATA.staff.find(w => String(w.id) === b.dataset.edit)); };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fType').onchange = () => { F.type = $('fType').value; paintRecords(); };
$('csv').onclick = () => {
    const head = [t('नाम', 'Name'), t('पद', 'Position'), t('तलब प्रकार', 'Pay type'), t('दर', 'Rate'), t('फोन', 'Phone'), t('ठेगाना', 'Address'), t('मिति', 'From'), t('तिर्न बाँकी', 'Owed'), t('अवस्था', 'Status')];
    const rows = DATA.staff.map(w => [w.name, w.work, w.pay_type, w.rate, w.phone, w.address, w.joined_on, w.owed, w.status ? 'active' : 'inactive']);
    const cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'staff-' + today() + '.csv'; a.click();
};
document.querySelectorAll('button[data-fold]').forEach(b => b.onclick = () => { const host = $(b.dataset.fold); host.hidden = !host.hidden; b.setAttribute('aria-expanded', String(!host.hidden)); b.querySelector('.nc-fold-arrow').textContent = host.hidden ? '👇' : '👆'; });

function render() {
    document.documentElement.lang = lang;
    paintTop(); paintForm(); paintDrafts(); paintAttendance(); paintRecords();
    $('linkLeave').textContent = t('बिदा अभिलेख र बिदा दर्ता', 'Leave records and taking leave');
    $('linkPayroll').textContent = t('तलब भुक्तानी अभिलेख', 'Salary paid');
    $('linkVoucher').textContent = t('तिर्न बाँकी तलबको भौचर प्रिन्ट', 'Print the voucher for salary due');
}
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

resetForm();
if (DATA.old && DATA.old.name !== undefined) {
    // The form came back with an error: put it back as it was.
    const w = DATA.old.editing ? DATA.staff.find(x => String(x.id) === String(DATA.old.editing)) : null;
    if (w) startEdit(w);
    fill({...DATA.old, status: DATA.old.status !== '0'});
    openForm(true);
}
render();
})();
</script>
@endpush
