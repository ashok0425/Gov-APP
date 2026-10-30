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

        return view('accounts.dues.index', [
            'members' => $members,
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
