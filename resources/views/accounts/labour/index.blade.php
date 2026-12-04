@extends('layout.master')
{{--
    Staff, attendance and payroll on one page, as the Nepal Connect design has
    it ("कर्मचारी, हाजिरी / तलब"): figures, the staff form (with drafts and
    documents), the actions on a staff record (record / correct attendance,
    calculate a payroll with its live panel, reverse a payroll), approval
    requests, the day's attendance for everyone and the month sheet, and the
    staff records with their history and payslips. Salary is paid later from
    Receivables / Payables, where each payroll's bill waits.
--}}
@php
    $owedTotal = collect($unpaid)->sum('amount');
    $staffData = $staff->map(fn ($w) => [
        'id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'work' => $w->work, 'phone' => $w->phone, 'address' => $w->address, 'note' => $w->note,
        'pay_type' => $w->isMonthly() ? 'monthly' : 'daily', 'rate' => (float) $w->rate,
        'joined_on' => ($w->joined_on ?? $w->created_at)?->toDateString(), 'joined_bs' => bs_date($w->joined_on ?? $w->created_at),
        'weekly_off' => $w->weekly_off, 'leave_allowance' => $w->leave_allowance, 'leave_period' => $w->leave_period, 'leave_left' => $w->leave_allowance ? $w->leaveLeft() : null,
        'status' => (bool) $w->status, 'minute_id' => $w->minute_id, 'agreement_id' => $w->agreement_id, 'ref_note' => $w->ref_note,
        'files' => count($w->files ?? []), 'att' => $w->attendances_count,
        'owed' => $unpaid[$w->id]['amount'] ?? 0,
        'payrolls' => ($payrolls[$w->id] ?? collect())->map(fn ($p) => ['id' => $p->id, 'number' => $p->number, 'period' => $p->period_label, 'net' => $p->net, 'state' => $p->state, 'paid' => $p->paid])->values(),
        'update' => route('accounts.labour.workers.update', $w), 'destroy' => route('accounts.labour.workers.destroy', $w),
        'show' => route('accounts.labour.workers.show', $w), 'act' => route('accounts.labour.act', $w), 'preview' => route('accounts.labour.preview', $w),
    ])->values();
    $oldInput = session()->getOldInput();
    $statusNames = collect(\App\Models\Attendance::STATUSES)->map(fn ($s) => [$s[0], $s[1]]);
    $can = ['create' => auth()->user()->can('labour:create'), 'edit' => auth()->user()->can('labour:edit'), 'delete' => auth()->user()->can('labour:delete'), 'approve' => auth()->user()->can('labour:approve')];
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
#ncstaff .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
#ncstaff .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
#ncstaff .act-head{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px}
#ncstaff .act-context{font-weight:700;color:#3b2a31}
#ncstaff .act-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
#ncstaff .act-grid .full{grid-column:1/-1}
#ncstaff .staff-payroll-preview{border:1px solid #e2c9d2;border-left:3px solid #7e1837;background:#fff6f8;border-radius:10px;padding:14px;margin:14px 0}
#ncstaff .staff-payroll-preview[hidden]{display:none!important}
#ncstaff .staff-payroll-preview h3{margin:0 0 10px;color:#641920;font-size:17px}
#ncstaff .staff-payroll-preview .hint{color:#796b73;font-size:13px;margin:0 0 6px}
#ncstaff .staff-payroll-values{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
#ncstaff .staff-payroll-values small{display:block;color:#796b73;font-size:12px}
#ncstaff .staff-payroll-values strong{display:block;font-size:15px;color:#641920;overflow-wrap:anywhere}
#ncstaff .att-table select{min-width:130px}
#ncstaff .att-table input[type=number]{max-width:90px}
#ncstaff .att-table .att-l{display:none;font-size:12px;color:#796b73}
#ncstaff .apr-hint{color:#796b73}
.nc-view-body h3{color:#641920;font-size:16px;margin:16px 0 8px}
.nc-view-body dl{display:grid;grid-template-columns:minmax(120px,40%) 1fr;gap:4px 12px;margin:0}
.nc-view-body dt{color:#796b73;font-weight:500}
.nc-view-body dd{margin:0;color:#3b2a31}
.nc-view-body .history{border-top:1px solid #eee2e6;padding:8px 0}
.nc-view-body .history p{margin:2px 0}
@media(max-width:600px){
  #ncstaff .act-grid{grid-template-columns:1fr}
  #ncstaff .staff-payroll-values{grid-template-columns:repeat(2,minmax(0,1fr))}
  #ncstaff .att-table thead{display:none}
  #ncstaff .att-table tr{display:block;border-bottom:1px solid #eee2e6;padding:8px 0}
  #ncstaff .att-table td{display:block;border:0;padding:4px 0}
  #ncstaff .att-table .att-l{display:block}
}
</style>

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
        <p id="pageNotice" class="notice" hidden role="status"></p>

        @can('labour:create')
            <button type="button" class="begin-bill" id="beginStaff" aria-expanded="false" aria-controls="staffForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endcan

        <form id="staffForm" method="POST" action="{{ route('accounts.labour.workers.store') }}" enctype="multipart/form-data" hidden>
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
                        <label id="fDateLabel"></label>
                        <div class="rdate" data-date="joined"><input type="date" class="dp-ad" id="joinAd" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="joined_on" class="dp-value"></div>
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
                <div style="margin-top:16px"><label for="fFiles" id="fFilesLabel"></label><input type="file" id="fFiles" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xlsx"><small class="field-hint" id="fFilesHint"></small></div>
                <div style="margin-top:16px" id="fReasonWrap" hidden><label for="fReason" id="fReasonLabel"></label><textarea id="fReason" name="reason" rows="2" maxlength="255"></textarea></div>
                <details style="margin-top:16px">
                    <summary id="fMore" style="cursor:pointer;color:#641920;font-weight:700"></summary>
                    <div class="fields" style="margin-top:12px">
                        <div><label for="fOff" id="fOffLabel"></label><select id="fOff" name="weekly_off" data-no-search></select></div>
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
                        @if ($agreements !== null)
                            <div class="nc-ref-field">
                                <label for="refAgreement" id="refAgreementLabel"></label>
                                <select id="refAgreement" name="agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}{{ $a['bs'] ? ' · '.$a['bs'] : '' }}</option>@endforeach</select>
                            </div>
                        @endif
                        <div class="nc-ref-field">
                            <label for="refNote" id="refNoteLabel"></label>
                            <input id="refNote" name="ref_note" maxlength="255">
                        </div>
                    </div>
                </details>
                <div class="form-errors" id="formErrors" role="alert"></div>
                <div class="cart-actions" style="grid-template-columns:repeat(3,1fr);padding:14px 0 0">
                    <button type="submit" class="primary" id="save"></button>
                    @include('accounts.partials.draft-button', ['module' => 'labour'])
                    <button type="button" id="printForm"></button>
                </div>
            </section>
        </form>

        {{-- An action on one staff record --}}
        <form id="actionForm" method="POST" action="" hidden>
            @csrf
            <input type="hidden" name="worker" id="actWorker">
            <section class="bcard customer-section">
                <div class="act-head">
                    <h2 id="actTitle" style="margin:0"></h2>
                    <button type="button" id="actClose"></button>
                </div>
                <p class="act-context" id="actContext"></p>
                <div style="margin-bottom:14px" data-no-dirty><label for="actAction" id="actActionLabel"></label><select id="actAction" name="action" data-no-search></select></div>
                <div class="act-grid">
                    <div data-for="payroll"><label id="lStart"></label>
                        <div class="rdate" data-date="start_date"><input type="date" class="dp-ad"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="start_date" class="dp-value"></div>
                        <small class="field-hint" data-hint="startDate"></small></div>
                    <div data-for="payroll"><label id="lEnd"></label>
                        <div class="rdate" data-date="end_date"><input type="date" class="dp-ad"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="end_date" class="dp-value"></div>
                        <small class="field-hint" data-hint="endDate"></small></div>
                    <div data-for="payroll"><label for="aDays" id="lDays"></label><input id="aDays" type="number" readonly><small class="field-hint" data-hint="workingDays"></small></div>
                    <div data-for="payroll"><label for="aOtRate" id="lOtRate"></label><input id="aOtRate" name="overtime_rate" type="number" min="0" step="0.01" value="0" inputmode="decimal"><small class="field-hint" data-hint="overtimeRate"></small></div>
                    <div data-for="payroll"><label for="aAllow" id="lAllow"></label><input id="aAllow" name="allowance" type="number" min="0" step="0.01" value="0"><small class="field-hint" data-hint="allowance"></small></div>
                    <div data-for="payroll"><label for="aDeduct" id="lDeduct"></label><input id="aDeduct" name="deduction" type="number" min="0" step="0.01" value="0"><small class="field-hint" data-hint="deduction"></small></div>
                    <div data-for="reverse" class="full"><label for="aPayroll" id="lPayroll"></label><select id="aPayroll" name="payroll_id"></select><small class="field-hint" data-hint="eventId"></small></div>
                    <div data-for="attendance attendance-update payroll reverse"><label id="lDate"></label>
                        <div class="rdate" data-date="act_date"><input type="date" class="dp-ad"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value"></div>
                        <small class="field-hint" data-hint="date"></small></div>
                    <div data-for="payroll"><label id="lDue"></label>
                        <div class="rdate" data-date="due_date"><input type="date" class="dp-ad"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="due_date" class="dp-value"></div>
                        <small class="field-hint" data-hint="due"></small></div>
                    <div data-for="attendance attendance-update"><label for="aAtt" id="lAtt"></label><select id="aAtt" name="attendance" data-no-search></select><small class="field-hint" data-hint="attendance"></small></div>
                    <div data-for="attendance attendance-update"><label for="aOt" id="lOt"></label><input id="aOt" name="overtime_hours" type="number" min="0" max="24" step="0.01" value="0" inputmode="decimal"><small class="field-hint" data-hint="overtimeHours"></small></div>
                    <div data-for="attendance payroll" class="full"><label for="aDesc" id="lDesc"></label><textarea id="aDesc" name="description" rows="2" maxlength="1000"></textarea><small class="field-hint" data-hint="description"></small></div>
                    <div data-for="attendance-update reverse" class="full"><label for="aReason" id="lReason"></label><textarea id="aReason" name="reason" rows="2" maxlength="255"></textarea><small class="field-hint" data-hint="reason"></small></div>
                    @if ($funds->isNotEmpty())
                        <div data-for="payroll"><label for="aFund" id="lFund"></label><select id="aFund" name="fund"><option value=""></option>@foreach ($funds as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach</select><small class="field-hint" data-hint="fund"></small></div>
                    @endif
                    @if ($programs)
                        <div data-for="payroll"><label for="aProgram" id="lProgram"></label><select id="aProgram" name="budget_program"><option value=""></option>@foreach ($programs as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                    @endif
                    @if ($agreements !== null)
                        <div data-for="payroll"><label for="aAgreement" id="lAgreement"></label><select id="aAgreement" name="agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></div>
                    @endif
                    @if ($decisions !== null)
                        <div data-for="payroll"><label for="aMinute" id="lMinute"></label><select id="aMinute" name="minute_id"><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}">{{ trim(($d['number'] ? $d['number'].' · ' : '').$d['title']) }}</option>@endforeach</select></div>
                    @endif
                    <div data-for="payroll"><label for="aRefNote" id="lRefNote"></label><input id="aRefNote" name="ref_note" maxlength="255"></div>
                </div>
                <section class="staff-payroll-preview" id="staffPayrollPreview" hidden></section>
                <div class="form-errors" id="actErrors" role="alert"></div>
                <div class="cart-actions" style="grid-template-columns:repeat(2,1fr);padding:14px 0 0">
                    <button type="submit" class="primary" id="actSave"></button>
                    <button type="button" id="actPrint"></button>
                </div>
            </section>
        </form>

        @include('accounts.partials.approval-requests', ['module' => 'labour'])

        {{-- Drafts (मस्यौदा): the shared drafts, kept for the signed-in user --}}
        @include('accounts.partials.drafts', ['module' => 'labour'])

        {{-- The day's attendance: everyone at once --}}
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
                    <table class="lines-table att-table">
                        <thead><tr><th data-t="worker"></th><th data-t="status"></th><th data-t="overtime"></th><th></th></tr></thead>
                        <tbody>
                            @foreach ($workers as $worker)
                                @php
                                    $mark = $marks->get($worker->id);
                                    $leave = $onLeave->get($worker->id);
                                    $lockedBy = $covered[$worker->id] ?? null;
                                    $before = ($worker->joined_on && $date->lt($worker->joined_on->copy()->startOfDay()));
                                @endphp
                                <tr class="{{ $mark ? 'filled' : '' }}">
                                    <td><strong>{{ $worker->name }}</strong><small class="line-stock" style="color:#8a7981">{{ $worker->code }}{{ $worker->work ? ' · '.$worker->work : '' }} · <span data-pay="{{ $worker->isMonthly() ? 'monthly' : 'daily' }}"></span></small></td>
                                    @if ($mark)
                                        <td><span class="att-l" data-t="status"></span><span class="badge-state" data-status="{{ $mark->status }}"></span></td>
                                        <td><span class="att-l" data-t="overtime"></span>{{ $mark->overtime_hours + 0 }}</td>
                                        <td>
                                            @if ($mark->is_locked)<span class="badge-state approved" data-t="locked"></span>
                                            @else<button type="button" data-correct="{{ $worker->id }}" data-date="{{ $date->toDateString() }}" data-status="{{ $mark->status }}" data-ot="{{ $mark->overtime_hours + 0 }}" data-t="correct"></button>@endif
                                        </td>
                                    @elseif ($leave)
                                        <td colspan="3"><span class="badge-state" data-t="{{ $leave->paid ? 'leavePaid' : 'leaveUnpaid' }}"></span></td>
                                    @elseif ($lockedBy || $before)
                                        <td colspan="3"><span class="badge-state" data-t="{{ $before ? 'beforeJoin' : 'locked' }}"></span></td>
                                    @else
                                        <td><label class="att-l" for="m{{ $worker->id }}" data-t="status"></label><select id="m{{ $worker->id }}" name="marks[{{ $worker->id }}]" data-mark data-no-search><option value=""></option>@foreach ($statusNames as $key => $n)<option value="{{ $key }}" data-ne="{{ $n[0] }}" data-en="{{ $n[1] }}">{{ $n[0] }}</option>@endforeach</select></td>
                                        <td><label class="att-l" for="o{{ $worker->id }}" data-t="overtime"></label><input id="o{{ $worker->id }}" type="number" name="overtime[{{ $worker->id }}]" min="0" max="24" step="0.01" placeholder="0"></td>
                                        <td></td>
                                    @endif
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
                    <thead><tr><th data-t="worker"></th>@for ($d = 1; $d <= $daysInMonth; $d++)<th class="text-center">{{ $d }}</th>@endfor<th class="num" data-t="days"></th></tr></thead>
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
                                        <td class="text-center table-warning" title="{{ $leaveDay->reason }}">{{ $leaveDay->paid ? 'P' : ($leaveDay->days < 1 ? '½' : 'L') }}</td>
                                    @else
                                        <td class="text-center {{ $day ? ($day->is_locked ? 'acc-sheet-paid' : 'acc-sheet-due') : '' }}" title="{{ $day ? \App\Models\Attendance::label($day->status).($day->overtime_hours > 0 ? ' +'.($day->overtime_hours + 0).'h' : '') : '' }}">@if ($day){{ ['present' => '✓', 'half' => '½', 'absent' => '✗', 'leave' => 'L', 'paid-leave' => 'P'][$day->status] ?? '' }}@endif</td>
                                    @endif
                                @endfor
                                <td class="num">{{ $days->sum(fn ($a) => \App\Models\Attendance::STATUSES[$a->status][2] ?? 0) + 0 }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $daysInMonth + 2 }}" class="text-center text-muted" data-t="noAttendance"></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <small class="field-hint" data-t="legend"></small>
        </details>

        {{-- Records --}}
        <button type="button" class="nc-archive-toggle" data-fold="records" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bcard" id="records" hidden style="position:relative">
            <h2 id="recordsHead" style="margin:0 0 12px;font-size:18px;color:#641920"></h2>
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <label><span id="fTypeLabel"></span><select id="fType" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewList"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>

        <a class="nc-archive-toggle" href="{{ route('accounts.labour.voucher', ['status' => 'due']) }}" target="_blank"><span class="nc-fold-label" id="linkVoucher"></span><span class="nc-fold-arrow" aria-hidden="true">🖨</span></a>
        @if (Route::has('accounts.receivables.index'))
            <a class="nc-archive-toggle" href="{{ route('accounts.receivables.index', ['side' => 'payable']) }}"><span class="nc-fold-label" id="linkPayables"></span><span class="nc-fold-arrow" aria-hidden="true">→</span></a>
        @endif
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
<dialog id="viewDialog" class="ncpos-dlg" style="max-width:760px;width:96vw">
    <div class="nc-view-body" id="viewContent"></div>
    <div class="archive-actions" style="margin-top:14px"><button type="button" id="viewPrint"></button><button type="button" id="viewClose"></button></div>
</dialog>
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
    statuses: @json($statusNames),
    can: @json($can),
    old: @json($oldInput ?: null),
    errors: @json($errors->all()),
    flash: @json(session('message')),
    store: @json(route('accounts.labour.workers.store')),
    open: @json(request('open')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const NCSearch = window.NCSearch, $ = id => document.getElementById(id);
let lang = DATA.lang, editing = null, refDecision = '';
const t = (n, e) => lang === 'en' ? e : n,
    tr = t,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    pick = s => { const p = String(s ?? '').split(' / '); return p.length === 2 ? p[lang === 'en' ? 1 : 0] : String(s ?? ''); },
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const DAYS = {ne: ['आइतबार', 'सोमबार', 'मङ्गलबार', 'बुधबार', 'बिहीबार', 'शुक्रबार', 'शनिबार'], en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']};
const STATE = {pending: ['स्वीकृतिको प्रतीक्षामा', 'Awaiting approval'], approved: ['स्वीकृत — भुक्तानी बाँकी', 'Approved — unpaid'], 'part-paid': ['आंशिक भुक्तानी भएको', 'Partly paid'], paid: ['भुक्तानी भइसकेको', 'Paid'], reversed: ['रद्द गरिएको', 'Reversed']};
const ACTIONS = {attendance: ['हाजिरी राख्ने', 'Record attendance'], 'attendance-update': ['हाजिरी सच्याउने', 'Correct attendance'], payroll: ['तलब गणना / स्वीकृतिका लागि', 'Calculate / submit payroll'], reverse: ['स्वीकृत तलब हिसाब रद्द गर्ने', 'Reverse approved payroll']};
const HINTS = {
    startDate: ['कुन मितिदेखिको तलब निकाल्ने हो, त्यो सुरु मिति छान्नुहोस्।', 'Select the first date of the payroll period.'],
    endDate: ['कुन मितिसम्मको तलब निकाल्ने हो, त्यो अन्तिम मिति छान्नुहोस्।', 'Select the last date of the payroll period.'],
    workingDays: ['सुरु र अन्तिम मितिसहित दिन स्वतः गनिन्छ। हातले बदल्नुपर्दैन।', 'Both dates are included. Days are calculated automatically.'],
    overtimeRate: ['हाजिरीमा राखिएको ओभरटाइमको प्रतिघण्टा दर राख्नुहोस्। नभए ० राख्नुहोस्।', 'Hourly rate for recorded overtime; enter 0 if none.'],
    allowance: ['यस अवधिको तलबमा थपिने भत्ता राख्नुहोस्। नभए ०।', 'Additional allowance for this payroll; otherwise 0.'],
    deduction: ['यस तलबबाट घटाउने स्वीकृत अन्य कट्टी राख्नुहोस्। नभए ०।', 'Approved other deductions for this payroll; otherwise 0.'],
    date: ['यो दर्ता वा कारबाही भएको मिति राख्नुहोस्। AD/BS बाट पात्रो बदल्न सकिन्छ।', 'Enter the registration or action date. Use AD/BS to switch calendars.'],
    due: ['तलब भुक्तानी गर्ने तय भएको मिति भए राख्नुहोस्।', 'Enter the planned salary payment due date, if applicable.'],
    attendance: ['छानिएको दिनको वास्तविक हाजिरी अवस्था छान्नुहोस्।', 'Choose attendance status for the selected date.'],
    overtimeHours: ['उपस्थित वा आधा दिनमा मात्र, ०–२४ घण्टा, दुई दशमलवसम्म। नभए ०।', 'Only on a present or half day, 0–24 hours, two decimals; otherwise 0.'],
    description: ['यो दर्ता वा कारोबार केका लागि हो, छोटकरीमा लेख्नुहोस्।', 'Briefly describe what this record or transaction is for.'],
    reason: ['किन सच्याउन वा कारबाही गर्नुपरेको हो, स्पष्ट कारण लेख्नुहोस्।', 'Explain why this correction or action is needed.'],
    fund: ['यो कारोबार कुन कोषसँग सम्बन्धित हो छान्नुहोस्। सम्बन्ध नभए खाली छोड्नुहोस्।', 'Choose the related fund; leave blank when not applicable.'],
    eventId: ['उल्ट्याउनुपर्ने पहिले लागू भएको कारोबार छान्नुहोस्।', 'Choose the previously posted transaction to reverse.'],
};

for (const id of ['refPicker', 'refView', 'printDialog', 'viewDialog']) document.body.append($(id));
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function notify(s) { const n = $('notice'); n.hidden = false; n.className = 'notice'; n.textContent = '✓ ' + s; clearTimeout(notify.t); notify.t = setTimeout(() => n.hidden = true, 5000); }
$('notice').onclick = () => $('notice').hidden = true;
const staffById = id => DATA.staff.find(w => String(w.id) === String(id));

/* ---------- dates: AD or BS, posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
document.querySelectorAll('#ncstaff .rdate[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const changed = () => value.dispatchEvent(new Event('change', {bubbles: true}));
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return value.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
    };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); changed(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; changed(); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    dates[box.dataset.date] = api;
});
const joined = dates.joined;

/* ---------- top ---------- */
let showBS = true;
function paintTop() {
    const en = lang === 'en', ad = today(), bd = showBS ? bsOf(ad) : '',
        parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()),
        get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('कर्मचारी, हाजिरी / तलब', 'Staff, Attendance & Payroll');
    $('pageHint').textContent = t('कर्मचारी विवरण, हाजिरी र हाजिरीअनुसार तलब गणना।', 'Employee records, attendance and attendance-based payroll.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? 'BS' : 'AD';
    $('language').value = lang;
    $('mAllLabel').textContent = t('जम्मा अभिलेख', 'All records'); $('mActiveLabel').textContent = t('सक्रिय / खुला', 'Active / open'); $('mOwedLabel').textContent = t('सम्बन्धित बक्यौता', 'Related dues');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता', 'New registration');
    const msg = DATA.flash && !DATA.errors.length ? pick(DATA.flash) : '';
    $('pageNotice').hidden = !msg; $('pageNotice').textContent = msg;
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- the staff form ---------- */
function payTypes() { return [['', t('— छान्नुहोस् —', '— Choose —')], ['monthly', t('मासिक तलब', 'Monthly salary')], ...(DATA.dayWork || (editing && editing.pay_type === 'daily') ? [['daily', t('दैनिक ज्याला', 'Daily wage')]] : [])]; }
function fillSelect(el, opts) { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; }
function paintForm() {
    $('formTitle').textContent = editing ? t('दर्ता विवरण सच्याउने', 'Edit registered details') : t('नयाँ कर्मचारी दर्ता', 'Register staff');
    $('formSub').textContent = t('कर्मचारीको विवरण, तलब प्रकार र दर', 'Staff details, pay type and rate');
    $('fNameLabel').textContent = t('कर्मचारीको नाम *', 'Employee name *'); $('fName').placeholder = t('कर्मचारी वा कामदारको पूरा नाम लेख्नुहोस्।', 'Enter the staff member’s full name.');
    $('fDateLabel').textContent = t('मिति *', 'Date *'); $('fDateHint').textContent = t('यो दर्ता वा कारबाही भएको मिति राख्नुहोस्। AD/BS बाट पात्रो बदल्न सकिन्छ।', 'Enter the registration or action date. Use AD/BS to switch calendars.');
    $('fWorkLabel').textContent = t('पद / काम समूह', 'Position / work group'); $('fWork').placeholder = t('पद वा कामको समूह लेख्नुहोस्। जस्तै: लेखापाल, चौकीदार वा ज्यालादारी।', 'e.g. Accountant, guard or daily worker.');
    $('fPayLabel').textContent = t('तलब प्रकार *', 'Pay type *');
    fillSelect($('fPay'), payTypes());
    $('fRateLabel').textContent = t('आधारभूत तलब / दैनिक दर *', 'Base salary / daily rate *');
    $('fRate').placeholder = t('भत्ता र कट्टीअघिको मासिक आधारभूत तलब राख्नुहोस्।', 'Monthly base salary before allowances and deductions.');
    $('fPerDay').textContent = $('fPay').value === 'monthly' && Number($('fRate').value) > 0 ? t('दिनको हिसाबमा: रु. ', 'Per day: Rs. ') + money(Number($('fRate').value) / DATA.monthDays) : '';
    $('fPhoneLabel').textContent = t('फोन', 'Phone'); $('fPhone').placeholder = t('सम्पर्क गर्न मिल्ने फोन वा मोबाइल नम्बर राख्नुहोस्।', 'A phone or mobile number to reach them.');
    $('fAddressLabel').textContent = t('ठेगाना', 'Address'); $('fAddress').placeholder = t('ठेगाना लेख्नुहोस्। जस्तै: नगरपालिका, वडा र टोल।', 'e.g. Municipality, ward and street.');
    $('fNoteLabel').textContent = t('विवरण / प्रयोजन', 'Description / purpose'); $('fNote').placeholder = t('यो दर्ता वा कारोबार केका लागि हो, छोटकरीमा लेख्नुहोस्।', 'Say briefly what this record is for.');
    $('fFilesLabel').textContent = t('प्रमाण / कागजात — ५ वटासम्म, प्रति फाइल २ MB', 'Evidence / documents — up to 5, 2 MB each');
    $('fFilesHint').textContent = editing && editing.files ? t('अहिले जोडिएका: ', 'Attached now: ') + editing.files : '';
    $('fReasonWrap').hidden = !editing; $('fReasonLabel').textContent = t('कारण / निर्णय', 'Reason / decision'); $('fReason').placeholder = HINTS.reason[lang === 'en' ? 1 : 0];
    $('fMore').textContent = t('थप विवरण: साप्ताहिक बिदा र बिदा सुविधा', 'More: weekly day off and leave allowance');
    $('fOffLabel').textContent = t('साप्ताहिक बिदा', 'Weekly day off');
    fillSelect($('fOff'), [['', t('— छैन —', '— None —')], ...DAYS[lang].map((d, i) => [String(i), d])]);
    $('fLeaveLabel').textContent = t('तलबी बिदा (दिन)', 'Paid leave (days)');
    fillSelect($('fLeavePeriod'), DATA.leavePeriods.map(p => [p, p === 'year' ? t('प्रति वर्ष', 'a year') : t('प्रति महिना', 'a month')])); $('fLeavePeriod').value ||= 'month';
    $('fStatusLabel').textContent = t('सक्रिय', 'Active'); $('fStatusWrap').hidden = !editing;
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('printForm').textContent = t('प्रिन्ट', 'Print');
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + editing.name : '';
    $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    paintRefs();
}
$('fPay').onchange = paintForm; $('fRate').oninput = paintForm;
function openForm(open) { $('staffForm').hidden = !open; $('beginStaff')?.setAttribute('aria-expanded', String(open)); if (open) $('actionForm').hidden = true; }
function fill(w) {
    $('fName').value = w.name || ''; joined.set(w.joined_on || today()); $('fWork').value = w.work || '';
    paintForm(); $('fPay').value = w.pay_type || ''; $('fRate').value = w.rate ?? ''; $('fPhone').value = w.phone || '';
    $('fAddress').value = w.address || ''; $('fNote').value = w.note || ''; $('fOff').value = w.weekly_off ?? '';
    $('fLeave').value = w.leave_allowance || ''; $('fLeavePeriod').value = w.leave_period || 'month'; $('fStatus').checked = w.status !== false;
    $('fReason').value = w.reason || '';
    if ($('refAgreement')) $('refAgreement').value = w.agreement_id || '';
    $('refNote').value = w.ref_note || '';
    refDecision = w.minute_id ? String(w.minute_id) : '';
    paintForm();
}
function resetForm() {
    editing = null; $('editing').value = ''; $('editBanner').hidden = true;
    $('staffForm').action = DATA.store; $('formMethod').value = 'POST'; $('fFiles').value = '';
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
    // "Keep as draft" keeps whatever is typed so far.
    if (e.submitter && e.submitter.hasAttribute('data-draft-save')) return;
    const errs = [];
    if (!$('fName').value.trim()) errs.push(t('कर्मचारीको नाम लेख्नुहोस्।', 'Enter the name.'));
    if (!joined.get()) errs.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
    if (!$('fPay').value) errs.push(t('तलब प्रकार छान्नुहोस्।', 'Choose the pay type.'));
    if ($('fRate').value === '') errs.push(t('तलब वा दर राख्नुहोस्।', 'Enter the salary or rate.'));
    if ($('fPay').value === 'daily' && $('minuteId') && !$('minuteId').value) errs.push(t('दैनिक ज्यालादारी निर्णय (माइन्युट) अनुसार मात्र राखिन्छ: निर्णय जोड्नुहोस्।', 'Daily workers are taken on under a decision: link one.'));
    const files = [...$('fFiles').files];
    if (files.length > 5 || files.some(f => f.size > 2 * 1024 * 1024)) errs.push(t('५ वटासम्म, प्रति फाइल २ MB भित्र राख्नुहोस्।', 'Maximum 5 files, 2 MB each.'));
    if (errs.length) { e.preventDefault(); $('formErrors').innerHTML = errs.map(m => '<div>' + esc(m) + '</div>').join(''); if ($('fPay').value === 'daily') $('refs').open = true; }
});

/* ---------- decision / agreement ---------- */
function decision(id) { return (DATA.decisions || []).find(d => String(d.id) === String(id)); }
function decisionLabel(d) { return [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · '); }
function paintRefs() {
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    if ($('refAgreementLabel')) { $('refAgreementLabel').textContent = t('सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'); $('refAgreement').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    $('refNoteLabel').textContent = t('सन्दर्भ टिप्पणी', 'Reference note'); $('refNote').placeholder = t('सम्बन्धित पत्र, बिल, निर्णय वा सम्झौताको नम्बर भए राख्नुहोस्।', 'The related letter, decision or agreement number, if any.');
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

/* ---------- drafts (shared, per user) and print ---------- */
function formValues() { return {name: $('fName').value, joined_on: joined.get(), work: $('fWork').value, pay_type: $('fPay').value, rate: $('fRate').value, phone: $('fPhone').value, address: $('fAddress').value, note: $('fNote').value, weekly_off: $('fOff').value, leave_allowance: $('fLeave').value, leave_period: $('fLeavePeriod').value, minute_id: refDecision, agreement_id: $('refAgreement')?.value || '', ref_note: $('refNote').value}; }
const staffDrafts = window.NCDrafts ? NCDrafts.init({
    root: '#draftFold',
    name: d => (d.data.name || t('नाम नभएको', 'No name')) + (d.data.work ? ' · ' + d.data.work : ''),
    onNew: () => { resetForm(); openForm(true); },
    onOpen: d => { resetForm(); fill(d.data); $('staffForm').querySelector('[name=draft_id]').value = d.id; openForm(true); },
}) : null;
const PRINT_CSS = '<style>body{font-family:Arial,"Noto Sans Devanagari",sans-serif;color:#222;padding:12mm}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:5px 7px;text-align:left;vertical-align:top}dl{display:grid;grid-template-columns:40% 1fr;gap:4px 12px}dt{color:#666}dd{margin:0}h2{color:#641920}</style>';
function printHtml(html) {
    // The shared A4 preview (zoom, fit page, print) when the page has it.
    if (window.NCPreview) { NCPreview.open(null, '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8">' + PRINT_CSS + '</head><body>' + html + '</body></html>'); return; }
    const d = $('printDialog');
    d.innerHTML = html + '<div class="archive-actions"><button type="button" id="pdPrint">' + t('प्रिन्ट', 'Print') + '</button><button type="button" id="pdClose">' + t('बन्द गर्नुहोस्', 'Close') + '</button></div>';
    $('pdClose').onclick = () => d.close();
    $('pdPrint').onclick = () => { d.close(); printNow(html); };
    d.showModal();
}
function printNow(html) { let area = $('posArchivePrint'); if (!area) { area = document.createElement('div'); area.id = 'posArchivePrint'; document.body.append(area); } area.innerHTML = html; document.body.classList.add('pos-archive-print'); window.print(); }
window.addEventListener('afterprint', () => document.body.classList.remove('pos-archive-print'));
const dateBoth = ad => ad ? (bsOf(ad) ? bsOf(ad) + ' (' + ad + ')' : ad) : '';
$('printForm').onclick = () => {
    const v = formValues(), rows = [[t('कर्मचारीको नाम', 'Name'), v.name], [t('मिति', 'Date'), dateBoth(v.joined_on)], [t('पद / काम समूह', 'Position'), v.work], [t('तलब प्रकार', 'Pay type'), v.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary')], [t('आधारभूत तलब / दैनिक दर', 'Base salary / daily rate'), v.rate ? 'रु. ' + money(v.rate) : ''], [t('फोन', 'Phone'), v.phone], [t('ठेगाना', 'Address'), v.address], [t('विवरण / प्रयोजन', 'Description'), v.note], [t('सन्दर्भ टिप्पणी', 'Reference note'), v.ref_note]];
    printHtml('<h2>' + esc(t('कर्मचारी दर्ता', 'Staff registration')) + '</h2><table>' + rows.map(([k, x]) => '<tr><th>' + esc(k) + '</th><td>' + esc(x || '—') + '</td></tr>').join('') + '</table>');
};

/* ---------- actions on a staff record ---------- */
let actWorker = null, previewTimer = null, previewSeq = 0, viewCache = {};
function actionList(w) {
    return Object.keys(ACTIONS).filter(a => a !== 'reverse' || w.payrolls.some(p => p.state === 'approved'));
}
function openAction(action, id, keep) {
    const w = staffById(id); if (!w) return;
    actWorker = w; $('actWorker').value = w.id; $('actionForm').action = w.act;
    fillSelect($('actAction'), actionList(w).map(a => [a, ACTIONS[a][lang === 'en' ? 1 : 0]]));
    $('actAction').value = actionList(w).includes(action) ? action : 'attendance';
    if (!keep) {
        for (const id of ['aDesc', 'aReason', 'aRefNote']) $(id).value = '';
        for (const id of ['aOtRate', 'aAllow', 'aDeduct', 'aOt']) $(id).value = '0';
        dates.act_date.set(today()); dates.due_date.set('');
        const d = new Date(today() + 'T12:00:00Z'), first = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1)).toISOString().slice(0, 10);
        dates.start_date.set(first < (w.joined_on || first) ? w.joined_on : first); dates.end_date.set(today());
        $('aAtt').value = 'present';
        $('actErrors').innerHTML = '';
    }
    fillSelect($('aPayroll'), w.payrolls.filter(p => p.state === 'approved').map(p => [String(p.id), p.number + ' · ' + p.period + ' · ' + money(p.net)]));
    $('staffForm').hidden = true; $('actionForm').hidden = false;
    paintAction(); $('actionForm').scrollIntoView({behavior: 'smooth', block: 'start'});
}
function paintAction() {
    if (!actWorker) return;
    const a = $('actAction').value;
    $('actTitle').textContent = '▼ ' + (ACTIONS[a] || ACTIONS.attendance)[lang === 'en' ? 1 : 0];
    $('actContext').textContent = actWorker.code + ' · ' + actWorker.name;
    $('actActionLabel').textContent = t('कारबाही', 'Action');
    $('actClose').textContent = t('＋ नयाँ दर्ता खोल्नुहोस्', '＋ New registration');
    document.querySelectorAll('#actionForm [data-for]').forEach(el => {
        const on = el.dataset.for.split(' ').includes(a); el.hidden = !on;
        el.querySelectorAll('input,select,textarea').forEach(i => i.disabled = !on);
    });
    const L = (id, ne, en, req) => { $(id).textContent = t(ne, en) + (req ? ' *' : ''); };
    L('lStart', 'तलब अवधि सुरु', 'Payroll period start', 1); L('lEnd', 'तलब अवधि अन्त्य', 'Payroll period end', 1); L('lDays', 'अवधिका जम्मा दिन — स्वतः', 'Period days — automatic', 1);
    L('lOtRate', 'ओभरटाइम प्रतिघण्टा दर', 'Overtime hourly rate'); L('lAllow', 'थप भत्ता', 'Additional allowance'); L('lDeduct', 'अन्य कट्टी', 'Other deductions');
    L('lDate', 'मिति', 'Date', 1); L('lDue', 'तिर्ने म्याद', 'Due date'); L('lAtt', 'हाजिरी', 'Attendance', 1); L('lOt', 'ओभरटाइम घण्टा', 'Overtime hours');
    L('lDesc', 'विवरण / प्रयोजन', 'Description / purpose', a === 'payroll'); L('lReason', 'कारण / निर्णय', 'Reason / decision', 1); L('lPayroll', 'उल्ट्याउने लागू कारोबार', 'Posting to reverse', 1);
    if ($('lFund')) { L('lFund', 'कोष — आवश्यक भए', 'Fund — if applicable'); $('aFund').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    if ($('lProgram')) { L('lProgram', 'सम्बन्धित बजेट / कार्यक्रम — भए मात्र', 'Related budget / program — optional'); $('aProgram').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    if ($('lAgreement')) { L('lAgreement', 'सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'); $('aAgreement').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    if ($('lMinute')) { L('lMinute', 'बैठक / निर्णय — भए मात्र', 'Meeting / decision — optional'); $('aMinute').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    L('lRefNote', 'सन्दर्भ टिप्पणी', 'Reference note');
    document.querySelectorAll('#actionForm [data-hint]').forEach(el => el.textContent = (HINTS[el.dataset.hint] || ['', ''])[lang === 'en' ? 1 : 0]);
    $('aDesc').placeholder = HINTS.description[lang === 'en' ? 1 : 0]; $('aReason').placeholder = HINTS.reason[lang === 'en' ? 1 : 0];
    const v = $('aAtt').value; fillSelect($('aAtt'), Object.entries(DATA.statuses).map(([k, n]) => [k, n[lang === 'en' ? 1 : 0]])); $('aAtt').value = v || 'present';
    $('actSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('actPrint').textContent = t('प्रिन्ट', 'Print');
    $('aDays').value = periodDays() || '';
    $('staffPayrollPreview').hidden = a !== 'payroll';
    $('actSave').disabled = false;
    if (a === 'payroll') schedulePreview();
}
function periodDays() { const a = dates.start_date.get(), b = dates.end_date.get(); return a && b && b >= a ? Math.round((new Date(b + 'T12:00:00Z') - new Date(a + 'T12:00:00Z')) / 86400000) + 1 : 0; }
$('actAction').onchange = () => { paintAction(); if ($('actAction').value === 'attendance-update') prefillCorrection(); };
$('actClose').onclick = () => { $('actionForm').hidden = true; resetForm(); openForm(true); };
$('actionForm').addEventListener('input', e => { if ($('actAction').value === 'payroll') { $('aDays').value = periodDays() || ''; schedulePreview(); } });
$('actionForm').addEventListener('change', e => {
    if ($('actAction').value === 'payroll') { $('aDays').value = periodDays() || ''; schedulePreview(); }
    if ($('actAction').value === 'attendance-update' && e.target.closest('[data-date=act_date]')) prefillCorrection();
});
async function staffView(id, fresh) {
    if (!viewCache[id] || fresh) { const r = await fetch(staffById(id).show, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}); viewCache[id] = await r.json(); }
    return viewCache[id];
}
async function prefillCorrection() {
    if (!actWorker) return;
    const v = await staffView(actWorker.id), row = v.attendance.find(a => a.date === dates.act_date.get());
    if (row) { $('aAtt').value = row.status; $('aOt').value = row.overtime || 0; }
}
function schedulePreview() { clearTimeout(previewTimer); previewTimer = setTimeout(runPreview, 250); }
function hint(box, m) { const p = document.createElement('p'); p.className = 'hint'; p.textContent = m; box.append(p); }
async function runPreview() {
    const box = $('staffPayrollPreview'), w = actWorker, seq = ++previewSeq; if (!w || $('actAction').value !== 'payroll') return;
    const body = new URLSearchParams({_token: DATA.csrf, start_date: dates.start_date.get(), end_date: dates.end_date.get(), overtime_rate: $('aOtRate').value, allowance: $('aAllow').value, deduction: $('aDeduct').value});
    let res; try { res = await (await fetch(w.preview, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'})).json(); } catch (e) { return; }
    if (seq !== previewSeq) return;
    box.replaceChildren(); const h = document.createElement('h3'); h.textContent = t('तलब गणना', 'Payroll calculation'); box.append(h);
    const save = $('actSave'); save.disabled = false;
    if (res.existing) {
        const x = res.existing;
        hint(box, t('यस अवधिको तलब हिसाब पहिले नै छ: ', 'A payroll record already exists: ') + t(...STATE[x.status]) + (x.period ? ' · ' + x.period : '') + (x.request ? ' · ' + x.request : ''));
        if (x.status !== 'pending') hint(box, t('खुद तलब: ', 'Net pay: ') + money(x.net) + ' · ' + t('भुक्तानी: ', 'Paid: ') + money(x.paid) + ' · ' + t('बाँकी: ', 'Outstanding: ') + money(x.remaining));
        const b = document.createElement('button'); b.type = 'button';
        b.textContent = x.status === 'pending' ? t('स्वीकृति अनुरोध हेर्नुहोस्', 'View approval request') : t('पुरानो तलब हिसाब हेर्नुहोस्', 'View existing payroll');
        b.onclick = async () => { if (x.status === 'pending') { const d = $('approvalRequests'); if (d) { d.open = true; d.scrollIntoView({block: 'start'}); } } else { const v = await staffView(w.id, true), p = v.payrolls.find(p => p.id === x.id); if (p) { payslip(v, p); $('viewDialog').showModal(); } } };
        box.append(b); save.disabled = true; return;
    }
    if (res.summary) hint(box, t('अवधिका जम्मा दिन: ', 'Period days: ') + res.summary.period_days + ' · ' + t('हाजिरी राखिएका दिन: ', 'Recorded days: ') + res.summary.recorded + ' · ' + t('तलब लाग्ने दिन: ', 'Credited days: ') + res.summary.credited);
    if (res.error) {
        hint(box, pick(res.error)); save.disabled = true;
        if (res.needsAttendance) { const b = document.createElement('button'); b.type = 'button'; b.textContent = t('हाजिरी राख्ने ठाउँ खोल्नुहोस्', 'Open attendance entry'); b.onclick = () => openAction('attendance', w.id); box.append(b); }
        return;
    }
    const c = res.calc, grid = document.createElement('div'); grid.className = 'staff-payroll-values';
    const rows = [[t('पूरा / आधा दिन', 'Full / half days'), c.full_days + ' / ' + c.half_days], [t('तलबसहित / बेतलबी बिदा', 'Paid / unpaid days'), c.paid_leave + ' / ' + c.unpaid_days], ...(c.off_days ? [[t('साप्ताहिक बिदा', 'Weekly days off'), c.off_days]] : []), [t('तलब लाग्ने दिन', 'Credited days'), c.credited_days], [t('हाजिरीअनुसार तलब', 'Attendance earnings'), money(c.earned)], [t('ओभरटाइम', 'Overtime'), c.overtime_hours + ' × ' + money(c.overtime_rate) + ' = ' + money(c.overtime_amount)], [t('भत्ता', 'Allowance'), money(c.allowance)], [t('जम्मा तलब', 'Gross pay'), money(c.gross)], [t('अन्य कट्टी', 'Other deductions'), money(c.deduction)], [t('खुद तलब', 'Net pay'), money(c.net)]];
    for (const [k, v] of rows) { const r = document.createElement('div'), s = document.createElement('small'), b = document.createElement('strong'); s.textContent = k; b.textContent = v; r.append(s, b); grid.append(r); }
    box.append(grid);
}
$('actionForm').addEventListener('submit', e => {
    const a = $('actAction').value, errs = [];
    if (['attendance', 'attendance-update', 'payroll', 'reverse'].includes(a) && !dates.act_date.get()) errs.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
    if (a === 'payroll' && !$('aDesc').value.trim()) errs.push(t('विवरण / प्रयोजन लेख्नुहोस्।', 'Enter a description.'));
    if ((a === 'attendance-update' || a === 'reverse') && !$('aReason').value.trim()) errs.push(t('कारण लेख्नुहोस्।', 'Enter the reason.'));
    if (errs.length) { e.preventDefault(); $('actErrors').innerHTML = errs.map(m => '<div>' + esc(m) + '</div>').join(''); return; }
    if (!confirm(t('विवरण जाँचेर सुरक्षित गर्ने?', 'Save this action after checking the details?'))) e.preventDefault();
});
$('actPrint').onclick = () => {
    const a = $('actAction').value, rows = [[t('कर्मचारी', 'Employee'), actWorker.code + ' · ' + actWorker.name], [t('कारबाही', 'Action'), t(...ACTIONS[a])], [t('मिति', 'Date'), dateBoth(dates.act_date.get())]];
    if (a === 'payroll') rows.push([t('तलब अवधि', 'Payroll period'), dateBoth(dates.start_date.get()) + ' – ' + dateBoth(dates.end_date.get())], [t('विवरण / प्रयोजन', 'Description'), $('aDesc').value]);
    if (a.startsWith('attendance')) rows.push([t('हाजिरी', 'Attendance'), $('aAtt').selectedOptions[0]?.textContent], [t('ओभरटाइम घण्टा', 'Overtime hours'), $('aOt').value]);
    if ($('aReason').value) rows.push([t('कारण', 'Reason'), $('aReason').value]);
    printHtml('<h2>' + esc(t(...ACTIONS[a])) + '</h2><table>' + rows.map(([k, x]) => '<tr><th>' + esc(k) + '</th><td>' + esc(x || '—') + '</td></tr>').join('') + '</table>' + ($('staffPayrollPreview').hidden ? '' : $('staffPayrollPreview').innerHTML.replace(/<button[^>]*>.*?<\/button>/g, '')));
};

/* ---------- attendance labels ---------- */
function paintAttendance() {
    const L = {worker: t('कर्मचारी', 'Staff'), status: t('हाजिरी', 'Attendance'), overtime: t('ओभरटाइम घण्टा', 'Overtime hours'),
        locked: t('तलब स्वीकृत — बन्द', 'In an approved payroll'), correct: t('सच्याउनुहोस्', 'Correct'), beforeJoin: t('दर्ताभन्दा अगाडि', 'Before registration'),
        leavePaid: t('बिदामा (तलबी)', 'On leave (paid)'), leaveUnpaid: t('बिदामा (बेतलबी)', 'On leave (unpaid)'), allPresent: t('✓ बाँकी सबै उपस्थित', '✓ Everyone else present'),
        saveAttendance: t('हाजिरी सुरक्षित गर्नुहोस्', 'Save attendance'), sheet: t('मासिक हाजिरी पाना', 'Attendance sheet'), prevMonth: t('‹ अघिल्लो महिना', '‹ Previous month'), nextMonth: t('अर्को महिना ›', 'Next month ›'),
        days: t('तलब लाग्ने दिन', 'Credited days'), noAttendance: t('अहिलेसम्म हाजिरी छैन।', 'No attendance yet.'),
        legend: t('✓ उपस्थित · ½ आधा दिन · ✗ अनुपस्थित · L बेतलबी बिदा · P तलबसहित बिदा · – साप्ताहिक बिदा · हरियो: तलब स्वीकृत भइसकेको', '✓ present · ½ half day · ✗ absent · L unpaid leave · P paid leave · – day off · green: in an approved payroll')};
    document.querySelectorAll('#ncstaff [data-t]').forEach(el => { if (L[el.dataset.t]) el.textContent = L[el.dataset.t]; });
    document.querySelectorAll('#ncstaff [data-status]:not(button)').forEach(el => { const s = DATA.statuses[el.dataset.status]; if (s) el.textContent = s[lang === 'en' ? 1 : 0]; });
    document.querySelectorAll('#ncstaff [data-pay]').forEach(el => el.textContent = el.dataset.pay === 'monthly' ? t('मासिक तलब', 'Monthly salary') : t('दैनिक ज्याला', 'Daily wage'));
    document.querySelectorAll('#ncstaff option[data-ne]').forEach(o => o.textContent = t(o.dataset.ne, o.dataset.en));
    document.querySelectorAll('#ncstaff select[data-mark]').forEach(s => s.options[0].textContent = t('— छान्नुहोस् —', '— Choose —'));
    $('attTitle').textContent = t('आजको हाजिरी', 'Attendance for the day');
    if ($('attEmpty')) $('attEmpty').textContent = t('हाजिरी राख्ने कर्मचारी छैनन्। माथिबाट दर्ता गर्नुहोस्।', 'No staff to mark. Register them above.');
}
$('allPresent') && ($('allPresent').onclick = () => document.querySelectorAll('#attendanceForm select[data-mark]').forEach(s => { if (!s.value) s.value = 'present'; }));
document.querySelectorAll('[data-correct]').forEach(b => b.onclick = () => {
    openAction('attendance-update', b.dataset.correct);
    dates.act_date.set(b.dataset.date); $('aAtt').value = b.dataset.status; $('aOt').value = b.dataset.ot || 0;
});

/* ---------- the staff view: history, attendance, payslips ---------- */
const dl = rows => '<dl>' + rows.map(([k, v]) => '<dt>' + esc(k) + '</dt><dd>' + esc(v ?? '—') + '</dd>').join('') + '</dl>';
async function view(id) {
    const v = await staffView(id, true);
    const box = $('viewContent');
    let html = '<h2>' + esc(v.name) + '</h2><p>' + esc(v.code + ' · ' + v.joined_bs + ' (' + v.joined + ') · ' + (v.status ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive'))) + '</p>'
        + dl([[t('मिति', 'Date'), v.joined_bs + ' (' + v.joined + ')'], [t('पद / काम समूह', 'Position / work group'), v.work], [t('तलब प्रकार', 'Pay type'), v.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary')], [t('आधारभूत तलब / दैनिक दर', 'Base salary / daily rate'), money(v.rate)], [t('फोन', 'Phone'), v.phone], [t('ठेगाना', 'Address'), v.address], [t('विवरण / प्रयोजन', 'Description / purpose'), v.note], [t('निर्णय', 'Decision'), v.decision], [t('सम्झौता', 'Agreement'), v.agreement], [t('सन्दर्भ टिप्पणी', 'Reference note'), v.ref_note]]);
    if (v.files.length) html += '<p>' + v.files.map(f => '<a href="' + esc(f.url) + '" target="_blank" rel="noopener">📎 ' + esc(f.name) + '</a>').join(' · ') + '</p>';
    html += '<h3>' + t('सम्बन्धित हिसाब / इतिहास', 'Related accounting / history') + '</h3>' + (v.events.map(e => '<div class="history"><strong>' + esc(e.number + ' · ' + e.label[lang === 'en' ? 1 : 0]) + '</strong><p><small>' + esc([e.bs + ' (' + e.date + ')', e.by, e.amount ? 'रु. ' + money(e.amount) : '', e.details && e.details.attendance ? (DATA.statuses[e.details.attendance] || [e.details.attendance, e.details.attendance])[lang === 'en' ? 1 : 0] : '', e.reason].filter(Boolean).join(' · ')) + '</small></p></div>').join('') || '<p>—</p>');
    html += '<h3>' + t('हाजिरी अभिलेख', 'Attendance records') + '</h3>' + (v.attendance.map(a => '<p>' + esc(a.bs + ' (' + a.date + ') · ' + (DATA.statuses[a.status] || [a.status, a.status])[lang === 'en' ? 1 : 0] + ' · ' + t('ओभरटाइम: ', 'Overtime: ') + Number(a.overtime || 0) + (a.reason ? ' · ' + a.reason : '')) + '</p>').join('') || '<p>—</p>');
    if (v.leaves.length) html += '<h3>' + t('बिदा अभिलेख', 'Leave register') + '</h3>' + v.leaves.map(l => '<p>' + esc(l.from + (l.to !== l.from ? ' – ' + l.to : '') + ' · ' + l.days + ' ' + t('दिन', 'days') + ' · ' + (l.paid ? t('तलबसहित', 'Paid') : t('बेतलबी', 'Unpaid')) + (l.reason ? ' · ' + l.reason : '')) + '</p>').join('');
    html += '<h3>' + t('स्वीकृत तलब / तलब पर्ची', 'Approved payroll / payslips') + '</h3>' + (v.payrolls.map(p => '<div class="history"><strong>' + esc(p.number + ' · ' + p.period) + '</strong><p>' + esc(t('खुद तलब: ', 'Net pay: ') + money(p.net) + ' · ' + t(...STATE[p.state])) + '</p>' + (p.state !== 'reversed' ? '<button type="button" data-slip="' + p.id + '">' + t('तलब पर्ची', 'Payslip') + '</button>' : '<p><small>' + esc((p.reversed || '') + ' · ' + (p.reason || '')) + '</small></p>') + '</div>').join('') || '<p>—</p>');
    box.innerHTML = html;
    box.querySelectorAll('[data-slip]').forEach(b => b.onclick = () => payslip(v, v.payrolls.find(p => String(p.id) === b.dataset.slip)));
    $('viewDialog').showModal();
}
function payslip(v, p) {
    $('viewContent').innerHTML = '<h2>' + t('तलब पर्ची', 'Payslip') + '</h2><p>' + esc(v.name + ' · ' + v.code) + '</p><p>' + esc(p.number + ' · ' + p.period) + '</p>'
        + dl([[t('पूरा / आधा दिन', 'Full / half days'), p.full + ' / ' + p.half], [t('तलबसहित / बेतलबी बिदा', 'Paid / unpaid days'), p.paidLeave + ' / ' + p.unpaid], [t('तलब लाग्ने दिन', 'Credited days'), p.credited],
            [t('हाजिरीअनुसार तलब', 'Attendance earnings'), money(p.earned)], [t('ओभरटाइम', 'Overtime'), p.overtimeHours + ' × ' + money(p.overtimeRate) + ' = ' + money(p.overtime)], [t('भत्ता', 'Allowance'), money(p.allowance)],
            [t('जम्मा तलब', 'Gross pay'), money(p.gross)], [t('अन्य कट्टी', 'Other deductions'), money(p.deduction)], [t('खुद तलब', 'Net pay'), money(p.net)], [t('भुक्तानी भएको', 'Paid'), money(p.paid)], [t('तिर्न बाँकी', 'Outstanding'), money(p.outstanding)],
            [t('बिल', 'Bill'), p.invoice], [t('अवस्था', 'Status'), t(...STATE[p.state])]])
        + (p.invoiceUrl ? '<p><a href="' + esc(p.invoiceUrl) + '">' + t('बिल हेर्नुहोस्', 'Open the bill') + '</a></p>' : '');
}
$('viewClose').onclick = () => $('viewDialog').close();
$('viewPrint').onclick = () => { const html = $('viewContent').innerHTML.replace(/<button[^>]*>.*?<\/button>/g, ''); $('viewDialog').close(); printHtml(html); };

/* ---------- records ---------- */
const F = {q: '', state: '', type: ''};
let period = null;
function filtered() { return DATA.staff.filter(w => (!period || period.test(w.joined_on)) && NCSearch.match([w.code, w.name, w.work, w.phone, w.address].join(' '), F.q) && (!F.type || w.pay_type === F.type) && (!F.state || (F.state === 'active' ? w.status : F.state === 'inactive' ? !w.status : w.owed > 0))); }
function paintRecords() {
    $('recordsTitle').textContent = t('अभिलेख · ', 'Records · ') + DATA.staff.length;
    $('recordsHead').textContent = t('कर्मचारी अभिलेख', 'Staff records');
    $('fqLabel').textContent = t('खोज्नुहोस्', 'Search'); $('fq').placeholder = t('नाम, कोड, सन्दर्भबाट खोज्नुहोस्', 'Search name, code or reference');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fTypeLabel').textContent = t('तलब प्रकार', 'Pay type');
    fillSelect($('fState'), [['', t('सबै', 'All')], ['active', t('सक्रिय', 'Active')], ['inactive', t('निष्क्रिय', 'Inactive')], ['owed', t('तलब तिर्न बाँकी भएका', 'Salary owed')]]);
    fillSelect($('fType'), [['', t('सबै', 'All')], ['monthly', t('मासिक तलब', 'Monthly salary')], ['daily', t('दैनिक ज्याला', 'Daily wage')]]);
    $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV'); $('previewList').textContent = t('प्रिभ्यु', 'Preview'); $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length + ' · ' + t('तिर्न बाँकी तलब: रु. ', 'Salary owed: Rs. ') + money(list.reduce((n, w) => n + Number(w.owed), 0));
    $('results').innerHTML = list.map(w => '<article class="archive-card"><header><strong>' + esc(w.code) + '</strong><small>' + esc(w.joined_bs || '') + (w.joined_on ? ' · ' + esc(w.joined_on) : '') + '</small></header>'
        + '<h4>' + esc(w.name) + '</h4>'
        + '<small>' + esc([w.work, w.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary'), w.phone, w.weekly_off !== null && w.weekly_off !== undefined ? t('बिदा: ', 'Day off: ') + DAYS[lang][w.weekly_off] : '', w.leave_left !== null ? t('बाँकी बिदा: ', 'Leave left: ') + w.leave_left : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + (w.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary')) + '</small><strong>' + money(w.rate) + '</strong></div><div><small>' + t('हाजिरी दिन', 'Attendance days') + '</small><strong>' + w.att + '</strong></div><div><small>' + t('तिर्न बाँकी', 'Owed') + '</small><strong>' + money(w.owed) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (w.status ? 'paid' : 'overdue') + '">' + (w.status ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')) + '</span><div>'
        + '<button type="button" data-view="' + w.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit ? '<button type="button" data-edit="' + w.id + '">' + t('सम्पादन', 'Edit') + '</button> ' : '')
        + (DATA.can.create ? '<button type="button" data-work="' + w.id + '">' + t('कारबाही', 'Actions') + '</button> ' : '')
        + (DATA.can.delete && !w.att && !w.payrolls.length ? '<form method="POST" action="' + esc(w.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + w.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new registration.') + '</p>';
}
$('results').onclick = e => {
    const ed = e.target.closest('[data-edit]'), vw = e.target.closest('[data-view]'), wk = e.target.closest('[data-work]');
    if (ed) startEdit(staffById(ed.dataset.edit));
    if (vw) view(vw.dataset.view);
    if (wk) openAction('attendance', wk.dataset.work);
};
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fType').onchange = () => { F.type = $('fType').value; paintRecords(); };
period = window.NCPeriod ? NCPeriod.bind('f', paintRecords) : null;
$('fClear').onclick = () => { F.q = F.state = F.type = ''; $('fq').value = $('fState').value = $('fType').value = ''; period?.reset(); paintRecords(); };
const listRows = () => filtered().map(w => [w.code, w.name, w.work, w.pay_type === 'daily' ? t('दैनिक ज्याला', 'Daily wage') : t('मासिक तलब', 'Monthly salary'), w.rate, w.phone, w.address, w.joined_on + ' / ' + w.joined_bs, w.att, w.owed, w.status ? t('सक्रिय', 'Active') : t('निष्क्रिय', 'Inactive')]);
const listHead = () => [t('कोड', 'Code'), t('नाम', 'Name'), t('पद', 'Position'), t('तलब प्रकार', 'Pay type'), t('तलब / दर', 'Salary / rate'), t('फोन', 'Phone'), t('ठेगाना', 'Address'), t('मिति', 'Date'), t('हाजिरी दिन', 'Attendance days'), t('तिर्न बाँकी', 'Owed'), t('अवस्था', 'Status')];
$('csv').onclick = () => {
    const cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [listHead(), ...listRows()].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'staff-' + today() + '.csv'; a.click();
};
$('previewList').onclick = () => printHtml('<h2>' + esc(t('कर्मचारी अभिलेख', 'Staff records')) + '</h2><table><thead><tr>' + listHead().map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + listRows().map(r => '<tr>' + r.map(c => '<td>' + esc(typeof c === 'number' ? money(c) : c) + '</td>').join('') + '</tr>').join('') + '</tbody></table>');
document.querySelectorAll('button[data-fold]').forEach(b => b.onclick = () => { const host = $(b.dataset.fold); host.hidden = !host.hidden; b.setAttribute('aria-expanded', String(!host.hidden)); b.querySelector('.nc-fold-arrow').textContent = host.hidden ? '👇' : '👆'; });

function paintShared() {
    document.querySelectorAll('#ncstaff .nc-i18n [data-ne]').forEach(el => { if (el.tagName !== 'OPTION') el.textContent = t(el.dataset.ne, el.dataset.en); });
    document.querySelectorAll('#ncstaff .nc-i18n [data-ph-ne]').forEach(el => el.placeholder = t(el.dataset.phNe, el.dataset.phEn));
}
function render() {
    document.documentElement.lang = lang;
    paintTop(); paintForm(); staffDrafts?.paint?.(); paintAttendance(); paintRecords(); paintAction(); paintShared();
    $('linkVoucher').textContent = t('तिर्न बाँकी तलबको भौचर प्रिन्ट', 'Print the voucher for salary due');
    if ($('linkPayables')) $('linkPayables').textContent = t('तलब भुक्तानी — दैनिक कारोबार / तिर्न बाँकी', 'Pay salary — Daily transactions / Payables');
}
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

resetForm();
const errHtml = DATA.errors.map(m => '<div>' + esc(pick(m)) + '</div>').join('');
if (DATA.old && DATA.old.action && DATA.old.worker) {
    // An action came back with an error: open it again as it was.
    openAction(DATA.old.action, DATA.old.worker, true);
    for (const [k, v] of Object.entries({start_date: 'start_date', end_date: 'end_date', date: 'act_date', due_date: 'due_date'})) if (DATA.old[k]) dates[v].set(DATA.old[k]);
    for (const [k, id] of Object.entries({overtime_rate: 'aOtRate', allowance: 'aAllow', deduction: 'aDeduct', attendance: 'aAtt', overtime_hours: 'aOt', description: 'aDesc', reason: 'aReason', ref_note: 'aRefNote', payroll_id: 'aPayroll', fund: 'aFund', budget_program: 'aProgram', agreement_id: 'aAgreement', minute_id: 'aMinute'})) if (DATA.old[k] !== undefined && $(id)) $(id).value = DATA.old[k];
    paintAction();
    $('actErrors').innerHTML = errHtml;
} else if (DATA.old && DATA.old.name !== undefined) {
    // The staff form came back with an error: put it back as it was.
    const w = DATA.old.editing ? staffById(DATA.old.editing) : null;
    if (w) startEdit(w);
    fill({...DATA.old, status: DATA.old.status !== '0'});
    openForm(true);
    $('formErrors').innerHTML = errHtml;
} else if (errHtml) {
    $('pageNotice').hidden = false; $('pageNotice').innerHTML = errHtml;
}
if (DATA.open === 'records') { $('records').hidden = false; }
render();
if (DATA.errors.length) { $('pageNotice').hidden = !($('actionForm').hidden && $('staffForm').hidden); if (!$('pageNotice').hidden) $('pageNotice').innerHTML = errHtml; }
})();
</script>
@endpush
