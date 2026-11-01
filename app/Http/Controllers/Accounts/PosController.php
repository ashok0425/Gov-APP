<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The counter: pick goods off a grid into a cart, take the money and post
 * it. It makes an ordinary sales bill — the same as one typed on the sales
 * form — so the stock, the customer's balance and the reports all follow.
 */
class PosController extends Controller
{
    use GuardsAccounts;

    /** cash: paid in cash; online: bank / QR; credit: nothing now; partial: some now. */
    public const PAYMENTS = ['cash', 'online', 'credit', 'partial'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'pos';
            $this->needs('pos', 'income');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $items = AccountItem::with(['stockProduct', 'category'])
            ->active()
            ->whereHas('category', fn ($q) => $q->ofType('income')->active())
            ->orderBy('name')
            ->get();

        $last = $request->session()->get('pos_invoice')
            ? Invoice::with('party')->find($request->session()->get('pos_invoice'))
            : null;

        return view('accounts.pos.index', [
            'items' => $items,
            'categories' => AccountCategory::ofType('income')->active()->orderBy('name')->get(['id', 'name']),
            'customers' => Party::ofType('customer')->active()->orderBy('name')->get(['id', 'name', 'phone']),
            'settings' => InvoiceSetting::current(),
            'last' => $last,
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
            'lines.*.qty' => 'required|numeric|min:0.01',
            'discount' => 'nullable|numeric|min:0',
            'payment' => ['required', Rule::in(self::PAYMENTS)],
            'paid_amount' => 'nullable|required_if:payment,partial|numeric|min:0',
            'method' => ['nullable', Rule::in(['cash', 'online', 'bank'])],
        ], [
            'lines.required' => __('Pick goods first.'),
        ]);

        $items = AccountItem::with('stockProduct')->whereIn('id', collect($data['lines'])->pluck('item'))->get()->keyBy('id');

        // Never more out than is on the shelf.
        $wanted = [];
        foreach ($data['lines'] as $line) {
            $item = $items[$line['item']];
            if ($item->stockProduct) {
                $wanted[$item->stock_product_id] = ($wanted[$item->stock_product_id] ?? 0) + $line['qty'];
                if ($wanted[$item->stock_product_id] > $item->stockProduct->quantity + 0.001) {
                    throw ValidationException::withMessages([
                        'lines' => __('Only :quantity :unit of :name in stock.', [
                            'quantity' => $item->stockProduct->quantity + 0, 'unit' => $item->stockProduct->unit, 'name' => $item->name,
                        ]),
                    ]);
                }
            }
        }

        $rows = collect($data['lines'])->map(function ($line) use ($items) {
            $item = $items[$line['item']];
            $qty = round((float) $line['qty'], 2);

            return [
                'account_item_id' => $item->id,
                'account_category_id' => $item->account_category_id,
                'description' => $item->name,
                'quantity' => $qty,
                'rate' => (float) $item->rate,
                'amount' => round($qty * $item->rate, 2),
            ];
        });

        $settings = InvoiceSetting::current();
        $subtotal = round($rows->sum('amount'), 2);
        $discount = round((float) ($data['discount'] ?? 0), 2);
        if ($discount > $subtotal) {
            throw ValidationException::withMessages(['discount' => __('The discount cannot be more than the total.')]);
        }
        $taxPercent = (float) $settings->default_tax_percent;
        $tax = round(($subtotal - $discount) * $taxPercent / 100, 2);
        $total = round($subtotal - $discount + $tax, 2);

        $paid = match ($data['payment']) {
            'cash', 'online' => $total,
            'credit' => 0.0,
            'partial' => min(round((float) $data['paid_amount'], 2), $total),
        };

        // Selling on credit needs someone to owe it, within their limit.
        $party = ! empty($data['party_id']) ? Party::find($data['party_id']) : null;
        if ($paid < $total) {
            if (! $party) {
                throw ValidationException::withMessages(['party_id' => __('Pick the customer to sell on credit.')]);
            }
            if ($party->credit_limit && $party->balance + ($total - $paid) > $party->credit_limit + 0.001) {
                throw ValidationException::withMessages([
                    'party_id' => __(':name would owe :owed, over the credit limit of :limit.', [
                        'name' => $party->name, 'owed' => money($party->balance + $total - $paid), 'limit' => money($party->credit_limit),
                    ]),
                ]);
            }
        }

        $invoice = DB::transaction(function () use ($rows, $party, $subtotal, $discount, $taxPercent, $tax, $total, $paid, $data) {
            [$sequence, $number] = Invoice::nextNumber('income');

            $invoice = Invoice::create([
                'type' => 'income',
                'sequence' => $sequence,
                'number' => $number,
                'party_id' => $party?->id,
                'date' => today(),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax_percent' => $taxPercent,
                'tax_amount' => $tax,
                'total' => $total,
                'note' => __('POS sale'),
                'created_by' => Auth::id(),
            ]);
            $invoice->lines()->createMany($rows->all());
            $invoice->syncStock();

            if ($paid > 0) {
                $invoice->payments()->create([
                    'type' => 'income',
                    'party_id' => $invoice->party_id,
                    'date' => $invoice->date,
                    'amount' => $paid,
                    'method' => $data['payment'] === 'online' ? 'online' : ($data['method'] ?? 'cash'),
                    'created_by' => Auth::id(),
                ]);
            }

            return $invoice->refreshPaid();
        });

        return redirect()->route('accounts.pos.index')->with([
            'pos_invoice' => $invoice->id,
            'alert-type' => 'success',
            'message' => __('Sale :number posted — :total', ['number' => $invoice->number, 'total' => money($invoice->total)]),
        ]);
    }
}
