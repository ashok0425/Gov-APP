<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Models\Voucher;
use App\Support\Accounts\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Receipt, payment, journal and contra vouchers. Receipt and payment take
 * one money account and one other; contra moves money between two money
 * accounts; a journal takes any lines whose debits equal its credits.
 */
class VoucherController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'vouchers';
            $this->needs('vouchers');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_month');
        $type = array_key_exists($request->query('type'), Voucher::TYPES) ? $request->query('type') : null;

        $vouchers = $period->apply(Voucher::with(['entries.account', 'creator']))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        LedgerAccount::ensureSystem();

        return view('accounts.vouchers.index', [
            'vouchers' => $vouchers,
            'period' => $period,
            'type' => $type,
            'money' => LedgerAccount::whereIn('system', LedgerAccount::MONEY)->orderBy('code')->get(),
            'accounts' => self::postable(),
        ]);
    }

    /** Accounts a voucher may touch: all but the ones the bills keep. */
    public static function postable()
    {
        LedgerAccount::ensureSystem();

        return LedgerAccount::active()
            ->where(fn ($q) => $q->whereNull('system')->orWhereNotIn('system', LedgerAccount::CONTROL))
            ->orderBy('code')->get();
    }

    public function store(Request $request)
    {
        $this->allow('create');

        $type = $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'date' => 'required|date',
            'narration' => 'nullable|string|max:255',
            'minute_id' => ['nullable', $this->ours('minutes')],
            // receipt / payment / contra
            'money_account' => [Rule::requiredIf($type !== 'journal'), 'nullable', 'integer'],
            'other_account' => [Rule::requiredIf($type !== 'journal'), 'nullable', 'integer', 'different:money_account'],
            'amount' => [Rule::requiredIf($type !== 'journal'), 'nullable', 'numeric', 'min:0.01'],
            // journal
            'lines' => [Rule::requiredIf($type === 'journal'), 'nullable', 'array'],
            'lines.*.account' => 'nullable|integer',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
        ]);

        $allowed = self::postable()->keyBy('id');
        $moneyIds = $allowed->filter(fn ($a) => in_array($a->system, LedgerAccount::MONEY, true))->keys()->all();
        $entries = $this->entries($data, $allowed, $moneyIds);

        $voucher = DB::transaction(function () use ($data, $entries) {
            $voucher = Voucher::create([
                'type' => $data['type'],
                'number' => Voucher::nextNumber($data['type']),
                'date' => $data['date'],
                'narration' => $data['narration'] ?? null,
                'minute_id' => $data['minute_id'] ?? null,
                'amount' => round(collect($entries)->sum('debit'), 2),
                'created_by' => Auth::id(),
            ]);
            $voucher->entries()->createMany($entries);

            return $voucher;
        });

        return redirect()->back()->with([
            'alert-type' => 'success',
            'message' => __(':number posted', ['number' => $voucher->number]),
        ]);
    }

    public function show(Voucher $voucher)
    {
        $this->allow('view');

        $voucher->load(['entries.account', 'creator', 'minute']);

        return view('accounts.vouchers.show', compact('voucher'));
    }

    public function destroy(Voucher $voucher)
    {
        $this->allow('delete');

        $voucher->delete();

        return redirect()->route('accounts.vouchers.index')->with([
            'alert-type' => 'success',
            'message' => __(':number deleted', ['number' => $voucher->number]),
        ]);
    }

    /** The debit and credit lines the form comes to, checked to balance. */
    protected function entries(array $data, $allowed, array $moneyIds)
    {
        $fail = fn ($message) => throw ValidationException::withMessages(['amount' => $message]);

        if ($data['type'] !== 'journal') {
            $money = (int) $data['money_account'];
            $other = (int) $data['other_account'];
            $amount = round((float) $data['amount'], 2);

            if (! in_array($money, $moneyIds, true) || ! $allowed->has($other)) {
                $fail(__('Pick the accounts again.'));
            }
            if ($data['type'] === 'contra' && ! in_array($other, $moneyIds, true)) {
                $fail(__('A contra voucher moves money between cash, bank and QR only.'));
            }

            // Receipt: money comes in. Payment: money goes out. Contra: from the money account into the other.
            return match ($data['type']) {
                'receipt' => [['ledger_account_id' => $money, 'debit' => $amount, 'credit' => 0], ['ledger_account_id' => $other, 'debit' => 0, 'credit' => $amount]],
                'payment' => [['ledger_account_id' => $other, 'debit' => $amount, 'credit' => 0], ['ledger_account_id' => $money, 'debit' => 0, 'credit' => $amount]],
                'contra' => [['ledger_account_id' => $other, 'debit' => $amount, 'credit' => 0], ['ledger_account_id' => $money, 'debit' => 0, 'credit' => $amount]],
            };
        }

        $lines = collect($data['lines'] ?? [])
            ->map(fn ($l) => [
                'ledger_account_id' => (int) ($l['account'] ?? 0),
                'debit' => round((float) ($l['debit'] ?? 0), 2),
                'credit' => round((float) ($l['credit'] ?? 0), 2),
            ])
            ->filter(fn ($l) => $l['ledger_account_id'] && ($l['debit'] > 0 || $l['credit'] > 0))
            ->values();

        if ($lines->count() < 2) {
            $fail(__('A journal needs at least two lines.'));
        }
        if ($lines->contains(fn ($l) => ! $allowed->has($l['ledger_account_id']) || ($l['debit'] > 0 && $l['credit'] > 0))) {
            $fail(__('Each line is a debit or a credit on one account.'));
        }
        if (abs($lines->sum('debit') - $lines->sum('credit')) > 0.004) {
            $fail(__('Debits (:debit) and credits (:credit) must be equal.', ['debit' => money($lines->sum('debit')), 'credit' => money($lines->sum('credit'))]));
        }

        return $lines->all();
    }
}
