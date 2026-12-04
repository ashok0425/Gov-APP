<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountItem;
use App\Models\Office;
use App\Models\StockProduct;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The office's own units. Products and items keep the unit's name, so a
 * rename carries over to them; a unit in use cannot be deleted.
 */
class UnitController extends Controller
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

    public function index()
    {
        $this->allow('view');

        // With products, units are a tab of the items / categories / units page.
        if (Office::uses('inventory')) {
            return redirect()->route('accounts.products.index', ['tab' => 'units']);
        }

        Unit::names();
        $products = StockProduct::groupBy('unit')->select('unit', DB::raw('count(*) as total'))->pluck('total', 'unit');
        $items = AccountItem::groupBy('unit')->select('unit', DB::raw('count(*) as total'))->pluck('total', 'unit');

        $units = Unit::orderBy('name')->get()->each(function ($unit) use ($products, $items) {
            $unit->products = (int) ($products[$unit->name] ?? 0);
            $unit->uses = $unit->products + (int) ($items[$unit->name] ?? 0);
        });

        return view('accounts.units.index', ['units' => $units]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $data = $this->validated($request);
        $name = trim($data['unit_name']);
        Unit::remember($name);
        Unit::where('name', $name)->update(['active' => $request->has('active_sent') ? $request->boolean('active') : true, 'description' => $data['description'] ?? null]);

        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $name])]);
    }

    public function update(Request $request, Unit $unit)
    {
        $this->allow('edit');

        $data = $this->validated($request, $unit);
        $name = trim($data['unit_name']);

        DB::transaction(function () use ($unit, $name, $data, $request) {
            StockProduct::where('unit', $unit->name)->update(['unit' => $name]);
            AccountItem::where('unit', $unit->name)->update(['unit' => $name]);
            $unit->update(['name' => $name, 'active' => $request->has('active_sent') ? $request->boolean('active') : $unit->active, 'description' => $data['description'] ?? $unit->description]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $name])]);
    }

    public function destroy(Unit $unit)
    {
        $this->allow('delete');

        if (StockProduct::where('unit', $unit->name)->exists() || AccountItem::where('unit', $unit->name)->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __(':name is in use, so it cannot be deleted.', ['name' => $unit->name])]);
        }
        $unit->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $unit->name])]);
    }

    protected function validated(Request $request, ?Unit $unit = null)
    {
        return $request->validate([
            'unit_name' => [
                'required', 'string', 'max:30',
                Rule::unique('units', 'name')->where('office_id', Office::currentId())->whereNull('deleted_at')->ignore($unit?->id),
            ],
            'description' => 'nullable|string|max:255',
        ]);
    }
}
