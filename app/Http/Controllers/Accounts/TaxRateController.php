<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\TaxRate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The office's tax rates (VAT 13%...). The counter offers those in force
 * for sales today; a bill keeps the percentage it was made with, so a rate
 * can be changed or switched off without touching old bills.
 */
class TaxRateController extends Controller
{
    use GuardsAccounts;

    public function index()
    {
        $this->allow('edit', 'settings');

        return view('accounts.settings-list', [
            'kind' => 'taxes',
            'title' => __('Tax rates'),
            'sub' => __('The rates bills and the counter can charge'),
            'rows' => TaxRate::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('edit', 'settings');
        $rate = TaxRate::create($this->validated($request));
        // From the income / expense form (＋ नयाँ कर बनाउनुहोस्): picked there at once.
        if ($request->expectsJson()) {
            return response()->json(['id' => $rate->id, 'name' => $rate->name, 'rate' => (float) $rate->rate], 201);
        }

        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $rate->label])]);
    }

    public function update(Request $request, TaxRate $tax)
    {
        $this->allow('edit', 'settings');
        $tax->update($this->validated($request));

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $tax->label])]);
    }

    public function destroy(TaxRate $tax)
    {
        $this->allow('edit', 'settings');
        $tax->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $tax->label])]);
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'rate' => 'required|numeric|min:0|max:100',
            'applies_to' => ['required', Rule::in(array_keys(TaxRate::APPLIES))],
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'status' => 'nullable|boolean',
        ]);
        $data['status'] = $request->boolean('status');

        return $data;
    }
}
