<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\CashCount;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Voucher;
use App\Models\Worker;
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
 * Cash & bank (नगद / बैंक) in the Nepal Connect design: every cash box and
 * bank account the office keeps, each with its own balance and ledger (the
 * general cash / bank ledgers hold what names no account), what came in and
 * went out, moving money between them (kept as a draft, or posted; taken
 * back only by a reversal with its reason), the daily cash count, and the
 * bank reconciliation that ticks off what the statement shows.
 */
class CashController extends Controller
{
    use GuardsAccounts;

    /** Up to 10 documents on a transfer, 5 MB each, 12 MB in all — as the reference. */
    public const MAX_FILES = 10;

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
        $money = $this->moneyLedgers($ledger);
        $all = Period::make('all');
        $owners = MoneyAccount::get()->keyBy('id');

        $accounts = $money->map(function ($account) use ($ledger, $all, $owners) {
            $statement = $ledger->statement($account, $all);
            $todays = $statement['lines']->filter(fn ($l) => $l['date']?->isSameDay(today()));
            $owner = $account->money_account_id ? $owners->get($account->money_account_id) : null;
            $kind = $owner?->kind ?? ['cash' => 'cash', 'bank' => 'bank', 'digital' => 'wallet'][$account->system] ?? 'bank';

            return [
                'id' => $account->id, 'key' => $account->system ?? LedgerAccount::SYSTEM[$owner?->parent_key ?? 'bank'][0], 'general' => (bool) $account->system,
                'kind' => $kind, 'code' => $account->code, 'name' => $owner ? $owner->name : __($account->name),
                'owner' => $owner ? [
                    'id' => $owner->id, 'name' => $owner->name, 'kind' => $owner->kind, 'bank' => $owner->bank_name, 'holder' => $owner->holder,
                    'number' => $owner->account_number, 'bankType' => $owner->bank_account_type, 'responsible' => $owner->responsible, 'note' => $owner->note,
                    'active' => $owner->status, 'complete' => $owner->complete, 'label' => $owner->label,
                    'update' => route('accounts.money-accounts.update', $owner),
                ] : null,
                'opening' => $statement['opening'], 'balance' => $statement['closing'],
                'in' => round($todays->sum('debit'), 2), 'out' => round($todays->sum('credit'), 2),
                'lines' => $this->keyed($account->id, $statement['lines'])->reverse()->take(1000)->map(fn ($l) => [
                    'key' => $l['key'], 'date' => $l['date']?->toDateString(), 'bs' => $l['date'] ? bs_date($l['date']) : '', 'label' => $l['label'],
                    'group' => __($l['group']), 'transfer' => $l['group'] === 'Transfers',
                    'debit' => $l['debit'], 'credit' => $l['credit'], 'balance' => $l['balance'], 'url' => $l['url'],
                ])->values(),
            ];
        })
            // The general QR / wallet ledger only while something sits in it: QR money is held in a bank.
            ->reject(fn ($a) => $a['general'] && $a['kind'] === 'wallet' && $a['lines']->isEmpty() && abs($a['balance']) < 0.005)
            ->values();

        $transfers = Voucher::with(['entries.account', 'creator:id,name', 'reverser:id,name', 'original:id,number'])->where('type', 'contra')
            ->latest('date')->latest('id')->limit(1000)->get();

