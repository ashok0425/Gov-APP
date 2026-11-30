<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\InvoiceLine;
use App\Models\Office;
use App\Models\StockProduct;
use App\Models\Unit;
use App\Support\Accounts\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Items / categories / units (सामान / वर्ग / एकाइ) in the Nepal Connect
 * design: one page with three tabs. A product is one stock count with a
 * purchase item and a sales item over it, so it can be picked on purchase
 * bills, sales bills and the POS alike; its category is filed on both sides.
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
        $user = Auth::user();

        $products = StockProduct::with('items.category')->orderBy('name')->get();
        $costs = (new Ledger)->averageCosts();
        $billed = InvoiceLine::whereIn('account_item_id', AccountItem::whereNotNull('stock_product_id')->pluck('id'))->distinct()->pluck('account_item_id');
        $billedProducts = AccountItem::whereIn('id', $billed)->pluck('stock_product_id')->unique()->all();
        $side = fn ($p, $type) => $p->items->first(fn ($i) => $i->category?->type === $type);
        $units = Unit::names();

        return view('accounts.products.index', [
            'products' => $products->map(fn ($p) => [
                'id' => $p->id, 'code' => $p->sku, 'name' => $p->name, 'barcode' => $p->barcode, 'unit' => $p->unit,
                'category' => $side($p, 'income')?->category?->name ?? $side($p, 'expense')?->category?->name,
                'cost' => (float) ($side($p, 'expense')?->rate ?? 0), 'price' => (float) ($side($p, 'income')?->rate ?? 0),
                'average' => round((float) ($costs[$p->id] ?? 0), 2), 'stock' => $p->quantity + 0, 'min' => $p->min_stock + 0,
                'sellable' => (bool) $p->sellable, 'trackExpiry' => (bool) $p->track_expiry, 'alertDays' => $p->expiry_alert_days,
                'openingBatch' => $p->opening_batch, 'openingExpiry' => $p->opening_expiry?->toDateString(),
                'active' => (bool) $p->active, 'description' => $p->description, 'used' => in_array($p->id, $billedProducts, true),
                'update' => route('accounts.products.update', $p), 'destroy' => route('accounts.products.destroy', $p),
            ])->values(),
            'categories' => AccountCategory::where('type', 'income')->where('for_products', true)->orderBy('name')->get()->map(fn ($c) => [
                'name' => $c->name, 'active' => (bool) $c->status, 'description' => $c->description,
                'uses' => $products->filter(fn ($p) => $p->items->contains(fn ($i) => $i->category?->name === $c->name))->count(),
            ])->values(),
            'units' => Unit::orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'active' => (bool) ($u->active ?? true), 'description' => $u->description,
                'uses' => $products->where('unit', $u->name)->count(),
                'update' => route('accounts.units.update', $u), 'destroy' => route('accounts.units.destroy', $u),
            ])->values(),
            'unitNames' => $units,
            'tab' => in_array($request->query('tab'), ['products', 'categories', 'units'], true) ? $request->query('tab') : 'products',
            'can' => [
                'create' => $user->can('stock:create'), 'edit' => $user->can('stock:edit'),
                'delete' => $user->can('stock:delete'), 'approve' => $user->can('stock:approve'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $product = StockProduct::create($this->fields($data) + ['quantity' => 0]);
            $this->syncItems($product, $data);

            if (($data['opening'] ?? 0) > 0) {
                $product->moves()->create(['date' => today(), 'quantity' => $data['opening'], 'note' => __('Opening stock'), 'created_by' => Auth::id()]);
                $product->refreshQuantity();
            }
        });

        return $this->back('products', __('Product added'));
    }

    public function update(Request $request, StockProduct $product)
    {
        $this->allow('edit');

        $data = $this->validated($request, $product);

        DB::transaction(function () use ($product, $data) {
            $product->update($this->fields($data));
            $this->syncItems($product, $data);
        });

        return $this->back('products', __('Product updated'));
    }

    /** Only a product never billed; one with bills is made inactive instead. */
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

        return $this->back('products', __('Deleted'));
    }

    /** The old categories screen: the page's Categories tab. */
    public function categories()
    {
        return redirect()->route('accounts.products.index', ['tab' => 'categories']);
    }

    /** A new name, active state or description for a category, on both sides. */
    public function renameCategory(Request $request)
    {
        $this->allow('edit');

        $data = $request->validate([
            'old_name' => 'required|string|max:255',
            'category_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
        ]);
        $name = trim($data['category_name']);

        foreach (['income', 'expense'] as $type) {
            $taken = AccountCategory::where('type', $type)->where('name', $name)->where('name', '!=', $data['old_name'])->exists();
            if ($taken) {
                return back()->with(['alert-type' => 'error', 'message' => __(':name already exists', ['name' => $name])]);
            }
            AccountCategory::where('type', $type)->where('name', $data['old_name'])->get()->each->update([
                'name' => $name, 'description' => $data['description'] ?? null,
                'status' => $request->has('active_sent') ? $request->boolean('active') : 1,
            ]);
        }

        return $this->back('categories', __(':name saved', ['name' => $name]));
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

        return $this->back('categories', __(':name deleted', ['name' => $name]));
    }

    /** A product category: one name, filed on both sides so buying and selling share it. */
    public function storeCategory(Request $request)
    {
        $this->allow('create');

        $data = $request->validate(['category_name' => 'required|string|max:255', 'description' => 'nullable|string|max:255']);
        $name = trim($data['category_name']);
        if (AccountCategory::where('for_products', true)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['category_name' => __(':name already exists', ['name' => $name])]);
        }
        foreach (['income', 'expense'] as $type) {
            AccountCategory::updateOrCreate(['type' => $type, 'name' => $name], ['status' => $request->has('active_sent') ? $request->boolean('active') : 1, 'for_products' => true, 'description' => $data['description'] ?? null]);
        }

        return $this->back('categories', __(':name added', ['name' => $name]));
    }

    // ------------------------------------------------------------------

    protected function back($tab, $message)
    {
        return redirect()->route('accounts.products.index', ['tab' => $tab])->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function fields(array $data)
    {
        return [
            'name' => $data['name'], 'sku' => $data['sku'], 'barcode' => $data['barcode'] ?? null, 'unit' => $data['unit'],
            'min_stock' => $data['min_stock'] ?? 0, 'sellable' => $data['sellable'], 'track_expiry' => $data['track_expiry'],
            'expiry_alert_days' => $data['expiry_alert_days'] ?? 30, 'active' => $data['active'], 'description' => $data['description'] ?? null,
        ] + (array_key_exists('opening_batch', $data) ? ['opening_batch' => $data['opening_batch'], 'opening_expiry' => $data['opening_expiry']] : []);
    }

    /**
     * The purchase item and the sales item over the product: made when
     * missing, renamed, re-priced and re-filed as the product says. The sales
     * item is on only while the product is active and for sale.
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
                'status' => $product->active && ($type === 'expense' || $product->sellable) ? 1 : 0,
            ];

            $item ? $item->update($fields) : AccountItem::create($fields + ['stock_product_id' => $product->id]);
        }
    }

    /**
     * The product sent. A new one gets a SKU when none is given, and its
     * opening stock (with batch and expiry when followed); names are unique;
     * a selling price below cost needs someone who may approve.
     */
    protected function validated(Request $request, ?StockProduct $product = null)
    {
        Unit::remember($request->input('unit'));

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('stock_products', 'sku')->where('office_id', Office::currentId())->whereNull('deleted_at')->ignore($product?->id)],
            'barcode' => 'nullable|string|max:60',
            'category' => 'nullable|string|max:255',
            'unit' => 'required|string|max:30',
            'cost' => 'nullable|numeric|min:0',
            'price' => 'nullable|numeric|min:0',
            'opening' => 'nullable|numeric|min:0',
            'opening_batch' => 'nullable|string|max:60',
            'opening_expiry' => 'nullable|date',
            'expiry_alert_days' => 'nullable|integer|min:0|max:3650',
            'min_stock' => 'nullable|numeric|min:0',
            'description' => 'nullable|string|max:255',
            'name_reason' => 'nullable|string|max:255',
        ]);
        $data['name'] = trim($data['name']);
        // Checkboxes: a form that does not send them leaves them on.
        foreach (['sellable', 'track_expiry', 'active'] as $flag) {
            $data[$flag] = $request->has($flag) || $request->has("{$flag}_sent") ? $request->boolean($flag) : ($flag !== 'track_expiry');
        }

        if (StockProduct::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
            throw ValidationException::withMessages(['name' => __('This name already exists. Use the existing record or tell the new product apart.')]);
        }
        $data['sku'] = trim((string) ($data['sku'] ?? '')) ?: ($product?->sku ?: StockProduct::nextSku());

        if ($product) {
            // Stock already counted: it changes only through adjustments.
            unset($data['opening'], $data['opening_batch'], $data['opening_expiry']);
            $billed = InvoiceLine::whereIn('account_item_id', $product->items()->pluck('id'))->exists();
            if ($billed && $product->name !== $data['name'] && blank($data['name_reason'] ?? null)) {
                throw ValidationException::withMessages(['name_reason' => __('Confirm this is a spelling correction and enter a reason. Add a new product for a different item.')]);
            }
        } elseif (! $data['track_expiry']) {
            $data['opening_batch'] = $data['opening_expiry'] = null;
        }

        $cost = (float) ($data['cost'] ?? 0);
        $price = (float) ($data['price'] ?? 0);
        if ($data['sellable'] && $price > 0 && $price < $cost && ! Auth::user()->can('stock:approve')) {
            throw ValidationException::withMessages(['price' => __('Selling below cost needs the owner\'s approval.')]);
        }

        return $data;
    }
}
