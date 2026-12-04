<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Income and expense categories. One list per side of the books:
 * ?type=income or ?type=expense. Items have their own screens.
 */
class CategoryController extends Controller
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

        $type = $this->pick($request->query('type'), AccountCategory::TYPES);

        $categories = AccountCategory::ofType($type)
            ->withCount('items')
            ->withSum('lines', 'amount')
            ->orderBy('name')
            ->get();

        return view('accounts.categories.index', compact('type', 'categories'));
    }

    public function create(Request $request)
    {
        $this->allow('create');

        $category = new AccountCategory([
            'type' => $this->pick($request->query('type'), AccountCategory::TYPES),
            'status' => true,
        ]);

        return view('accounts.categories.form', compact('category'));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $category = AccountCategory::create($this->validated($request));

        // "Save & add item" carries straight on to the first item under it.
        $next = $request->input('after') === 'item' && \App\Models\Office::usesProducts()
            ? route('accounts.products.index')
            : ($request->input('after') === 'item'
            ? route('accounts.items.create', ['type' => $category->type, 'category' => $category->id])
            : route('accounts.categories.index', ['type' => $category->type]));

        return redirect()->to($next)->with([
            'alert-type' => 'success',
            'message' => __('Category added'),
        ]);
    }

    public function edit(AccountCategory $category)
    {
        $this->allow('edit');

        return view('accounts.categories.form', compact('category'));
    }

    public function update(Request $request, AccountCategory $category)
    {
        $this->allow('edit');

        // The side of the books stays put: moving a category would quietly
        // turn past income into expense in every report.
        $category->update(collect($this->validated($request))->except('type')->all());

        return redirect()->route('accounts.categories.index', ['type' => $category->type])->with([
            'alert-type' => 'success',
            'message' => __('Category updated'),
        ]);
    }

    public function destroy(AccountCategory $category)
    {
        $this->allow('delete');

        // Lines filed under it keep their amounts; they just lose the label.
        $category->delete();

        return redirect()->route('accounts.categories.index', ['type' => $category->type])->with([
            'alert-type' => 'success',
            'message' => __('Category deleted'),
        ]);
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(AccountCategory::TYPES)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
        ]);

        $data['status'] = $request->boolean('status', true);

        return $data;
    }
}
