<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Concerns\ReturnsToList;
use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\Payment;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Customers (or students, patients...) and suppliers: who they are, what
 * they still owe or are owed, and the running history of both.
 */
class PartyController extends Controller
{
    use GuardsAccounts, ReturnsToList;

    /** Customers come with income, payees with expenses — when switched on. */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $party = $request->route('party');
            $type = $party instanceof Party ? $party->type : $this->pick($request->input('type'), Party::TYPES);
            $this->permissionGroup = $this->moduleFor($type);
            $this->needs($this->moduleFor($type), $type === 'supplier' ? 'expense' : 'income');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->query('type'), Party::TYPES);
        $parties = $this->filtered($request, $type)->paginate(25)->withQueryString();

        // The headline: everything outstanding on this side, not just this page.
        $all = $this->filtered($request, $type)->get();
        $totals = [
            'count' => $all->count(),
            'outstanding' => $all->sum(fn ($party) => max(0, $party->balance)),
            'advance' => $all->sum(fn ($party) => max(0, -$party->balance)),
            'with_due' => $all->filter(fn ($party) => $party->balance > 0)->count(),
        ];

        return view('accounts.parties.index', compact('type', 'parties', 'totals'));
    }

    public function export(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->query('type'), Party::TYPES);
        $parties = $this->filtered($request, $type)->get();

        $rows = $parties->map(fn ($party) => [
            $party->code, $party->name, $party->role_label, $party->phone, $party->email, $party->address, $party->tax_number,
            (float) $party->opening_balance, (float) $party->billed, (float) $party->settled, (float) $party->balance,
        ]);

        return (new SimpleXlsx)
            ->sheet(Party::label($type, true), [
                __('Code'), __('Name'), __('Role'), __('Phone'), __('Email'), __('Address'), __('PAN / VAT'),
                __('Opening balance'), __('Billed'), __($type === 'supplier' ? 'Paid' : 'Received'), __('Balance due'),
            ], $rows, [
                __('Total'), '', '', '', '', '', '',
                (float) $parties->sum('opening_balance'), (float) $parties->sum('billed'),
                (float) $parties->sum('settled'), (float) $parties->sum('balance'),
            ])
            ->download(str(Party::label($type, true))->slug().'-'.bs_date(now()).'.xlsx');
    }

    public function create(Request $request)
    {
        $this->allow('create');

        $party = new Party(['type' => $this->pick($request->query('type'), Party::TYPES), 'status' => true]);

        return view('accounts.parties.form', compact('party'));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $party = Party::create($this->validated($request));

        // From the "Add" popup on another form: hand the new party back to
        // be picked there, without leaving the page.
        if ($request->expectsJson()) {
            return response()->json([
                'id' => $party->id,
                'name' => $party->name,
                'label' => $party->name.($party->code ? ' ('.$party->code.')' : '').($party->phone ? ' - '.$party->phone : ''),
                'type' => $party->type,
            ], 201);
        }

        return redirect()->route('accounts.parties.show', $party)->with([
            'alert-type' => 'success',
            'message' => __(':name saved', ['name' => Party::label($party->type)]),
        ]);
    }

    /** The party's ledger: opening balance, invoices and payments, in date order. */
    public function show(Party $party)
    {
        $this->allow('view');

        $invoices = $party->invoices()->orderBy('date')->orderBy('id')->get();
        $payments = $party->payments()->with('invoice')->orderBy('date')->orderBy('id')->get();

        $entries = collect();

        foreach ($invoices as $invoice) {
            $entries->push([
                'date' => $invoice->date,
                'kind' => 'invoice',
                'model' => $invoice,
                'debit' => $invoice->total,
                'credit' => 0,
            ]);
        }

        foreach ($payments as $payment) {
            $entries->push([
                'date' => $payment->date,
                'kind' => 'payment',
                'model' => $payment,
                'debit' => 0,
                'credit' => $payment->amount,
            ]);
        }

        // Same day: the invoice before the money paid against it.
        $entries = $entries->sortBy([
            fn ($a, $b) => $a['date'] <=> $b['date'],
            fn ($a, $b) => ($a['kind'] === 'payment') <=> ($b['kind'] === 'payment'),
        ])->values();

        $running = $party->opening_balance;
        $entries = $entries->map(function ($entry) use (&$running) {
            $running += $entry['debit'] - $entry['credit'];
            $entry['balance'] = round($running, 2);

            return $entry;
        });

        $summary = [
            'billed' => $invoices->sum('total'),
            'settled' => $payments->sum('amount'),
            'balance' => round($running, 2),
            'open_invoices' => $invoices->filter(fn ($invoice) => $invoice->due > 0),
        ];

        return view('accounts.parties.show', compact('party', 'entries', 'summary'));
    }

    public function edit(Party $party)
    {
        $this->allow('edit');

        return view('accounts.parties.form', compact('party'));
    }

    public function update(Request $request, Party $party)
    {
        $this->allow('edit');

        // A party's side never changes; its invoices are already filed by it.
        $party->update(collect($this->validated($request))->except('type')->all());

        return redirect()->to($this->returnUrl($request, 'accounts.parties.show', $party))->with([
            'alert-type' => 'success',
            'message' => __(':name saved', ['name' => Party::label($party->type)]),
        ]);
    }

    public function destroy(Party $party)
    {
        $this->allow('delete');

        if ($party->invoices()->exists() || Payment::where('party_id', $party->id)->exists()) {
            return back()->with([
                'alert-type' => 'error',
                'message' => __('This record has invoices or payments. Mark it inactive instead.'),
            ]);
        }

        $party->delete();

        return redirect()->route('accounts.parties.index', ['type' => $party->type])->with([
            'alert-type' => 'success',
            'message' => __('Deleted'),
        ]);
    }

    protected function filtered(Request $request, $type)
    {
        $search = trim((string) $request->query('q'));

        $query = Party::ofType($type)->withBalance()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($type === 'supplier' && array_key_exists((string) $request->query('role'), Party::ROLES),
                fn ($q) => $q->where('role', $request->query('role')))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('status', 0))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('status', 1))
            ->orderBy('name');

        // Balance is computed, so "who owes" is filtered on the same sums.
        $balance = '(parties.opening_balance'
            .' + (SELECT COALESCE(SUM(total), 0) FROM invoices WHERE invoices.party_id = parties.id)'
            .' - (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payments.party_id = parties.id))';

        return match ($request->query('due')) {
            'due' => $query->whereRaw("{$balance} > 0"),
            'clear' => $query->whereRaw("{$balance} <= 0"),
            default => $query,
        };
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(Party::TYPES)],
            'role' => ['nullable', Rule::in(array_keys(Party::ROLES))],
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'tax_number' => 'nullable|string|max:50',
            'opening_balance' => 'nullable|numeric',
            'credit_limit' => 'nullable|numeric|min:0',
            'note' => 'nullable|string',
        ]);

        $data['opening_balance'] = $data['opening_balance'] ?? 0;
        // Only customers buy on credit; empty means no limit.
        $data['credit_limit'] = $data['type'] === 'customer' && (float) ($data['credit_limit'] ?? 0) > 0 ? $data['credit_limit'] : null;
        $data['role'] = $data['type'] === 'supplier' ? ($data['role'] ?? 'supplier') : null;
        $data['status'] = $request->boolean('status');

        return $data;
    }
}
