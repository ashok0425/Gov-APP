<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use App\Models\Worker;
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

    /** One day's attendance to mark, and the month around it. */
    public function index(Request $request)
    {
        $this->allow('view');

        $date = $this->date($request->query('date'));
        $month = $date->copy()->startOfMonth();

        $marks = Attendance::with('entry')->whereDate('date', $date)->get()->keyBy('worker_id');
        $workers = Worker::where(fn ($q) => $q->active()->orWhereIn('id', $marks->keys()))->orderBy('name')->get();

        // The month sheet: worker id => day of month => attendance.
        $sheet = Attendance::with('entry')
            ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->get()
            ->groupBy('worker_id')
            ->map(fn ($days) => $days->keyBy(fn ($day) => $day->date->day));

        return view('accounts.labour.index', [
            'date' => $date,
            'month' => $month,
            'workers' => $workers,
            'sheetWorkers' => Worker::whereIn('id', $sheet->keys())->orWhere('status', 1)->orderBy('name')->get(),
            'marks' => $marks,
            'sheet' => $sheet,
            'unpaid' => Worker::unpaidTotals(),
        ]);
    }

    /** Saves a day's marks. Days already paid stay as they are. */
    public function mark(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'marks' => 'required|array',
            'marks.*' => ['required', Rule::in(['0', '0.5', '1'])],
        ]);

        $workers = Worker::whereIn('id', array_keys($data['marks']))->get()->keyBy('id');
        $date = Carbon::parse($data['date'])->toDateString();
        $locked = 0;

        DB::transaction(function () use ($data, $workers, $date, &$locked) {
            foreach ($data['marks'] as $workerId => $days) {
                $worker = $workers->get($workerId);
                if (! $worker) {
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
            'workers' => Worker::orderByDesc('status')->orderBy('name')->get(),
            'unpaid' => Worker::unpaidTotals(),
        ]);
    }

    public function storeWorker(Request $request)
    {
        $this->allow('create');

        Worker::create($this->validatedWorker($request) + ['status' => 1]);

        return back()->with(['alert-type' => 'success', 'message' => __('Worker added')]);
    }

    /** A new rate counts from the next day marked; days already marked keep theirs. */
    public function updateWorker(Request $request, Worker $worker)
    {
        $this->allow('edit');

        $worker->update($this->validatedWorker($request) + ['status' => $request->boolean('status')]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Pays every day the worker is still owed, as one expense bill. */
    public function pay(Request $request, Worker $worker)
    {
        $this->allow('create');

        $data = $request->validate(['minute_id' => ['nullable', $this->ours('minutes')]]);
        $days = Attendance::unpaid()->where('worker_id', $worker->id)->orderBy('date')->get();

        if ($days->isEmpty()) {
            return back()->with(['alert-type' => 'info', 'message' => __('Nothing owed to :name.', ['name' => $worker->name])]);
        }

        DB::transaction(function () use ($worker, $days, $data) {
            $total = round($days->sum(fn ($day) => $day->amount), 2);
            $count = $days->sum('days');
            $span = $days->first()->date->format('Y-m-d').($days->count() > 1 ? ' – '.$days->last()->date->format('Y-m-d') : '');

            // One bill line per rate, should the rate have changed in between.
            $lines = $days->groupBy(fn ($day) => (string) $day->rate)->map(fn ($group, $rate) => [
                __('Wages').' — '.$worker->name.' ('.$span.')', $group->sum('days'), (float) $rate,
            ])->values()->all();

            $invoice = Invoice::record('expense', [
                'minute_id' => $data['minute_id'] ?? null,
                'note' => __('Wages').': '.$worker->name,
            ], $lines, $total);

            $entry = LabourEntry::create([
                'worker_id' => $worker->id,
                'date' => today(),
                'worker' => $worker->name,
                'work' => trim(($worker->work ?: __('Daily labour')).' · '.$span),
                'rate' => $count > 0 ? round($total / $count, 2) : 0,
                'days' => $count,
                'amount' => $total,
                'minute_id' => $data['minute_id'] ?? null,
                'invoice_id' => $invoice->id,
                'created_by' => Auth::id(),
            ]);

            Attendance::whereIn('id', $days->modelKeys())->update(['labour_entry_id' => $entry->id]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Wage paid to :name', ['name' => $worker->name])]);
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
                        'work' => trim(($worker->work ?: __('Daily labour')).' · '.$days->first()->date->format('Y-m-d').' – '.$days->last()->date->format('Y-m-d')),
                        'rate' => $count > 0 ? round($amount / $count, 2) : 0,
                        'days' => $count,
                        'amount' => $amount,
                    ];
                })
                ->sortBy('worker')->values();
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
        return $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'work' => 'nullable|string|max:255',
            'rate' => 'required|numeric|min:0',
        ]);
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
