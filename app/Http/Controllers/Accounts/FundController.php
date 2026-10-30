<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\InvoiceSetting;
use App\Support\Accounts\Funds;
use App\Support\Accounts\Period;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * How income is split into funds — "Forest development 25%, Social 35%" —
 * and what each fund comes to for a period.
 */
class FundController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'funds';
            $this->needs('funds');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request);

        return view('accounts.funds.index', ['period' => $period] + Funds::forPeriod($period));
    }

    public function update(Request $request)
    {
        $this->allow('settings');

        $data = $request->validate([
            'funds' => 'nullable|array|max:12',
            'funds.*.name' => 'nullable|string|max:100',
            'funds.*.percent' => 'nullable|numeric|min:0|max:100',
        ]);

        $funds = collect($data['funds'] ?? [])
            ->filter(fn ($fund) => trim($fund['name'] ?? '') !== '' && (float) ($fund['percent'] ?? 0) > 0)
            ->map(fn ($fund) => ['name' => trim($fund['name']), 'percent' => round((float) $fund['percent'], 2)])
            ->values();

        if ($funds->sum('percent') > 100) {
            throw ValidationException::withMessages(['funds' => __('The funds add up to more than 100%.')]);
        }

        $settings = InvoiceSetting::current();
        $settings->update(['funds' => $funds->all()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }
}
