<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\MoneyAccount;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\PosHold;
use App\Models\TaxRate;
use App\Support\Accounts\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The counter: pick goods off a grid into a cart, take the money and post
 * it. It makes an ordinary sales bill — the same as one typed on the sales
 * form — so the stock, the customer's balance and the reports all follow.
 *
 * Goods go out soonest expiry first (FEFO), one bill line per batch, and an
 * expired batch is never sold. A cheque is written on the bill but not
 * counted as received: the bill stays due until the cheque clears and the
 * payment is recorded.
 */
class PosController extends Controller
{
    use GuardsAccounts;

    /** How the counter is paid => the payment method it is booked as (cheque: not booked yet). */
    public const METHODS = ['cash' => 'cash', 'bank' => 'bank', 'wallet' => 'online', 'cheque' => null];

    /** POS bills listed on the page, newest first. */
    protected const RECORDS = 500;

    /** How old a sale made offline may be when it is finally sent in. */
    public const OFFLINE_DAYS = 30;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'pos';
            $this->needs('pos', 'income');

            return $next($request);
        });
    }

    /** The counter, with its held orders and the POS sales records below it, as on the reference page. */
    public function index(Request $request)
    {
        return $this->page('counter');
    }

    /** The POS sales records on their own (a deep link): search, filters, CSV and each receipt. */
    public function sales(Request $request)
    {
        return $this->page('sales');
    }

    protected function page($mode)
    {
        $this->allow('view');

        $items = $this->saleItems();
        $batches = Stock::batches();

        return view('accounts.pos.index', [
            'products' => $items->map(fn ($item) => $this->product($item, $batches))->values(),
            'customers' => Party::ofType('customer')->active()->orderBy('name')->get(['id', 'name', 'code', 'phone'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code ?: $c->phone])->values(),
            'accounts' => $this->accounts()->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'name' => $a->label])->values(),
            'taxes' => TaxRate::inForce('sales')->orderBy('name')->get()
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'rate' => $t->rate])->values(),
            'mode' => $mode,
            'holds' => $mode === 'counter' ? PosHold::latest('id')->get()->map(fn ($h) => $this->heldOrder($h))->values() : collect(),
            'sales' => Invoice::with(['party', 'lines.item.category', 'lines.item.stockProduct', 'payments.moneyAccount', 'minute'])
                ->ofType('income')->where('source', 'pos')
                ->latest('id')->limit(self::RECORDS)->get()
                ->map(fn ($invoice) => $this->bill($invoice))->values(),
            'decisions' => Office::uses('minutes')
                ? Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date', 'summary'])
                    ->map(fn ($m) => [
                        'id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'summary' => $m->summary,
                        'date' => $m->date?->toDateString(), 'bs' => $m->date ? bs_date($m->date) : null,
                    ])->values()
                : null,
            'agreements' => Office::uses('agreements')
                ? $this->agreements()->map(fn ($r) => [
                    'id' => $r->id, 'title' => $r->title, 'number' => $r->reference, 'summary' => $r->body, 'party' => $r->party,
                    'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : null,
                ])->values()
                : null,
            // Photos for the banner over the counter: set by the super admin on the client form only.
            'banners' => collect(Office::current()?->pos_banners ?? [])->filter()->map(fn ($path) => getImage($path))->values(),
            'settings' => InvoiceSetting::current(),
            'related' => $this->related(),
            // Sales made offline wait in this browser, tagged with the office and login they belong to.
            'office' => Office::current()?->id,
            'user' => Auth::id(),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');
        $this->allow('create', 'income');

        $data = $request->validate([
            'party_id' => ['nullable', $this->ours('parties')->where('type', 'customer')],
            'lines' => 'required|array|min:1',
            'lines.*.item' => ['required', $this->ours('account_items')],
            'lines.*.qty' => 'required|numeric|min:0.001',
            'discount' => 'nullable|numeric|min:0',
            'tax_rate_id' => ['nullable', $this->ours('tax_rates')],
            'method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'tendered' => 'nullable|numeric|min:0',
            'account_id' => ['nullable', $this->ours('money_accounts')],
            'reference' => 'nullable|string|max:100',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', $this->agreementRule()],
            'reference_note' => 'nullable|string|max:4000',
            // The counter's own id for the sale: the same sale sent twice is booked once.
            'client_ref' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            // A sale made while the counter was offline, sent when the internet came back.
            'offline' => 'nullable|boolean',
            'sold_on' => 'nullable|date|before_or_equal:today|after_or_equal:'.today()->subDays(self::OFFLINE_DAYS)->toDateString(),
            'lines.*.rate' => 'nullable|numeric|min:0.01',
        ], [
            'lines.required' => __('Pick goods first.'),
            'sold_on.after_or_equal' => __('This offline sale is more than :days days old. Enter it on the sales page instead.', ['days' => self::OFFLINE_DAYS]),
        ]);

        $ref = $data['client_ref'] ?? null;
        if ($ref && $existing = $this->byRef($ref)) {
            // Already booked (the reply was lost, or the counter sent it again): hand back the same bill.
            return $this->posted($request, $existing, collect());
        }

        // Offline: the sale keeps the day it was made and the prices the counter showed then.
        $offline = (bool) ($data['offline'] ?? false);
        $date = $offline && ! empty($data['sold_on']) ? \Illuminate\Support\Carbon::parse($data['sold_on'])->startOfDay() : today();
        $rates = $offline ? collect($data['lines'])->filter(fn ($l) => isset($l['rate']))->mapWithKeys(fn ($l) => [(int) $l['item'] => round((float) $l['rate'], 2)]) : collect();

        $items = $this->saleItems(false)->whereIn('id', collect($data['lines'])->pluck('item'))->keyBy('id');
        $batches = Stock::batches();

        // Same goods twice in the cart count once.
        $lines = collect($data['lines'])->groupBy('item')
            ->map(fn ($group, $id) => ['item' => $items[$id] ?? AccountItem::find($id), 'qty' => round($group->sum(fn ($l) => (float) $l['qty']), 3)])
            ->values();

        $cost = 0.0;
        $rows = collect();
        foreach ($lines as ['item' => $item, 'qty' => $qty]) {
            if (! $item->status || $item->category?->type !== 'income') {
                throw ValidationException::withMessages(['lines' => __(':name is not for sale.', ['name' => $item->name])]);
            }
            $rate = (float) ($rates[$item->id] ?? $item->rate);
            if ($rate <= 0) {
                throw ValidationException::withMessages(['lines' => __('Set the selling price of :name first.', ['name' => $item->name])]);
            }
            $unitCost = $item->stockProduct?->cost;
            if ($unitCost !== null && $rate < $unitCost) {
                throw ValidationException::withMessages(['lines' => __(':name sells below its cost.', ['name' => $item->name])]);
            }
            $cost += $qty * ($unitCost ?? 0);

            foreach ($this->allocate($item, $qty, $batches) as $part) {
                $rows->push([
                    'account_item_id' => $item->id,
                    'account_category_id' => $item->account_category_id,
                    'description' => $item->name,
                    'quantity' => $part['quantity'],
                    'rate' => $rate,
                    'batch' => $part['batch'],
                    'expiry_date' => $part['expiry'],
                    'amount' => round($part['quantity'] * $rate, 2),
                ]);
            }
        }

        $subtotal = round($rows->sum('amount'), 2);
        $discount = round((float) ($data['discount'] ?? 0), 2);
        if ($discount > 0 && $discount >= $subtotal) {
            throw ValidationException::withMessages(['discount' => __('The discount must be less than the subtotal.')]);
        }
        if ($subtotal - $discount < round($cost, 2) - 0.001) {
            throw ValidationException::withMessages(['discount' => __('The discount puts the sale below cost.')]);
        }

        $taxRate = null;
        if (! empty($data['tax_rate_id'])) {
            $taxRate = TaxRate::inForce('sales')->find($data['tax_rate_id']);
            if (! $taxRate) {
                throw ValidationException::withMessages(['tax_rate_id' => __('That tax rate is not in force for sales today.')]);
            }
        }
        $taxPercent = $taxRate ? (float) $taxRate->rate : 0.0;
        $tax = round(($subtotal - $discount) * $taxPercent / 100, 2);
        $total = round($subtotal - $discount + $tax, 2);

        $tendered = round((float) ($data['tendered'] ?? 0), 2);
        $method = $data['method'] ?? null;
        if ($tendered > 0 && ! $method) {
            throw ValidationException::withMessages(['method' => __('Pick how it was paid.')]);
        }
        if ($method && $method !== 'cash' && $tendered > $total) {
            throw ValidationException::withMessages(['tendered' => __('A non-cash payment cannot be more than the total.')]);
        }
        if ($method === 'cheque' && $tendered > 0 && blank($data['reference'] ?? null)) {
            throw ValidationException::withMessages(['reference' => __('Enter the cheque number.')]);
        }

        // Bank, wallet and cheque name the office's own account the money goes into.
        $account = null;
        if ($tendered > 0 && in_array($method, ['bank', 'wallet', 'cheque'], true)) {
            $account = ! empty($data['account_id']) ? $this->accounts()->firstWhere('id', (int) $data['account_id']) : null;
            if (! $account || $account->kind !== ($method === 'wallet' ? 'wallet' : 'bank')) {
                throw ValidationException::withMessages(['account_id' => __('Pick the account the money is received into.')]);
            }
        }

        $cheque = $method === 'cheque' ? min($tendered, $total) : 0.0;
        $received = $method && $method !== 'cheque' ? min($tendered, $total) : 0.0;
        $change = $method === 'cash' ? max(0.0, round($tendered - $total, 2)) : 0.0;
        $balance = round($total - $received, 2);

        // Selling on credit, or on a cheque, needs someone to owe it, within their limit.
        $party = ! empty($data['party_id']) ? Party::find($data['party_id']) : null;
        if ($balance > 0 || $cheque > 0) {
            if (! $party) {
                throw ValidationException::withMessages(['party_id' => __('Pick the customer to sell on credit or by cheque.')]);
            }
            if ($party->credit_limit && $party->balance + $balance > $party->credit_limit + 0.001) {
                throw ValidationException::withMessages([
                    'party_id' => __(':name would owe :owed, over the credit limit of :limit.', [
                        'name' => $party->name, 'owed' => money($party->balance + $balance), 'limit' => money($party->credit_limit),
                    ]),
                ]);
            }
        }

        try {
            $invoice = DB::transaction(function () use ($rows, $party, $subtotal, $discount, $taxRate, $taxPercent, $tax, $total, $received, $cheque, $change, $tendered, $method, $account, $data, $ref, $offline, $date) {
                [$sequence, $number] = Invoice::nextNumber('income');
                $reference = trim((string) ($data['reference'] ?? ''));

                $invoice = Invoice::create([
                    'type' => 'income',
                    'source' => 'pos',
                    'client_ref' => $ref,
                    'sequence' => $sequence,
                    'number' => $number,
                    'party_id' => $party?->id,
                    'minute_id' => $data['minute_id'] ?? null,
                    'date' => $date,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'tax_percent' => $taxPercent,
                    'tax_amount' => $tax,
                    'total' => $total,
                    'note' => ($offline ? __('POS sale (made offline)') : __('POS sale'))
                        .($cheque > 0 ? ' · '.__('Cheque :number of :amount awaiting clearance', ['number' => $reference, 'amount' => money($cheque)]) : ''),
                    'pos' => [
                        'method' => $tendered > 0 ? $method : 'credit',
                        'tendered' => $tendered,
                        'change' => $change,
                        'reference' => $reference,
                        'cheque' => $cheque,
                        'account' => $account?->label,
                        'account_id' => $account?->id,
                        'tax' => $taxRate?->label,
                        'reference_note' => trim((string) ($data['reference_note'] ?? '')),
                        'agreement_id' => $data['agreement_id'] ?? null,
                        // Made with no internet: when it was sent in, for the records.
                        'offline' => $offline,
                        'synced_at' => $offline ? now()->toDateTimeString() : null,
                    ],
                    'created_by' => Auth::id(),
                ]);
                $invoice->lines()->createMany($rows->all());
                $invoice->syncStock();

                if ($received > 0) {
                    $invoice->payments()->create([
                        'type' => 'income',
                        'party_id' => $invoice->party_id,
                        'date' => $invoice->date,
                        'amount' => $received,
                        'method' => self::METHODS[$method],
                        'money_account_id' => $account?->id,
                        'reference' => $reference ?: null,
                        'created_by' => Auth::id(),
                    ]);
                }

                return $invoice->refreshPaid();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Two sends of the same sale at once: the second finds the first one's bill.
            if ($ref && $existing = $this->byRef($ref)) {
                return $this->posted($request, $existing, collect());
            }
            throw $e;
        }

        return $this->posted($request, $invoice, $rows->pluck('account_item_id'));
    }

    /** The POS bill already booked under the counter's id for it. */
    protected function byRef($ref)
    {
        return Invoice::withoutGlobalScope('issued')->where('source', 'pos')->where('client_ref', $ref)->first();
    }

    /** The answer to a posted sale: the bill and the fresh stock of what it sold. */
    protected function posted(Request $request, Invoice $invoice, $itemIds)
    {
        $invoice->load(['party', 'lines.item.category', 'lines.item.stockProduct', 'payments.moneyAccount', 'minute']);
        $message = __('Sale :number posted — :total', ['number' => $invoice->number, 'total' => money($invoice->total)]);

        if ($request->wantsJson()) {
            $fresh = Stock::batches();
            $ids = collect($itemIds)->merge($invoice->lines->pluck('account_item_id'))->unique();

            return response()->json([
                'message' => $message,
                'bill' => $this->bill($invoice),
                'products' => $this->saleItems()->whereIn('id', $ids)
                    ->map(fn ($item) => $this->product($item, $fresh))->values(),
            ]);
        }

        return redirect()->route('accounts.pos.index')->with(['alert-type' => 'success', 'message' => $message]);
    }

    /** Parks the cart. Nothing leaves the shelf and no money moves. */
    public function hold(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'party_id' => ['nullable', $this->ours('parties')->where('type', 'customer')],
            'cart' => 'required|array|min:1',
            'cart.*.item' => ['required', $this->ours('account_items')],
            'cart.*.qty' => 'required|numeric|min:0.001',
            'discount' => 'nullable|numeric|min:0',
            'tax_rate_id' => ['nullable', $this->ours('tax_rates')],
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', $this->agreementRule()],
            'reference_note' => 'nullable|string|max:4000',
        ]);

        $hold = PosHold::create([
            'user_id' => Auth::id(),
            'party_id' => $data['party_id'] ?? null,
            'cart' => collect($data['cart'])->map(fn ($l) => ['item' => (int) $l['item'], 'qty' => round((float) $l['qty'], 3)])->values()->all(),
            'discount' => round((float) ($data['discount'] ?? 0), 2),
            'tax_rate_id' => $data['tax_rate_id'] ?? null,
            // The linked decision / agreement and the note come back with the cart.
            'minute_id' => $data['minute_id'] ?? null,
            'agreement_id' => $data['agreement_id'] ?? null,
            'reference_note' => filled($data['reference_note'] ?? null) ? trim($data['reference_note']) : null,
        ]);

        return response()->json(['hold' => $this->heldOrder($hold)], 201);
    }

    /** Drops a held order: when it is opened into the cart, or thrown away. */
    public function release(PosHold $hold)
    {
        $this->allow('create');
        $hold->delete();

        return response()->json(['ok' => true]);
    }

    /** What the counter sells: active sales items of active sales categories. */
    protected function saleItems($onlyActive = true)
    {
        return AccountItem::with(['stockProduct.items.category', 'category'])
            ->when($onlyActive, fn ($q) => $q->active()->whereHas('category', fn ($c) => $c->ofType('income')->active()))
            ->orderBy('name')
            ->get();
    }

    /** The reference's "related tabs" for the counter, kept to the parts this office uses and this login may open. */
    protected function related()
    {
        $user = Auth::user();

        return collect([
            ['income', 'income', fn () => route('accounts.bills.sales'), 'बिक्री व्यवस्थापन', 'Sales management'],
            ['inventory', 'stock', fn () => route('accounts.products.index'), 'सामान / वर्ग / एकाइ', 'Items, categories & units'],
            ['inventory', 'stock', fn () => route('accounts.stock.index'), 'स्टक व्यवस्थापन', 'Inventory management'],
            ['customers', 'customers', fn () => route('accounts.parties.index', ['type' => 'customer']), 'ग्राहक व्यवस्थापन', 'Customer management'],
        ])->filter(fn ($l) => Office::uses($l[0]) && $user->can($l[1].':view'))
            ->map(fn ($l) => ['href' => $l[2](), 'ne' => $l[3], 'en' => $l[4]])->values();
    }

    /** The office's agreements (Documents & agreements), newest first, that a sale may be linked to. */
    protected function agreements()
    {
        return OfficeRecord::ofModule('agreements')->orderByDesc('date')->orderByDesc('id')
            ->get(['id', 'title', 'reference', 'date', 'body', 'party']);
    }

    /** An agreement of this office, not deleted. */
    protected function agreementRule()
    {
        return $this->ours('office_records')->where('module', 'agreements')->whereNull('deleted_at');
    }

    /** The office's bank accounts (bank named, four digits of the number at least) and wallets. */
    protected function accounts()
    {
        return MoneyAccount::active()->orderBy('kind')->orderBy('name')->get()->filter->usable->values();
    }

    /** Splits $qty of $item over what can be sold of it, soonest expiry first (see Stock::allocate). */
    protected function allocate(AccountItem $item, $qty, $batches)
    {
        return Stock::allocate($item, $qty, $batches);
    }

    /** A sales item as the counter shows it. */
    protected function product(AccountItem $item, $batches)
    {
        $stock = $item->stockProduct;
        // A product not kept in stock sells like a service: no stock figure, never out of stock.
        $tracked = $stock && $stock->keep_stock !== false;
        $lots = $tracked ? Stock::saleable($stock, $batches) : [];

        return [
            'id' => $item->id,
            'name' => $item->name,
            // The item code (stock SKU); a service without one shows none rather than an id.
            'code' => $stock?->sku ?: '',
            'barcode' => $stock?->sku,
            'category' => $item->account_category_id,
            'categoryName' => $item->category?->name,
            'unit' => $item->unit ?: $stock?->unit,
            'price' => (float) $item->rate,
            'cost' => $stock?->cost,
            // null: a service, never runs out. Otherwise what can be sold: expired batches left out.
            'stock' => $tracked ? round(collect($lots)->sum('quantity'), 3) : null,
            'expired' => $tracked ? round(max(0, $stock->quantity - collect($lots)->sum('quantity')), 3) : 0,
            'lots' => collect($lots)->filter(fn ($l) => $l['batch'] || $l['expiry'])->values(),
        ];
    }

    protected function heldOrder(PosHold $hold)
    {
        return [
            'id' => $hold->id,
            'at' => $hold->created_at?->format('Y-m-d H:i'),
            'party_id' => $hold->party_id,
            'cart' => $hold->cart,
            'discount' => $hold->discount,
            'tax_rate_id' => $hold->tax_rate_id,
            'minute_id' => $hold->minute_id,
            'agreement_id' => $hold->agreement_id,
            'reference_note' => $hold->reference_note,
        ];
    }

    /** A POS bill as its receipt and the records list show it. */
    protected function bill(Invoice $invoice)
    {
        $pos = $invoice->pos ?? [];
        $payment = $invoice->payments->first();

        return [
            'id' => $invoice->id,
            'ref' => $invoice->client_ref,
            'offline' => (bool) ($pos['offline'] ?? false),
            'number' => $invoice->number,
            'date' => $invoice->date->toDateString(),
            'customer' => $invoice->party?->name,
            'party_id' => $invoice->party_id,
            'items' => $invoice->lines->map(fn ($line) => [
                'name' => $line->description ?: $line->item?->name,
                'code' => $line->item?->stockProduct?->sku ?: '',
                'qty' => (float) $line->quantity,
                'unit' => $line->item?->unit ?: $line->item?->stockProduct?->unit,
                'rate' => (float) $line->rate,
                'amount' => (float) $line->amount,
                'category' => $line->account_category_id,
                'batch' => $line->batch,
                'expiry' => $line->expiry_date?->toDateString(),
            ])->values(),
            'subtotal' => $invoice->subtotal,
            'discount' => $invoice->discount,
            'tax' => $invoice->tax_amount,
            'taxPercent' => $invoice->tax_percent,
            'taxName' => $pos['tax'] ?? null,
            'total' => $invoice->total,
            'received' => $invoice->paid,
            'due' => $invoice->due,
            'method' => $pos['method'] ?? $payment?->method ?? 'credit',
            'account' => $pos['account'] ?? $payment?->moneyAccount?->label,
            'change' => (float) ($pos['change'] ?? 0),
            'cheque' => (float) ($pos['cheque'] ?? 0),
            'reference' => $pos['reference'] ?? '',
            'decision' => $invoice->minute ? trim($invoice->minute->number.' '.$invoice->minute->title) : null,
            'agreement' => $this->agreementLabel($pos['agreement_id'] ?? null),
            'referenceNote' => $pos['reference_note'] ?? '',
            'print' => route('accounts.invoices.print', $invoice),
        ];
    }

    /** "Number · title" of the agreement a sale was linked to (kept even if the record is later removed). */
    protected function agreementLabel($id)
    {
        if (! $id) {
            return null;
        }
        $record = OfficeRecord::withTrashed()->find($id);

        return $record ? trim(($record->reference ? $record->reference.' · ' : '').$record->title) : null;
    }
}
