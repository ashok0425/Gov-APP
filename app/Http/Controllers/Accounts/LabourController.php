<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Budget;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Payroll;
use App\Models\StaffEvent;
use App\Models\StaffLeave;
use App\Models\Worker;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\ReplaysApprovals;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff, attendance and payroll (कर्मचारी, हाजिरी / तलब) on one page, as the
 * Nepal Connect design has it. Attendance is kept per person per day; a
 * payroll for a period works the pay out from it and, once approved, leaves
 * the net owed on a salary bill that Receivables / Payables pays. Correcting
 * attendance, payroll, reversing a payroll and editing posted details go
 * through approval requests (स्वीकृति अनुरोध) unless the login may approve.
 */
class LabourController extends Controller implements ReplaysApprovals
{
    use GuardsAccounts;

    /** The actions on a staff record, as the reference lists them: [ne, en]. */
    public const ACTIONS = [
        'attendance' => ['हाजिरी राख्ने', 'Record attendance'],
        'attendance-update' => ['हाजिरी सच्याउने', 'Correct attendance'],
        'payroll' => ['तलब गणना / स्वीकृतिका लागि', 'Calculate / submit payroll'],
        'reverse' => ['स्वीकृत तलब हिसाब रद्द गर्ने', 'Reverse approved payroll'],
    ];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'labour';
            $this->needs('labour');

