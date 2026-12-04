<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Period;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The chart of accounts, each account's ledger, and the trial balance. */
class LedgerController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'ledger';
            $this->needs('ledger');

            return $next($request);
        });
    }

    public function index()
    {
        $this->allow('view');

        $ledger = new Ledger;
        $balances = $ledger->balances(null, today()->endOfDay());

        return view('accounts.ledger.index', [
            'groups' => $ledger->accounts->groupBy('type'),
            'balances' => $balances,
        ]);
    }

    public function show(Request $request, LedgerAccount $account)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_month');

        return view('accounts.ledger.show', [
            'account' => $account,
            'period' => $period,
            'statement' => (new Ledger)->statement($account, $period),
        ]);
    }

    public function trial(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_year');
        $rows = (new Ledger)->balances($period->from, $period->to)
            ->filter(fn ($r) => abs($r['opening']) > 0.004 || $r['debit'] > 0 || $r['credit'] > 0);

        return view('accounts.ledger.trial', compact('period', 'rows'));
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $account = LedgerAccount::create($this->validated($request) + ['status' => true]);

        // From "+ नयाँ खाता" on the voucher form: the account, to be picked at once.
        if ($request->expectsJson()) {
            return response()->json(VoucherController::account($account), 201);
        }

        return back()->with(['alert-type' => 'success', 'message' => __('Account added')]);
    }

    /** A system account keeps its type; its name, code and opening balance may change. */
    public function update(Request $request, LedgerAccount $account)
    {
        $this->allow('edit');

        $data = $this->validated($request, $account);
        if ($account->system) {
            unset($data['type']);
        }
        $data['status'] = $account->system ? true : $request->boolean('status', true);
        $account->update($data);

        return back()->with(['alert-type' => 'success', 'message' => __('Account updated')]);
    }

    public function destroy(LedgerAccount $account)
    {
        $this->allow('delete');

        if ($account->system || $account->entries()->exists()) {
            return back()->with(['alert-type' => 'warning', 'message' => __('This account is in use, so it cannot be deleted. Switch it off instead.')]);
        }

        $account->delete();

        return back()->with(['alert-type' => 'success', 'message' => __('Deleted')]);
    }

    protected function validated(Request $request, ?LedgerAccount $account = null)
    {
        $data = $request->validate([
            // Left empty (the quick "+ new account"), the next code of its type is given.
            'code' => [$account ? 'required' : 'nullable', 'string', 'max:20', Rule::unique('ledger_accounts', 'code')->where('office_id', \App\Models\Office::currentId())->whereNull('deleted_at')->ignore($account?->id)],
            'name' => 'required|string|max:255',
            'type' => [$account?->system ? 'nullable' : 'required', Rule::in(array_keys(LedgerAccount::TYPES))],
            'opening_balance' => 'nullable|numeric',
        ]);
        $data['opening_balance'] = (float) ($data['opening_balance'] ?? 0);
        if (! $account && blank($data['code'] ?? null)) {
            $data['code'] = self::nextCode($data['type']);
        }

        return $data;
    }

    /** 1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx income, 5xxx expenses: the next free one. */
    public static function nextCode($type)
    {
        $lead = (string) (array_search($type, array_keys(LedgerAccount::TYPES), true) + 1);
        $used = LedgerAccount::withTrashed()->pluck('code')->map(fn ($c) => (string) $c)->all();
        $n = (int) collect($used)->filter(fn ($c) => preg_match('/^'.$lead.'\d{3}$/', $c))->max() ?: (int) ($lead.'000');
        do {
            $code = (string) ++$n;
        } while (in_array($code, $used, true));

        return $code;
    }
}
