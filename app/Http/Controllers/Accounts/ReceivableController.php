<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Payment;
use App\Models\PaymentDraft;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Receivables (लिन बाँकी) and payables (तिर्न बाँकी) in the Nepal Connect
 * design: what is still owed on each bill, and the collections and payments
 * that settle it — recorded in three steps (party and bill, amount and
 * account, details and document), kept as drafts or posted, and taken back
 * only by a reversal with its reason. Posted on the day itself (an earlier
 * date only as a draft), into the cash box or bank account it reached; the
 * decision or agreement behind it can be named; each has its receipt and its
 * change history.
 */
class ReceivableController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'receivables';
            $this->needs('receivables');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        [$side, $type] = $this->side($request);
        $user = Auth::user();

        $invoices = Invoice::ofType($type)->with('party:id,name,code')
            ->when($type === 'income', fn ($q) => $q->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', 'other')))
            ->where(fn ($q) => $q->whereColumn('paid', '<', 'total')->orWhere('date', '>=', today()->subYear()))
            ->orderBy('date')->orderBy('id')->limit(2000)->get();

        $payments = Payment::withTrashed()->ofType($type)->with(['party:id,name,code', 'invoice:id,number,total', 'moneyAccount', 'creator:id,name', 'reverser:id,name', 'minute:id,number,title', 'agreement:id,title,reference'])
            ->latest('date')->latest('id')->limit(2000)->get();
        // What was received on the bill before each one: the receipt shows the bill before and after.
        $before = [];
        foreach ($payments->sortBy(fn ($p) => [$p->date?->toDateString(), $p->id]) as $p) {
            $key = $p->invoice_id ?: 'p'.$p->id;
            $p->setAttribute('earlier', $before[$key] ?? 0.0);
            if (! $p->trashed()) {
                $before[$key] = ($before[$key] ?? 0) + $p->amount;
            }
        }
        $history = AuditLog::with('user:id,name')->where('subject_type', 'Payment')->whereIn('subject_id', $payments->pluck('id'))
            ->latest('created_at')->latest('id')->get();
        $drafts = PaymentDraft::where('type', $type)->with(['party:id,name,code', 'invoice:id,number', 'creator:id,name', 'canceller:id,name'])->latest('id')->get();

        return view('accounts.receivables.index', [
            'side' => $side,
            'type' => $type,
            'invoices' => $invoices->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'billNo' => $i->bill_number, 'party' => $i->party_id, 'partyName' => $i->party?->name,
                'date' => $i->date->toDateString(), 'bs' => bs_date($i->date), 'dueDate' => $i->due_date?->toDateString(), 'dueBs' => $i->due_date ? bs_date($i->due_date) : null,
                'total' => $i->total, 'paid' => $i->paid, 'due' => $i->due, 'overdue' => $i->is_overdue, 'show' => route('accounts.invoices.show', $i),
                'partyCode' => $i->party?->code,
            ])->values(),
            'records' => $payments->map(fn ($p) => [
                'id' => $p->id, 'number' => $p->number ?: '#'.$p->id, 'date' => $p->date?->toDateString(), 'bs' => $p->date ? bs_date($p->date) : '',
                'party' => $p->party?->name, 'partyId' => $p->party_id, 'invoice' => $p->invoice?->number, 'invoiceId' => $p->invoice_id, 'amount' => $p->amount, 'method' => $p->method,
                'account' => $p->moneyAccount?->label ?? ($p->method === 'cash' ? __('Cash in hand') : null), 'accountDetails' => $p->moneyAccount?->details,
                'billTotal' => $p->invoice?->total, 'earlier' => round($p->earlier, 2),
                'minute' => $p->minute?->label, 'agreement' => $p->agreement ? trim(($p->agreement->reference ? $p->agreement->reference.' · ' : '').$p->agreement->title) : null, 'refNote' => $p->reference_note,
                'createdAt' => $p->created_at?->format('Y-m-d H:i'),
                'history' => $history->where('subject_id', $p->id)->map(fn ($l) => ['action' => $l->action, 'by' => $l->user?->name, 'at' => $l->created_at?->format('Y-m-d H:i'), 'changes' => $l->changes])->values(),
                'reference' => $p->reference, 'note' => $p->note, 'status' => $p->trashed() ? 'reversed' : 'posted', 'by' => $p->creator?->name,
                'reversedAt' => $p->reversed_at?->toDateTimeString(), 'reason' => $p->reversal_reason, 'reversedBy' => $p->reverser?->name,
                'file' => $p->attachment ? ['name' => $p->attachment_name, 'url' => asset('storage/'.$p->attachment)] : null,
                'reverse' => $p->trashed() ? null : route('accounts.receivables.reverse', $p),
            ])->concat($drafts->map(fn ($d) => [
                'id' => 'd'.$d->id, 'draftId' => $d->id, 'number' => __('Draft').' #'.$d->id, 'date' => $d->date?->toDateString(), 'bs' => $d->date ? bs_date($d->date) : '',
                'party' => $d->party?->name, 'partyId' => $d->party_id, 'invoice' => $d->invoice?->number, 'invoiceId' => $d->invoice_id, 'amount' => $d->amount, 'method' => $d->method, 'moneyAccount' => $d->money_account_id,
                'minuteId' => $d->minute_id, 'agreementId' => $d->agreement_id, 'refNote' => $d->reference_note, 'createdAt' => $d->created_at?->format('Y-m-d H:i'), 'history' => [],
                'reference' => $d->reference, 'note' => $d->note, 'status' => $d->cancelled_at ? 'cancelled' : 'draft', 'by' => $d->creator?->name,
                'reason' => $d->cancel_reason, 'cancelledAt' => $d->cancelled_at?->format('Y-m-d H:i'), 'cancelledBy' => $d->canceller?->name,
                'file' => $d->attachment ? ['name' => $d->attachment_name, 'url' => asset('storage/'.$d->attachment)] : null,
                'destroy' => $d->cancelled_at ? null : route('accounts.receivables.drafts.destroy', $d),
            ]))->values(),
            'parties' => Party::ofType($type === 'expense' ? 'supplier' : 'customer')->orderBy('name')->get(['id', 'name', 'code']),
            'moneyAccounts' => MoneyAccount::active()->orderBy('kind')->orderBy('name')->get()->map(fn ($a) => [
                'id' => $a->id, 'label' => $a->label, 'kind' => $a->kind, 'complete' => $a->complete, 'details' => $a->details, 'holder' => $a->holder,
            ]),
            'decisions' => Office::uses('minutes') ? Minute::options()->map(fn ($m) => ['id' => $m->id, 'label' => $m->label])->values() : [],
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])
                ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title)])->values() : [],
            'cheques' => Office::uses('cash_bank') ? CashController::pendingCheques($type) : [],
            'cashUrl' => Office::uses('cash_bank') && $user->can('cash:view') ? route('accounts.cash.index') : null,
            'saved' => $request->integer('saved') ?: null,
            'nextNumber' => Payment::nextNumber($type),
            'can' => [
                'post' => $user->can("{$type}:create"),
                'reverse' => $user->can("{$type}:delete"),
            ],
        ]);
    }

    /** A collection (or payment) against one bill: posted, or kept as a draft. */
    public function store(Request $request)
    {
        [$side, $type] = $this->side($request);
        $this->needs($type);
        $this->allow('create', $type);

        $draft = $request->boolean('draft');
        $data = $request->validate([
            'invoice_id' => [$draft ? 'nullable' : 'required', $this->ours('invoices')->where('type', $type)],
            // Posted on the day itself, as the reference (NCEntryDate.requireToday); a draft may keep another date.
            'date' => $draft ? ['nullable', 'date'] : ['required', 'date', 'after_or_equal:today', 'before_or_equal:today'],
            'amount' => [$draft ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'method' => ['nullable', Rule::in(Payment::METHODS)],
            'money_account_id' => ['nullable', $this->ours('money_accounts')],
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
            'attachment' => 'nullable|file|max:1024|mimes:jpg,jpeg,png,pdf',
            'remove_attachment' => 'nullable|boolean',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')],
            'reference_note' => 'nullable|string|max:500',
            'draft_id' => ['nullable', $this->ours('payment_drafts')->whereNull('cancelled_at')],
        ], [
            'date.after_or_equal' => __('Post it with today\'s date. Keep an earlier date as a draft.'),
        ]);
        $method = $data['method'] ?? 'cash';
        $account = ! empty($data['money_account_id']) ? MoneyAccount::find($data['money_account_id']) : null;
        // Cash lands in a cash box (or the general cash); bank, online and cheque in a bank or wallet.
        if ($account && ($account->kind === 'cash') !== ($method === 'cash')) {
            $account = null;
        }
        $invoice = ! empty($data['invoice_id']) ? Invoice::find($data['invoice_id']) : null;

        if (! $draft) {
            if ($data['amount'] > $invoice->due + 0.001) {
                throw ValidationException::withMessages(['amount' => __('Only :due is due on this invoice.', ['due' => money($invoice->due)])]);
            }
            if ($data['date'] < $invoice->date->toDateString()) {
                throw ValidationException::withMessages(['date' => __('The date cannot be before the bill.')]);
            }
            if ($method !== 'cash' && ! $account && MoneyAccount::active()->where('kind', '!=', 'cash')->exists()) {
                throw ValidationException::withMessages(['money_account_id' => __('Choose the bank or wallet account.')]);
            }
            if ($account && ! $account->complete) {
                throw ValidationException::withMessages(['money_account_id' => __('Select a registered bank account with complete details.')]);
            }
            if (in_array($method, ['bank', 'online', 'cheque'], true) && blank($data['reference'] ?? null)) {
                throw ValidationException::withMessages(['reference' => __('Enter the transaction reference for the bank/online collection.')]);
            }
        }

        $old = ! empty($data['draft_id']) ? PaymentDraft::find($data['draft_id']) : null;
        $file = $request->file('attachment');
        $drop = $request->boolean('remove_attachment');
        $attachment = $file ? ['attachment' => $file->store('uploads/payments', 'public'), 'attachment_name' => $file->getClientOriginalName()]
            : ($old?->attachment && ! $drop ? ['attachment' => $old->attachment, 'attachment_name' => $old->attachment_name] : ['attachment' => null, 'attachment_name' => null]);
        if (($file || $drop) && $old?->attachment) {
            Storage::disk('public')->delete($old->attachment);
        }

        $fields = [
            'invoice_id' => $invoice?->id, 'party_id' => $invoice?->party_id, 'date' => $data['date'] ?? null, 'amount' => isset($data['amount']) ? round($data['amount'], 2) : null,
            'method' => $method, 'money_account_id' => $account?->id,
            'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
            'minute_id' => $data['minute_id'] ?? null, 'agreement_id' => $data['agreement_id'] ?? null, 'reference_note' => $data['reference_note'] ?? null,
        ] + $attachment;

        if ($draft) {
            $old ? $old->update($fields) : PaymentDraft::create($fields + ['type' => $type]);

            return $this->back($side, __('Kept as a draft. Nothing in the books has changed.'));
        }

        $payment = DB::transaction(function () use ($invoice, $fields, $type, $old) {
            $payment = $invoice->payments()->create($fields + ['type' => $type]);
            $invoice->refreshPaid();
            $old?->delete();

            return $payment;
        });

        return redirect()->route('accounts.receivables.index', ['side' => $side, 'saved' => $payment->id])
            ->with(['alert-type' => 'success', 'message' => __(':number posted', ['number' => $payment->number])]);
    }

    /** Takes a posted collection / payment back, with the reason; the bill is owed again. */
    public function reverse(Request $request, Payment $payment)
    {
        $type = $payment->type;
        $this->needs($type);
        $this->allow('delete', $type);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(function () use ($payment, $data) {
            $payment->update(['reversed_at' => now(), 'reversal_reason' => $data['reason'], 'reversed_by' => Auth::id()]);
            $invoice = $payment->invoice;
            $payment->delete();
            $invoice?->refreshPaid();
        });

        return $this->back($type === 'expense' ? 'payable' : 'receivable', __(':number reversed', ['number' => $payment->number]));
    }

    /**
     * मस्यौदा रद्द: the draft is cancelled with its reason and kept in the
     * records as 'रद्द गरिएको', as in the reference. Nothing in the books moves.
     */
    public function destroyDraft(Request $request, PaymentDraft $draft)
    {
        $this->allow('create', $draft->type);
        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => __('कारण राख्नुहोस्। / Enter a reason.')]);
        if (! $draft->cancelled_at) {
            $draft->update(['cancelled_at' => now(), 'cancel_reason' => $data['reason'], 'cancelled_by' => Auth::id()]);
        }

        return $this->back($draft->type === 'expense' ? 'payable' : 'receivable', __('मस्यौदा रद्द गरियो। / Draft cancelled.'));
    }

    // ------------------------------------------------------------------

    /** receivable (money in, income bills) or payable (money out, expense bills). */
    protected function side(Request $request)
    {
        $side = $request->input('side') === 'payable' ? 'payable' : 'receivable';
        $type = $side === 'payable' ? 'expense' : 'income';
        $this->needs($type);

        return [$side, $type];
    }

    protected function back($side, $message)
    {
        return redirect()->route('accounts.receivables.index', ['side' => $side])->with(['alert-type' => 'success', 'message' => $message]);
    }
}
