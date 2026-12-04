<?php

namespace App\Http\Controllers\Accounts;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\BillCorrection;
use App\Models\BillDraft;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\MoneyAccount;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\Payment;
use App\Models\TaxRate;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Period;
use App\Support\Accounts\Stock;
use App\Support\Bs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    /**
     * The headings the reference always offers on Income and Expenses, besides
     * the office's own: made as items the first time one is used.
     */
    public const HEADINGS = [
        'income' => [
            'sales_income' => ['बिक्री आम्दानी', 'Sales income'],
            'stock_gain' => ['स्टक मिलान लाभ', 'Stock adjustment gain'],
        ],
        'expenses' => [
            'non_stock_purchase' => ['गैरस्टक खरिद खर्च', 'Non-stock purchase expense'],
            'cost_of_sales' => ['बिक्रीको लागत', 'Cost of sales'],
            'sales_returns' => ['बिक्री फिर्ता', 'Sales returns'],
            'stock_loss' => ['स्टक मिलान हानि', 'Stock adjustment loss'],
        ],
    ];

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
        if (($draft = $request->route('draft')) instanceof BillDraft) {
            return $draft->side;
        }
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

        // Bills saved but not issued yet are listed here, and only here.
        $bills = Invoice::withSaved()->with(['party', 'lines.item.stockProduct', 'payments.moneyAccount', 'minute', 'attachments', 'issuer:id,name', 'creator:id,name'])
            ->ofType($type)->ofKind($kind ?? 'sale')
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(self::RECORDS)->get();
        $pending = BillCorrection::pending()->whereIn('invoice_id', $bills->pluck('id'))->pluck('invoice_id')->all();
        $corrected = BillCorrection::where('status', 'approved')->whereIn('invoice_id', $bills->pluck('id'))->pluck('invoice_id')->unique()->all();

        $batches = $side === 'sales' ? Stock::batches() : collect();
        $items = AccountItem::with(['stockProduct.items.category', 'category'])
            ->active()->whereHas('category', fn ($q) => $q->ofType($type)->active())
            ->orderBy('name')->get();

        $corrections = BillCorrection::with(['invoice', 'requester', 'decider'])
            ->whereHas('invoice', fn ($q) => $q->ofType($type)->ofKind($kind ?? 'sale'))
            ->latest('id')->limit(200)->get();

        [, $nextNumber] = Invoice::nextNumber($type, $side);
        $agreements = Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference', 'date', 'body']) : null;

        return view('accounts.bills.index', [
            'side' => $side,
            'type' => $type,
            'nextNumber' => $nextNumber,
            'metrics' => $this->metrics($type, $kind),
            'bills' => $bills->map(fn ($bill) => $this->billData($bill, in_array($bill->id, $pending, true), in_array($bill->id, $corrected, true)))->values(),
            'items' => $items->map(fn ($item) => $this->itemData($item, $side, $batches))->values(),
            'categories' => AccountCategory::ofType($type)->active()->orderBy('name')->get(['id', 'name']),
            'parties' => Party::ofType($partyType)->active()->orderBy('name')->get(['id', 'name', 'code', 'phone', 'address', 'tax_number'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'phone' => $p->phone, 'address' => $p->address, 'pan' => $p->tax_number])->values(),
            'taxes' => TaxRate::inForce($taxSide)->orderBy('name')->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'rate' => $t->rate])->values(),
            // A bank account money is posted to needs its bank, holder and number (the reference's "complete" bank details).
            'accounts' => MoneyAccount::active()->orderBy('kind')->orderBy('name')->get()->filter(fn ($a) => $a->usable && $a->complete)
                ->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'name' => $a->label])->values(),
            'decisions' => Office::uses('minutes')
                ? Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date', 'summary'])
                    ->map(fn ($m) => ['id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'summary' => $m->summary,
                        'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : null])->values()
                : null,
            'agreements' => $agreements?->map(fn ($a) => ['id' => $a->id, 'title' => $a->title, 'number' => $a->reference, 'summary' => $a->body ? \Illuminate\Support\Str::limit(strip_tags($a->body), 300) : null,
                'date' => $a->date?->toDateString(), 'bs' => $a->date ? bs_date($a->date) : null])->values(),
            'corrections' => $corrections->map(fn ($c) => $this->correctionData($c))->values(),
            'can' => [
                'create' => $user->can("{$type}:create"),
                'edit' => $user->can("{$type}:edit"),
                'approve' => $user->can("{$type}:approve"),
                'parties' => $user->can(($partyType === 'customer' ? 'customers' : 'payees').':create'),
                'items' => $user->can('items:create'),
                // New goods are made the products page's way when the office keeps products.
                'products' => Office::usesProducts() && $user->can('stock:create'),
                'returns' => Office::uses('returns') && $user->can('returns:create'),
                'receivables' => Office::uses('receivables') && $user->can('receivables:view'),
                'settings' => $user->can('settings:edit'),
            ],
            'settings' => InvoiceSetting::current(),
            'drafts' => array_key_exists($side, self::SIDES)
                ? BillDraft::with(['creator:id,name', 'canceller:id,name'])->where('side', $side)->whereIn('status', ['draft', 'cancelled'])->latest('id')->limit(200)->get()
                    ->map(fn ($d) => ['id' => $d->id, 'status' => $d->status, 'data' => $d->data, 'by' => $d->creator?->name, 'at' => $d->updated_at?->toDateString(),
                        'reason' => $d->cancel_reason, 'cancelledBy' => $d->canceller?->name, 'cancel' => route('accounts.bill-drafts.cancel', $d)])->values()
                : [],
            'programs' => in_array($side, ['income', 'expenses', 'purchases'], true) ? self::programs() : [],
            'headings' => collect(self::HEADINGS[$side] ?? [])->map(fn ($h, $key) => ['key' => 'fixed:'.$key, 'ne' => $h[0], 'en' => $h[1]])->values(),
        ]);
    }

    /** The programmes of approved budgets, to link an income or expense to (when the office keeps budgets). */
    public static function programs()
    {
        if (! Office::uses('budgets')) {
            return [];
        }

        return Budget::where('status', 'approved')->orderByDesc('fiscal_year')->get()->flatMap(fn ($b) => collect($b->programs ?? [])->map(fn ($p, $i) => [
            'key' => $b->id.':'.$i,
            'label' => implode(' / ', array_filter([$b->fiscal_year, $b->sectors[$p['sector'] ?? -1]['name'] ?? null, $p['name'] ?? null])),
        ]))->values()->all();
    }

    /** An income or expense kept unfinished, to complete later. It touches nothing in the books. */
    /** बिलको हस्ताक्षर सेटिङ: the signature lines this office's sale or purchase bills print, chosen once. */
    public function signatures(Request $request, $side)
    {
        $this->allow('edit');
        $data = $request->validate(['lines' => 'nullable|array', 'lines.*' => ['string', Rule::in(array_keys(InvoiceSetting::SIGN_LINES))]]);
        $settings = InvoiceSetting::current();
        abort_unless($settings->exists, 404);
        $settings->update(['bill_signatures' => array_merge($settings->bill_signatures ?? [], [$side => array_values(array_unique($data['lines'] ?? []))])]);

        return response()->json(['lines' => $settings->signKeys($side)]);
    }

    public function saveDraft(Request $request, $side)
    {
        $this->allow('create');
        abort_unless(array_key_exists($side, self::SIDES), 404);

        $data = collect($request->except(['_token', 'new_attachments', 'bill_photo', 'attachments', 'remove_attachments', 'draft_id', 'after', 'correcting', 'reason', 'issue']))
            ->filter(fn ($v) => $v !== null && $v !== '')->all();
        // A sale or purchase: only the lines with an item or an amount are kept.
        if (isset($data['lines']) && is_array($data['lines'])) {
            $data['lines'] = array_values(array_filter($data['lines'], fn ($l) => is_array($l) && (! empty($l['account_item_id']) || (float) ($l['rate'] ?? 0) > 0)));
            if (! $data['lines']) {
                unset($data['lines']);
            }
        }
        if (empty($data['source']) && empty($data['amount']) && empty($data['party_id']) && empty($data['note']) && empty($data['lines'])) {
            throw ValidationException::withMessages(['draft' => __('Fill in something before keeping it for later.')]);
        }

        $draft = $request->filled('draft_id') ? BillDraft::open()->where('side', $side)->find($request->input('draft_id')) : null;
        $draft ? $draft->update(['data' => $data]) : BillDraft::create(['side' => $side, 'data' => $data, 'created_by' => Auth::id()]);

        return $this->backTo($side, __('Unfinished details saved. You can complete them later.'));
    }

    /** An unfinished entry dropped, with the reason kept. Balances are unchanged. */
    public function cancelDraft(Request $request, BillDraft $draft)
    {
        $this->allow('create');
        abort_unless($draft->status === 'draft', 404);
        $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => __('Enter a reason.')]);

        $draft->update(['status' => 'cancelled', 'cancel_reason' => trim($request->input('reason')), 'cancelled_by' => Auth::id(), 'cancelled_at' => now()]);

        return $this->backTo($draft->side, __('Unfinished entry cancelled. Balances are unchanged.'));
    }

    /**
     * A new bill. A sale or purchase is saved first ("जारी गर्न बाँकी"): it
     * touches neither stock nor money until it is issued (issue=1 issues it
     * at once). Income and expenses are kept at once, as before.
     */
    public function store(Request $request)
    {
        $side = $this->side($request);
        [$type, $kind] = self::SIDES[$side];
        $this->allow('create');
        $staged = self::staged($side);

        [$data, $meta, $simple] = $this->gather($request, $side);
        if ($side === 'sales') {
            // Refused now if the stock is not there; the batches are taken when it is issued.
            $this->allocateLines($data['lines']);
        }

        $invoice = DB::transaction(function () use ($data, $type, $kind, $side, $request, $meta, $simple, $staged) {
            [$sequence, $number] = Invoice::nextNumber($type, $side);

            $invoice = new Invoice([
                'type' => $type,
                'kind' => $kind,
                'sequence' => $sequence,
                'number' => $number,
                'created_by' => Auth::id(),
                'stage' => $staged ? Invoice::SAVED : Invoice::ISSUED,
            ]);
            $invoice->pos = $this->withPay($meta, $data, $staged);
            $this->fill($invoice, $data);

            if (! $staged) {
                $invoice->syncStock();
                $this->book($invoice, $meta['cheque'], (float) ($data['paid_now'] ?? 0), [
                    'method' => $data['payment_method'] ?? 'cash', 'account_id' => $meta['account']?->id, 'reference' => $data['payment_reference'] ?? null,
                ]);
                if ($simple) {
                    $this->syncWithheld($invoice, $simple);
                }
                $invoice->refreshPaid();
            }
            $this->attach($invoice, $request, $data);

            // A draft completed: it is done with.
            if ($request->filled('draft_id')) {
                BillDraft::open()->where('side', self::sideOf($invoice))->whereKey($request->input('draft_id'))->update(['status' => 'completed', 'invoice_id' => $invoice->id]);
            }

            return $invoice;
        });

        if ($staged && $request->boolean('issue')) {
            $this->issueBill($invoice);
        }

        return redirect()->route('accounts.bills.'.$side, $request->input('after') === 'new' ? ['new' => 1] : [])
            ->with([
                'alert-type' => 'success',
                'message' => $invoice->is_saved
                    ? __(':number saved — not issued yet', ['number' => $invoice->number])
                    : __(':number saved', ['number' => $invoice->number]),
                'saved_bill' => $invoice->id,
            ]);
    }

    /** A sale or purchase not issued yet, corrected freely — no reason, no approval. */
    public function update(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('create');
        abort_unless($this->isBill($invoice) && $invoice->is_saved, 404);

        [$data, $meta] = $this->gather($request, $side);
        if ($side === 'sales') {
            $this->allocateLines($data['lines']);
        }

        DB::transaction(function () use ($invoice, $data, $meta, $request) {
            $invoice->pos = $this->withPay($meta, $data, true) + array_intersect_key($invoice->pos ?? [], array_flip(['history']));
            $this->fill($invoice, $data);
            $this->attach($invoice, $request, $data);
        });

        if ($request->boolean('issue')) {
            $this->issueBill($invoice);
        }

        return redirect()->route('accounts.bills.'.$side)->with([
            'alert-type' => 'success',
            'message' => $invoice->is_saved ? __(':number saved — not issued yet', ['number' => $invoice->number]) : __(':number issued', ['number' => $invoice->number]),
            'saved_bill' => $invoice->id,
        ]);
    }

    /**
     * "मस्यौदा हटाउनुहोस्": a bill saved but not issued yet is still a draft —
     * nothing in the money or the stock — so it can be deleted (the reference
     * lets a draft go, after "यो मस्यौदा हटाउने?"). Issued bills cannot.
     */
    public function discard(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('create');
        abort_unless($this->isBill($invoice), 404);
        if (! $invoice->is_saved) {
            throw ValidationException::withMessages(['issue' => __(':number is already issued.', ['number' => $invoice->number])]);
        }
        DB::transaction(fn () => $invoice->delete());

        return redirect()->route('accounts.bills.'.$side)->with([
            'alert-type' => 'success', 'message' => $invoice->number.' — '.__('Draft deleted'),
        ]);
    }

    /** "बिल जारी गर्नुहोस्": the saved bill now moves the stock and the money, and is locked. */
    public function issue(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('create');
        abort_unless($this->isBill($invoice) && self::staged($side), 404);
        if (! $invoice->is_saved) {
            throw ValidationException::withMessages(['issue' => __(':number is already issued.', ['number' => $invoice->number])]);
        }

        $this->issueBill($invoice);

        return redirect()->route('accounts.bills.'.$side)->with([
            'alert-type' => 'success',
            'message' => __(':number issued', ['number' => $invoice->number]),
            'saved_bill' => $invoice->id,
            'issued_bill' => $invoice->id,
        ]);
    }

    /**
     * What is still owed on an issued bill, paid (purchases: "बाँकी रकम
     * तिर्नुहोस्") or received: amount, date, how, into / from which
     * account, reference and note.
     */
    public function pay(Request $request, Invoice $invoice)
    {
        $side = $this->side($request);
        $this->allow('create');
        abort_unless($this->isBill($invoice) && ! $invoice->is_saved, 404);

        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date|before_or_equal:today',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'money_account_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
        ], [
            'amount.required' => __('Enter the amount.'),
            'method.required' => __('Pick how it was paid.'),
        ]);
        if ($data['amount'] > $invoice->due + 0.001) {
            throw ValidationException::withMessages(['amount' => __('Only :due is due on this invoice.', ['due' => money($invoice->due)])]);
        }
        $account = ! empty($data['money_account_id']) ? MoneyAccount::active()->find($data['money_account_id']) : null;
        $this->checkAccount(['method' => $data['method'], 'account' => $account], (float) $data['amount'], false, $invoice->type === 'expense');
        if ($data['method'] === 'cheque' && blank($data['reference'] ?? null)) {
            throw ValidationException::withMessages(['reference' => __('Enter the cheque number.')]);
        }

        DB::transaction(function () use ($invoice, $data, $account) {
            $invoice->payments()->create([
                'type' => $invoice->type,
                'party_id' => $invoice->party_id,
                'date' => $data['date'],
                'amount' => round((float) $data['amount'], 2),
                'method' => self::METHODS[$data['method']] ?? 'cheque',
                'money_account_id' => $account?->id,
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $invoice->refreshPaid();
        });

        return redirect()->route('accounts.bills.'.$side)->with([
            'alert-type' => 'success', 'message' => __('Payment recorded'), 'saved_bill' => $invoice->id,
        ]);
    }

    /** The page's items again (after a product is added the products page's way). */
    public function items(Request $request, $side)
    {
        $this->allow('view');
        [$type] = self::SIDES[$side];
        $batches = $side === 'sales' ? Stock::batches() : collect();

        return response()->json(AccountItem::with(['stockProduct.items.category', 'category'])
            ->active()->whereHas('category', fn ($q) => $q->ofType($type)->active())
            ->orderBy('name')->get()->map(fn ($item) => $this->itemData($item, $side, $batches))->values());
    }

    /** Sales and purchases are saved first and issued after; income and expenses are kept at once. */
    public static function staged($side)
    {
        return in_array($side, ['sales', 'purchases'], true);
    }

    /**
     * The form checked and turned into what the invoice screens take, with
     * the page's own rules: on a sale or purchase the amount paid now must be
     * written (0 = all on credit), and credit needs a named customer or
     * supplier. Returns [data, meta, simple].
     */
    protected function gather(Request $request, $side)
    {
        [$type] = self::SIDES[$side];
        $staged = self::staged($side);
        if ($staged) {
            $request->validate(['paid_now' => 'required|numeric|min:0'], [
                'paid_now.required' => $side === 'sales' ? __('Enter the amount received, or press "Full amount".') : __('Enter the amount paid, or press "Full amount".'),
            ]);
        }

        $simple = $this->simple($request, $side);
        $meta = $this->prepare($request, $side);
        if ($simple) {
            $request->merge(['tax_percent' => $simple['tax_percent']]);
            $meta['pos'] = $simple['pos'] + $meta['pos'];
        }
        $data = $this->validated($request, $type);
        if ($meta['tax_amount'] !== null) {
            $data['tax_amount'] = $meta['tax_amount'];
        }
        $this->checkAccount($meta, (float) ($data['paid_now'] ?? 0), ! $staged && $simple !== null, $type === 'expense');

        if ($staged && empty($data['party_id'])) {
            [$attributes] = $this->compute($data);
            if ((float) ($data['paid_now'] ?? 0) + 0.001 < $attributes['total'] || $meta['cheque']) {
                throw ValidationException::withMessages(['party_id' => $side === 'sales'
                    ? __('Choose the customer for a credit sale.')
                    : __('Choose the supplier for a credit purchase.')]);
            }
        }

        return [$data, $meta, $simple];
    }

    /** The bill's extras, with — on a bill not issued yet — the money to book when it is. */
    protected function withPay(array $meta, array $data, $staged)
    {
        $pos = $meta['pos'];
        if (! $staged) {
            return $pos;
        }
        $pos['pay'] = [
            'amount' => round((float) ($data['paid_now'] ?? 0), 2),
            'method' => $data['payment_method'] ?? null,
            'account_id' => $meta['account']?->id,
            'reference' => $data['payment_reference'] ?? null,
            'cheque' => (bool) $meta['cheque'],
        ];
        // Nothing waits on a cheque until the bill is issued.
        $pos['cheque'] = 0;

        return $pos;
    }

    /** Money handed over with the bill: booked, or — a cheque — noted until it clears. */
    protected function book(Invoice $invoice, $cheque, float $amount, array $pay)
    {
        $amount = min($amount, $invoice->total);
        if ($cheque || $amount <= 0) {
            return;
        }
        $invoice->payments()->create([
            'type' => $invoice->type,
            'party_id' => $invoice->party_id,
            'date' => $invoice->date,
            'amount' => $amount,
            'method' => $pay['method'] ?? 'cash',
            'money_account_id' => $pay['account_id'] ?? null,
            'reference' => $pay['reference'] ?? null,
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * Issues a saved sale or purchase: a sale's lines go out soonest expiry
     * first (as the stock stands now), the stock moves, the money handed
     * over is booked, and from now on it changes only through a correction.
     */
    protected function issueBill(Invoice $invoice)
    {
        $side = self::sideOf($invoice);

        DB::transaction(function () use ($invoice, $side) {
            $invoice->refresh();
            $pos = $invoice->pos ?? [];
            $pay = $pos['pay'] ?? [];

            if ($side === 'sales') {
                $lines = $invoice->lines()->get()->map(fn ($l) => [
                    'id' => $l->id, 'account_item_id' => $l->account_item_id, 'description' => $l->description,
                    'quantity' => (float) $l->quantity, 'rate' => (float) $l->rate, 'batch' => $l->batch, 'expiry_date' => $l->expiry_date?->toDateString(),
                ])->all();
                $this->fill($invoice, ['lines' => $this->allocateLines($lines)] + $this->header($invoice));
            }

            unset($pos['pay']);
            $cheque = ! empty($pay['cheque']);
            if ($cheque) {
                $pos['cheque'] = round(min((float) ($pay['amount'] ?? 0), $invoice->total), 2);
            }
            $invoice->pos = $pos;
            $invoice->stage = Invoice::ISSUED;
            $invoice->issued_at = now();
            $invoice->issued_by = Auth::id();
            $invoice->save();

            $invoice->syncStock();
            $this->book($invoice, $cheque, (float) ($pay['amount'] ?? 0), $pay);
            $invoice->refreshPaid();
        });

        return $invoice;
    }

    /** A bill's header as the invoice screens fill it. */
    protected function header(Invoice $invoice)
    {
        return [
            'party_id' => $invoice->party_id, 'bill_number' => $invoice->bill_number, 'minute_id' => $invoice->minute_id,
            'date' => $invoice->date->toDateString(), 'due_date' => $invoice->due_date?->toDateString(), 'note' => $invoice->note,
            'discount' => $invoice->discount, 'tax_percent' => $invoice->tax_percent,
            'tax_amount' => ! empty(($invoice->pos ?? [])['taxes']) ? $invoice->tax_amount : null,
        ];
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
        // Not issued yet: corrected freely, without a reason (update).
        if ($invoice->is_saved) {
            throw ValidationException::withMessages(['reason' => __(':number is not issued yet: correct it directly.', ['number' => $invoice->number])]);
        }

        $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => __('Write why the bill is being corrected.')]);
        if (BillCorrection::pending()->where('invoice_id', $invoice->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('A correction of :number is already waiting for approval.', ['number' => $invoice->number])]);
        }

        $simple = $this->simple($request, $side, true);
        $meta = $this->prepare($request, $side);
        if ($simple) {
            $request->merge(['tax_percent' => $simple['tax_percent']]);
        }
        $data = $this->validated($request, $invoice->type, $invoice);
        $data['reference_note'] = $meta['pos']['reference_note'];
        // The page's links and taxes, kept with the bill as corrected.
        $data['links'] = array_intersect_key($meta['pos'], array_flip(['agreement_id', 'agreement_label', 'budget', 'taxes', 'tax']));
        if ($meta['tax_amount'] !== null) {
            $data['tax_amount'] = $meta['tax_amount'];
        }
        if ($simple) {
            $data['simple'] = $simple;
        }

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
        $total = isset($data['tax_amount'])
            ? round($subtotal - $discount + $data['tax_amount'], 2)
            : round(($subtotal - $discount) * (1 + ($data['tax_percent'] ?? 0) / 100), 2);
        // Tax deducted at source follows the corrected amount; money paid does not.
        $paid = $invoice->paid;
        if (! empty($data['simple'])) {
            $paid = round($paid - $invoice->payments()->whereIn('method', Payment::TAX_METHODS)->sum('amount') + $data['simple']['withheld'], 2);
        }
        if ($total + 0.001 < $paid) {
            throw ValidationException::withMessages(['reason' => __('The total cannot be less than the :paid already paid. Remove a payment first.', ['paid' => money($invoice->paid)])]);
        }

        DB::transaction(function () use ($invoice, $data, $correction, $note) {
            $pos = $invoice->pos ?? [];
            $pos['reference_note'] = $data['reference_note'] ?? ($pos['reference_note'] ?? '');
            if (array_key_exists('links', $data)) {
                $pos = array_diff_key($pos, array_flip(['agreement_id', 'agreement_label', 'budget', 'taxes', 'tax'])) + $data['links'];
            }
            if (! empty($data['simple'])) {
                $pos = $data['simple']['pos'] + $pos;
            }
            $invoice->pos = $pos;
            $this->fill($invoice, collect($data)->except(['simple', 'links'])->all());
            $invoice->syncStock();
            if (! empty($data['simple'])) {
                $this->syncWithheld($invoice, $data['simple']);
            }
            $invoice->payments()->update(['party_id' => $invoice->party_id]);
            $invoice->refreshPaid();

            $correction->update([
                'status' => 'approved', 'decided_by' => Auth::id(), 'decided_at' => now(), 'decision_note' => $note,
            ]);
        });
    }

    /**
     * Turns the page's own fields into what the invoice screens take:
     * discount in % becomes an amount, the taxes picked become their amount
     * (and the percentage they come to), the method becomes the one booked.
     * Returns what the bill keeps besides (cheque, account, reference
     * description, agreement, budget programme, taxes).
     *
     * Taxes: one or more of the office's rates in force, each on the net
     * amount or compound (on the net plus the taxes before it), as the
     * reference's "＋ कर छान्नुहोस्" has them. An older form's single
     * tax_rate_id is one tax on the net amount.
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

        $picked = collect($request->input('taxes', []))->filter(fn ($t) => ! empty($t['id']))->values();
        if ($picked->isEmpty() && $request->filled('tax_rate_id')) {
            $picked = collect([['id' => $request->input('tax_rate_id'), 'basis' => 'net']]);
        }
        $net = max(0, round($subtotal - min($discount, $subtotal), 2));
        $taxes = [];
        $taxTotal = 0.0;
        foreach ($picked as $row) {
            $rate = TaxRate::inForce($taxSide)->find($row['id']);
            if (! $rate) {
                throw ValidationException::withMessages(['tax_rate_id' => __('That tax rate is not in force today.')]);
            }
            if (collect($taxes)->contains('id', $rate->id)) {
                throw ValidationException::withMessages(['tax_rate_id' => __(':tax is picked twice.', ['tax' => $rate->label])]);
            }
            $basis = ($row['basis'] ?? 'net') === 'compound' ? 'compound' : 'net';
            $base = $basis === 'compound' ? $net + $taxTotal : $net;
            $amount = round($base * $rate->rate / 100, 2);
            $taxes[] = ['id' => $rate->id, 'name' => $rate->name, 'rate' => (float) $rate->rate, 'basis' => $basis, 'amount' => $amount];
            $taxTotal = round($taxTotal + $amount, 2);
        }
        // कर सेटिङ / VAT १३% chosen where the office keeps no 13% rate: a plain 13% VAT on the net amount.
        if (! $taxes && (string) $request->input('vat') === '13') {
            $taxes[] = ['id' => null, 'name' => 'VAT', 'rate' => 13.0, 'basis' => 'net', 'amount' => round($net * 0.13, 2)];
            $taxTotal = $taxes[0]['amount'];
        }
        // One tax on the net amount is a plain percentage; more, or compound, keep their exact amount.
        $exact = count($taxes) > 1 || ($taxes[0]['basis'] ?? 'net') === 'compound';
        $percent = count($taxes) === 1 && ! $exact ? $taxes[0]['rate'] : ($net > 0 ? round($taxTotal / $net * 100, 2) : 0);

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

        // The agreement it was made under (an "agreements" office record), when the office keeps them.
        $agreement = null;
        if ($request->filled('agreement_id') && Office::uses('agreements')) {
            $record = OfficeRecord::ofModule('agreements')->find($request->input('agreement_id'));
            if (! $record) {
                throw ValidationException::withMessages(['agreement_id' => __('Select an agreement from the list.')]);
            }
            $agreement = $record;
        }

        // A purchase may belong to a programme of an approved budget (income and expenses: simple()).
        $budget = null;
        if ($side === 'purchases' && $request->filled('budget_program')) {
            $found = collect(self::programs())->firstWhere('key', $request->input('budget_program'));
            if (! $found) {
                throw ValidationException::withMessages(['budget_program' => __('Select a program from an approved budget.')]);
            }
            [$budgetId, $index] = array_map('intval', explode(':', $found['key']));
            $budget = ['budget_id' => $budgetId, 'program' => $index, 'label' => $found['label']];
        }

        $request->merge([
            'discount' => $discount,
            'tax_percent' => $percent,
            'payment_method' => $method ? (self::METHODS[$method] ?? 'cheque') : null,
        ]);

        return [
            'account' => $account,
            'method' => $method,
            'cheque' => $cheque,
            'tax_amount' => $exact ? $taxTotal : null,
            'pos' => array_filter([
                'method' => $paid > 0 ? $method : 'credit',
                'tax' => $taxes ? implode(' + ', array_map(fn ($t) => $t['name'].' '.($t['rate'] + 0).'%'.($t['basis'] === 'compound' ? ' ('.__('compound').')' : ''), $taxes)) : null,
                'taxes' => $taxes ?: null,
                'account' => $account?->label,
                'account_id' => $account?->id,
                'cheque' => $cheque ? round($paid, 2) : 0,
                'reference' => trim((string) $request->input('payment_reference')),
                'reference_note' => trim((string) $request->input('reference_note')),
                // As the POS keeps it: pos.agreement_id, with its label for the records.
                'agreement_id' => $agreement?->id,
                'agreement_label' => $agreement ? trim(($agreement->reference ? $agreement->reference.' · ' : '').$agreement->title) : null,
                'budget' => $budget,
            ], fn ($v) => $v !== null),
        ];
    }

    /**
     * Income and Expenses as the reference has them: one source (or
     * heading), one amount, how tax is handled, and how much has been
     * received / paid. Turned into the one-line bill the books keep.
     *
     *   none       no tax recorded now
     *   withheld   the payer deducted tax (TDS) — it settles part of the
     *              bill without money moving; on income it is advance tax
     *              we claim back, or final tax borne; on an expense, tax we
     *              now owe the tax office
     *   self       we pay the tax ourselves from this amount: tax expense
     *              and tax payable; what changed hands is unchanged
     *   collected  tax charged on top (VAT and the like): it goes on the bill
     *
     * Returns what store / correct keep besides, or null for a bill with lines.
     */
    protected function simple(Request $request, $side, $correcting = false)
    {
        if (! in_array($side, ['income', 'expenses'], true) || ! $request->boolean('simple')) {
            return null;
        }
        [$type] = self::SIDES[$side];

        // One of the reference's own headings: the item is made the first time.
        $fixed = str_starts_with((string) $request->input('source'), 'fixed:') ? substr($request->input('source'), 6) : null;
        if ($fixed !== null && isset(self::HEADINGS[$side][$fixed])) {
            $category = AccountCategory::firstOrCreate(['type' => $type, 'name' => 'मुख्य शीर्षक'], ['status' => 1]);
            $item = AccountItem::firstOrCreate(['account_category_id' => $category->id, 'name' => self::HEADINGS[$side][$fixed][0]], ['rate' => 0, 'status' => 1]);
            $request->merge(['source' => $item->id]);
        }

        $data = $request->validate([
            'party_id' => 'required',
            'source' => ['required', $this->ours('account_items')],
            'description' => 'nullable|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'tax_mode' => 'required|in:none,withheld,self,collected',
            'tax_rate' => 'nullable|required_unless:tax_mode,none,withheld|numeric|min:0|max:100',
            'withheld_amount' => 'nullable|numeric|min:0.01',
            'withholding_type' => 'nullable|in:advance,final',
            'withholding_reference' => 'nullable|string|max:100',
            'receipt_state' => 'required|in:received,partial,due',
            'received' => 'nullable|numeric|min:0',
            'budget_program' => 'nullable|string|max:40',
        ], [
            'party_id.required' => $type === 'income' ? __('Choose who paid this income.') : __('Choose who was paid.'),
            'source.required' => $type === 'income' ? __('Pick where the income came from.') : __('Pick what the money was spent on.'),
            'receipt_state.required' => __('Say whether the money has changed hands.'),
            'tax_rate.required_unless' => __('Enter the tax rate.'),
        ]);

        $source = AccountItem::with('category')->find($data['source']);
        if (! $source || $source->category?->type !== $type) {
            throw ValidationException::withMessages(['source' => __('That heading is not for this page.')]);
        }

        $net = round((float) $data['amount'], 2);
        $mode = $data['tax_mode'];
        $rate = $mode === 'none' ? 0.0 : (float) ($data['tax_rate'] ?? 0);
        $calculated = round($net * $rate / 100, 2);
        $tax = $mode === 'collected' ? $calculated : 0.0;
        $gross = round($net + $tax, 2);
        $state = $data['receipt_state'];
        // काटिएको कर (रु.): the amount on the certificate when typed, else rate × amount.
        // With an added tax (or one paid oneself) the payer may also have withheld some, as the reference allows both.
        $typed = $mode !== 'none' && isset($data['withheld_amount']) ? round((float) $data['withheld_amount'], 2) : null;
        if ($mode === 'withheld' && $typed === null && $rate <= 0) {
            throw ValidationException::withMessages(['tax_rate' => __('Enter the tax rate.')]);
        }
        if ($typed !== null && $typed >= $gross) {
            throw ValidationException::withMessages(['withheld_amount' => __('The tax withheld must be less than the total.')]);
        }
        $withheld = $state === 'due' ? 0.0 : ($mode === 'withheld' ? ($typed ?? $calculated) : ($typed ?? 0.0));
        $payable = round($gross - $withheld, 2);
        $received = match ($state) {
            'due' => 0.0,
            'received' => $payable,
            default => round((float) ($data['received'] ?? 0), 2),
        };
        // A correction changes the bill only: money already taken stays as it is.
        if ($correcting) {
            $received = 0.0;
        } elseif ($state === 'partial' && ($received <= 0 || $received >= $payable)) {
            throw ValidationException::withMessages(['received' => __('A part payment is more than nothing and less than :amount.', ['amount' => money($payable)])]);
        }

        // The budget programme it belongs to, if any: only from an approved budget.
        $budget = null;
        if (! empty($data['budget_program'])) {
            $budget = collect(self::programs())->firstWhere('key', $data['budget_program']);
            if (! $budget) {
                throw ValidationException::withMessages(['budget_program' => __('Select a program from an approved budget.')]);
            }
            [$budgetId, $index] = array_map('intval', explode(':', $budget['key']));
            $budget = ['budget_id' => $budgetId, 'program' => $index, 'label' => $budget['label']];
        }

        $request->merge([
            'lines' => [['account_item_id' => $source->id, 'description' => trim((string) ($data['description'] ?? '')) ?: $source->name, 'quantity' => 1, 'rate' => $net]],
            'discount' => 0,
            'discount_type' => 'amount',
            'tax_rate_id' => null,
            'paid_now' => $received,
        ]);
        if ($received <= 0) {
            $request->merge(['method' => null]);
        }

        return [
            'tax_percent' => $mode === 'collected' ? $rate : 0,
            'withheld' => $withheld,
            'withholding_type' => $data['withholding_type'] ?? 'advance',
            'pos' => [
                'tax_mode' => $mode,
                'tax_rate' => $rate,
                'withheld' => $withheld,
                'withholding_type' => $withheld > 0 ? ($data['withholding_type'] ?? 'advance') : null,
                'withholding_reference' => $withheld > 0 ? (trim((string) ($data['withholding_reference'] ?? '')) ?: null) : null,
                'self_tax' => $mode === 'self' ? $calculated : 0,
                'receipt_state' => $state,
                'budget' => $budget,
            ],
        ];
    }

    /** The tax deducted at source on a bill, as the part-settlement it is (one per bill). */
    protected function syncWithheld(Invoice $invoice, array $simple)
    {
        $method = $invoice->type === 'income' && $simple['withholding_type'] === 'final' ? 'tds_final' : 'tds';
        $existing = $invoice->payments()->whereIn('method', Payment::TAX_METHODS)->first();

        if ($simple['withheld'] <= 0) {
            $existing?->delete();

            return;
        }

        $values = [
            'type' => $invoice->type, 'party_id' => $invoice->party_id, 'date' => $invoice->date,
            'amount' => $simple['withheld'], 'method' => $method,
            'reference' => $simple['pos']['withholding_reference'] ?? null, 'note' => __('Tax deducted at source'),
        ];
        $existing ? $existing->update($values) : $invoice->payments()->create($values + ['created_by' => Auth::id()]);
    }

    /**
     * Bank, wallet and cheque name the office's own account the money went
     * to. On Income / Expenses ($free) cash names a cash account too, when
     * the office keeps one ("रकम जम्मा भएको खाता *"); a cash account may be
     * named on any bill. Money paid out in cash cannot be more than that cash
     * account holds ("नगद मौज्दात अपुग छ।").
     */
    protected function checkAccount(array $meta, float $paid, $free = false, $out = false)
    {
        if ($paid > 0 && $meta['method'] === 'cash' && $meta['account']) {
            if ($meta['account']->kind !== 'cash') {
                throw ValidationException::withMessages(['money_account_id' => __('Pick the account the money is received into.')]);
            }
            if ($out) {
                $ledger = new Ledger;
                $id = $ledger->moneyFor('cash', $meta['account']->id);
                $cash = is_int($id) ? (float) ($ledger->balances()->get($id)['closing'] ?? 0) : null;
                if ($cash !== null && $cash < $paid - 0.004) {
                    throw ValidationException::withMessages(['money_account_id' => 'नगद मौज्दात अपुग छ। / Insufficient cash balance (Rs. '.money(max(0, $cash)).').']);
                }
            }
        }
        if ($free && $paid > 0 && $meta['method'] === 'cash' && MoneyAccount::active()->where('kind', 'cash')->exists()
            && (! $meta['account'] || $meta['account']->kind !== 'cash')) {
            throw ValidationException::withMessages(['money_account_id' => __('Pick the account the money is received into.')]);
        }
        if ($paid <= 0 || ! in_array($meta['method'], ['bank', 'wallet', 'cheque'], true)) {
            return;
        }
        $kind = $meta['method'] === 'wallet' ? 'wallet' : 'bank';
        if (! $meta['account'] || ! $meta['account']->usable || ! $meta['account']->complete || $meta['account']->kind !== $kind) {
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
            if (! $item || ! $item->stockProduct || $item->stockProduct->keep_stock === false) {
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
                ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid), 0) as paid, COALESCE(SUM(total - tax_amount), 0) as net')->first();

            return ['count' => (int) $row->count, 'total' => (float) $row->total, 'paid' => (float) $row->paid, 'due' => round($row->total - $row->paid, 2), 'net' => round((float) $row->net, 2)];
        })->all();
    }

    protected function itemData(AccountItem $item, $side, $batches)
    {
        $stock = $item->stockProduct;
        // A product not kept in stock is billed like a service: no stock figure, never out of stock.
        $tracked = $stock && $stock->keep_stock !== false;
        $lots = $tracked && $side === 'sales' ? Stock::saleable($stock, $batches) : [];

        return [
            'id' => $item->id,
            'name' => $item->name,
            'code' => $stock?->sku,
            'unit' => $item->unit ?: $stock?->unit,
            'rate' => (float) $item->rate,
            'category' => $item->account_category_id,
            'categoryName' => $item->category?->name,
            'stock' => $tracked ? ($side === 'sales' ? round(collect($lots)->sum('quantity'), 3) : (float) $stock->quantity) : null,
            'lots' => collect($lots)->filter(fn ($l) => $l['batch'])->values(),
            'track' => $tracked && $stock->track_expiry,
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

    protected function billData(Invoice $bill, $pending, $corrected = false)
    {
        $pos = $bill->pos ?? [];
        $payment = $bill->payments->first();
        $pay = $pos['pay'] ?? null;
        $status = $bill->status === 'paid' ? 'paid' : ($bill->is_overdue ? 'overdue' : $bill->status);
        $side = self::sideOf($bill);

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
            'stage' => $bill->stage ?? Invoice::ISSUED,
            'issuedAt' => $bill->issued_at ? bs_date($bill->issued_at).' '.$bill->issued_at->format('H:i') : null,
            'issuedBy' => $bill->issuer?->name,
            'createdBy' => $bill->creator?->name,
            'corrected' => $corrected,
            // Not issued yet: what will be booked when it is.
            'pay' => $pay,
            'paidNow' => $pay ? (float) $pay['amount'] : null,
            'method' => $pos['method'] ?? $payment?->method ?? 'credit',
            'accountId' => $pos['account_id'] ?? $payment?->money_account_id,
            'account' => $pos['account'] ?? $payment?->moneyAccount?->label,
            'cheque' => (float) ($pos['cheque'] ?? 0),
            'chequeStatus' => $pos['cheque_status'] ?? null,
            'reference' => $pos['reference'] ?? $payment?->reference,
            'referenceNote' => $pos['reference_note'] ?? '',
            'taxName' => $pos['tax'] ?? null,
            'taxes' => $pos['taxes'] ?? null,
            'agreementId' => $pos['agreement_id'] ?? null, 'agreement' => $pos['agreement_label'] ?? null,
            'partyCode' => $bill->party?->code, 'partyPhone' => $bill->party?->phone, 'partyAddress' => $bill->party?->address, 'partyPan' => $bill->party?->tax_number,
            'taxMode' => $pos['tax_mode'] ?? null, 'taxRate' => (float) ($pos['tax_rate'] ?? 0),
            'withheld' => (float) ($pos['withheld'] ?? 0), 'withholdingType' => $pos['withholding_type'] ?? null, 'withholdingRef' => $pos['withholding_reference'] ?? null,
            'selfTax' => (float) ($pos['self_tax'] ?? 0), 'receiptState' => $pos['receipt_state'] ?? null,
            'budget' => isset($pos['budget']['budget_id']) ? $pos['budget']['budget_id'].':'.$pos['budget']['program'] : null, 'budgetLabel' => $pos['budget']['label'] ?? null,
            'lines' => $bill->lines->map(fn ($l) => [
                'id' => $l->id, 'account_item_id' => $l->account_item_id, 'name' => $l->description,
                'qty' => (float) $l->quantity, 'unit' => $l->item?->unit ?: $l->item?->stockProduct?->unit, 'rate' => (float) $l->rate,
                'amount' => (float) $l->amount, 'batch' => $l->batch, 'expiry' => $l->expiry_date?->toDateString(),
                'category' => $l->account_category_id,
            ])->values(),
            'attachments' => $bill->attachments->count(),
            'files' => $bill->attachments->map(fn ($a) => ['name' => $a->name, 'url' => $a->url])->values(),
            'payments' => $bill->payments->map(fn ($p) => [
                'date' => $p->date?->toDateString(), 'bs' => $p->date ? bs_date($p->date) : null, 'amount' => (float) $p->amount,
                'method' => $p->method, 'account' => $p->moneyAccount?->label, 'reference' => $p->reference, 'note' => $p->note,
            ])->values(),
            'pending' => $pending,
            'show' => route('accounts.invoices.show', $bill),
            'print' => route('accounts.invoices.print', $bill),
            'returns' => in_array($side, ['sales', 'purchases'], true) && \Illuminate\Support\Facades\Route::has('accounts.returns.index')
                ? route('accounts.returns.index', ['bill' => $bill->id, 'side' => $side === 'sales' ? 'sales' : 'purchase']) : null,
            'dues' => route('accounts.receivables.index', $side === 'sales' || $side === 'income' ? [] : ['side' => 'payable']),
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
            'afterTotal' => isset($after['tax_amount']) ? round($subtotal - $discount + $after['tax_amount'], 2) : round(($subtotal - $discount) * (1 + ($after['tax_percent'] ?? 0) / 100), 2),
            'afterLines' => collect($after['lines'] ?? [])->map(fn ($l) => ['name' => ($l['description'] ?? '') ?: (AccountItem::find($l['account_item_id'] ?? 0)?->name ?? ''), 'qty' => (float) $l['quantity'], 'rate' => (float) $l['rate']])->values(),
            'approve' => route('accounts.bill-corrections.approve', $c),
            'reject' => route('accounts.bill-corrections.reject', $c),
        ];
    }
}
