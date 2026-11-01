<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Party;
use Illuminate\Http\Request;

/** Bills not yet settled: what customers owe us, and what we owe suppliers. */
class ReceivableController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'receivables';
            $this->needs('receivables');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $side = $request->query('side') === 'payable' ? 'payable' : 'receivable';
        $type = $side === 'payable' ? 'expense' : 'income';
        $this->needs($type);

        $base = fn () => Invoice::ofType($type)
            ->whereColumn('paid', '<', 'total')
            ->when($request->filled('party'), fn ($q) => $q->where('party_id', $request->query('party')))
            ->when($request->query('status') === 'overdue', fn ($q) => $q->withStatus('overdue'));

        $invoices = $base()->with('party')->orderBy('date')->orderBy('id')->paginate(40)->withQueryString();
        $totals = $base()->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid), 0) as paid')->first();
        $overdue = (float) Invoice::ofType($type)->withStatus('overdue')->selectRaw('COALESCE(SUM(total - paid), 0) as d')->value('d');

        return view('accounts.receivables.index', [
            'side' => $side,
            'type' => $type,
            'invoices' => $invoices,
            'totals' => $totals,
            'overdue' => $overdue,
            'parties' => Party::ofType($type === 'expense' ? 'supplier' : 'customer')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
