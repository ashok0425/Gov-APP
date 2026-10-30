<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Advances handed out and deposits held, each open until settled. */
class AdvanceController extends Controller
{
    use GuardsAccounts;

    public const STATUSES = ['open', 'settled', 'all'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'advances';
            $this->needs('advances');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $status = $this->pick($request->query('status'), self::STATUSES);

        $advances = Advance::with('minute')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'settled', fn ($q) => $q->whereNotNull('settled_on'))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('accounts.advances.index', [
            'advances' => $advances,
            'status' => $status,
            'totals' => [
                'advance' => (float) Advance::open()->where('kind', 'advance')->sum('amount'),
                'deposit' => (float) Advance::open()->where('kind', 'deposit')->sum('amount'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        Advance::create($request->validate([
            'kind' => ['required', Rule::in(array_keys(Advance::KINDS))],
            'date' => 'required|date',
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'purpose' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]) + ['created_by' => Auth::id()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Settled: the advance accounted for, or the deposit handed back. */
    public function settle(Request $request, Advance $advance)
    {
        $this->allow('edit');

        $data = $request->validate(['settle_note' => 'nullable|string|max:255']);
        $advance->update($data + ['settled_on' => today()]);

        return back()->with(['alert-type' => 'success', 'message' => __('Settled')]);
    }

    public function destroy(Advance $advance)
    {
        $this->allow('delete');

        $advance->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }
}