        return view('accounts.cash.index', [
            'accounts' => $accounts,
            'transfers' => $transfers->map(fn ($v) => $this->transferData($v))->values(),
            'nextNumber' => Voucher::nextNumber('contra'),
            'reconciliations' => BankReconciliation::with(['account', 'creator:id,name'])->latest('statement_date')->latest('id')->limit(200)->get()->map(fn ($r) => [
                'accountId' => $r->ledger_account_id, 'account' => __($r->account?->name), 'date' => $r->statement_date->toDateString(), 'bs' => bs_date($r->statement_date),
                'statement' => $r->statement_balance, 'book' => $r->book_balance, 'cleared' => $r->cleared_balance, 'difference' => $r->difference,
                'keys' => $r->cleared_keys, 'note' => $r->note, 'by' => $r->creator?->name,
            ]),
            'can' => [
                'create' => $user->can('cash:create'), 'delete' => $user->can('cash:delete'),
                'accounts' => $user->can('settings:edit') || $user->can('cash:create'),
            ],
            'summary' => $this->summary($ledger, $money),
            'counts' => CashCount::with(['creator:id,name', 'account'])->latest('date')->latest('id')->limit(200)->get()->map(fn ($c) => [
                'date' => $c->date->toDateString(), 'bs' => bs_date($c->date), 'account' => $c->account ? __($c->account->name) : __('Cash in hand'),
                'opening' => $c->opening, 'received' => $c->received, 'paid' => $c->paid,
                'book' => $c->book, 'counted' => $c->counted, 'difference' => $c->difference, 'note' => $c->note, 'by' => $c->creator?->name,
            ])->values(),
            'cheques' => static::pendingCheques(),
            'people' => $this->people(),
            'history' => $this->history(),
            'figuresUrl' => route('accounts.cash.count-figures'),
            'accountsStore' => route('accounts.money-accounts.store'),
            'ledgerUrl' => \App\Models\Office::uses('ledger') && $user->can('ledger:view') ? route('accounts.ledger.index') : null,
        ]);
    }

    /**
     * The ledgers money sits in: the general cash, bank and QR ones, then
     * each registered account's own — cash boxes first, then banks.
     */
    protected function moneyLedgers(Ledger $ledger)
    {
        return collect($ledger->moneyIds())->map(fn ($id) => $ledger->accounts->get($id))->filter()
            ->sortBy(fn ($a) => [$a->system ? 0 : 1, $a->code])->values();
    }

    /**
     * A key for each line of an account's ledger that stays the same from
     * one visit to the next, so a reconciliation can remember which ones the
     * bank statement showed.
     */
    protected function keyed($accountId, $lines)
    {
        $seen = [];

        return $lines->map(function ($l) use ($accountId, &$seen) {
            $base = md5(implode('|', [$accountId, $l['date']?->toDateString(), $l['label'], $l['debit'], $l['credit'], $l['url']]));
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $l['key'] = substr($base, 0, 16).'-'.$seen[$base];

            return $l;
        });
    }

    /** Who can be named responsible for a cash box: the office's registered staff, and whoever is signed in. */
    protected function people()
    {
        $staff = \App\Models\Office::uses('labour') ? Worker::orderBy('name')->pluck('name') : collect();

        return $staff->push(Auth::user()->name)->filter()->unique()->values();
    }

    /** परिवर्तनको इतिहास: who added, changed or reversed what on this page. */
    protected function history()
    {
        return AuditLog::with('user:id,name')->whereIn('subject_type', ['Voucher', 'MoneyAccount', 'BankReconciliation', 'CashCount'])
            ->latest('created_at')->latest('id')->limit(200)->get()
            ->filter(fn ($l) => $l->subject_type !== 'Voucher' || str_starts_with((string) $l->label, Voucher::TYPES['contra'][1]))
            ->map(fn ($l) => [
                'id' => $l->subject_type.':'.$l->subject_id, 'action' => $l->action, 'subject' => $l->subject_type, 'label' => $l->label,
                'by' => $l->user?->name, 'at' => $l->created_at?->format('Y-m-d H:i'), 'changes' => $l->changes,
            ])->values();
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

    /** Cheques taken (income) or given (expense) on bills that have not cleared yet. */
    public static function pendingCheques($type = null)
    {
        return Invoice::with('party:id,name')->whereIn('type', $type ? [$type] : ['income', 'expense'])->where('pos', 'like', '%cheque%')->latest('date')->get()
            ->filter(fn ($i) => (float) ($i->pos['cheque'] ?? 0) > 0)
            ->map(fn ($i) => [
                'number' => $i->number, 'date' => $i->date->toDateString(), 'bs' => bs_date($i->date), 'party' => $i->party?->name,
                'amount' => (float) $i->pos['cheque'], 'reference' => $i->pos['reference'] ?? null, 'incoming' => $i->type === 'income',
                'url' => route(BillController::sideOf($i) === 'sales' ? 'accounts.bills.sales' : 'accounts.bills.'.BillController::sideOf($i)),
            ])->values();
    }

    /** The cash ledgers: the general one and each cash box's own. */
    protected function cashIds(Ledger $ledger)
    {
        $boxes = MoneyAccount::where('kind', 'cash')->pluck('id')->all();

        return collect($ledger->moneyIds())->filter(function ($id) use ($ledger, $boxes) {
            $a = $ledger->accounts->get($id);

            return $a && ($a->system === 'cash' || in_array($a->money_account_id, $boxes));
        })->values()->all();
    }

    /** Cash in a cash account by the books on a day: at its start, in and out that day, and at its end. */
    protected function cashFigures(Carbon $day, $accountId = null)
    {
        $ledger = new Ledger;
        $cash = $ledger->accounts->get($accountId && in_array((int) $accountId, $this->cashIds($ledger), true) ? (int) $accountId : $ledger->id('cash'));
        if (! $cash) {
            return ['opening' => 0.0, 'received' => 0.0, 'paid' => 0.0, 'book' => 0.0, 'account' => null];
        }
        $statement = $ledger->statement($cash, Period::make('custom', $day->toDateString(), $day->toDateString()));

        return [
            'opening' => $statement['opening'],
            'received' => round($statement['lines']->sum('debit'), 2),
            'paid' => round($statement['lines']->sum('credit'), 2),
            'book' => $statement['closing'],
            'account' => $cash->id,
        ];
    }

    public function countFigures(Request $request)
    {
        $this->allow('view');
        $request->validate(['date' => 'required|date|before_or_equal:today', 'account' => 'nullable|integer']);

        return response()->json($this->cashFigures(Carbon::parse($request->query('date')), $request->query('account')));
    }

    /**
     * The daily cash count of one cash account: cash counted in hand against
     * the books on that day. A difference needs its reason. It records the
     * count; it posts nothing.
     */
    public function count(Request $request)
    {
        $this->allow('create');
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'account' => 'nullable|integer',
            'counted' => 'required|numeric|min:0',
            'note' => 'nullable|string|max:500',
        ], ['counted.required' => __('Enter the cash counted in hand.')]);

        $figures = $this->cashFigures(Carbon::parse($data['date']), $data['account'] ?? null);
        $difference = round((float) $data['counted'] - $figures['book'], 2);
        if (abs($difference) >= 0.005 && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => __('Write why the cash counted differs from the books by :amount.', ['amount' => money($difference)])]);
        }

        CashCount::create(collect($figures)->except('account')->all() + [
            'ledger_account_id' => $figures['account'], 'date' => $data['date'], 'counted' => round((float) $data['counted'], 2),
            'difference' => $difference, 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
        ]);

        return redirect()->route('accounts.cash.index', ['count' => 1])->with(['alert-type' => 'success', 'message' => abs($difference) < 0.005
            ? __('Cash count saved: it matches the books.')
            : __('Cash count saved with a difference of :amount.', ['amount' => money($difference)])]);
    }

    /** Money moved between our own cash and bank accounts: posted, or kept as a draft. */
    public function transfer(Request $request)
    {
        $this->allow('create');

        $ledger = new Ledger;
        $ids = $ledger->moneyIds();
        $draft = $request->boolean('draft');

        $data = $request->validate([
            'from' => [$draft ? 'nullable' : 'required', Rule::in($ids)],
            'to' => [$draft ? 'nullable' : 'required', Rule::in($ids), 'different:from'],
            'amount' => [$draft ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'date' => [$draft ? 'nullable' : 'required', 'date', 'before_or_equal:today'],
            'reference' => 'nullable|string|max:100',
            'narration' => 'nullable|string|max:1000',
            'files' => 'nullable|array|max:'.self::MAX_FILES,
            'files.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'voucher_id' => ['nullable', $this->ours('vouchers')],
        ], [
            'files.max' => __('Attach up to :count files.', ['count' => self::MAX_FILES]),
            'files.*.max' => __('Each file can be up to 5 MB.'),
        ]);
        $voucher = ! empty($data['voucher_id']) ? Voucher::where('status', 'draft')->where('type', 'contra')->find($data['voucher_id']) : null;
        $uploads = collect($request->file('files', []));
        if ($uploads->sum(fn ($f) => $f->getSize()) > 12 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => __('Attach up to 12 MB in all.')]);
        }
        if (count($voucher?->files ?? []) + $uploads->count() > self::MAX_FILES) {
            throw ValidationException::withMessages(['files' => __('Attach up to :count files.', ['count' => self::MAX_FILES])]);
        }

        if (! $draft) {
            // A bank account money moves through needs its real details.
            $owners = MoneyAccount::whereIn('id', $ledger->accounts->only([(int) $data['from'], (int) $data['to']])->pluck('money_account_id')->filter())->get();
            if ($owners->contains(fn ($a) => ! $a->complete)) {
                throw ValidationException::withMessages(['from' => __('Select a bank account with its actual bank details.')]);
            }
            // Not more cash out of a cash account than is in it; a bank may run an overdraft.
            if (in_array((int) $data['from'], $this->cashIds($ledger), true)) {
                $from = $ledger->accounts->get((int) $data['from']);
                $balance = $ledger->statement($from, Period::make('all'))['closing'];
                if ($data['amount'] > $balance + 0.001) {
                    throw ValidationException::withMessages(['amount' => __('Only :balance is in :account.', ['balance' => money($balance), 'account' => __($from->name)])]);
                }
            }
        }

        $voucher = DB::transaction(function () use ($data, $draft, $voucher, $uploads) {
            $amount = round((float) ($data['amount'] ?? 0), 2);
            $files = collect($voucher?->files ?? [])->concat($uploads->map(fn ($f) => [
                'name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/vouchers', 'public'),
            ]))->values()->all();
            $voucher ??= new Voucher(['type' => 'contra', 'number' => Voucher::nextNumber('contra')]);
            $voucher->fill([
                'status' => $draft ? 'draft' : 'posted', 'date' => $data['date'] ?? today(), 'narration' => $data['narration'] ?? null,
                'reference' => $data['reference'] ?? null, 'amount' => $amount, 'files' => $files, 'created_by' => Auth::id(),
            ])->save();
            $voucher->entries()->delete();
            if (! empty($data['from']) && ! empty($data['to'])) {
                $voucher->entries()->createMany([
                    ['ledger_account_id' => $data['to'], 'debit' => $amount, 'credit' => 0],
                    ['ledger_account_id' => $data['from'], 'debit' => 0, 'credit' => $amount],
                ]);
            }

            return $voucher;
        });

        return redirect()->route('accounts.cash.index', ['saved' => $voucher->id])->with(['alert-type' => 'success', 'message' => $draft
            ? __('Kept as a draft. Nothing in the books has changed.')
            : __(':number posted', ['number' => $voucher->number])]);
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
        foreach ($voucher->files ?? [] as $file) {
            Storage::disk('public')->delete($file['path']);
        }
        $voucher->entries()->delete();
        $voucher->forceDelete();

        return $this->back(__('Draft deleted'));
    }

    /**
     * Bank reconciliation as the reference does it: the transactions of a
     * bank account up to the statement date are ticked where the statement
     * shows them; what is ticked (with the opening balance) must come to the
     * statement balance. The book balance and what is still to clear are kept
     * beside it, and the ticked transactions are remembered.
     */
    public function reconcile(Request $request)
    {
        $this->allow('create');
        $ledger = new Ledger;
        $banks = array_values(array_diff($ledger->moneyIds(), $this->cashIds($ledger)));
        $data = $request->validate([
            'account' => ['required', Rule::in($banks)],
            'statement_date' => 'required|date|before_or_equal:today',
            'statement_balance' => 'required|numeric',
            'cleared' => 'nullable|array',
            'cleared.*' => 'string|max:40',
            'note' => 'nullable|string|max:255',
        ], ['cleared.array' => __('Tick the transactions the statement shows.')]);

        $day = Carbon::parse($data['statement_date']);
        $account = $ledger->accounts->get((int) $data['account']);
        $statement = $ledger->statement($account, Period::make('custom', $day->copy()->startOfDay(), $day->copy()->endOfDay()));
        $book = $statement['closing'];
        $whole = $ledger->statement($account, Period::make('all'));
        $all = $this->keyed($account->id, $whole['lines']);
        // The opening balance is on the statement already; the dated lines are what can clear.
        $opening = $whole['opening'] + $all->filter(fn ($l) => ! $l['date'])->sum(fn ($l) => $l['debit'] - $l['credit']);
        $lines = $all->filter(fn ($l) => $l['date'] && $l['date']->lte($day));
        $ticked = collect($data['cleared'] ?? [])->unique()->values();
        $matched = $lines->whereIn('key', $ticked->all());
        $cleared = round($opening + $matched->sum(fn ($l) => $l['debit'] - $l['credit']), 2);
        $difference = round((float) $data['statement_balance'] - $cleared, 2);

        if (abs($difference) >= 0.005) {
            throw ValidationException::withMessages(['statement_balance' => __('Resolve the difference of :difference before saving: tick what the statement shows.', ['difference' => money($difference)])]);
        }

        BankReconciliation::create([
            'ledger_account_id' => $account->id, 'statement_date' => $day, 'statement_balance' => round((float) $data['statement_balance'], 2),
            'book_balance' => $book, 'cleared_balance' => $cleared, 'cleared' => json_encode($matched->pluck('key')->values()->all()),
            'difference' => round((float) $data['statement_balance'] - $book, 2), 'note' => $data['note'] ?? null, 'created_by' => Auth::id(),
        ]);

        return $this->back(__('Bank reconciliation saved.'));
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
        $files = collect($v->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])]);
        if ($v->attachment) {
            $files->prepend(['name' => $v->attachment_name, 'url' => asset('storage/'.$v->attachment)]);
        }

        return [
            'id' => $v->id, 'number' => $v->number, 'date' => $v->date?->toDateString(), 'bs' => $v->date ? bs_date($v->date) : '',
            'from' => $from?->account ? __($from->account->name) : null, 'to' => $to?->account ? __($to->account->name) : null,
            'fromId' => $from?->ledger_account_id, 'toId' => $to?->ledger_account_id,
            'amount' => $v->amount, 'reference' => $v->reference, 'narration' => $v->narration, 'status' => $v->status,
            'reversalOf' => $v->original?->number, 'reason' => $v->reversal_reason, 'reversedBy' => $v->reverser?->name, 'by' => $v->creator?->name,
            'createdAt' => $v->created_at?->format('Y-m-d H:i'), 'reversedAt' => $v->reversed_at?->format('Y-m-d H:i'),
            'show' => route('accounts.vouchers.show', $v), 'files' => $files->values(),
            'reverse' => $v->status === 'posted' && ! $v->reversal_of ? route('accounts.cash.reverse', $v) : null,
            'destroy' => $v->status === 'draft' ? route('accounts.cash.drafts.destroy', $v) : null,
        ];
    }
}
