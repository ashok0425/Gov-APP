<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\MoneyAccount;
use App\Models\Payment;
use App\Models\ProductReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Purchase & sales returns (खरिद तथा बिक्री फिर्ता) in the Nepal Connect
 * design: one return against one issued bill — a sale, or a purchase from a
 * supplier — taking back any of its lines up to what is still returnable,
 * each with its share of the bill's discount and tax. Stock and the books
 * follow at once; the money is settled against the balance, kept as credit,
 * or refunded now.
 */
class ReturnController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'returns';
            $this->needs('returns');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $returns = ProductReturn::with(['party:id,name', 'invoice:id,number,bill_number,date'])->orderByDesc('date')->orderByDesc('id')->get()
            ->groupBy('number')->map(fn ($rows) => $this->document($rows))->sortByDesc('sort')->values();

        return view('accounts.returns.index', [
            'records' => $returns,
            'bills' => ['purchase' => $this->bills('purchase'), 'sales' => $this->bills('sales')],
            'moneyAccounts' => MoneyAccount::active()->orderBy('name')->get()->map(fn ($a) => [$a->id, $a->label, $a->kind]),
            'from' => $request->integer('bill') && in_array($request->query('side'), ['sales', 'purchase'], true) ? ['bill' => $request->integer('bill'), 'side' => $request->query('side')] : null,
            'can' => ['create' => $request->user()->can('returns:create'), 'delete' => $request->user()->can('returns:delete')],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ProductReturn::TYPES))],
            'invoice_id' => ['required', $this->ours('invoices')],
            'date' => 'required|date',
            'lines' => 'required|array',
            'lines.*' => 'nullable|numeric|min:0',
            'reason' => 'required|string|max:255',
            'details' => 'nullable|string|max:255',
            'handling' => ['required', Rule::in(array_keys(ProductReturn::HANDLING))],
            'condition' => ['required', Rule::in(array_keys(ProductReturn::CONDITIONS))],
            'refund_amount' => 'nullable|numeric|min:0',
            'refund_method' => ['nullable', Rule::in(Payment::METHODS)],
            'money_account_id' => ['nullable', $this->ours('money_accounts')],
            'refund_date' => 'nullable|date',
            'refund_reference' => 'nullable|string|max:100',
            'refund_confirmed' => 'nullable|boolean',
        ]);

        $invoice = $this->bills($type, $data['invoice_id'])->first();
        if (! $invoice) {
            throw ValidationException::withMessages(['invoice_id' => __('Choose an issued source bill.')]);
        }
        $bill = Invoice::with('lines.item.stockProduct')->find($invoice['id']);
        if ($data['date'] < $bill->date->toDateString()) {
            throw ValidationException::withMessages(['date' => __('The return date cannot be before the source bill.')]);
        }

        // The lines coming back, each within what is still returnable.
        $rows = [];
        foreach ($data['lines'] as $lineId => $qty) {
            $qty = round((float) $qty, 3);
            if ($qty <= 0) {
                continue;
            }
            $line = $bill->lines->firstWhere('id', (int) $lineId);
            if (! $line) {
                throw ValidationException::withMessages(['lines' => __('That item is not on this bill.')]);
            }
            $left = round($line->quantity - ProductReturn::returnedOn($line), 3);
            if ($qty > $left + 0.0001) {
                throw ValidationException::withMessages(['lines' => __('Only :left of :item can still come back.', ['left' => $left + 0, 'item' => $line->description])]);
            }
            // Goods sent back to a supplier must still be on the shelf.
            $stock = $line->item?->stockProduct;
            if ($type === 'purchase' && $stock && $qty > $stock->quantity + 0.0001) {
                throw ValidationException::withMessages(['lines' => __('Only :quantity :unit of :item in stock.', ['quantity' => $stock->quantity + 0, 'unit' => $stock->unit, 'item' => $line->description])]);
            }
            $rows[] = [$line, $qty];
        }
        if (! $rows) {
            throw ValidationException::withMessages(['lines' => __('Enter a return quantity for at least one item.')]);
        }

        // Each line's share of the bill's discount and tax.
        $subtotal = $bill->subtotal > 0 ? $bill->subtotal : $bill->lines->sum('amount');
        $priced = collect($rows)->map(function ($row) use ($bill, $subtotal) {
            [$line, $qty] = $row;
            $gross = round($qty * $line->rate, 2);
            $share = $subtotal > 0 ? $gross / $subtotal : 0;
            $discount = round($bill->discount * $share, 2);
            $tax = round($bill->tax_amount * $share, 2);

            return [$line, $qty, $gross, $discount, $tax, round($gross - $discount + $tax, 2)];
        });
        $total = round($priced->sum(fn ($r) => $r[5]), 2);

        // Money paid back now: only when it really changed hands.
        $refund = 0.0;
        if ($data['handling'] === 'refund' && (float) ($data['refund_amount'] ?? 0) > 0) {
            $refund = round((float) $data['refund_amount'], 2);
            $method = $data['refund_method'] ?? null;
            $problem = match (true) {
                $refund > $total + 0.001 => __('The refund cannot be more than the return (:total).', ['total' => money($total)]),
                ! $method => __('Choose how the money was paid back.'),
                $method === 'cheque' && blank($data['refund_reference'] ?? null) => __('Enter the cheque number.'),
                in_array($method, ['bank', 'cheque', 'online'], true) && empty($data['money_account_id']) && MoneyAccount::active()->exists() => __('Choose the bank or wallet account.'),
                empty($data['refund_date']) || $data['refund_date'] < $data['date'] => __('The refund date cannot be before the return date.'),
                ! $request->boolean('refund_confirmed') => __('Confirm the money was actually paid / received.'),
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages(['refund_amount' => $problem]);
            }
        }
        // Nobody to owe it to: a walk-in sale is paid back in full.
        if (! $bill->party_id) {
            $refund = $total;
        }

        $number = DB::transaction(function () use ($type, $bill, $priced, $data, $refund, $total) {
            $number = ProductReturn::nextNumber($type);
            $left = $refund;
            foreach ($priced->values() as $i => [$line, $qty, $gross, $discount, $tax, $amount]) {
                // The refund spread over the lines, the last taking what is left.
                $part = $i === $priced->count() - 1 ? $left : round($refund * ($total > 0 ? $amount / $total : 0), 2);
                $left = round($left - $part, 2);
                ProductReturn::create([
                    'type' => $type, 'number' => $number, 'invoice_id' => $bill->id, 'invoice_line_id' => $line->id, 'party_id' => $bill->party_id,
                    'account_item_id' => $line->account_item_id, 'date' => $data['date'], 'description' => $line->description ?: ($line->item?->name ?? ''),
                    'batch' => $line->batch, 'expiry_date' => $line->expiry_date, 'quantity' => $qty, 'rate' => $line->rate,
                    'amount' => $amount, 'discount_amount' => $discount, 'tax_amount' => $tax, 'refunded' => $part,
                    'refund_method' => $part > 0 ? ($data['refund_method'] ?? 'cash') : null, 'money_account_id' => $part > 0 ? ($data['money_account_id'] ?? null) : null,
                    'refund_date' => $part > 0 ? ($data['refund_date'] ?? $data['date']) : null, 'refund_reference' => $part > 0 ? ($data['refund_reference'] ?? null) : null,
                    'condition' => $data['condition'], 'handling' => $data['handling'],
                    'restock' => $type === 'purchase' || $data['condition'] === 'saleable',
                    'reason' => $data['reason'], 'details' => $data['details'] ?? null, 'created_by' => Auth::id(),
                ])->syncStock();
            }

            return $number;
        });

        return redirect()->route('accounts.returns.index', ['side' => $type])->with(['alert-type' => 'success', 'message' => __(':number saved', ['number' => $number])]);
    }

    /** Takes back a whole return: every line of its number. */
    public function destroy(ProductReturn $productReturn)
    {
        $this->allow('delete');

        DB::transaction(fn () => ProductReturn::where('number', $productReturn->number)->where('type', $productReturn->type)->get()->each->delete());

        return redirect()->route('accounts.returns.index', ['side' => $productReturn->type])->with(['alert-type' => 'success', 'message' => __(':number deleted', ['number' => $productReturn->number])]);
    }

    // ------------------------------------------------------------------

    /** Issued source bills of a side, newest first, with what each line can still send back. */
    protected function bills($type, $id = null)
    {
        $returned = ProductReturn::whereNotNull('invoice_line_id')->selectRaw('invoice_line_id, SUM(quantity) as q')->groupBy('invoice_line_id')->pluck('q', 'invoice_line_id');

        return Invoice::with(['party:id,name', 'lines.item.stockProduct:id,quantity,unit'])
            ->when($type === 'purchase', fn ($q) => $q->where('type', 'expense')->where('kind', 'purchase'), fn ($q) => $q->where('type', 'income')->whereNull('kind'))
            ->when($id, fn ($q) => $q->whereKey($id))
            ->orderByDesc('date')->orderByDesc('id')->limit($id ? 1 : 500)->get()
            ->map(fn ($b) => [
                'id' => $b->id, 'number' => $b->number, 'billNo' => $b->bill_number, 'date' => $b->date->toDateString(), 'bs' => bs_date($b->date),
                'party' => $b->party?->name, 'subtotal' => $b->subtotal, 'discount' => $b->discount, 'tax' => $b->tax_amount, 'total' => $b->total, 'due' => $b->due,
                'lines' => $b->lines->map(fn ($l) => [
                    'id' => $l->id, 'name' => $l->description ?: $l->item?->name, 'qty' => $l->quantity + 0, 'rate' => $l->rate, 'unit' => $l->item?->unit ?? $l->item?->stockProduct?->unit,
                    'batch' => $l->batch, 'expiry' => $l->expiry_date ? substr((string) $l->expiry_date, 0, 10) : null,
                    'left' => max(0, round($l->quantity - (float) ($returned[$l->id] ?? 0), 3)),
                    'stock' => $l->item?->stockProduct ? $l->item->stockProduct->quantity + 0 : null,
                ])->values(),
            ]);
    }

    /** One return (all its lines) as the page shows it. */
    protected function document($rows)
    {
        $first = $rows->first();

        return [
            'number' => $first->number, 'type' => $first->type, 'date' => $first->date->toDateString(), 'bs' => bs_date($first->date), 'sort' => $first->date->toDateString().'-'.str_pad($first->id, 9, '0', STR_PAD_LEFT),
            'party' => $first->party?->name, 'invoice' => $first->invoice?->number, 'invoiceUrl' => $first->invoice ? route('accounts.invoices.show', $first->invoice_id) : null,
            'reason' => $first->reason, 'details' => $first->details, 'handling' => $first->handling, 'condition' => $first->condition,
            'subtotal' => round($rows->sum(fn ($r) => $r->quantity * $r->rate), 2), 'discount' => round($rows->sum('discount_amount'), 2), 'tax' => round($rows->sum('tax_amount'), 2),
            'total' => round($rows->sum('amount'), 2), 'refunded' => round($rows->sum('refunded'), 2), 'method' => $first->refund_method, 'reference' => $first->refund_reference,
            'items' => $rows->map(fn ($r) => ['name' => $r->description, 'qty' => $r->quantity + 0, 'rate' => $r->rate, 'amount' => round($r->quantity * $r->rate, 2), 'batch' => $r->batch, 'expiry' => $r->expiry_date?->toDateString(), 'restock' => $r->restock])->values(),
            'destroy' => route('accounts.returns.destroy', $first),
        ];
    }
}
