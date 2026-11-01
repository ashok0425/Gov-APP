<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\StockMove;
use App\Models\StockProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What the office holds and every move in or out of it. */
class StockController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'stock';
            $this->needs('stock');

            return $next($request);
        });
    }

    public function index()
    {
        $this->allow('view');

        return view('accounts.stock.index', [
            'products' => StockProduct::with('items.category')->orderBy('name')->get(),
            'moves' => StockMove::with(['product', 'minute', 'invoice'])->orderByDesc('date')->orderByDesc('id')->paginate(30),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:30',
            'opening' => 'nullable|numeric|min:0',
        ]);

        DB::transaction(function () use ($data) {
            $product = StockProduct::create(['name' => $data['name'], 'unit' => $data['unit']]);

            if (($data['opening'] ?? 0) > 0) {
                $product->moves()->create([
                    'date' => today(),
                    'quantity' => $data['opening'],
                    'note' => __('Opening stock'),
                    'created_by' => Auth::id(),
                ]);
                $product->refreshQuantity();
            }
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Stock in, or out — never more out than there is. */
    public function move(Request $request, StockProduct $product)
    {
        $this->allow('create');

        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'note' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]);

        if ($data['direction'] === 'out' && $data['quantity'] > $product->quantity + 0.001) {
            throw ValidationException::withMessages([
                'quantity' => __('Only :quantity :unit in stock.', ['quantity' => $product->quantity + 0, 'unit' => $product->unit]),
            ]);
        }

        DB::transaction(function () use ($product, $data) {
            $product->moves()->create([
                'date' => $data['date'],
                'quantity' => $data['direction'] === 'out' ? -$data['quantity'] : $data['quantity'],
                'note' => $data['note'] ?? null,
                'minute_id' => $data['minute_id'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $product->refreshQuantity();
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Stock updated')]);
    }

    /** A new name or unit; the count and its moves stay. */
    public function update(Request $request, StockProduct $product)
    {
        $this->allow('edit');

        $product->update($request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:30',
        ]));

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** A move made by hand; those from a purchase or sale go with their bill. */
    public function destroyMove(StockMove $move)
    {
        $this->allow('delete');

        if ($move->invoice_id) {
            return back()->with(['alert-type' => 'warning', 'message' => __('This move comes from a bill. Change or delete the bill instead.')]);
        }

        $product = $move->product;
        $move->delete();
        $product?->refreshQuantity();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    public function destroy(StockProduct $product)
    {
        $this->allow('delete');

        $product->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }
}
