<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\InvoiceLine;
use App\Models\StockProduct;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Products: what the shop buys and sells, each with a code, a unit, what it
 * costs, what it sells for and how low its stock may go. One product is one
 * stock count with a purchase item and a sales item over it, so it can be
 * picked on purchase bills, sales bills and the POS alike.
 */
class ProductController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'stock';
            $this->needs('inventory');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $search = trim((string) $request->query('q'));
        $category = trim((string) $request->query('category'));

        $products = StockProduct::with('items.category')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
            ->when($category !== '', fn ($q) => $q->whereHas('items.category', fn ($c) => $c->where('name', $category)))
            ->orderBy('name')
            ->paginate(40)->withQueryString();

        return view('accounts.products.index', [
            'products' => $products,
            'categories' => $this->categoryNames(),
            'costs' => (new Ledger)->averageCosts(),
            'expiry' => Stock::nextExpiry(),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $product = StockProduct::create([
                'name' => $data['name'],
                'sku' => $data['sku'] ?? null,
                'unit' => $data['unit'],
                'min_stock' => $data['min_stock'] ?? 0,
                'quantity' => 0,
            ]);

            $this->syncItems($product, $data);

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

        return back()->with(['alert-type' => 'success', 'message' => __('Product added')]);
    }

    public function update(Request $request, StockProduct $product)
    {
        $this->allow('edit');

        $data = $this->validated($request, $product);

        DB::transaction(function () use ($product, $data) {
            $product->update([
                'name' => $data['name'],
                'sku' => $data['sku'] ?? null,
                'unit' => $data['unit'],
                'min_stock' => $data['min_stock'] ?? 0,
            ]);
            $this->syncItems($product, $data);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Product updated')]);
    }

    /** Only a product never billed; one with bills is switched off on its items instead. */
    public function destroy(StockProduct $product)
    {
        $this->allow('delete');

        $items = $product->items()->pluck('id');
        if (InvoiceLine::whereIn('account_item_id', $items)->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __('This product is on bills, so it cannot be deleted.')]);
        }

        DB::transaction(function () use ($product, $items) {
            AccountItem::whereIn('id', $items)->get()->each->delete();
            $product->delete();
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    /**
     * The purchase item and the sales item over the product: made when
     * missing, renamed, re-priced and re-filed as the product says.
     */
    protected function syncItems(StockProduct $product, array $data)
    {
        $name = trim($data['category'] ?? '') ?: __('General');

        foreach (['expense' => $data['cost'] ?? 0, 'income' => $data['price'] ?? 0] as $type => $rate) {
            $category = AccountCategory::firstOrCreate(['type' => $type, 'name' => $name], ['status' => 1, 'for_products' => true]);
            if (! $category->for_products) {
                $category->update(['for_products' => true]);
            }
            $item = $product->items()->whereHas('category', fn ($q) => $q->where('type', $type))->first();

            $fields = [
                'account_category_id' => $category->id,
                'name' => $product->name,
                'unit' => $product->unit,
                'rate' => $rate,
                'status' => 1,
            ];

            $item ? $item->update($fields) : AccountItem::create($fields + ['stock_product_id' => $product->id]);
        }
    }

    protected function validated(Request $request, ?StockProduct $product = null)
    {
        \App\Models\Unit::remember($request->input('unit'));

        return $request->validate([
            'name' => 'required|string|max:255',
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('stock_products', 'sku')->where('office_id', \App\Models\Office::currentId())->whereNull('deleted_at')->ignore($product?->id)],
            'category' => 'nullable|string|max:255',
            'unit' => 'required|string|max:30',
            'cost' => 'nullable|numeric|min:0',
            'price' => 'nullable|numeric|min:0',
            'opening' => 'nullable|numeric|min:0',
            'min_stock' => 'nullable|numeric|min:0',
        ]);
    }

    /** Product categories, each with how many products are in it. */
    public function categories()
    {
        $this->allow('view');

        $rows = AccountCategory::where('type', 'income')->where('for_products', true)->orderBy('name')->get()->map(function ($category) {
            $twin = AccountCategory::where('type', 'expense')->where('name', $category->name)->value('id');
            $ids = array_filter([$category->id, $twin]);

            return [
                'name' => $category->name,
                'products' => AccountItem::whereIn('account_category_id', $ids)->whereNotNull('stock_product_id')
                    ->distinct()->count('stock_product_id'),
                'items' => AccountItem::whereIn('account_category_id', $ids)->count(),
            ];
        });

        return view('accounts.products.categories', ['rows' => $rows]);
    }

    /** A new name for a category, on both sides. */
    public function renameCategory(Request $request)
    {
        $this->allow('edit');

        $data = $request->validate([
            'old_name' => 'required|string|max:255',
            'category_name' => 'required|string|max:255',
        ]);
        $name = trim($data['category_name']);

        foreach (['income', 'expense'] as $type) {
            $taken = AccountCategory::where('type', $type)->where('name', $name)->where('name', '!=', $data['old_name'])->exists();
            if ($taken) {
                return back()->with(['alert-type' => 'error', 'message' => __(':name already exists', ['name' => $name])]);
            }
            AccountCategory::where('type', $type)->where('name', $data['old_name'])->get()->each->update(['name' => $name]);
        }

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $name])]);
    }

    /** Only an empty category: anything filed under it keeps it. */
    public function destroyCategory(Request $request)
    {
        $this->allow('delete');

        $name = (string) $request->input('name');
        $categories = AccountCategory::where('name', $name)->get();
        if (AccountItem::whereIn('account_category_id', $categories->modelKeys())->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __(':name has items, so it cannot be deleted.', ['name' => $name])]);
        }
        $categories->each->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $name])]);
    }

    /** A product category: one name, filed on both sides so buying and selling share it. */
    public function storeCategory(Request $request)
    {
        $this->allow('create');

        $name = trim($request->validate(['category_name' => 'required|string|max:255'])['category_name']);
        foreach (['income', 'expense'] as $type) {
            AccountCategory::updateOrCreate(['type' => $type, 'name' => $name], ['status' => 1, 'for_products' => true]);
        }

        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $name])]);
    }

    protected function categoryNames()
    {
        return AccountCategory::where('type', 'income')->where('for_products', true)->orderBy('name')->pluck('name')->unique()->values();
    }
}
