<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Member dues, the quick way: type a member and what they owe, and press
 * "Received" when they pay. Underneath, a due is an income bill to the
 * member (a customer), so it shows in income and the member's ledger too.
 */
class DueController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'dues';
            $this->needs('member_dues');

            return $next($request);
        });
    }

    public function index()
    {
        $this->allow('view');

        $members = Party::ofType('customer')->withBalance()->orderBy('name')->get()
            ->filter(fn ($party) => $party->balance > 0)
            ->values();

        // Each member's dues with nothing received yet: those can still be
        // changed or taken back.
        $open = Invoice::ofType('income')->whereIn('party_id', $members->modelKeys())
            ->where('paid', '<=', 0)->with('lines')->orderBy('date')->get()->groupBy('party_id');

        return view('accounts.dues.index', [
            'members' => $members,
            'open' => $open,
            'names' => Party::ofType('customer')->active()->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]);

        DB::transaction(function () use ($data) {
            $member = Party::firstOrCreate(
                ['type' => 'customer', 'name' => trim($data['name'])],
                ['status' => 1]
            );

            Invoice::record('income', [
                'party_id' => $member->id,
                'minute_id' => $data['minute_id'] ?? null,
            ], [[trim($data['description'] ?? '') ?: __('Membership dues'), 1, $data['amount']]]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Due added')]);
    }

    /** A due nothing was received on yet: a new amount or what it is for. */
    public function update(Request $request, Invoice $invoice)
    {
        $this->allow('edit');
        $this->changeable($invoice);

        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($invoice, $data) {
            $line = $invoice->lines()->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            $line->update([
                'description' => trim($data['description'] ?? '') ?: __('Membership dues'),
                'quantity' => 1, 'rate' => $amount, 'amount' => $amount,
            ]);
            $invoice->update(['subtotal' => $amount, 'discount' => 0, 'tax_percent' => 0, 'tax_amount' => 0, 'total' => $amount]);
            $invoice->refreshPaid();
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Due updated')]);
    }

    /** Takes back a due nothing was received on. */
    public function destroy(Invoice $invoice)
    {
        $this->allow('delete');
        $this->changeable($invoice);

        $invoice->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Due removed')]);
    }

    /** Only a member's one-line due with nothing received on it changes here. */
    protected function changeable(Invoice $invoice)
    {
        abort_unless($invoice->type === 'income' && $invoice->party?->type === 'customer', 404);
        abort_if($invoice->paid > 0, 422, __('Money was already received on this due.'));
        abort_unless($invoice->lines()->count() === 1, 422, __('Change this bill from the Sales screen.'));
    }

    /** Everything the member owes, received in cash now, oldest bill first. */
    public function receive(Party $party)
    {
        $this->allow('create');

        abort_unless($party->type === 'customer', 404);

        DB::transaction(function () use ($party) {
            $open = $party->invoices()->whereColumn('paid', '<', 'total')
                ->orderBy('date')->orderBy('id')->lockForUpdate()->get();

            foreach ($open as $invoice) {
                $invoice->payments()->create([
                    'type' => 'income',
                    'party_id' => $party->id,
                    'date' => today(),
                    'amount' => $invoice->due,
                    'method' => 'cash',
                    'created_by' => Auth::id(),
                ]);
                $invoice->refreshPaid();
            }
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Received from :name', ['name' => $party->name])]);
    }
}
