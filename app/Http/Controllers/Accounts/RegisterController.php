<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\RegisterEntry;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Audit irregularities still to recover, and the assets the office owns. */
class RegisterController extends Controller
{
    use GuardsAccounts;

    public const KINDS = ['', 'irregularity', 'asset'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'registers';
            $this->needs('registers');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        // With the assets & supplies module on, assets are kept there: this is the irregularities register.
        $assetsMoved = Office::uses('assets');
        $kind = $assetsMoved ? 'irregularity' : $this->pick($request->query('kind'), self::KINDS);

        $entries = RegisterEntry::with('minute')
            ->when($kind !== '', fn ($q) => $q->where('kind', $kind))
            ->orderByRaw('cleared_on is not null')
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('accounts.registers.index', [
            'entries' => $entries,
            'kind' => $kind,
            'assetsMoved' => $assetsMoved,
            'totals' => [
                'irregularity' => (float) RegisterEntry::open()->where('kind', 'irregularity')->sum('amount'),
                'asset' => (float) RegisterEntry::open()->where('kind', 'asset')->sum('amount'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');

        RegisterEntry::create($request->validate([
            'kind' => ['required', Rule::in(Office::uses('assets') ? ['irregularity'] : array_keys(RegisterEntry::KINDS))],
            'date' => 'required|date',
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'responsible' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
        ]));

        return back()->with(['alert-type' => 'success', 'message' => __('Saved')]);
    }

    /** Recovered, for an irregularity; written off or sold, for an asset. */
    public function clear(RegisterEntry $entry)
    {
        $this->allow('edit');

        $entry->update(['cleared_on' => today()]);

        return back()->with(['alert-type' => 'success', 'message' => $entry->kind === 'asset' ? __('Written off') : __('Recovered')]);
    }

    public function destroy(RegisterEntry $entry)
    {
        $this->allow('delete');

        $entry->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }
}
