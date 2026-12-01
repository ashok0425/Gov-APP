<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\BillCorrection;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\MoneyAccount;
use App\Models\Office;
use App\Models\Party;
use App\Models\TaxRate;
use App\Support\Accounts\Period;
use App\Support\Accounts\Stock;
use App\Support\Bs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales and Purchases as the Nepal Connect design has them: one page each,
 * with the day / month / fiscal-year figures, the new-bill form, the bill
 * records, and the owner's approval of corrections.
 *
 * Bills are saved exactly as the invoice screens save them (lines, stock,
 * payments, pictures): this extends that controller. On top: a sale goes out
 * soonest expiry first and never from an expired batch; the tax is picked
 * from the office's tax rates; money names the account it landed in; a
 * cheque is noted but not counted as received until it clears; and an issued
 * bill is only changed through a correction the owner approves.
 */
class BillController extends InvoiceController
{
    /** side => [invoice type, kind, party type, tax side] */
    public const SIDES = [
        'sales' => ['income', null, 'customer', 'sales'],
        'purchases' => ['expense', 'purchase', 'supplier', 'purchases'],
        // Other income (rent, interest, commission...) and running expenses.
        'income' => ['income', 'other', 'customer', 'sales'],
        'expenses' => ['expense', 'expense', 'supplier', 'purchases'],
    ];

    /** The form's payment methods => the payment method booked (cheque: not booked until it clears). */
    public const METHODS = ['cash' => 'cash', 'bank' => 'bank', 'wallet' => 'online', 'cheque' => null, 'other' => 'other'];

    protected const RECORDS = 500;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = self::SIDES[$this->side($request)][0];
            $this->needs($this->permissionGroup);
            if ($this->side($request) === 'income') {
                $this->needs('other_income');
            }