            return $next($request);
        });
    }

    /** The page: figures, the staff form, the day's attendance, the month sheet, the records. */
    public function index(Request $request)
    {
        $this->allow('view');

        $dayWork = Worker::dayWorkAllowed();
        $date = $this->date($request->query('date'));
        $month = Bs::startOfMonth($date);
        $monthEnd = Bs::endOfMonth($date);

        $marks = Attendance::with(['payroll.invoice', 'entry'])->whereDate('date', $date)->get()->keyBy('worker_id');
        // Daily workers are marked only by a login that may see the minute book (their decision).
        $workers = Worker::where(fn ($q) => $q->active()->orWhereIn('id', $marks->keys()))
            ->when(! $dayWork, fn ($q) => $q->monthly())->orderBy('name')->get();

        // The month sheet: worker id => day of the BS month => attendance.
        $sheet = Attendance::with('payroll.invoice')
            // whereDate, not whereBetween: a stored "Y-m-d 00:00:00" sorts after the bare last day.
            ->whereDate('date', '>=', $month->toDateString())->whereDate('date', '<=', $monthEnd->toDateString())
            ->get()->groupBy('worker_id')
            ->map(fn ($days) => $days->keyBy(fn ($day) => (int) $month->diffInDays($day->date->copy()->startOfDay()) + 1));

        $onLeave = StaffLeave::overlapping($date, $date)->get()->keyBy('worker_id');
        $leaveSheet = StaffLeave::overlapping($month, $monthEnd)->get()->groupBy('worker_id')
            ->map(function ($leaves) use ($month, $monthEnd) {
                $days = [];
                foreach ($leaves as $leave) {
                    for ($day = max($leave->from_date->copy(), $month->copy()); $day->lte(min($leave->to_date, $monthEnd)); $day->addDay()) {
                        $days[(int) $month->diffInDays($day->copy()->startOfDay()) + 1] = $leave;
                    }
                }

                return $days;
            });

        // Days a standing payroll already covers, per worker, for the day sheet.
        $covered = Payroll::active()->overlapping($date, $date)->pluck('number', 'worker_id');
        $staff = Worker::with('minute')->withCount('attendances')->orderByDesc('status')->orderBy('name')->get();
        $unpaid = Worker::unpaidTotals();

        return view('accounts.labour.index', [
            'date' => $date,
            'onLeave' => $onLeave,
            'leaveSheet' => $leaveSheet,
            'month' => $month,
            'monthLabel' => Bs::monthLabel($month),
            'daysInMonth' => (int) $month->diffInDays($monthEnd->copy()->startOfDay()) + 1,
            'previousMonth' => $month->copy()->subDay(),
            'nextMonth' => $monthEnd->lt(today()) ? min(Bs::endOfMonth(Bs::addMonths($month, 1))->startOfDay(), today()) : null,
            'workers' => $workers,
            'covered' => $covered,
            'sheetWorkers' => Worker::where(fn ($q) => $q->whereIn('id', $sheet->keys())->orWhere('status', 1))->orderBy('name')->get(),
            'marks' => $marks,
            'sheet' => $sheet,
            'unpaid' => $unpaid,
            'dayWork' => $dayWork,
            'staff' => $staff,
            'payrolls' => Payroll::with('invoice')->latest('id')->get()->groupBy('worker_id'),
            'monthDays' => (int) Bs::startOfMonth(today())->diffInDays(Bs::endOfMonth(today())->startOfDay()) + 1,
            'decisions' => Office::uses('minutes')
                ? \App\Models\Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date', 'summary'])
                    ->map(fn ($m) => ['id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'summary' => $m->summary,
                        'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : null])->values()
                : null,
            'agreements' => Office::uses('agreements')
                ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference', 'date'])
                    ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title), 'bs' => $r->date ? bs_date($r->date) : null])->values()
                : null,
            'funds' => collect(InvoiceSetting::current()->funds ?? [])->pluck('name')->filter()->values(),
            'programs' => Office::uses('budgets') ? Budget::programOptions() : [],
            'approvals' => Approvals::forModule('labour'),
        ]);
    }

    /**
     * The day sheet: records the day for everyone marked. A day already
     * recorded is not changed here (that is a correction, with a reason);
     * days a payroll covers stay as they are.
     */
    public function mark(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'marks' => 'required|array',
            // The old sheet posted 1 / 0.5 / 0: read them as present / half / nothing.
            'marks.*' => ['nullable', Rule::in(array_merge(array_keys(Attendance::STATUSES), ['1', '0.5', '0', '']))],
            'overtime' => 'nullable|array',
            'overtime.*' => 'nullable|numeric|min:0|max:24',
        ]);

        $date = Carbon::parse($data['date'])->toDateString();
        $workers = Worker::whereIn('id', array_keys($data['marks']))->get()->keyBy('id');
        $saved = 0;
        $skipped = [];

        DB::transaction(function () use ($data, $workers, $date, &$saved, &$skipped) {
            foreach ($data['marks'] as $workerId => $status) {
                $status = ['1' => 'present', '0.5' => 'half', '0' => null, '' => null][$status] ?? $status;
                $worker = $workers->get($workerId);
                if (! $worker || ! $status) {
                    continue;
                }
                $existing = Attendance::where('worker_id', $worker->id)->whereDate('date', $date)->first();
                if ($existing && $existing->status === $status) {
                    continue;
                }
                try {
                    $this->recordAttendance($worker, [
                        'date' => $date, 'attendance' => $status, 'overtime_hours' => $data['overtime'][$workerId] ?? 0,
                    ], false);
                    $saved++;
                } catch (ValidationException $e) {
                    $skipped[] = $worker->name.': '.collect($e->errors())->flatten()->first();
                }
            }
        });

        return redirect()->route('accounts.labour.index', ['date' => $date])->with([
            'alert-type' => $skipped ? 'warning' : 'success',
            'message' => $skipped
                ? __('हाजिरी सुरक्षित भयो (:n)। यी छुटे: / Attendance saved (:n). Not saved:', ['n' => $saved]).' '.implode(' · ', $skipped)
                : __('हाजिरी सुरक्षित भयो। / Attendance saved.'),
        ]);
    }

    /** A staff record's history, attendance and payslips (the card's "हेर्नुहोस्"). */
    public function show(Worker $worker)
    {
        $this->allow('view');

        $money = fn ($v) => round((float) $v, 2);

        return response()->json([
            'id' => $worker->id, 'code' => $worker->code, 'name' => $worker->name, 'work' => $worker->work, 'phone' => $worker->phone,
            'address' => $worker->address, 'note' => $worker->note, 'pay_type' => $worker->isMonthly() ? 'monthly' : 'daily', 'rate' => $money($worker->rate),
            'joined' => ($worker->joined_on ?? $worker->created_at)?->toDateString(), 'joined_bs' => bs_date($worker->joined_on ?? $worker->created_at),
            'status' => (bool) $worker->status, 'decision' => $worker->minute ? trim($worker->minute->number.' · '.$worker->minute->title) : null,
            'agreement' => $worker->agreement_id ? OfficeRecord::find($worker->agreement_id)?->title : null, 'ref_note' => $worker->ref_note,
            'files' => collect($worker->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])->values(),
            'events' => $worker->events()->with('user:id,name')->get()->map(fn ($e) => [
                'number' => $e->number, 'action' => $e->action, 'label' => StaffEvent::ACTIONS[$e->action] ?? [$e->action, $e->action],
                'date' => $e->date?->toDateString(), 'bs' => $e->date ? bs_date($e->date) : '', 'amount' => $e->amount, 'reason' => $e->reason,
                'details' => $e->details, 'by' => $e->user?->name,
            ])->values(),
            'attendance' => $worker->attendances()->orderByDesc('date')->limit(31)->get()->map(fn ($a) => [
                'date' => $a->date->toDateString(), 'bs' => bs_date($a->date), 'status' => $a->status, 'overtime' => (float) $a->overtime_hours, 'reason' => $a->reason,
            ])->values(),
            'leaves' => $worker->leaves()->limit(30)->get()->map(fn ($l) => [
                'from' => bs_date($l->from_date), 'to' => bs_date($l->to_date), 'days' => $l->days, 'paid' => $l->paid, 'reason' => $l->reason,
            ])->values(),
            'payrolls' => $worker->payrolls()->with('invoice')->get()->map(fn ($p) => $this->payrollData($p))->values(),
        ]);
    }

    /** The live payroll panel: the figures, or why it cannot be paid (or what already covers it). */
    public function preview(Request $request, Worker $worker)
    {
        $this->allow('view');

        $input = $request->only(['start_date', 'end_date', 'overtime_rate', 'allowance', 'deduction']);
        try {
            $start = Carbon::parse($input['start_date'] ?? '')->startOfDay();
            $end = Carbon::parse($input['end_date'] ?? '')->startOfDay();
        } catch (\Throwable $e) {
            return response()->json(['error' => 'तलब अवधिको सुरु र अन्तिम मिति छान्नुहोस्। / Select payroll start and end dates.']);
        }
        if (empty($input['start_date']) || empty($input['end_date']) || $end->lt($start) || $start->diffInDays($end) + 1 > Payroll::MAX_DAYS) {
            return response()->json(['error' => '६२ दिनभित्रको सही तलब अवधि छान्नुहोस्। / Select a valid payroll period within 62 days.']);
        }

        $existing = Payroll::statusFor($worker, $start, $end);
        if ($existing) {
            return response()->json(['existing' => $existing]);
        }

        $rows = $worker->dayStatuses($start, $end);
        $count = fn ($s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));
        $summary = ['period_days' => (int) $start->diffInDays($end) + 1, 'recorded' => count($rows),
            'credited' => $count('present') + $count('half') / 2 + $count('paid-leave') + $count('off')];

        try {
            return response()->json(['summary' => $summary, 'calc' => Payroll::calculate($worker, $input)]);
        } catch (ValidationException $e) {
            return response()->json(['summary' => $summary, 'error' => collect($e->errors())->flatten()->first(),
                'needsAttendance' => ! $rows || ($worker->isMonthly() && count($rows) < $summary['period_days'])]);
        }
    }

    /**
     * An action on a staff record: record or correct attendance, calculate
     * a payroll, reverse one. Run now, or filed for approval.
     */
    public function act(Request $request, Worker $worker)
    {
        $action = $request->input('action');
        abort_unless(array_key_exists($action, self::ACTIONS), 404);
        $this->allow($action === 'attendance' ? 'create' : ($action === 'reverse' ? 'delete' : 'create'));

        $data = $this->validatedAction($request, $action, $worker);

        try {
            // Checked now too, so a request is not filed for something that cannot run.
            match ($action) {
                'attendance', 'attendance-update' => $this->recordAttendance($worker, $data, $action === 'attendance-update', true),
                'payroll' => $this->checkPayroll($worker, $data),
                'reverse' => $this->checkReverse($worker, $data),
            };
            $done = Approvals::submit('labour', $action, $worker, $data, $this, label: self::ACTIONS[$action],
                reason: $data['reason'] ?? $data['description'] ?? null);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounts.labour.index', array_filter(['date' => in_array($action, ['attendance', 'attendance-update'], true) ? $data['date'] : null]))
            ->with(Approvals::flash($done, match ($action) {
                'attendance' => __('हाजिरी राखियो। / Attendance recorded.'),
                'attendance-update' => __('हाजिरी सच्याइयो। / Attendance corrected.'),
                'payroll' => __('तलब हिसाब स्वीकृत भयो; तिर्न बाँकीमा गयो। / Payroll approved and left in Payables.'),
                'reverse' => __('तलब हिसाब रद्द भयो। / Payroll reversed.'),
            }));
    }

    /** Approvals runs the action here: at once, or when its request is approved. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        /** @var Worker $record */
        return match ($action) {
            'attendance' => $this->recordAttendance($record, $payload, false),
            'attendance-update' => $this->recordAttendance($record, $payload, true),
            'payroll' => Payroll::post($record, $payload),
            'reverse' => Payroll::where('worker_id', $record->id)->findOrFail($payload['payroll_id'])->reverse($payload['reason'], $payload['date'] ?? null),
            'update' => $this->applyUpdate($record, $payload),
            default => throw ValidationException::withMessages(['action' => 'Unknown action']),
        };
    }

    public function storeWorker(Request $request)
    {
        $this->allow('create');

        $data = $this->validatedWorker($request);
        $worker = DB::transaction(function () use ($data, $request) {
            $worker = Worker::create(collect($data)->except('reason')->all() + ['status' => 1, 'files' => $this->storeFiles($request)]);
            StaffEvent::log($worker, 'created', $worker->joined_on ?? today(), [], $worker->note);
            // The draft it was finished from is done with.
            \App\Models\OfficeDraft::mine('labour')->whereKey($request->input('draft_id'))->delete();

            return $worker;
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Staff added').' · '.$worker->code]);
    }

    /**
     * Details edited. Once the record has a payroll in the books the edit
     * waits for approval (the reference's rule for posted records); files
     * added are kept at once.
     */
    public function updateWorker(Request $request, Worker $worker)
    {
        $this->allow('edit');

        $data = $this->validatedWorker($request) + ['status' => $request->boolean('status')];
        $files = $this->storeFiles($request);
        if ($files) {
            $worker->update(['files' => array_slice(array_merge($worker->files ?? [], $files), 0, 5)]);
        }

        $posted = Payroll::active()->where('worker_id', $worker->id)->exists();
        try {
            $done = Approvals::submit('labour', 'update', $worker, $data, $this, posted: $posted, reason: $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with(Approvals::flash($done, __('Saved')));
    }

    /** Payroll does this now: salary is paid from Receivables / Payables. */
    public function pay(Worker $worker)
    {
        $this->allow('create');

        return redirect()->route('accounts.labour.index')->with(['alert-type' => 'warning',
            'message' => 'तलब भुक्तानी दैनिक कारोबारको तिर्न बाँकीबाट गर्नुहोस्। / Pay salary through Daily Transactions / Payables.']);
    }

    /** The old staff, leave and salary pages are now part of the one page. */
    public function workers()
    {
        $this->allow('view');

        return redirect()->route('accounts.labour.index', ['open' => 'records']);
    }

    public function leaves()
    {
        $this->allow('view');

        return redirect()->route('accounts.labour.index', ['open' => 'records']);
    }

    public function payroll()
    {
        $this->allow('view');

        return redirect()->route('accounts.labour.index', ['open' => 'records']);
    }

    /** Leave over several days on the older leave register (still counted by payroll). */
    public function storeLeave(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'worker_id' => ['required', $this->ours('workers')],
            'from_date' => 'required|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'half_day' => 'nullable|boolean',
            'paid' => 'required|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'] ?? $data['from_date'])->startOfDay();
        $half = $request->boolean('half_day') && $from->eq($to);
        $worker = Worker::findOrFail($data['worker_id']);

        if (StaffLeave::where('worker_id', $worker->id)->overlapping($from, $to)->exists()) {
            return back()->withInput()->withErrors(['from_date' => __('Already on leave on some of these days.')]);
        }
        if (Attendance::where('worker_id', $worker->id)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->exists()) {
            return back()->withInput()->withErrors(['from_date' => __('Attendance is already marked on some of these days.')]);
        }
        if (Payroll::active()->where('worker_id', $worker->id)->overlapping($from, $to)->exists()) {
            return back()->withInput()->withErrors(['from_date' => 'यस अवधिको तलब स्वीकृत छ। पहिले सम्बन्धित तलब हिसाब रद्द गर्नुहोस्। / Reverse the approved payroll before changing attendance.']);
        }
        $days = StaffLeave::countDays($worker, $from, $to);
        if ($days === 0) {
            return back()->withInput()->withErrors(['from_date' => __(':name is off on :day anyway.', ['name' => $worker->name, 'day' => $worker->weekly_off_name])]);
        }

        StaffLeave::create([
            'worker_id' => $worker->id, 'from_date' => $from, 'to_date' => $to, 'days' => $half ? 0.5 : $days,
            'paid' => (bool) $data['paid'], 'reason' => $data['reason'] ?? null, 'created_by' => Auth::id(),
        ]);

        return back()->with(['alert-type' => 'success', 'message' => __('Leave saved')]);
    }

    /**
     * Someone added by mistake. Staff with attendance, pay or leave on record
     * stay — switch them off instead, so their history is kept.
     */
    public function destroyWorker(Worker $worker)
    {
        $this->allow('delete');

        if ($worker->attendances()->exists() || $worker->entries()->exists() || $worker->leaves()->exists() || $worker->payrolls()->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __(':name has attendance, pay or leave on record. Switch them off instead.', ['name' => $worker->name])]);
        }

        $worker->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /** Leave already paid for, or in a payroll, stays. */
    public function destroyLeave(StaffLeave $leave)
    {
        $this->allow('delete');

        $paidMonth = $leave->worker?->isMonthly() && $leave->worker->entries()
            ->whereIn('bs_month', [Bs::format($leave->from_date, 'Y-m'), Bs::format($leave->to_date, 'Y-m')])->exists();
        $inPayroll = $leave->payroll_id && Payroll::active()->whereKey($leave->payroll_id)->exists();

        if ($leave->labour_entry_id || $paidMonth || $inPayroll) {
            return back()->with(['alert-type' => 'warning', 'message' => __('This leave is already in a salary paid, so it stays.')]);
        }

        $leave->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /**
     * The sheet to sign. "due": each payroll still owed, to sign as it is
     * paid; otherwise the pay already paid (payrolls and the older wages).
     */
    public function voucher(Request $request)
    {
        $this->allow('view');

        $payrolls = Payroll::active()->with(['invoice', 'worker'])->orderBy('start_date')->get();
        $row = fn ($p, $amount) => (object) [
            'date' => $p->date, 'worker' => $p->worker?->name,
            'work' => trim(($p->worker?->work ?: ($p->pay_type === 'monthly' ? __('Monthly salary') : __('Daily labour'))).' · '.$p->period_label.' · '.$p->number),
            'rate' => $p->base, 'days' => $p->credited_days, 'amount' => $amount,
        ];

        if ($request->query('status') === 'due') {
            $rows = $payrolls->filter(fn ($p) => $p->outstanding > 0)->map(fn ($p) => $row($p, $p->outstanding))->sortBy('worker')->values();
        } else {
            $rows = $payrolls->filter(fn ($p) => $p->paid > 0)->map(fn ($p) => $row($p, $p->paid))
                ->concat(LabourEntry::whereNotNull('invoice_id')->orderByDesc('date')->orderByDesc('id')->get())->values();
        }

        return view('accounts.labour.voucher', [
            'entries' => $rows,
            'settings' => InvoiceSetting::current(),
        ]);
    }

    // ------------------------------------------------------------------

    /**
     * Records a day (or corrects one), by the reference's rules. With
     * $dryRun only the checks run.
     */
    protected function recordAttendance(Worker $worker, array $data, bool $correcting, bool $dryRun = false)
    {
        $fail = fn ($m) => throw ValidationException::withMessages(['attendance' => $m]);
        $day = Carbon::parse($data['date'])->startOfDay();
        $status = $data['attendance'] ?? null;
        $hours = (float) ($data['overtime_hours'] ?? 0);

        if ($day->gt(today())) {
            $fail('भविष्यको हाजिरी राख्न मिल्दैन। / Future attendance is not allowed.');
        }
        $started = ($worker->joined_on ?? $worker->created_at)?->copy()->startOfDay();
        if ($started && $day->lt($started)) {
            $fail('हाजिरी मिति कर्मचारी दर्ताभन्दा अगाडि छ। / Attendance precedes registration.');
        }
        if (! $worker->isMonthly() && ! Worker::dayWorkAllowed()) {
            $fail(__('Day-wise work needs the minute book.'));
        }
        $old = Attendance::where('worker_id', $worker->id)->whereDate('date', $day->toDateString())->first();
        if (! $correcting && $old) {
            $fail('यस दिनको हाजिरी छ। सच्याउने विकल्प प्रयोग गर्नुहोस्। / Attendance exists; use Correct attendance.');
        }
        if ($correcting && (! $old || ! trim((string) ($data['reason'] ?? '')))) {
            $fail('पुरानो हाजिरी र सुधारको कारण आवश्यक छ। / Existing attendance and a reason are required.');
        }
        if (! array_key_exists((string) $status, Attendance::STATUSES)) {
            $fail('हाजिरी छान्नुहोस्। / Select attendance.');
        }
        if ($hours < 0 || $hours > 24 || abs($hours * 100 - round($hours * 100)) > 1e-6) {
            $fail('ओभरटाइम ०–२४ घण्टाभित्र दुई दशमलवसम्म राख्नुहोस्। / Enter overtime between 0 and 24 hours, at most two decimals.');
        }
        if ($hours > 0 && ! in_array($status, Attendance::OVERTIME_STATUSES, true)) {
            $fail('उपस्थित वा आधा दिनमा मात्र ओभरटाइम राख्नुहोस्। / Overtime requires attendance.');
        }
        if (Payroll::active()->where('worker_id', $worker->id)->overlapping($day, $day)->exists() || $old?->is_paid) {
            $fail('यस अवधिको तलब स्वीकृत छ। पहिले सम्बन्धित तलब हिसाब रद्द गर्नुहोस्। / Reverse the approved payroll before changing attendance.');
        }
        if (! $old && StaffLeave::where('worker_id', $worker->id)->overlapping($day, $day)->exists()) {
            $fail('यस दिन बिदा दर्ता छ। / Leave is already recorded for this day.');
        }
        if ($dryRun) {
            return null;
        }

        return DB::transaction(function () use ($worker, $data, $correcting, $day, $status, $hours, $old) {
            $before = $old ? ['status' => $old->status, 'overtime' => (float) $old->overtime_hours] : null;
            $row = $old ?? new Attendance(['worker_id' => $worker->id, 'date' => $day->toDateString(), 'rate' => $worker->rate, 'work' => $worker->work, 'created_by' => Auth::id()]);
            $row->fill(['status' => $status, 'overtime_hours' => $hours, 'note' => $data['description'] ?? $row->note,
                'reason' => $correcting ? $data['reason'] : null, 'updated_by' => Auth::id()])->save();
            StaffEvent::log($worker, $correcting ? 'attendance-update' : 'attendance', $day,
                array_filter(['attendance' => $status, 'overtime' => $hours, 'before' => $before]), $correcting ? $data['reason'] : ($data['description'] ?? null));

            return $row;
        });
    }

    protected function checkPayroll(Worker $worker, array $data)
    {
        Payroll::calculate($worker, $data);
        if (Payroll::statusFor($worker, $data['start_date'], $data['end_date'])) {
            throw ValidationException::withMessages(['payroll' => 'यस अवधिको तलब हिसाब वा स्वीकृति अनुरोध पहिले नै छ। / A payroll record or approval request already covers this period.']);
        }
    }

    protected function checkReverse(Worker $worker, array $data)
    {
        $payroll = Payroll::with('invoice')->where('worker_id', $worker->id)->find($data['payroll_id']);
        if (! $payroll || ! $payroll->is_active) {
            throw ValidationException::withMessages(['payroll_id' => 'उल्ट्याउन मिल्ने लागू कारोबार छान्नुहोस्। / Select an unreversed posting.']);
        }
        if ($payroll->paid > 0) {
            throw ValidationException::withMessages(['payroll_id' => 'यो बिलमा प्राप्ति/भुक्तानी छ। पहिले त्यसलाई उल्ट्याउनुहोस्। / Reverse allocations first.']);
        }
    }

    protected function applyUpdate(Worker $worker, array $data)
    {
        return DB::transaction(function () use ($worker, $data) {
            $worker->fill(collect($data)->only($worker->getFillable())->except(['files'])->all());
            $changes = collect($worker->getDirty())->except(['updated_at'])->map(fn ($v, $k) => [$worker->getOriginal($k) instanceof \DateTimeInterface ? $worker->getOriginal($k)->format('Y-m-d') : $worker->getOriginal($k), $v])->all();
            $worker->save();
            if ($changes) {
                StaffEvent::log($worker, 'update', today(), ['changes' => $changes], $data['reason'] ?? null);
            }

            return $worker;
        });
    }

    protected function validatedAction(Request $request, string $action, Worker $worker): array
    {
        $rules = match ($action) {
            'attendance', 'attendance-update' => [
                'date' => 'required|date',
                'attendance' => ['required', Rule::in(array_keys(Attendance::STATUSES))],
                'overtime_hours' => 'nullable|numeric|min:0|max:24',
                'description' => 'nullable|string|max:1000',
                'reason' => [$action === 'attendance-update' ? 'required' : 'nullable', 'string', 'max:255'],
            ],
            'payroll' => [
                'start_date' => 'required|date',
                'end_date' => 'required|date|after_or_equal:start_date',
                'overtime_rate' => 'nullable|numeric|min:0',
                'allowance' => 'nullable|numeric|min:0',
                'deduction' => 'nullable|numeric|min:0',
                'date' => 'required|date|before_or_equal:today',
                'due_date' => 'nullable|date|after_or_equal:date',
                'description' => 'required|string|max:1000',
                'fund' => 'nullable|string|max:120',
                'budget_program' => ['nullable', Rule::in(array_keys(Office::uses('budgets') ? Budget::programOptions() : []))],
                'agreement_id' => ['nullable', $this->ours('office_records')],
                'minute_id' => ['nullable', $this->ours('minutes')],
                'ref_note' => 'nullable|string|max:255',
            ],
            'reverse' => [
                'payroll_id' => ['required', $this->ours('payrolls')->where('worker_id', $worker->id)],
                'date' => 'required|date|before_or_equal:today',
                'reason' => 'required|string|max:255',
            ],
        };

        $data = $request->validate($rules, [
            'description.required' => 'विवरण / प्रयोजन लेख्नुहोस्। / Enter a description.',
            'reason.required' => 'कारण लेख्नुहोस्। / Enter the reason.',
        ]);
        if ($action === 'payroll' && Carbon::parse($data['date'])->lt(($worker->joined_on ?? $worker->created_at)->copy()->startOfDay())) {
            throw ValidationException::withMessages(['date' => 'कारबाहीको मिति मूल दर्ताभन्दा अगाडि छ। / Action date precedes registration.']);
        }

        return array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
    }

    protected function validatedWorker(Request $request)
    {
        $dayWork = Worker::dayWorkAllowed();
        $daily = $request->input('pay_type', $dayWork ? 'daily' : 'monthly') === 'daily';

        if ($daily && ! $dayWork) {
            throw ValidationException::withMessages([
                'pay_type' => __('Day-wise staff need the minute book. Ask your admin for minute book access, or add them on a monthly salary.'),
            ]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:4000',
            'work' => 'nullable|string|max:255',
            'pay_type' => ['nullable', Rule::in(Worker::PAY_TYPES)],
            // Day work is taken on under a minute-book decision.
            'minute_id' => [$daily ? 'required' : 'nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', $this->ours('office_records')],
            'ref_note' => 'nullable|string|max:255',
            'rate' => 'required|numeric|min:0',
            'joined_on' => 'nullable|date',
            'weekly_off' => 'nullable|integer|between:0,6',
            'leave_allowance' => 'nullable|integer|min:0|max:366',
            'leave_period' => ['nullable', Rule::in(Worker::LEAVE_PERIODS)],
            'reason' => 'nullable|string|max:255',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:2048|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xlsx',
        ], ['files.max' => '५ वटासम्म, प्रति फाइल २ MB भित्र राख्नुहोस्। / Maximum 5 files, 2 MB each.', 'files.*.max' => '५ वटासम्म, प्रति फाइल २ MB भित्र राख्नुहोस्। / Maximum 5 files, 2 MB each.']);
        unset($data['files']);

        $data['pay_type'] = $daily ? 'daily' : 'monthly';
        // A daily worker's decision is required; a monthly one may still point to one.
        $data['minute_id'] = $data['minute_id'] ?? null;
        $data['leave_period'] = $data['leave_period'] ?? 'month';
        // An empty "day off" box means none; a missing one leaves it as it was.
        if ($request->has('weekly_off')) {
            $data['weekly_off'] = $request->filled('weekly_off') ? (int) $data['weekly_off'] : null;
        } else {
            unset($data['weekly_off']);
        }
        $data['joined_on'] = $data['joined_on'] ?? today()->toDateString();

        return $data;
    }

    protected function storeFiles(Request $request): array
    {
        return collect($request->file('files', []))->take(5)
            ->map(fn ($f) => ['name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/staff', 'public')])->values()->all();
    }

    protected function payrollData(Payroll $p): array
    {
        return [
            'id' => $p->id, 'number' => $p->number, 'state' => $p->state, 'period' => $p->period_label,
            'start' => $p->start_date->toDateString(), 'end' => $p->end_date->toDateString(), 'date' => bs_date($p->date),
            'days' => $p->period_days, 'full' => $p->full_days, 'half' => $p->half_days, 'paidLeave' => $p->paid_leave, 'unpaid' => $p->unpaid_days, 'credited' => $p->credited_days,
            'earned' => $p->earned, 'overtimeHours' => $p->overtime_hours, 'overtimeRate' => $p->overtime_rate, 'overtime' => $p->overtime_amount,
            'allowance' => $p->allowance, 'gross' => $p->gross, 'deduction' => $p->deduction, 'net' => $p->net, 'paid' => $p->paid, 'outstanding' => $p->outstanding,
            'invoice' => $p->invoice?->number, 'invoiceUrl' => $p->invoice && ! $p->invoice->trashed() ? route('accounts.invoices.show', $p->invoice) : null,
            'description' => $p->description, 'reversed' => $p->reversed_on ? bs_date($p->reversed_on) : null, 'reason' => $p->reversal_reason,
        ];
    }

    /** A date off the URL; today when missing, and never in the future. */
    protected function date($value)
    {
        try {
            $date = $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable $e) {
            $date = today();
        }

        return $date->gt(today()) ? today() : $date;
    }
}
