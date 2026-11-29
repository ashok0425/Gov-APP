<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use App\Models\StaffLeave;
use App\Models\Worker;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Daily labour. The workers are listed once; each day they are marked
 * present, half a day or absent; paying a worker pays every day still owed,
 * as one expense bill, and marks those days paid. The voucher is the sheet
 * the workers sign or thumbprint when they take the money.
 */
class LabourController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'labour';
            $this->needs('labour');

            return $next($request);
        });
    }

    /** One day's attendance to mark, and the (BS) month around it. */
    public function index(Request $request)
    {
        $this->allow('view');

        // One page for everything (Nepal Connect design). Without the minute
        // book there is no day-wise work, so no attendance to mark.
        $dayWork = Worker::dayWorkAllowed();
        $date = $this->date($request->query('date'));
        $month = Bs::startOfMonth($date);
        $monthEnd = Bs::endOfMonth($date);

        $marks = Attendance::with('entry')->whereDate('date', $date)->get()->keyBy('worker_id');
        // Monthly staff are paid by the month, not by the days marked.
        $workers = Worker::daily()->where(fn ($q) => $q->active()->orWhereIn('id', $marks->keys()))->orderBy('name')->get();

        // The month sheet: worker id => day of the BS month => attendance.
        $sheet = Attendance::with('entry')
            // whereDate, not whereBetween: a stored "Y-m-d 00:00:00" sorts after
            // the bare last day and would drop it from the sheet.
            ->whereDate('date', '>=', $month->toDateString())->whereDate('date', '<=', $monthEnd->toDateString())
            ->get()
            ->groupBy('worker_id')
            ->map(fn ($days) => $days->keyBy(fn ($day) => (int) $month->diffInDays($day->date->copy()->startOfDay()) + 1));

        // Who is on leave that day (not marked), and leave across the month sheet.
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
            'sheetWorkers' => Worker::daily()->where(fn ($q) => $q->whereIn('id', $sheet->keys())->orWhere('status', 1))->orderBy('name')->get(),
            'marks' => $marks,
            'sheet' => $sheet,
            'unpaid' => Worker::unpaidTotals(),
            'dayWork' => $dayWork,
            'staff' => Worker::with('minute')->orderByDesc('status')->orderBy('name')->get(),
            'monthDays' => (int) Bs::startOfMonth(today())->diffInDays(Bs::endOfMonth(today())->startOfDay()) + 1,
            'decisions' => \App\Models\Office::uses('minutes')
                ? \App\Models\Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date', 'summary'])
                    ->map(fn ($m) => ['id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'summary' => $m->summary,
                        'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : null])->values()
                : null,
        ]);
    }

    /** Saves a day's marks. Days already paid stay as they are. */
    public function mark(Request $request)
    {
        $this->allow('create');
        abort_unless(Worker::dayWorkAllowed(), 403, __('Day-wise work needs the minute book.'));

        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'marks' => 'required|array',
            'marks.*' => ['required', Rule::in(['0', '0.5', '1'])],
        ]);

        $workers = Worker::whereIn('id', array_keys($data['marks']))->get()->keyBy('id');
        $date = Carbon::parse($data['date'])->toDateString();
        $onLeave = StaffLeave::overlapping($date, $date)->pluck('worker_id')->flip();
        $locked = 0;

        DB::transaction(function () use ($data, $workers, $date, $onLeave, &$locked) {
            foreach ($data['marks'] as $workerId => $days) {
                $worker = $workers->get($workerId);
                // Monthly staff aren't marked; staff on leave that day stay on leave.
                if (! $worker || $worker->isMonthly() || $onLeave->has($worker->id)) {
                    continue;
                }

                $existing = Attendance::with('entry')->where('worker_id', $worker->id)->whereDate('date', $date)->first();

                if ($existing?->is_paid) {
                    $locked += (float) $days !== $existing->days ? 1 : 0;
                    continue;
                }

                if ((float) $days === 0.0) {
                    $existing?->delete();
                    continue;
                }

                if ($existing) {
                    $existing->update(['days' => $days]);
                } else {
                    Attendance::create([
                        'worker_id' => $worker->id,
                        'date' => $date,
                        'days' => $days,
                        'rate' => $worker->rate,
                        'work' => $worker->work,
                    ]);
                }
            }
        });

        return redirect()->route('accounts.labour.index', ['date' => $date])->with([
            'alert-type' => $locked ? 'warning' : 'success',
            'message' => $locked
                ? __('Attendance saved. :count paid days were left as they were.', ['count' => $locked])
                : __('Attendance saved'),
        ]);
    }

    public function workers()
    {
        $this->allow('view');

        return view('accounts.labour.workers', [
            'workers' => Worker::with('minute')->orderByDesc('status')->orderBy('name')->get(),
            'dayWork' => Worker::dayWorkAllowed(),
            // Days in this BS month: a monthly salary's worth a day.
            'monthDays' => (int) Bs::startOfMonth(today())->diffInDays(Bs::endOfMonth(today())->startOfDay()) + 1,
            'unpaid' => Worker::unpaidTotals(),
        ]);
    }

    public function storeWorker(Request $request)
    {
        $this->allow('create');

        Worker::create($this->validatedWorker($request) + ['status' => 1]);

        return back()->with(['alert-type' => 'success', 'message' => __('Staff added')]);
    }

    /** A new rate counts from the next day marked; days already marked keep theirs. */
    public function updateWorker(Request $request, Worker $worker)
    {
        $this->allow('edit');

        $worker->update($this->validatedWorker($request) + ['status' => $request->boolean('status')]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /**
     * Pays everything the worker is still owed, as one salary bill: every
     * unpaid day for daily staff, every unpaid month for monthly staff.
     */
    public function pay(Request $request, Worker $worker)
    {
        $this->allow('create');

        $data = $request->validate(['minute_id' => ['nullable', $this->ours('minutes')]]);

        if (! $worker->payOwed($data['minute_id'] ?? null)) {
            return back()->with(['alert-type' => 'info', 'message' => __('Nothing owed to :name.', ['name' => $worker->name])]);
        }

        return back()->with(['alert-type' => 'success', 'message' => $worker->isMonthly()
            ? __('Salary paid to :name', ['name' => $worker->name])
            : __('Wage paid to :name', ['name' => $worker->name])]);
    }

    /** Leave taken: the form to record it, and everyone's leave this BS year. */
    public function leaves(Request $request)
    {
        $this->allow('view');

        $workers = Worker::orderByDesc('status')->orderBy('name')->get();

        return view('accounts.labour.leaves', [
            'workers' => $workers,
            'leaves' => StaffLeave::with('worker', 'entry')
                ->when($request->filled('worker'), fn ($q) => $q->where('worker_id', $request->integer('worker')))
                ->orderByDesc('from_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'year' => \App\Support\Bs::format(today(), 'Y'),
        ]);
    }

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

        $clash = StaffLeave::where('worker_id', $data['worker_id'])->overlapping($from, $to)->exists();
        if ($clash) {
            return back()->withInput()->withErrors(['from_date' => __('Already on leave on some of these days.')]);
        }

        // Daily staff: a day already marked worked can't also be leave.
        $marked = Attendance::where('worker_id', $data['worker_id'])
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->exists();
        if ($marked) {
            return back()->withInput()->withErrors(['from_date' => __('Attendance is already marked on some of these days.')]);
        }

        // The weekly day off is never leave.
        $worker = Worker::findOrFail($data['worker_id']);
        $days = StaffLeave::countDays($worker, $from, $to);
        if ($days === 0) {
            return back()->withInput()->withErrors(['from_date' => __(':name is off on :day anyway.', ['name' => $worker->name, 'day' => $worker->weekly_off_name])]);
        }

        StaffLeave::create([
            'worker_id' => $data['worker_id'],
            'from_date' => $from,
            'to_date' => $to,
            'days' => $half ? 0.5 : $days,
            'paid' => (bool) $data['paid'],
            'reason' => $data['reason'] ?? null,
            'created_by' => Auth::id(),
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

        if ($worker->attendances()->exists() || $worker->entries()->exists() || $worker->leaves()->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __(':name has attendance, pay or leave on record. Switch them off instead.', ['name' => $worker->name])]);
        }

        $worker->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /** Leave already paid for (or in a salary month already paid) stays. */
    public function destroyLeave(StaffLeave $leave)
    {
        $this->allow('delete');

        $paidMonth = $leave->worker?->isMonthly() && $leave->worker->entries()
            ->whereIn('bs_month', [\App\Support\Bs::format($leave->from_date, 'Y-m'), \App\Support\Bs::format($leave->to_date, 'Y-m')])->exists();

        if ($leave->labour_entry_id || $paidMonth) {
            return back()->with(['alert-type' => 'warning', 'message' => __('This leave is already in a salary paid, so it stays.')]);
        }

        $leave->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /** Every wage paid, newest first. */
    public function payroll()
    {
        $this->allow('view');

        return view('accounts.labour.payroll', [
            'entries' => LabourEntry::with(['minute', 'invoice'])->whereNotNull('invoice_id')
                ->orderByDesc('date')->orderByDesc('id')->paginate(30),
        ]);
    }

    /**
     * The sheet to sign. "due": what each worker is owed now, to sign as
     * they are paid; otherwise the wages already paid.
     */
    public function voucher(Request $request)
    {
        $this->allow('view');

        if ($request->query('status') === 'due') {
            $rows = Attendance::unpaid()->with('worker')->orderBy('date')->get()
                ->groupBy('worker_id')
                ->map(function ($days) {
                    $worker = $days->first()->worker;
                    $count = $days->sum('days');
                    $amount = round($days->sum(fn ($day) => $day->amount), 2);

                    return (object) [
                        'date' => $days->last()->date,
                        'worker' => $worker->name,
                        'work' => trim(($worker->work ?: __('Daily labour')).' · '.bs_date($days->first()->date).' – '.bs_date($days->last()->date)),
                        'rate' => $count > 0 ? round($amount / $count, 2) : 0,
                        'days' => $count,
                        'amount' => $amount,
                    ];
                })
                ->values();

            foreach (Worker::active()->monthly()->get() as $worker) {
                $months = $worker->unpaidMonths();
                if ($months->isNotEmpty()) {
                    $rows->push((object) [
                        'date' => today(),
                        'worker' => $worker->name,
                        'work' => trim(($worker->work ?: __('Monthly salary')).' · '.$months->pluck('label')->implode(', ')),
                        'rate' => $worker->rate,
                        'days' => $months->sum('days'),
                        'amount' => round($months->sum('amount'), 2),
                    ]);
                }
            }

            $rows = $rows->sortBy('worker')->values();
        } else {
            $rows = LabourEntry::whereNotNull('invoice_id')->orderByDesc('date')->orderByDesc('id')->get();
        }

        return view('accounts.labour.voucher', [
            'entries' => $rows,
            'settings' => InvoiceSetting::current(),
        ]);
    }

    protected function validatedWorker(Request $request)
    {
        $dayWork = Worker::dayWorkAllowed();
        $daily = $request->input('pay_type', $dayWork ? 'daily' : 'monthly') === 'daily';

        if ($daily && ! $dayWork) {
            throw \Illuminate\Validation\ValidationException::withMessages([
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
            'rate' => 'required|numeric|min:0',
            'joined_on' => 'nullable|date',
            'weekly_off' => 'nullable|integer|between:0,6',
            'leave_allowance' => 'nullable|integer|min:0|max:366',
            'leave_period' => ['nullable', Rule::in(Worker::LEAVE_PERIODS)],
        ]);

        $data['pay_type'] = $daily ? 'daily' : 'monthly';
        $data['minute_id'] = $daily ? $data['minute_id'] : null;
        $data['leave_period'] = $data['leave_period'] ?? 'month';
        // An empty "day off" box means none; a missing one leaves it as it was.
        if ($request->has('weekly_off')) {
            $data['weekly_off'] = $request->filled('weekly_off') ? (int) $data['weekly_off'] : null;
        }
        if ($data['pay_type'] === 'monthly') {
            $data['joined_on'] = $data['joined_on'] ?? today()->toDateString();
        }

        return $data;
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