            return $next($request);
        });
    }

    /** sales | purchases, from the route: its {side}, the bill, or the correction's bill. */
    protected function side(Request $request)
    {
        $invoice = $request->route('invoice') ?? $request->route('correction')?->invoice;
        if ($invoice instanceof Invoice) {
            return self::sideOf($invoice);
        }

        return array_key_exists((string) $request->route('side'), self::SIDES) ? $request->route('side') : 'sales';
    }

    /** The page a bill belongs on. */
    public static function sideOf(Invoice $invoice)
    {
        if ($invoice->type === 'income') {
            return $invoice->kind === 'other' ? 'income' : 'sales';
        }

        return $invoice->kind === 'purchase' ? 'purchases' : 'expenses';
    }

    public function page(Request $request, $side)
    {
        $this->allow('view');
        [$type, $kind, $partyType, $taxSide] = self::SIDES[$side];
        $user = Auth::user();

        $bills = Invoice::with(['party', 'lines.item.stockProduct', 'payments.moneyAccount', 'minute', 'attachments'])
            ->ofType($type)->ofKind($kind ?? 'sale')
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(self::RECORDS)->get();
        $pending = BillCorrection::pending()->whereIn('invoice_id', $bills->pluck('id'))->pluck('invoice_id')->all();

        $batches = $side === 'sales' ? Stock::batches() : collect();
        $items = AccountItem::with(['stockProduct.items.category', 'category'])
            ->active()->whereHas('category', fn ($q) => $q->ofType($type)->active())
            ->orderBy('name')->get();

        $corrections = BillCorrection::with(['invoice', 'requester', 'decider'])
            ->whereHas('invoice', fn ($q) => $q->ofType($type)->ofKind($kind ?? 'sale'))
            ->latest('id')->limit(200)->get();

        [, $nextNumber] = Invoice::nextNumber($type);

        return view('accounts.bills.index', [
            'side' => $side,
            'type' => $type,
            'nextNumber' => $nextNumber,
            'metrics' => $this->metrics($type, $kind),
            'bills' => $bills->map(fn ($bill) => $this->billData($bill, in_array($bill->id, $pending, true)))->values(),
            'items' => $items->map(fn ($item) => $this->itemData($item, $side, $batches))->values(),
            'categories' => AccountCategory::ofType($type)->active()->orderBy('name')->get(['id', 'name']),
            'parties' => Party::ofType($partyType)->active()->orderBy('name')->get(['id', 'name', 'code', 'phone', 'address'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'phone' => $p->phone, 'address' => $p->address])->values(),
            'taxes' => TaxRate::inForce($taxSide)->orderBy('name')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'rate' => $t->rate])->values(),
            'accounts' => MoneyAccount::active()->orderBy('kind')->orderBy('name')->get()->filter->usable
                ->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'name' => $a->label])->values(),
            'decisions' => Office::uses('minutes')
                ? Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date', 'summary'])
                    ->map(fn ($m) => ['id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'summary' => $m->summary,
                        'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : null])->values()
                : null,
            'corrections' => $corrections->map(fn ($c) => $this->correctionData($c))->values(),
            'can' => [
                'create' => $user->can("{$type}:create"),
                'edit' => $user->can("{$type}:edit"),
                'approve' => $user->can("{$type}:approve"),
                'parties' => $user->can(($partyType === 'customer' ? 'customers' : 'payees').':create'),
                'items' => $user->can('items:create'),
                'settings' => $user->can('settings:edit'),
            ],
            'settings' => InvoiceSetting::current(),
        ]);
    }

    public function store(Request $request)
    {
        $side = $this->side($request);
        [$type, $kind] = self::SIDES[$side];
        $this->allow('create');

        $meta = $this->prepare($request, $side);
        $data = $this->validated($request, $type);
        $this->checkAccount($meta, (float) ($data['paid_now'] ?? 0));
        if ($side === 'sales') {
            $data['lines'] = $this->allocateLines($data['lines']);
        }

        $invoice = DB::transaction(function () use ($data, $type, $kind, $request, $meta) {
            [$sequence, $number] = Invoice::nextNumber($type);

            $invoice = new Invoice([
                'type' => $type,
                'kind' => $kind,
                'sequence' => $sequence,
                'number' => $number,
                'created_by' => Auth::id(),
            ]);
            $invoice->pos = $meta['pos'];
            $this->fill($invoice, $data);
            $invoice->syncStock();

            $paidNow = $meta['cheque'] ? 0 : min((float) ($data['paid_now'] ?? 0), $invoice->total);
            if ($paidNow > 0) {
                $invoice->payments()->create([
                    'type' => $type,
                    'party_id' => $invoice->party_id,
                    'date' => $invoice->date,
                    'amount' => $paidNow,
                    'method' => $data['payment_method'] ?? 'cash',
                    'money_account_id' => $meta['account']?->id,
                    'reference' => $data['payment_reference'] ?? null,
                    'created_by' => Auth::id(),
                ]);
            }
            $invoice->refreshPaid();
            $this->attach($invoice, $request, $data);

            return $invoice;
        });

        return redirect()->route('accounts.bills.'.$side, $request->input('after') === 'new' ? ['new' => 1] : [])
            ->with([
                'alert-type' => 'success',
                'message' => __(':number saved', ['number' => $invoice->number]),
                'saved_bill' => $invoice->id,
            ]);
    }

    /**
     * A correction to an issued bill, with its reason. The owner's own is
     * made at once (and kept in the history); anyone else's waits for the
     * owner's approval.
     */
    public function correct(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('edit');
        abort_unless($this->isBill($invoice), 404);

        $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => __('Write why the bill is being corrected.')]);
        if (BillCorrection::pending()->where('invoice_id', $invoice->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('A correction of :number is already waiting for approval.', ['number' => $invoice->number])]);
        }

        $meta = $this->prepare($request, $side);
        $data = $this->validated($request, $invoice->type, $invoice);
        $data['reference_note'] = $meta['pos']['reference_note'];

        $correction = BillCorrection::create([
            'invoice_id' => $invoice->id,
            'requested_by' => Auth::id(),
            'reason' => trim($request->input('reason')),
            'before' => $this->snapshot($invoice),
            'payload' => collect($data)->except(['attachments', 'remove_attachments', 'new_attachments', 'bill_photo', 'paid_now', 'payment_method', 'payment_reference'])->all(),
        ]);

        if (Auth::user()->can("{$invoice->type}:approve")) {
            $this->applyCorrection($correction);

            return $this->backTo($side, __(':number corrected', ['number' => $invoice->number]));
        }

        return $this->backTo($side, __('Correction of :number sent for approval', ['number' => $invoice->number]));
    }

    public function approve(Request $request, BillCorrection $correction)
    {
        $side = $this->side($request);
        $this->allow('approve');
        abort_unless($correction->status === 'pending', 404);

        $this->applyCorrection($correction, trim((string) $request->input('note')) ?: null);

        return $this->backTo($side, __('Correction of :number approved', ['number' => $correction->invoice->number]));
    }

    public function reject(Request $request, BillCorrection $correction)
    {
        $side = $this->side($request);
        $this->allow('approve');
        abort_unless($correction->status === 'pending', 404);

        $correction->update([
            'status' => 'rejected', 'decided_by' => Auth::id(), 'decided_at' => now(),
            'decision_note' => trim((string) $request->input('note')) ?: null,
        ]);

        return $this->backTo($side, __('Correction of :number rejected', ['number' => $correction->invoice->number]));
    }

    /**
     * A cheque taken on a bill, settled: cleared (the money is booked into
     * the account it was received into, on the day it cleared), returned
     * by the bank, or cancelled. Until then it is noted on the bill only.
     */
    public function cheque(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('edit');
        abort_unless($this->isBill($invoice), 404);

        $pos = $invoice->pos ?? [];
        $amount = round((float) ($pos['cheque'] ?? 0), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['cheque' => __('This bill has no cheque waiting to clear.')]);
        }

        $data = $request->validate([
            'state' => 'required|in:cleared,returned,cancelled',
            'date' => 'nullable|date|before_or_equal:today',
            'note' => 'nullable|string|max:300',
        ]);

        DB::transaction(function () use ($invoice, $pos, $amount, $data) {
            if ($data['state'] === 'cleared') {
                $amount = min($amount, max(0, round($invoice->total - $invoice->paid, 2)));
                if ($amount > 0) {
                    $invoice->payments()->create([
                        'type' => $invoice->type,
                        'party_id' => $invoice->party_id,
                        'date' => $data['date'] ?? today(),
                        'amount' => $amount,
                        'method' => 'cheque',
                        'money_account_id' => $pos['account_id'] ?? null,
                        'reference' => $pos['reference'] ?? null,
                        'note' => $data['note'] ?? null,
                        'created_by' => Auth::id(),
                    ]);
                }
            }
            $pos['cheque'] = 0;
            $pos['cheque_status'] = $data['state'];
            $pos['cheque_settled'] = ['by' => Auth::id(), 'at' => now()->toDateTimeString(), 'note' => $data['note'] ?? null];
            $invoice->pos = $pos;
            $invoice->save();
            $invoice->refreshPaid();
        });

        $messages = [
            'cleared' => __('Cheque on :number cleared', ['number' => $invoice->number]),
            'returned' => __('Cheque on :number marked returned', ['number' => $invoice->number]),
            'cancelled' => __('Cheque on :number cancelled', ['number' => $invoice->number]),
        ];

        return $this->backTo($side, $messages[$data['state']]);
    }

    // ------------------------------------------------------------------

    protected function backTo($side, $message)
    {
        return redirect()->route('accounts.bills.'.$side)
            ->with(['alert-type' => 'success', 'message' => $message]);
    }

    /** A sale, a purchase, other income or a running expense: the bills these pages own (not wages). */
    public static function isBill(Invoice $invoice)
    {
        return ($invoice->type === 'income' && in_array($invoice->kind, [null, 'other'], true))
            || ($invoice->type === 'expense' && in_array($invoice->kind, ['purchase', 'expense'], true));
    }

    /** Makes the change asked for, and marks the request approved. */
    protected function applyCorrection(BillCorrection $correction, $note = null)
    {
        $invoice = $correction->invoice;
        $data = $correction->payload;

        // Still not below what has been paid on it since.
        $subtotal = collect($data['lines'])->sum(fn ($l) => round($l['quantity'] * $l['rate'], 2));
        $discount = min((float) ($data['discount'] ?? 0), $subtotal);
        $total = round(($subtotal - $discount) * (1 + ($data['tax_percent'] ?? 0) / 100), 2);
        if ($total + 0.001 < $invoice->paid) {
            throw ValidationException::withMessages(['reason' => __('The total cannot be less than the :paid already paid. Remove a payment first.', ['paid' => money($invoice->paid)])]);
        }

        DB::transaction(function () use ($invoice, $data, $correction, $note) {
            $pos = $invoice->pos ?? [];
            $pos['reference_note'] = $data['reference_note'] ?? ($pos['reference_note'] ?? '');
            $invoice->pos = $pos;
            $this->fill($invoice, $data);
            $invoice->syncStock();
            $invoice->payments()->update(['party_id' => $invoice->party_id]);
            $invoice->refreshPaid();

            $correction->update([
                'status' => 'approved', 'decided_by' => Auth::id(), 'decided_at' => now(), 'decision_note' => $note,
            ]);
        });
    }

    /**
     * Turns the page's own fields into what the invoice screens take:
     * discount in % becomes an amount, the tax rate picked becomes its
     * percentage, the method becomes the one booked. Returns what the bill
     * keeps besides (cheque, account, reference description).
     */
    protected function prepare(Request $request, $side)
    {
        [, , , $taxSide] = self::SIDES[$side];

        // Rows left blank are not lines (as the invoice form has it).
        $lines = collect($request->input('lines', []))
            ->filter(fn ($line) => ! empty($line['account_item_id']) || trim($line['description'] ?? '') !== '')
            ->values()->all();
        $subtotal = collect($lines)->sum(fn ($l) => round((float) ($l['quantity'] ?? 0) * (float) ($l['rate'] ?? 0), 2));

        $discount = (float) $request->input('discount', 0);
        if ($request->input('discount_type') === 'percent') {
            if ($discount > 100) {
                throw ValidationException::withMessages(['discount' => __('A discount in percent cannot be over 100.')]);
            }
            $discount = round($subtotal * $discount / 100, 2);
        }
        if ($discount > 0 && $discount >= $subtotal && $subtotal > 0) {
            throw ValidationException::withMessages(['discount' => __('The discount must be less than the subtotal.')]);
        }

        $taxRate = null;
        if ($request->filled('tax_rate_id')) {
            $taxRate = TaxRate::inForce($taxSide)->find($request->input('tax_rate_id'));
            if (! $taxRate) {
                throw ValidationException::withMessages(['tax_rate_id' => __('That tax rate is not in force today.')]);
            }
        }

        $method = $request->input('method');
        if (! array_key_exists((string) $method, self::METHODS)) {
            $method = null;
        }
        $paid = (float) $request->input('paid_now', 0);
        if ($paid > 0 && ! $method) {
            throw ValidationException::withMessages(['method' => __('Pick how it was paid.')]);
        }
        $cheque = $method === 'cheque' && $paid > 0;
        if ($cheque && blank($request->input('payment_reference'))) {
            throw ValidationException::withMessages(['payment_reference' => __('Enter the cheque number.')]);
        }

        $account = $request->filled('money_account_id') ? MoneyAccount::active()->find($request->input('money_account_id')) : null;

        $request->merge([
            'discount' => $discount,
            'tax_percent' => $taxRate ? $taxRate->rate : 0,
            'payment_method' => $method ? (self::METHODS[$method] ?? 'cheque') : null,
        ]);

        return [
            'account' => $account,
            'method' => $method,
            'cheque' => $cheque,
            'pos' => array_filter([
                'method' => $paid > 0 ? $method : 'credit',
                'tax' => $taxRate?->label,
                'account' => $account?->label,
                'account_id' => $account?->id,
                'cheque' => $cheque ? round($paid, 2) : 0,
                'reference' => trim((string) $request->input('payment_reference')),
                'reference_note' => trim((string) $request->input('reference_note')),
            ], fn ($v) => $v !== null),
        ];
    }

    /** Bank, wallet and cheque name the office's own account the money went to. */
    protected function checkAccount(array $meta, float $paid)
    {
        if ($paid <= 0 || ! in_array($meta['method'], ['bank', 'wallet', 'cheque'], true)) {
            return;
        }
        $kind = $meta['method'] === 'wallet' ? 'wallet' : 'bank';
        if (! $meta['account'] || ! $meta['account']->usable || $meta['account']->kind !== $kind) {
            throw ValidationException::withMessages(['money_account_id' => __('Pick the account the money is received into.')]);
        }
    }

    /**
     * A sale's lines as they go out: a line with no batch picked goes out
     * soonest expiry first (one line per batch); a batch picked by hand must
     * hold enough and not have expired.
     */
    protected function allocateLines(array $lines)
    {
        $items = AccountItem::with('stockProduct.items.category')->whereIn('id', collect($lines)->pluck('account_item_id')->filter())->get()->keyBy('id');
        $batches = Stock::batches();
        $out = [];

        foreach ($lines as $line) {
            $item = $items->get($line['account_item_id'] ?? null);
            if (! $item || ! $item->stockProduct) {
                $out[] = $line;
                continue;
            }
            $qty = round((float) $line['quantity'], 3);

            if (! empty($line['batch'])) {
                $lot = collect(Stock::saleable($item->stockProduct, $batches))->firstWhere('batch', $line['batch']);
                if (! $lot || $lot['quantity'] + 0.0005 < $qty) {
                    throw ValidationException::withMessages(['lines' => __('Batch :batch of :name does not hold :qty (expired batches are held back).', [
                        'batch' => $line['batch'], 'name' => $item->name, 'qty' => $qty + 0,
                    ])]);
                }
                $out[] = ['expiry_date' => $lot['expiry']] + $line;
                continue;
            }

            foreach (Stock::allocate($item, $qty, $batches) as $part) {
                $out[] = ['quantity' => $part['quantity'], 'batch' => $part['batch'], 'expiry_date' => $part['expiry'], 'id' => null] + $line;
            }
        }

        return $out;
    }

    /** Today, this month and this fiscal year (from 1 Shrawan): count, total, received / paid, due. */
    protected function metrics($type, $kind)
    {
        [$year, $month] = Bs::parts(today());
        $fyStart = Bs::toAd($month >= 4 ? $year : $year - 1, 4, 1);
        $fyEnd = Bs::toAd(($month >= 4 ? $year : $year - 1) + 1, 4, 1)->subDay();

        $periods = [
            'today' => Period::make('today'),
            'month' => Period::make('this_month'),
            'year' => Period::make('custom', $fyStart->toDateString(), $fyEnd->toDateString()),
        ];

        return collect($periods)->map(function (Period $period) use ($type, $kind) {
            $row = $period->apply(Invoice::ofType($type)->ofKind($kind ?? 'sale'))
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid), 0) as paid')->first();

            return ['count' => (int) $row->count, 'total' => (float) $row->total, 'paid' => (float) $row->paid, 'due' => round($row->total - $row->paid, 2)];
        })->all();
    }

    protected function itemData(AccountItem $item, $side, $batches)
    {
        $stock = $item->stockProduct;
        $lots = $stock && $side === 'sales' ? Stock::saleable($stock, $batches) : [];

        return [
            'id' => $item->id,
            'name' => $item->name,
            'code' => $stock?->sku,
            'unit' => $item->unit ?: $stock?->unit,
            'rate' => (float) $item->rate,
            'category' => $item->account_category_id,
            'categoryName' => $item->category?->name,
            'stock' => $stock ? ($side === 'sales' ? round(collect($lots)->sum('quantity'), 3) : (float) $stock->quantity) : null,
            'lots' => collect($lots)->filter(fn ($l) => $l['batch'])->values(),
        ];
    }

    /** The bill as it stood, for the change history. */
    protected function snapshot(Invoice $invoice)
    {
        $invoice->loadMissing(['lines', 'party']);

        return [
            'party' => $invoice->party?->name,
            'date' => $invoice->date?->toDateString(),
            'subtotal' => $invoice->subtotal, 'discount' => $invoice->discount, 'tax' => $invoice->tax_amount, 'total' => $invoice->total,
            'lines' => $invoice->lines->map(fn ($l) => ['name' => $l->description, 'qty' => (float) $l->quantity, 'rate' => (float) $l->rate, 'amount' => (float) $l->amount])->values()->all(),
        ];
    }

    protected function billData(Invoice $bill, $pending)
    {
        $pos = $bill->pos ?? [];
        $payment = $bill->payments->first();
        $status = $bill->status === 'paid' ? 'paid' : ($bill->is_overdue ? 'overdue' : $bill->status);

        return [
            'id' => $bill->id,
            'number' => $bill->number,
            'date' => $bill->date->toDateString(),
            'bs' => bs_date($bill->date),
            'party_id' => $bill->party_id,
            'party' => $bill->party?->name,
            'bill_number' => $bill->bill_number,
            'note' => $bill->note,
            'due_date' => $bill->due_date?->toDateString(),
            'minute_id' => $bill->minute_id,
            'subtotal' => $bill->subtotal, 'discount' => $bill->discount, 'tax_percent' => $bill->tax_percent, 'tax' => $bill->tax_amount,
            'total' => $bill->total, 'paid' => $bill->paid, 'due' => $bill->due, 'status' => $status,
            'source' => $bill->source,
            'method' => $pos['method'] ?? $payment?->method ?? 'credit',
            'account' => $pos['account'] ?? $payment?->moneyAccount?->label,
            'cheque' => (float) ($pos['cheque'] ?? 0),
            'chequeStatus' => $pos['cheque_status'] ?? null,
            'reference' => $pos['reference'] ?? $payment?->reference,
            'referenceNote' => $pos['reference_note'] ?? '',
            'taxName' => $pos['tax'] ?? null,
            'lines' => $bill->lines->map(fn ($l) => [
                'id' => $l->id, 'account_item_id' => $l->account_item_id, 'name' => $l->description,
                'qty' => (float) $l->quantity, 'unit' => $l->item?->unit ?: $l->item?->stockProduct?->unit, 'rate' => (float) $l->rate,
                'amount' => (float) $l->amount, 'batch' => $l->batch, 'expiry' => $l->expiry_date?->toDateString(),
                'category' => $l->account_category_id,
            ])->values(),
            'attachments' => $bill->attachments->count(),
            'pending' => $pending,
            'show' => route('accounts.invoices.show', $bill),
            'print' => route('accounts.invoices.print', $bill),
        ];
    }

    protected function correctionData(BillCorrection $c)
    {
        $after = $c->payload;
        $subtotal = collect($after['lines'] ?? [])->sum(fn ($l) => round($l['quantity'] * $l['rate'], 2));
        $discount = min((float) ($after['discount'] ?? 0), $subtotal);

        return [
            'id' => $c->id,
            'bill' => $c->invoice?->number,
            'bill_id' => $c->invoice_id,
            'reason' => $c->reason,
            'status' => $c->status,
            'by' => $c->requester?->name,
            'at' => $c->created_at?->format('Y-m-d H:i'),
            'decidedBy' => $c->decider?->name,
            'decidedAt' => $c->decided_at?->format('Y-m-d H:i'),
            'note' => $c->decision_note,
            'before' => $c->before,
            'afterTotal' => round(($subtotal - $discount) * (1 + ($after['tax_percent'] ?? 0) / 100), 2),
            'afterLines' => collect($after['lines'] ?? [])->map(fn ($l) => ['name' => ($l['description'] ?? '') ?: (AccountItem::find($l['account_item_id'] ?? 0)?->name ?? ''), 'qty' => (float) $l['quantity'], 'rate' => (float) $l['rate']])->values(),
            'approve' => route('accounts.bill-corrections.approve', $c),
            'reject' => route('accounts.bill-corrections.reject', $c),
        ];
    }
}
