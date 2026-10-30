<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Labour attendance: who worked, on what, for how many days at what rate.
 * Paying a row puts the wage in the books as an expense bill; the voucher
 * is the sheet workers sign or thumbprint for the audit.
 */
class LabourController extends Controller
{
    use GuardsAccounts;

    public const STATUSES = ['', 'due', 'paid'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->needs('labour');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $status = $this->pick($request->query('status'), self::STATUSES);
        $entries = $this->filtered($status)->with(['minute', 'invoice'])->paginate(30)->withQueryString();

        return view('accounts.labour.index', [
            'entries' => $entries,
            'status' => $status,
            'totals' => [
                'due' => (float) LabourEntry::whereNull('invoice_id')->sum('amount'),
                'paid' => (float) LabourEntry::whereNotNull('invoice_id')->sum('amount'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'date' => 'required|date',
            'worker' => 'required|string|max:255',
            'work' => 'required|string|max:255',
            'rate' => 'required|numeric|min:0',
            'days' => 'required|numeric|min:0.5|max:366',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]);

        LabourEntry::create($data + [
            'amount' => round($data['rate'] * $data['days'], 2),
            'created_by' => Auth::id(),
        ]);

        return back()->with(['alert-type' => 'success', 'message' => __('Attendance saved')]);
    }

    /** Pays the wage: an expense bill for it, paid in cash. */
    public function pay(LabourEntry $entry)
    {
        $this->allow('create');

        if ($entry->is_paid) {
            return back()->with(['alert-type' => 'info', 'message' => __('Already paid.')]);
        }

        DB::transaction(function () use ($entry) {
            $invoice = Invoice::record('expense', [
                'minute_id' => $entry->minute_id,
                'note' => __('Wages').': '.$entry->worker,
            ], [[__('Wages').' — '.$entry->worker.': '.$entry->work, $entry->days, $entry->rate]], $entry->amount);

            $entry->update(['invoice_id' => $invoice->id]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Wage paid to :name', ['name' => $entry->worker])]);
    }

    /** The sheet to sign: the rows on the list as filtered. */
    public function voucher(Request $request)
    {
        $this->allow('view');

        $status = $this->pick($request->query('status'), self::STATUSES);

        return view('accounts.labour.voucher', [
            'entries' => $this->filtered($status)->get(),
            'settings' => InvoiceSetting::current(),
        ]);
    }

    public function destroy(LabourEntry $entry)
    {
        $this->allow('delete');

        // A paid wage is in the books; it goes by deleting its bill.
        if ($entry->is_paid) {
            return back()->with(['alert-type' => 'error', 'message' => __('This wage is paid. Delete its bill first.')]);
        }

        $entry->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    protected function filtered($status)
    {
        return LabourEntry::query()
            ->when($status === 'due', fn ($q) => $q->whereNull('invoice_id'))
            ->when($status === 'paid', fn ($q) => $q->whereNotNull('invoice_id'))
            ->orderByDesc('date')->orderByDesc('id');
    }
}
