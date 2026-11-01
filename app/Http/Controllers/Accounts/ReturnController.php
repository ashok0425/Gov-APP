<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Payment;
use App\Models\ProductReturn;
use App\Support\Accounts\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Sales returns and purchase returns, each kept on its own. */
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

        $period = Period::fromRequest($request, 'all');
        $type = in_array($request->query('type'), array_keys(ProductReturn::TYPES), true) ? $request->query('type') : null;

        $returns = $period->apply(ProductReturn::with(['party', 'invoice', 'item']))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        $totals = $period->apply(ProductReturn::query())
            ->selectRaw("type, COALESCE(SUM(amount), 0) as amount, COALESCE(SUM(refunded), 0) as refunded")
            ->groupBy('type')->get()->keyBy('type');

        return view('accounts.returns.index', [
            'returns' => $returns,
            'totals' => $totals,
            'period' => $period,
            'type' => $type,
            'items' => [
                'sales' => $this->items('income'),
                'purchase' => $this->items('expense'),
            ],
            'bills' => [
                'sales' => $this->bills('income'),
                'purchase' => $this->bills('expense'),
            ],
            'parties' => [
                'sales' => Party::ofType('customer')->orderBy('name')->get(['id', 'name']),
                'purchase' => Party::ofType('supplier')->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ProductReturn::TYPES))],
            'invoice_id' => ['nullable', $this->ours('invoices')->where('type', $type === 'purchase' ? 'expense' : 'income')],
            'party_id' => ['nullable', $this->ours('parties')->where('type', $type === 'purchase' ? 'supplier' : 'customer')],
            'account_item_id' => ['nullable', 'required_without:description', $this->ours('account_items')],
            'description' => 'nullable|string|max:255',
            'date' => 'required|date',
            'quantity' => 'required|numeric|min:0.01',
            'rate' => 'required|numeric|min:0',
            'refunded' => 'nullable|numeric|min:0',
            'refund_method' => ['nullable', Rule::in(Payment::METHODS)],
            'restock' => 'nullable|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        $invoice = ! empty($data['invoice_id']) ? Invoice::with('lines')->find($data['invoice_id']) : null;
        $item = ! empty($data['account_item_id']) ? AccountItem::with('stockProduct')->find($data['account_item_id']) : null;
        $quantity = round((float) $data['quantity'], 2);
        $amount = round($quantity * $data['rate'], 2);
        $partyId = $invoice?->party_id ?? ($data['party_id'] ?? null);

        // Not more back than was on the bill, less what came back before.
        if ($invoice && $item) {
            $billed = $invoice->lines->where('account_item_id', $item->id)->sum('quantity');
            $before = ProductReturn::where('invoice_id', $invoice->id)->where('account_item_id', $item->id)->sum('quantity');
            if ($billed <= 0) {
                throw ValidationException::withMessages(['account_item_id' => __(':item is not on :number.', ['item' => $item->name, 'number' => $invoice->number])]);
            }
            if ($quantity > $billed - $before + 0.001) {
                throw ValidationException::withMessages(['quantity' => __('Only :quantity can still come back on this bill.', ['quantity' => $billed - $before + 0])]);
            }
        }

        // Goods sent back to a supplier must be on the shelf.
        if ($data['type'] === 'purchase' && $item?->stockProduct && $quantity > $item->stockProduct->quantity + 0.001) {
            throw ValidationException::withMessages(['quantity' => __('Only :quantity :unit in stock.', ['quantity' => $item->stockProduct->quantity + 0, 'unit' => $item->stockProduct->unit])]);
        }

        $refunded = min(round((float) ($data['refunded'] ?? 0), 2), $amount);
        // Nobody to owe it to: the money goes back in full.
        if (! $partyId) {
            $refunded = $amount;
        }

        $return = DB::transaction(function () use ($data, $invoice, $item, $quantity, $amount, $refunded, $partyId) {
            $return = ProductReturn::create([
                'type' => $data['type'],
                'number' => ProductReturn::nextNumber($data['type']),
                'invoice_id' => $invoice?->id,
                'party_id' => $partyId,
                'account_item_id' => $item?->id,
                'date' => $data['date'],
                'description' => trim($data['description'] ?? '') ?: ($item?->name ?? ''),
                'quantity' => $quantity,
                'rate' => round((float) $data['rate'], 2),
                'amount' => $amount,
                'refunded' => $refunded,
                'refund_method' => $refunded > 0 ? ($data['refund_method'] ?? 'cash') : null,
                'restock' => $data['type'] === 'purchase' ? true : (bool) ($data['restock'] ?? false),
                'reason' => $data['reason'] ?? null,
                'created_by' => Auth::id(),
            ]);

            return $return->syncStock();
        });

        return redirect()->route('accounts.returns.index')->with([
            'alert-type' => 'success',
            'message' => __(':number saved', ['number' => $return->number]),
        ]);
    }

    public function destroy(ProductReturn $productReturn)
    {
        $this->allow('delete');

        DB::transaction(fn () => $productReturn->delete());

        return back()->with(['alert-type' => 'success', 'message' => __(':number deleted', ['number' => $productReturn->number])]);
    }

    protected function items($type)
    {
        return AccountItem::with('stockProduct:id,quantity,unit')
            ->whereHas('category', fn ($q) => $q->ofType($type))
            ->orderBy('name')->get(['id', 'name', 'rate', 'unit', 'stock_product_id']);
    }

    protected function bills($type)
    {
        return Invoice::with(['party:id,name', 'lines:id,invoice_id,account_item_id,quantity,rate'])
            ->ofType($type)->when($type === 'expense', fn ($q) => $q->where('kind', 'purchase'))
            ->orderByDesc('date')->orderByDesc('id')->limit(300)
            ->get(['id', 'number', 'bill_number', 'party_id', 'date']);
    }
}
