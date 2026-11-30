<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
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
 * only by a reversal with its reason.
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

        $payments = Payment::withTrashed()->ofType($type)->with(['party:id,name,code', 'invoice:id,number', 'moneyAccount', 'creator:id,name', 'reverser:id,name'])
            ->latest('date')->latest('id')->limit(2000)->get();
        $drafts = PaymentDraft::where('type', $type)->with(['party:id,name,code', 'invoice:id,number', 'creator:id,name'])->latest('id')->get();

        return view('accounts.receivables.index', [
            'side' => $side,
            'type' => $type,
            'invoices' => $invoices->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'billNo' => $i->bill_number, 'party' => $i->party_id, 'partyName' => $i->party?->name,
                'date' => $i->date->toDateString(), 'bs' => bs_date($i->date), 'dueDate' => $i->due_date?->toDateString(), 'dueBs' => $i->due_date ? bs_date($i->due_date) : null,
                'total' => $i->total, 'paid' => $i->paid, 'due' => $i->due, 'overdue' => $i->is_overdue, 'show' => route('accounts.invoices.show', $i),
            ])->values(),
            'records' => $payments->map(fn ($p) => [
                'id' => $p->id, 'number' => $p->number ?: '#'.$p->id, 'date' => $p->date?->toDateString(), 'bs' => $p->date ? bs_date($p->date) : '',
                'party' => $p->party?->name, 'invoice' => $p->invoice?->number, 'amount' => $p->amount, 'method' => $p->method, 'account' => $p->moneyAccount?->label,
                'reference' => $p->reference, 'note' => $p->note, 'status' => $p->trashed() ? 'reversed' : 'posted', 'by' => $p->creator?->name,
                'reversedAt' => $p->reversed_at?->toDateTimeString(), 'reason' => $p->reversal_reason, 'reversedBy' => $p->reverser?->name,
                'file' => $p->attachment ? ['name' => $p->attachment_name, 'url' => asset('storage/'.$p->attachment)] : null,
                'reverse' => $p->trashed() ? null : route('accounts.receivables.reverse', $p),
            ])->concat($drafts->map(fn ($d) => [
                'id' => 'd'.$d->id, 'draftId' => $d->id, 'number' => __('Draft').' #'.$d->id, 'date' => $d->date?->toDateString(), 'bs' => $d->date ? bs_date($d->date) : '',
                'party' => $d->party?->name, 'invoice' => $d->invoice?->number, 'invoiceId' => $d->invoice_id, 'amount' => $d->amount, 'method' => $d->method, 'moneyAccount' => $d->money_account_id,
                'reference' => $d->reference, 'note' => $d->note, 'status' => 'draft', 'by' => $d->creator?->name,
                'file' => $d->attachment ? ['name' => $d->attachment_name, 'url' => asset('storage/'.$d->attachment)] : null,
                'destroy' => route('accounts.receivables.drafts.destroy', $d),
            ]))->values(),
            'parties' => Party::ofType($type === 'expense' ? 'supplier' : 'customer')->orderBy('name')->get(['id', 'name', 'code']),
            'moneyAccounts' => MoneyAccount::active()->orderBy('name')->get()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label, 'kind' => $a->kind]),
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
            'date' => [$draft ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'amount' => [$draft ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'method' => ['nullable', Rule::in(Payment::METHODS)],
            'money_account_id' => ['nullable', $this->ours('money_accounts')],
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
            'attachment' => 'nullable|file|max:1024|mimes:jpg,jpeg,png,pdf',
            'draft_id' => ['nullable', $this->ours('payment_drafts')],
        ]);
        $method = $data['method'] ?? 'cash';
        $invoice = ! empty($data['invoice_id']) ? Invoice::find($data['invoice_id']) : null;

        if (! $draft) {
            if ($data['amount'] > $invoice->due + 0.001) {
                throw ValidationException::withMessages(['amount' => __('Only :due is due on this invoice.', ['due' => money($invoice->due)])]);
            }
            if ($data['date'] < $invoice->date->toDateString()) {
                throw ValidationException::withMessages(['date' => __('The date cannot be before the bill.')]);
            }
            if ($method !== 'cash' && empty($data['money_account_id']) && MoneyAccount::active()->exists()) {
                throw ValidationException::withMessages(['money_account_id' => __('Choose the bank or wallet account.')]);
            }
        }

        $old = ! empty($data['draft_id']) ? PaymentDraft::find($data['draft_id']) : null;
        $file = $request->file('attachment');
        $attachment = $file ? ['attachment' => $file->store('uploads/payments', 'public'), 'attachment_name' => $file->getClientOriginalName()]
            : ($old?->attachment ? ['attachment' => $old->attachment, 'attachment_name' => $old->attachment_name] : []);
        if ($file && $old?->attachment) {
            Storage::disk('public')->delete($old->attachment);
        }

        $fields = [
            'invoice_id' => $invoice?->id, 'party_id' => $invoice?->party_id, 'date' => $data['date'] ?? null, 'amount' => isset($data['amount']) ? round($data['amount'], 2) : null,
            'method' => $method, 'money_account_id' => $method === 'cash' ? null : ($data['money_account_id'] ?? null),
            'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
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

        return $this->back($side, __(':number posted', ['number' => $payment->number]));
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

    public function destroyDraft(PaymentDraft $draft)
    {
        $this->allow('create', $draft->type);
        if ($draft->attachment) {
            Storage::disk('public')->delete($draft->attachment);
        }
        $draft->delete();

        return $this->back($draft->type === 'expense' ? 'payable' : 'receivable', __('Draft deleted'));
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
