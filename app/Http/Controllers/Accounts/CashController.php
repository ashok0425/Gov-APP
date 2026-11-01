<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cash in hand, bank and QR: what is in each, the day's closing, and moving money between them. */
class CashController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'cash';
            $this->needs('cash_bank');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $day = $request->filled('date') ? Carbon::parse($request->query('date'))->startOfDay() : today();
        $ledger = new Ledger;
        $money = collect(LedgerAccount::MONEY)->mapWithKeys(fn ($key) => [$key => $ledger->accounts->get($ledger->id($key))])->filter();

        // Each account's balance tonight, and the day's movements.
        $closing = [];
        $closingDay = [];
        foreach ($money as $key => $account) {
            $closing[$key] = $ledger->statement($account, \App\Support\Accounts\Period::make('all'))['closing'];
            $closingDay[$key] = $ledger->statement($account, \App\Support\Accounts\Period::make('custom', $day, $day));
        }

        return view('accounts.cash.index', [
            'day' => $day,
            'money' => $money,
            'closing' => $closing,
            'days' => $closingDay,
        ]);
    }

    /** Deposit cash in the bank, draw it out, or any move between cash, bank and QR. */
    public function transfer(Request $request)
    {
        $this->allow('create');

        LedgerAccount::ensureSystem();
        $ids = LedgerAccount::whereIn('system', LedgerAccount::MONEY)->pluck('id')->all();

        $data = $request->validate([
            'from' => ['required', Rule::in($ids)],
            'to' => ['required', Rule::in($ids), 'different:from'],
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date',
            'narration' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($data) {
            $voucher = Voucher::create([
                'type' => 'contra',
                'number' => Voucher::nextNumber('contra'),
                'date' => $data['date'],
                'narration' => $data['narration'] ?? null,
                'amount' => round($data['amount'], 2),
                'created_by' => Auth::id(),
            ]);
            $voucher->entries()->createMany([
                ['ledger_account_id' => $data['to'], 'debit' => round($data['amount'], 2), 'credit' => 0],
                ['ledger_account_id' => $data['from'], 'debit' => 0, 'credit' => round($data['amount'], 2)],
            ]);
        });

        return back()->with(['alert-type' => 'success', 'message' => __('Money moved')]);
    }
}
