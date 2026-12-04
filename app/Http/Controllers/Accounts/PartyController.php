<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Concerns\ReturnsToList;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PartyCorrection;
use App\Models\Payment;
use App\Models\ProductReturn;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Customers (or students, patients...) and suppliers: who they are, what
 * they still owe or are owed, and the running history of both. The list is
 * the Nepal Connect customer / supplier management page; a customer or
 * supplier already on bills changes only by a correction the owner approves.
 */
class PartyController extends Controller
{
    use GuardsAccounts, ReturnsToList;

    /** Customers come with income, payees with expenses — when switched on. */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $party = $request->route('party');
            $correction = $request->route('correction');
            $type = match (true) {
                $party instanceof Party => $party->type,
                $correction instanceof PartyCorrection => $correction->party?->type ?? 'customer',
                default => $this->pick($request->input('type'), Party::TYPES),
            };
            $this->permissionGroup = $this->moduleFor($type);
            $this->needs($this->moduleFor($type), $type === 'supplier' ? 'expense' : 'income');

            return $next($request);
        });
    }

    /**
     * Customer / supplier management in the Nepal Connect design: figures,
     * "+ add", the records (search, status, CSV, preview), the add / edit
     * popup, corrections waiting for approval, and the change history.
     */
    public function index(Request $request)
    {
        $this->allow('view');

        $type = $this->pick($request->query('type'), Party::TYPES);
        $group = $this->moduleFor($type);
        $user = Auth::user();
        $role = $type === 'supplier' && array_key_exists((string) $request->query('role'), Party::ROLES) ? $request->query('role') : null;
        $parties = Party::ofType($type)->withBalance()->when($role, fn ($q) => $q->where('role', $role))->orderByDesc('id')->get();
        $used =$this->usedIds($parties->modelKeys());
        $allCorrections = PartyCorrection::with(['party:id,name,code,type', 'requester:id,name', 'decider:id,name'])
            ->whereIn('party_id', Party::withTrashed()->ofType($type)->pluck('id'))->latest('id')->get();
        // An approver's own change saved straight away is history, not a request.
        $corrections = $allCorrections->reject(fn ($c) => $c->direct)->values();
        $why = $allCorrections->filter(fn ($c) => $c->audit_log_id)->keyBy('audit_log_id');
        $history = AuditLog::with('user:id,name')->where('subject_type', 'Party')->where('action', 'updated')
            ->whereIn('subject_id', $parties->modelKeys())->latest('id')->limit(300)->get();

        return view('accounts.parties.index', [
            'type' => $type,
            'records' => $parties->map(fn ($p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'role' => $p->role, 'phone' => $p->phone, 'email' => $p->email, 'address' => $p->address,
                'pan' => $p->tax_number, 'note' => $p->note, 'active' => (bool) $p->status, 'credit' => $p->credit_limit,
                'opening' => abs((float) $p->opening_balance), 'direction' => $p->opening_balance < 0 ? 'advance' : 'due',
                'openingDate' => $p->opening_date?->toDateString(), 'openingDue' => $p->opening_due_date?->toDateString(),
                'balance' => $p->balance, 'returnCredit' => max(0, round((float) $p->returned - (float) $p->refunded_later, 2)), 'used' => in_array($p->id, $used, true), 'created' => $p->created_at?->toDateString(), 'bs' => $p->created_at ? bs_date($p->created_at) : '',
                'pending' => $corrections->contains(fn ($c) => $c->party_id === $p->id && $c->status === 'pending'),
                'show' => route('accounts.parties.show', $p), 'update' => route('accounts.parties.update', $p), 'destroy' => route('accounts.parties.destroy', $p),
            ])->values(),
            'corrections' => $corrections->map(fn ($c) => [
                'id' => $c->id, 'party' => $c->party?->name, 'code' => $c->party?->code, 'reason' => $c->reason, 'status' => $c->status,
                'changes' => collect($c->proposed)->filter(fn ($v, $k) => ($c->original[$k] ?? null) != $v)->map(fn ($v, $k) => [$k, $c->original[$k] ?? null, $v])->values(),
                'by' => $c->requester?->name, 'decidedBy' => $c->decider?->name, 'note' => $c->review_note, 'at' => $c->created_at?->toDateString(),
                'approve' => route('accounts.parties.corrections.approve', $c), 'reject' => route('accounts.parties.corrections.reject', $c),
            ])->values(),
            // Each change with why it was made, who asked for it and who approved it.
            'history' => $history->map(fn ($h) => [
                'partyId' => $h->subject_id, 'party' => $parties->firstWhere('id', $h->subject_id)?->name, 'code' => $parties->firstWhere('id', $h->subject_id)?->code,
                'at' => $h->created_at?->toDateTimeString(), 'changes' => $h->changes,
                'reason' => $why->get($h->id)?->reason,
                'by' => $why->get($h->id)?->requester?->name ?? $h->user?->name,
                'approvedBy' => ($c = $why->get($h->id)) && ! $c->direct ? $c->decider?->name : null,
            ])->values(),
            'can' => [
                'create' => $user->can("{$group}:create"), 'edit' => $user->can("{$group}:edit"),
                'delete' => $user->can("{$group}:delete"), 'approve' => $user->can("{$group}:approve"),
            ],
        ]);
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

        $party = Party::create($this->validated($request, null));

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

        if ($request->input('from') === 'list') {
            return $this->toList($party->type, __(':name saved', ['name' => $party->name]));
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
            $entries->push(['date' => $invoice->date, 'kind' => 'invoice', 'model' => $invoice, 'debit' => $invoice->total, 'credit' => 0]);
        }

        foreach ($payments as $payment) {
            $entries->push(['date' => $payment->date, 'kind' => 'payment', 'model' => $payment, 'debit' => 0, 'credit' => $payment->amount]);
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
        $data = collect($this->validated($request, $party))->except('type')->all();

        $inUse = $party->inUse();
        $original = $this->snapshot($party);
        $proposed = collect($data)->only(array_keys($original))->map(fn ($v) => is_bool($v) ? (int) $v : $v)->all() + $original;
        $changed = $proposed != $original;
        $reason = trim((string) $request->input('request_reason')) ?: trim((string) $request->input('correction_reason'));

        // Already on bills: the change waits for approval, unless the one asking may approve.
        if ($inUse && ! Auth::user()->can($this->moduleFor($party->type).':approve')) {
            if ($changed) {
                if ($reason === '') {
                    throw ValidationException::withMessages(['request_reason' => __('Enter a correction-request reason.')]);
                }
                if (PartyCorrection::where('party_id', $party->id)->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['request_reason' => __('This record already has a request waiting for approval.')]);
                }
                PartyCorrection::create(['party_id' => $party->id, 'original' => $original, 'proposed' => $proposed, 'reason' => $reason, 'requested_by' => Auth::id()]);

                return $this->toList($party->type, __('Correction request sent. The details change only after approval.'), 'warning');
            }
        }

        // The approver's own change to a record in use applies at once, but
        // still with its reason, so the change history says why.
        if ($inUse && $changed && $reason === '') {
            throw ValidationException::withMessages(['request_reason' => __('Enter the reason for this change.')]);
        }
        DB::transaction(function () use ($party, $data, $inUse, $changed, $original, $proposed, $reason) {
            $party->update($data);
            if ($inUse && $changed) {
                PartyCorrection::create([
                    'party_id' => $party->id, 'original' => $original, 'proposed' => $proposed, 'reason' => mb_substr($reason, 0, 255),
                    'status' => 'approved', 'direct' => true, 'requested_by' => Auth::id(), 'decided_by' => Auth::id(), 'decided_at' => now(),
                    'audit_log_id' => $this->lastChange($party),
                ]);
            }
        });

        if ($request->input('from') === 'list') {
            return $this->toList($party->type, __(':name saved', ['name' => $party->name]));
        }

        return redirect()->to($this->returnUrl($request, 'accounts.parties.show', $party))->with([
            'alert-type' => 'success',
            'message' => __(':name saved', ['name' => Party::label($party->type)]),
        ]);
    }

    public function destroy(Party $party)
    {
        $this->allow('delete');

        if ($party->inUse()) {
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

    /** A correction asked for on a customer / supplier in use, approved by the owner. */
    public function approveCorrection(Request $request, PartyCorrection $correction)
    {
        $this->allow('approve');
        abort_unless($correction->status === 'pending', 404);
        $party = $correction->party;
        if ($this->snapshot($party) != $correction->original) {
            throw ValidationException::withMessages(['correction' => __('The details changed since this was asked: ask again.')]);
        }
        DB::transaction(function () use ($party, $correction, $request) {
            $party->update($correction->proposed);
            $correction->update(['audit_log_id' => $this->lastChange($party), 'status' => 'approved', 'review_note' => trim((string) $request->input('note')) ?: null, 'decided_by' => Auth::id(), 'decided_at' => now()]);
        });

        return $this->toList($party->type, __('Correction approved and applied.'));
    }

    public function rejectCorrection(Request $request, PartyCorrection $correction)
    {
        $this->allow('approve');
        abort_unless($correction->status === 'pending', 404);
        $correction->update(['status' => 'rejected', 'review_note' => trim((string) $request->input('note')) ?: null, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        return $this->toList($correction->party->type, __('Request rejected. The details are unchanged.'), 'error');
    }

    // ------------------------------------------------------------------

    protected function filtered(Request $request, $type)
    {
        $search = trim((string) $request->query('q'));

        return Party::ofType($type)->withBalance()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('status', 0))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('status', 1))
            ->orderBy('name');
    }

    /** The details a correction can change, as they stand. */
    protected function snapshot(Party $party)
    {
        return collect($party->only(['name', 'role', 'phone', 'email', 'address', 'tax_number', 'credit_limit', 'note', 'status']))
            ->map(fn ($v) => is_bool($v) ? (int) $v : $v)->all();
    }

    /** Which of these parties are on bills, payments or returns, or carry an opening balance. */
    protected function usedIds(array $ids)
    {
        return collect()
            ->merge(Invoice::whereIn('party_id', $ids)->distinct()->pluck('party_id'))
            ->merge(Payment::whereIn('party_id', $ids)->distinct()->pluck('party_id'))
            ->merge(ProductReturn::whereIn('party_id', $ids)->distinct()->pluck('party_id'))
            ->merge(Party::whereIn('id', $ids)->where('opening_balance', '!=', 0)->pluck('id'))
            ->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    protected function toList($type, $message, $kind = 'success')
    {
        return redirect()->route('accounts.parties.index', ['type' => $type])->with(['alert-type' => $kind, 'message' => $message]);
    }

    /** The audit line the party's last save wrote, if it changed anything. */
    protected function lastChange(Party $party)
    {
        return $party->wasChanged()
            ? AuditLog::where('subject_type', 'Party')->where('subject_id', $party->id)->where('action', 'updated')->latest('id')->value('id')
            : null;
    }

    /**
     * The details sent. A new party gets an ID if none was given, and its
     * opening balance (owed, or an advance) with its date; after that the ID
     * and the opening balance stay as they were entered.
     */
    protected function validated(Request $request, ?Party $party = null)
    {
        $type = $party?->type ?? $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(Party::TYPES)],
            'role' => ['nullable', Rule::in(array_keys(Party::ROLES))],
            'name' => 'required|string|max:255',
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'tax_number' => 'nullable|string|max:50',
            'opening_balance' => 'nullable|numeric',
            'opening_direction' => ['nullable', Rule::in(['due', 'advance'])],
            'opening_date' => 'nullable|date',
            'opening_due_date' => 'nullable|date',
            'credit_limit' => 'nullable|numeric|min:0',
            'note' => 'nullable|string',
            'correction_reason' => 'nullable|string|max:255',
        ]);
        $data['name'] = trim($data['name']);

        // The same name and phone is the same customer.
        $phone = trim((string) ($data['phone'] ?? ''));
        $twin = Party::ofType($type)->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])
            ->where(fn ($q) => $phone === '' ? $q->whereNull('phone')->orWhere('phone', '') : $q->where('phone', $phone))
            ->when($party, fn ($q) => $q->whereKeyNot($party->id))->exists();
        if ($twin) {
            throw ValidationException::withMessages(['name' => __('A record with this name and phone already exists.')]);
        }

        if ($party) {
            // The ID and the opening balance stay as they were.
            unset($data['code'], $data['opening_balance'], $data['opening_date'], $data['opening_due_date']);
            if ($party->inUse() && $party->name !== $data['name'] && blank($data['correction_reason'] ?? null) && blank($request->input('request_reason'))) {
                throw ValidationException::withMessages(['correction_reason' => __('Enter the spelling-correction reason.')]);
            }
        } else {
            $code = trim((string) ($data['code'] ?? ''));
            if ($code !== '' && Party::withTrashed()->ofType($type)->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->exists()) {
                throw ValidationException::withMessages(['code' => __('Use a unique ID with letters, numbers, - or _.')]);
            }
            $data['code'] = $code !== '' ? $code : Party::nextCode($type);

            $opening = round((float) ($data['opening_balance'] ?? 0), 2);
            $direction = $data['opening_direction'] ?? null;
            if ($opening < 0) {
                // The older form sent an advance as a negative amount.
                $opening = -$opening;
                $direction ??= 'advance';
            }
            if ($opening > 0 && $request->has('opening_direction') && empty($data['opening_date'])) {
                throw ValidationException::withMessages(['opening_date' => __('Enter the opening balance date.')]);
            }
            if ($opening > 0 && ! empty($data['opening_due_date']) && ! empty($data['opening_date']) && $data['opening_due_date'] < $data['opening_date']) {
                throw ValidationException::withMessages(['opening_due_date' => __('The due date cannot be before the opening date.')]);
            }
            $data['opening_balance'] = ($direction ?? 'due') === 'advance' ? -$opening : $opening;
            if ($opening <= 0) {
                $data['opening_date'] = $data['opening_due_date'] = null;
            }
        }
        unset($data['opening_direction'], $data['correction_reason']);

        // Only customers buy on credit; empty means no limit.
        $data['credit_limit'] = $type === 'customer' && (float) ($data['credit_limit'] ?? 0) > 0 ? $data['credit_limit'] : null;
        $data['role'] = $type === 'supplier' ? ($data['role'] ?? 'supplier') : null;
        $data['status'] = $request->boolean('status');

        return $data;
    }
}
