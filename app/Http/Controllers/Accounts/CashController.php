<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\CashCount;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Period;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cash & bank (नगद / बैंक) in the Nepal Connect design: the balance of cash
 * in hand, bank and QR, what came in and went out today, moving money
 * between them (kept as a draft, or posted; taken back only by a reversal
 * with its reason), each account's running ledger, and the bank
 * reconciliation against the statement.
 */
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
        $user = Auth::user();

        $ledger = new Ledger;
        $money = collect(LedgerAccount::MONEY)->map(fn ($key) => $ledger->accounts->get($ledger->id($key)))->filter()->values();
        $all = Period::make('all');

        $accounts = $money->map(function ($account) use ($ledger, $all) {
            $statement = $ledger->statement($account, $all);
            $todays = $statement['lines']->filter(fn ($l) => $l['date']?->isSameDay(today()));

            return [
                'id' => $account->id, 'key' => $account->system, 'code' => $account->code, 'name' => __($account->name),
                'opening' => $statement['opening'], 'balance' => $statement['closing'],
                'in' => round($todays->sum('debit'), 2), 'out' => round($todays->sum('credit'), 2),
                'lines' => $statement['lines']->reverse()->take(500)->map(fn ($l) => [
                    'date' => $l['date']?->toDateString(), 'bs' => $l['date'] ? bs_date($l['date']) : '', 'label' => $l['label'], 'group' => __($l['group']),
                    'debit' => $l['debit'], 'credit' => $l['credit'], 'balance' => $l['balance'], 'url' => $l['url'],
                ])->values(),
            ];
        });

        $transfers = Voucher::with(['entries.account', 'creator:id,name', 'reverser:id,name', 'original:id,number'])->where('type', 'contra')
            ->latest('date')->latest('id')->limit(1000)->get();

        return view('accounts.cash.index', [
            'accounts' => $accounts,
            'moneyAccounts' => MoneyAccount::active()->orderBy('name')->get()->map(fn ($a) => ['label' => $a->label, 'kind' => $a->kind]),
            'transfers' => $transfers->map(fn ($v) => $this->transferData($v))->values(),
            'reconciliations' => BankReconciliation::with(['account', 'creator:id,name'])->latest('statement_date')->latest('id')->limit(200)->get()->map(fn ($r) => [
                'account' => __($r->account?->name), 'date' => $r->statement_date->toDateString(), 'bs' => bs_date($r->statement_date),
                'statement' => $r->statement_balance, 'book' => $r->book_balance, 'difference' => $r->difference, 'note' => $r->note, 'by' => $r->creator?->name,
            ]),
            'can' => ['create' => $user->can('cash:create'), 'delete' => $user->can('cash:delete')],
            'summary' => $this->summary($ledger, $money),
            'counts' => CashCount::with('creator:id,name')->latest('date')->latest('id')->limit(200)->get()->map(fn ($c) => [
                'date' => $c->date->toDateString(), 'bs' => bs_date($c->date), 'opening' => $c->opening, 'received' => $c->received, 'paid' => $c->paid,
                'book' => $c->book, 'counted' => $c->counted, 'difference' => $c->difference, 'note' => $c->note, 'by' => $c->creator?->name,
            ])->values(),
            'cheques' => $this->pendingCheques(),
            'figuresUrl' => route('accounts.cash.count-figures'),
            'accountsUrl' => $user->can('settings:edit') ? route('accounts.money-accounts.index') : null,
            'ledgerUrl' => \App\Models\Office::uses('ledger') && $user->can('ledger:view') ? route('accounts.ledger.index') : null,
        ]);
    }

    /**
     * All accounts together for today, this month and this fiscal year (from
     * 1 Shrawan): money in from outside, money out, and money moved between
     * our own accounts — which is neither.
     */
    protected function summary(Ledger $ledger, $money)
    {
        [$year, $month] = Bs::parts(today());
        $fyStart = Bs::toAd($month >= 4 ? $year : $year - 1, 4, 1);
        $periods = ['today' => Period::make('today'), 'month' => Period::make('this_month'), 'year' => Period::make('custom', $fyStart->toDateString(), today()->toDateString())];
        $lines = $money->flatMap(fn ($account) => $ledger->statement($account, Period::make('all'))['lines']);

        return collect($periods)->map(function (Period $period) use ($lines) {
            $in = $lines->filter(fn ($l) => $l['date'] && $l['date']->betweenIncluded($period->from, $period->to));
            $outside = $in->reject(fn ($l) => $l['group'] === 'Transfers');

            return [
                'in' => round($outside->sum('debit'), 2),
                'out' => round($outside->sum('credit'), 2),
                'moved' => round($in->where('group', 'Transfers')->sum('debit'), 2),
            ];
        })->all();
    }

    /** Cheques taken or given on sales and purchases that have not cleared yet. */
    protected function pendingCheques()
    {
        return Invoice::with('party:id,name')->whereIn('type', ['income', 'expense'])->where('pos', 'like', '%cheque%')->latest('date')->get()
            ->filter(fn ($i) => (float) ($i->pos['cheque'] ?? 0) > 0)
            ->map(fn ($i) => [
                'number' => $i->number, 'date' => $i->date->toDateString(), 'bs' => bs_date($i->date), 'party' => $i->party?->name,
                'amount' => (float) $i->pos['cheque'], 'reference' => $i->pos['reference'] ?? null, 'incoming' => $i->type === 'income',
                'url' => route(BillController::sideOf($i) === 'sales' ? 'accounts.bills.sales' : 'accounts.bills.'.BillController::sideOf($i)),
            ])->values();
    }

    /** Cash in hand by the books on a day: at its start, in and out that day, and at its end. */
    protected function cashFigures(Carbon $day)
    {
        $ledger = new Ledger;
        $cash = $ledger->accounts->get($ledger->id('cash'));
        if (! $cash) {
            return ['opening' => 0.0, 'received' => 0.0, 'paid' => 0.0, 'book' => 0.0];
        }
        $statement = $ledger->statement($cash, Period::make('custom', $day->toDateString(), $day->toDateString()));

        return [
            'opening' => $statement['opening'],
            'received' => round($statement['lines']->sum('debit'), 2),
            'paid' => round($statement['lines']->sum('credit'), 2),
            'book' => $statement['closing'],
        ];
    }

    public function countFigures(Request $request)
    {
        $this->allow('view');
        $request->validate(['date' => 'required|date|before_or_equal:today']);

        return response()->json($this->cashFigures(Carbon::parse($request->query('date'))));
    }

    /**
     * The daily cash count: cash counted in hand against the books on that
     * day. A difference needs its reason. It records the count; it posts nothing.
     */
    public function count(Request $request)
    {
        $this->allow('create');
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'counted' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:500',
        ], ['counted.required' => __('Enter the cash counted in hand.')]);

        $figures = $this->cashFigures(Carbon::parse($data['date']));
        $difference = round((float) $data['counted'] - $figures['book'], 2);
        if (abs($difference) >= 0.005 && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => __('Write why the cash counted differs from the books by :amount.', ['amount' => money($difference)])]);
        }

        CashCount::create($figures + ['date' => $data['date'], 'counted' => round((float) $data['counted'], 2), 'difference' => $difference, 'note' => $data['note'] ?? null, 'created_by' => Auth::id()]);

        return redirect()->route('accounts.cash.index', ['count' => 1])->with(['alert-type' => 'success', 'message' => abs($difference) < 0.005
            ? __('Cash count saved: it matches the books.')
            : __('Cash count saved with a difference of :amount.', ['amount' => money($difference)])]);
    }

    /** Money moved between cash, bank and QR: posted, or kept as a draft. */
    public function transfer(Request $request)
    {
        $this->allow('create');

        LedgerAccount::ensureSystem();
        $ids = LedgerAccount::whereIn('system', LedgerAccount::MONEY)->pluck('id')->all();
        $draft = $request->boolean('draft');

        $data = $request->validate([
            'from' => [$draft ? 'nullable' : 'required', Rule::in($ids)],
            'to' => [$draft ? 'nullable' : 'required', Rule::in($ids), 'different:from'],
            'amount' => [$draft ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'date' => [$draft ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'reference' => 'nullable|string|max:100',
            'narration' => 'nullable|string|max:255',
            'attachment' => 'nullable|file|max:1024|mimes:jpg,jpeg,png,pdf',
            'voucher_id' => ['nullable', $this->ours('vouchers')],
        ]);

        // Not more out of an account than is in it.
        if (! $draft) {
            $ledger = new Ledger;
            $from = $ledger->accounts->get((int) $data['from']);
            $balance = $ledger->statement($from, Period::make('all'))['closing'];
            if ($data['amount'] > $balance + 0.001) {
                throw ValidationException::withMessages(['amount' => __('Only :balance is in :account.', ['balance' => money($balance), 'account' => __($from->name)])]);
            }
        }

        $voucher = ! empty($data['voucher_id']) ? Voucher::where('status', 'draft')->find($data['voucher_id']) : null;
        $file = $request->file('attachment');

        DB::transaction(function () use ($data, $draft, $voucher, $file) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            $fields = [
                'status' => $draft ? 'draft' : 'posted', 'date' => $data['date'] ?? today(), 'narration' => $data['narration'] ?? null,
                'reference' => $data['reference'] ?? null, 'amount' => $amount, 'created_by' => Auth::id(),
            ];
            if ($file) {
                $voucher?->attachment && Storage::disk('public')->delete($voucher->attachment);
                $fields += ['attachment' => $file->store('uploads/vouchers', 'public'), 'attachment_name' => $file->getClientOriginalName()];
            }
            $voucher ??= new Voucher(['type' => 'contra', 'number' => Voucher::nextNumber('contra')]);
            $voucher->fill($fields)->save();
            $voucher->entries()->delete();
            if (! empty($data['from']) && ! empty($data['to'])) {
                $voucher->entries()->createMany([
                    ['ledger_account_id' => $data['to'], 'debit' => $amount, 'credit' => 0],
                    ['ledger_account_id' => $data['from'], 'debit' => 0, 'credit' => $amount],
                ]);
            }
        });

        return $this->back($draft ? __('Kept as a draft. Nothing in the books has changed.') : __('Money moved'));
    }

    /** A posted transfer taken back with its reason: an opposite transfer posts. */
    public function reverse(Request $request, Voucher $voucher)
    {
        $this->allow('delete');
        abort_unless($voucher->type === 'contra' && $voucher->status === 'posted' && ! $voucher->reversal_of, 404);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(fn () => $voucher->load('entries')->reverse($data['reason']));

        return $this->back(__(':number reversed', ['number' => $voucher->number]));
    }

    public function destroyDraft(Voucher $voucher)
    {
        $this->allow('create');
        abort_unless($voucher->type === 'contra' && $voucher->status === 'draft', 404);
        $voucher->attachment && Storage::disk('public')->delete($voucher->attachment);
        $voucher->entries()->delete();
        $voucher->forceDelete();

        return $this->back(__('Draft deleted'));
    }

    /** The bank statement's balance on a day against the books': the difference is kept. */
    public function reconcile(Request $request)
    {
        $this->allow('create');
        LedgerAccount::ensureSystem();
        $data = $request->validate([
            'account' => ['required', Rule::in(LedgerAccount::whereIn('system', ['bank', 'digital'])->pluck('id')->all())],
            'statement_date' => 'required|date|before_or_equal:today',
            'statement_balance' => 'required|numeric',
            'note' => 'nullable|string|max:255',
        ]);

        $ledger = new Ledger;
        $day = Carbon::parse($data['statement_date']);
        $book = $ledger->statement($ledger->accounts->get((int) $data['account']), Period::make('custom', $day->copy()->startOfDay(), $day->copy()->endOfDay()))['closing'];
        $difference = round((float) $data['statement_balance'] - $book, 2);

        BankReconciliation::create([
            'ledger_account_id' => $data['account'], 'statement_date' => $day, 'statement_balance' => round((float) $data['statement_balance'], 2),
            'book_balance' => $book, 'difference' => $difference, 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
        ]);

        return $this->back(abs($difference) < 0.005 ? __('Reconciled: the statement and the books agree.') : __('Saved. The statement differs from the books by :difference.', ['difference' => money($difference)]));
    }

    // ------------------------------------------------------------------

    protected function back($message)
    {
        return redirect()->route('accounts.cash.index')->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function transferData(Voucher $v)
    {
        $to = $v->entries->firstWhere(fn ($e) => $e->debit > 0);
        $from = $v->entries->firstWhere(fn ($e) => $e->credit > 0);

        return [
            'id' => $v->id, 'number' => $v->number, 'date' => $v->date?->toDateString(), 'bs' => $v->date ? bs_date($v->date) : '',
            'from' => $from?->account ? __($from->account->name) : null, 'to' => $to?->account ? __($to->account->name) : null,
            'fromId' => $from?->ledger_account_id, 'toId' => $to?->ledger_account_id,
            'amount' => $v->amount, 'reference' => $v->reference, 'narration' => $v->narration, 'status' => $v->status,
            'reversalOf' => $v->original?->number, 'reason' => $v->reversal_reason, 'reversedBy' => $v->reverser?->name, 'by' => $v->creator?->name,
            'file' => $v->attachment ? ['name' => $v->attachment_name, 'url' => asset('storage/'.$v->attachment)] : null,
            'reverse' => $v->status === 'posted' && ! $v->reversal_of ? route('accounts.cash.reverse', $v) : null,
            'destroy' => $v->status === 'draft' ? route('accounts.cash.drafts.destroy', $v) : null,
        ];
    }
}
