<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Office;
use App\Models\StockProduct;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The items under the categories of one side of the books. */
class ItemController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'items';
            $this->needs('categories');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        if ($to = $this->toProducts()) {
            return $to;
        }

        $type = $this->pick($request->query('type'), AccountCategory::TYPES);
        $search = trim((string) $request->query('q'));
        $categories = AccountCategory::ofType($type)->orderBy('name')->get();

        $items = AccountItem::with(['category', 'stockProduct'])
            ->whereIn('account_category_id', $categories->pluck('id'))
            ->when($request->filled('category'), fn ($q) => $q->where('account_category_id', $request->query('category')))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(30)->withQueryString();

        return view('accounts.items.index', compact('type', 'items', 'categories'));
    }

    public function create(Request $request)
    {
        $this->allow('create');

        if ($to = $this->toProducts()) {
            return $to;
        }

        $type = $this->pick($request->query('type'), AccountCategory::TYPES);
        $categories = AccountCategory::ofType($type)->orderBy('name')->get();

        if ($categories->isEmpty()) {
            return redirect()->route('accounts.categories.create', ['type' => $type])->with([
                'alert-type' => 'info',
                'message' => __('Add a category first; items are filed under one.'),
            ]);
        }

        $item = new AccountItem(['account_category_id' => $request->query('category'), 'status' => true]);

        return view('accounts.items.form', compact('item', 'categories', 'type'));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $item = AccountItem::create($this->validated($request));
        $this->keepStock($item, $request);
        $this->alsoSell($item, $request);

        $next = $request->input('after') === 'new'
            ? route('accounts.items.create', ['type' => $item->category->type, 'category' => $item->account_category_id])
            : route('accounts.items.index', ['type' => $item->category->type]);

        return redirect()->to($next)->with([
            'alert-type' => 'success',
            'message' => __('Item added'),
        ]);
    }

    /**
     * "+ New item" on the income/expense form: makes the item — and its
     * category, when a new one is typed — without leaving the form, and
     * answers with what the form needs to add it to the item list.
     */
    public function quick(Request $request)
    {
        $this->allow('create');
        \App\Models\Unit::remember($request->input('unit'));

        $data = $request->validate([
            'type' => ['required', Rule::in(AccountCategory::TYPES)],
            'account_category_id' => [
                'nullable', 'required_without:new_category',
                $this->ours('account_categories')->where('type', $request->input('type')),
            ],
            'new_category' => 'nullable|required_without:account_category_id|string|max:255',
            'name' => 'required|string|max:255',
            'rate' => 'nullable|numeric|min:0',
            'unit' => 'nullable|string|max:30',
        ]);

        $categoryId = $data['account_category_id'] ?? AccountCategory::firstOrCreate(
            ['type' => $data['type'], 'name' => trim($data['new_category'])],
            ['status' => 1]
        )->id;

        $item = AccountItem::create([
            'account_category_id' => $categoryId,
            'name' => $data['name'],
            'rate' => $data['rate'] ?? 0,
            'unit' => $data['unit'] ?? null,
            'status' => 1,
        ]);
        $this->keepStock($item, $request);
        $sold = $this->alsoSell($item, $request);

        return response()->json([
            'id' => $item->id,
            'label' => $item->name.($item->unit ? ' ('.$item->unit.')' : ''),
            'rate' => (float) $item->rate,
            'category' => ['id' => $item->category->id, 'name' => $item->category->name],
            'sold' => (bool) $sold,
        ], 201);
    }

    public function edit(AccountItem $item)
    {
        $this->allow('edit');

        $type = $item->category->type;
        $categories = AccountCategory::ofType($type)->orderBy('name')->get();

        return view('accounts.items.form', compact('item', 'categories', 'type'));
    }

    public function update(Request $request, AccountItem $item)
    {
        $this->allow('edit');

        $data = $this->validated($request);

        // An item moves between categories on its own side of the books only.
        if (AccountCategory::find($data['account_category_id'])->type !== $item->category->type) {
            unset($data['account_category_id']);
        }

        $item->update($data);
        $this->keepStock($item, $request);

        return redirect()->route('accounts.items.index', ['type' => $item->category->type])->with([
            'alert-type' => 'success',
            'message' => __('Item updated'),
        ]);
    }

    public function destroy(AccountItem $item)
    {
        $this->allow('delete');

        $type = $item->category->type;
        $item->delete();

        return redirect()->route('accounts.items.index', ['type' => $type])->with([
            'alert-type' => 'success',
            'message' => __('Item deleted'),
        ]);
    }

    /**
     * "Keep in stock": counts the item on the stock screen — the stock
     * product of the same name, made when there is none — so purchases and
     * sales of it move the stock. Unticking on the item form stops that;
     * moves already made stay. Offices without stock keep none.
     */
    protected function keepStock(AccountItem $item, Request $request)
    {
        if (! Office::uses('stock') || ! $request->has('keep_stock')) {
            return;
        }

        if (! $request->boolean('keep_stock')) {
            $item->update(['stock_product_id' => null]);

            return;
        }

        if (! $item->stock_product_id) {
            $product = StockProduct::firstOrCreate(['name' => $item->name], ['unit' => $item->unit ?: 'pcs', 'quantity' => 0]);
            $item->update(['stock_product_id' => $product->id]);
        }
    }

    /**
     * "Also sell this item": an expense-side item gets a twin under Income —
     * same name and unit, in an income category of the same name, at the
     * selling rate — so it can be picked on income entries too. Reports keep
     * buying and selling apart. Nothing new when it is already sold.
     */
    protected function alsoSell(AccountItem $item, Request $request)
    {
        $category = $item->category;

        if (! $request->boolean('also_sell') || $category->type !== 'expense') {
            return null;
        }

        $request->validate(['sell_rate' => 'nullable|numeric|min:0']);

        $incomeCategory = AccountCategory::firstOrCreate(
            ['type' => 'income', 'name' => $category->name],
            ['status' => 1]
        );

        $twin = AccountItem::firstOrCreate(
            ['account_category_id' => $incomeCategory->id, 'name' => $item->name],
            ['rate' => (float) $request->input('sell_rate', 0), 'unit' => $item->unit, 'description' => $item->description, 'status' => 1]
        );

        // Bought and sold out of the same stock.
        if ($item->stock_product_id && ! $twin->stock_product_id) {
            $twin->update(['stock_product_id' => $item->stock_product_id]);
        }

        return $twin;
    }

    protected function validated(Request $request)
    {
        \App\Models\Unit::remember($request->input('unit'));

        $data = $request->validate([
            'account_category_id' => ['required', $this->ours('account_categories')],
            'name' => 'required|string|max:255',
            'rate' => 'nullable|numeric|min:0',
            'unit' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:255',
        ]);

        $data['rate'] = $data['rate'] ?? 0;
        $data['status'] = $request->boolean('status', true);

        return $data;
    }

    /** An office that keeps products manages its goods there, not here. */
    protected function toProducts()
    {
        return \App\Models\Office::usesProducts() ? redirect()->route('accounts.products.index') : null;
    }
}
