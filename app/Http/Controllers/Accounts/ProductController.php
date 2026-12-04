<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\AuditLog;
use App\Models\InvoiceLine;
use App\Models\Office;
use App\Models\StockMove;
use App\Models\StockProduct;
use App\Models\Unit;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\ReplaysApprovals;
use Illuminate\Database\Eloquent\Model;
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
 *
 * A product may be one not kept in stock (स्टकमा राख्ने off). Opening stock
 * and its cost are asked only when the office held the goods before it
 * started using the software; after that the cost and the count change
 * only through purchases and stock adjustments. A product that holds
 * stock, had opening stock or is on a bill keeps its name (a spelling
 * correction needs a reason), and one holding stock cannot be deleted.
 */
class ProductController extends Controller implements ReplaysApprovals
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
        $opening = StockMove::whereNull('invoice_id')->whereNull('return_id')->whereNull('adjustment_id')
            ->whereIn('note', ['Opening stock', 'सुरुको मौज्दात'])->distinct()->pluck('stock_product_id')->all();
        // The change history of each product, from the audit trail.
        $trail = AuditLog::where('subject_type', 'StockProduct')->whereIn('subject_id', $products->modelKeys())->with('user:id,name')->orderBy('id')->get()->groupBy('subject_id');
        $stocked = fn ($p) => abs((float) $p->quantity) > 0.0005 || abs((float) $p->damaged) > 0.0005;
        $billedUnits = InvoiceLine::join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')->distinct()->pluck('account_items.unit')->filter()->all();
        $incomeCategories = AccountCategory::where('type', 'income')->where('for_products', true)->orderBy('name')->get();

        return view('accounts.products.index', [
            'products' => $products->map(fn ($p) => [
                'id' => $p->id, 'code' => $p->sku, 'name' => $p->name, 'barcode' => $p->barcode, 'unit' => $p->unit,
                'category' => $side($p, 'income')?->category?->name ?? $side($p, 'expense')?->category?->name,
                'cost' => (float) ($side($p, 'expense')?->rate ?? 0), 'price' => (float) ($side($p, 'income')?->rate ?? 0),
                'average' => round((float) ($costs[$p->id] ?? 0), 2), 'stock' => $p->quantity + 0, 'damaged' => $p->damaged + 0, 'min' => $p->min_stock + 0,
                'keepStock' => $p->keep_stock !== false, 'sellable' => (bool) $p->sellable, 'trackExpiry' => (bool) $p->track_expiry, 'alertDays' => $p->expiry_alert_days,
                'openingBatch' => $p->opening_batch, 'openingExpiry' => $p->opening_expiry?->toDateString(),
                'active' => (bool) $p->active, 'description' => $p->description, 'used' => in_array($p->id, $billedProducts, true),
                // In use: on bills, or holding stock — not deleted, made inactive.
                'locked' => in_array($p->id, $billedProducts, true) || $stocked($p),
                // A name kept: holding stock, opening stock or on bills.
                'protected' => in_array($p->id, $billedProducts, true) || $stocked($p) || in_array($p->id, $opening, true),
                'date' => optional($trail->get($p->id)?->last()?->created_at ?? $p->updated_at)->toDateString(),
                'history' => $trail->get($p->id, collect())->map(fn ($a) => [
                    'at' => $a->created_at?->format('Y-m-d H:i'), 'bs' => $a->created_at ? bs_date($a->created_at) : '', 'action' => $a->action,
                    'by' => $a->user?->name, 'fields' => array_keys((array) $a->changes),
                ])->values(),
                'update' => route('accounts.products.update', $p), 'destroy' => route('accounts.products.destroy', $p),
            ])->values(),
            'categories' => $incomeCategories->map(fn ($c) => [
                'code' => 'CAT-'.str_pad($c->id, 4, '0', STR_PAD_LEFT), 'date' => $c->updated_at?->toDateString(), 'name' => $c->name, 'active' => (bool) $c->status, 'description' => $c->description,
                'uses' => $products->filter(fn ($p) => $p->items->contains(fn ($i) => $i->category?->name === $c->name))->count(),
            ])->values(),
            'units' => Unit::orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'code' => 'UNT-'.str_pad($u->id, 4, '0', STR_PAD_LEFT), 'date' => $u->updated_at?->toDateString(),
                'name' => $u->name, 'active' => (bool) ($u->active ?? true), 'description' => $u->description,
                'uses' => $products->where('unit', $u->name)->count(),
                // On bills under this unit: renaming it is a spelling correction only.
                'billed' => in_array($u->name, $billedUnits, true),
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

        $pending = DB::transaction(function () use ($data) {
            $product = StockProduct::create($this->fields($data) + ['quantity' => 0]);
            $this->syncItems($product, $data);

            if ($data['keep_stock'] && $data['has_opening'] && ($data['opening'] ?? 0) > 0) {
                $product->moves()->create(['date' => today(), 'quantity' => $data['opening'], 'note' => __('Opening stock'), 'created_by' => Auth::id()]);
                $product->refreshQuantity();
            }

            // आधिकारिक व्यक्ति/साहु → सामान स्वीकृति: priced below cost by someone who may not approve,
            // it is kept (it can be bought) but goes on sale only once the owner approves.
            return ! empty($data['awaits_approval'])
                ? Approvals::file('stock', 'sell', $product, ['price' => (float) $data['price'], 'cost' => (float) $data['cost']], $this,
                    ['बिक्रीदर लागतभन्दा कम — सामान स्वीकृति', 'Selling below cost — item approval'],
                    'लागत '.money($data['cost']).' · बिक्रीदर '.money($data['price']).' · प्रतिएकाइ घाटा '.money($data['cost'] - $data['price']))
                : null;
        });

        if ($pending) {
            $message = __('सामानको अनुरोध सुरक्षित भयो (:n)। आधिकारिक व्यक्ति/साहुको स्वीकृति बाँकी छ। स्वीकृतिपछि मात्र बिक्रीमा देखिन्छ। / Item saved (:n). The owner\'s approval is pending; it can be sold only once approved.', ['n' => $pending->number]);
            if ($request->expectsJson()) {
                return response()->json(['pending' => $pending->number, 'message' => $message], 201);
            }

            return redirect()->route('accounts.products.index', ['tab' => 'products'])->with(['alert-type' => 'info', 'message' => $message]);
        }

        return $this->back('products', __('Product added'));
    }

    public function update(Request $request, StockProduct $product)
    {
        $this->allow('edit');

        $data = $this->validated($request, $product);

        DB::transaction(function () use ($product, $data) {
            $starting = $data['keep_stock'] && $product->keep_stock === false;
            $product->update($this->fields($data));
            $this->syncItems($product, $data);

            if ($starting) {
                // Kept in stock from today: what bills moved while it was not counted does not count.
                $moved = round((float) $product->moves()->sum('quantity'), 3);
                if (abs($moved) >= 0.0005) {
                    $product->moves()->create(['date' => today(), 'quantity' => -$moved, 'note' => 'स्टकमा राख्न सुरु / Stock tracking started', 'created_by' => Auth::id()]);
                }
                $product->refreshQuantity();
            }
        });

        return $this->back('products', __('Product updated'));
    }

    /** Only a product never billed; one with bills is made inactive instead. */
    public function destroy(StockProduct $product)
    {
        $this->allow('delete');

        $items = $product->items()->pluck('id');
        if (abs((float) $product->quantity) > 0.0005 || abs((float) $product->damaged) > 0.0005) {
            return back()->with(['alert-type' => 'warning', 'message' => 'स्टक भएको सामान हटाउन मिल्दैन। आवश्यक भए निष्क्रिय बनाउनुहोस्। / Stock exists. Use inactive instead.']);
        }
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

    /** The owner approved selling a product below cost: it goes on sale at the price asked. */
    public function replayApproval(string $action, Model $record, array $payload)
    {
        abort_unless($action === 'sell' && $record instanceof StockProduct, 404);
        $record->update(['sellable' => true]);
        $record->items()->whereHas('category', fn ($q) => $q->where('type', 'income'))
            ->update(['rate' => $payload['price'], 'status' => $record->active ? 1 : 0]);

        return $record;
    }

    protected function back($tab, $message)
    {
        return redirect()->route('accounts.products.index', ['tab' => $tab])->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function fields(array $data)
    {
        return [
            'name' => $data['name'], 'sku' => $data['sku'], 'barcode' => $data['barcode'] ?? null, 'unit' => $data['unit'],
            'min_stock' => $data['min_stock'] ?? 0, 'sellable' => $data['sellable'], 'keep_stock' => $data['keep_stock'], 'track_expiry' => $data['track_expiry'],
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
     * The product sent. A new one gets a SKU when none is given; opening
     * stock (with its cost per unit, batch and expiry) only when the office
     * held it before starting and keeps it in stock. Names and barcodes are
     * unique; a guarded name changes only as a spelling correction with a
     * reason; the cost is not edited here once saved; stock tracking is not
     * switched off while stock remains; a selling price below cost needs
     * someone who may approve.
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
        $data['barcode'] = trim((string) ($data['barcode'] ?? '')) ?: null;
        // Checkboxes: a form that does not send them leaves them on.
        foreach (['sellable', 'keep_stock', 'track_expiry', 'active'] as $flag) {
            $data[$flag] = $request->has($flag) || $request->has("{$flag}_sent") ? $request->boolean($flag) : ($flag !== 'track_expiry');
        }
        // Not kept in stock: no count, cost or expiry.
        if (! $data['keep_stock']) {
            $data['track_expiry'] = false;
        }
        // Opening stock only when it was held before starting (older forms send just a quantity).
        $data['has_opening'] = $data['keep_stock'] && ($request->has('has_opening_sent') ? $request->boolean('has_opening') : ($data['opening'] ?? 0) > 0);

        if (StockProduct::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'यो नाम पहिले नै छ। पुरानो अभिलेख प्रयोग गर्नुहोस् वा फरक सामानको नाम छुट्याउनुहोस्। / This name already exists. Use the existing record or distinguish the new product name.']);
        }
        if ($data['barcode'] && StockProduct::where('barcode', $data['barcode'])->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
            throw ValidationException::withMessages(['barcode' => 'यो बारकोड अर्को सामानमा प्रयोग भएको छ। / Barcode already belongs to another product.']);
        }
        $data['sku'] = trim((string) ($data['sku'] ?? '')) ?: ($product?->sku ?: StockProduct::nextSku());

        if ($product) {
            // Stock already counted: it changes only through adjustments.
            unset($data['opening'], $data['opening_batch'], $data['opening_expiry']);
            // The cost is the record's: purchases and adjustments change it, not this form.
            $data['cost'] = (float) ($product->items()->whereHas('category', fn ($q) => $q->where('type', 'expense'))->value('rate') ?? 0);
            if ($product->name !== $data['name'] && $product->nameProtected() && blank($data['name_reason'] ?? null)) {
                throw ValidationException::withMessages(['name_reason' => 'फरक सामान बनाउन मिल्दैन। हिज्जे सुधार मात्र पुष्टि गरेर कारण राख्नुहोस्। / Confirm spelling correction and enter a reason. Create a new product for a different item.']);
            }
            if (! $data['keep_stock'] && $product->keep_stock !== false && (abs((float) $product->quantity) > 0.0005 || abs((float) $product->damaged) > 0.0005)) {
                throw ValidationException::withMessages(['keep_stock' => 'स्टक बाँकी हुँदा स्टक ट्र्याकिङ हटाउन मिल्दैन। / Cannot stop tracking while stock remains.']);
            }
        } else {
            if ($data['has_opening']) {
                if (! (($data['opening'] ?? 0) > 0)) {
                    throw ValidationException::withMessages(['opening' => 'सुरु मौज्दात राख्नुहोस्। / Enter the opening quantity.']);
                }
                if (! $request->filled('cost')) {
                    throw ValidationException::withMessages(['cost' => 'सुरु मौज्दातको प्रतिएकाइ लागत राख्नुहोस्। / Enter the opening-stock cost per unit.']);
                }
            } else {
                // No opening stock: no cost to record yet; purchases bring it.
                $data['opening'] = 0;
                $data['cost'] = $request->has('has_opening_sent') ? 0 : ($data['cost'] ?? 0);
            }
            if (! $data['track_expiry'] || ! $data['has_opening']) {
                $data['opening_batch'] = $data['opening_expiry'] = null;
            }
        }

        $cost = (float) ($data['cost'] ?? 0);
        $price = (float) ($data['price'] ?? 0);
        if ($data['sellable'] && $price > 0 && $price < $cost && ! Auth::user()->can('stock:approve')) {
            // A new product waits for the owner (store); an existing one keeps its price until someone who may approve changes it.
            if ($product) {
                throw ValidationException::withMessages(['price' => 'लागतभन्दा कम बिक्रीदरका लागि आधिकारिक व्यक्तिको स्वीकृति आवश्यक छ। / Selling below cost needs the owner\'s approval.']);
            }
            $data['sellable'] = false;
            $data['awaits_approval'] = true;
        }

        return $data;
    }
}
