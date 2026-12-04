<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\AuditLog;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Vouchers (भौचर) in the Nepal Connect design: receipt, payment, journal
 * and contra, each written as debit and credit lines that must balance —
 * a receipt brings money into cash, bank or QR, a payment takes it out, a
 * contra moves it between them, a journal adjusts anything the bills do
 * not keep. Kept as a draft or posted; a posted one is taken back only by
 * a reversal with its reason ("उल्टो प्रविष्टि"); a draft is cancelled.
 *
 * As in the Nepal Connect reference, receipt, payment and transfer take one
 * money account, one other account and the amount, and the debit and credit
 * are made from them; only a journal is written line by line. Receipt and
 * payment name the party; every voucher has its description; a decision
 * and an agreement may be linked with a note.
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
        $user = Auth::user();
        $accounts = self::postable();

        // Cancelled drafts are kept (soft-deleted, so they post nothing) for the "cancelled" filter.
        $vouchers = Voucher::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('status', 'cancelled'))
            ->with(['entries.account', 'creator:id,name', 'reverser:id,name', 'party:id,name', 'original:id,number', 'minute:id,number,title', 'agreement:id,title,reference'])
            ->latest('date')->latest('id')->limit(2000)->get();
        $history = AuditLog::with('user:id,name')->where('subject_type', 'Voucher')->latest('created_at')->latest('id')->limit(500)->get()
            ->map(fn ($h) => ['record' => $h->subject_id, 'action' => $h->action, 'label' => $h->label, 'by' => $h->user?->name, 'time' => $h->created_at?->format('Y-m-d H:i'), 'bs' => $h->created_at ? bs_date($h->created_at) : '', 'changes' => $h->changes])->values();
        // A quick-added party is a customer when money comes from it, a supplier when it goes to it.
        $partyTypes = collect(['customer' => ['customers', 'income'], 'supplier' => ['payees', 'expense']])
            ->filter(fn ($m, $type) => Office::uses($m[0]) && Office::uses($m[1]) && $user->can($m[0].':create'))->keys()->values();

        return view('accounts.vouchers.index', [
            'records' => $vouchers->map(fn ($v) => $this->data($v))->values(),
            'history' => $history,
            'accounts' => $accounts->map(fn ($a) => self::account($a))->values(),
            'parties' => Party::active()->orderBy('name')->get(['id', 'name', 'code', 'type', 'phone']),
            'next' => collect(Voucher::TYPES)->mapWithKeys(fn ($v, $type) => [$type => Voucher::nextNumber($type)]),
            'decisions' => Office::uses('minutes') ? Minute::options()->map(fn ($m) => ['id' => $m->id, 'label' => $m->label, 'date' => $m->date ? bs_date($m->date) : '', 'url' => route('accounts.minutes.print', $m)])->values() : [],
            'agreements' => Office::uses('agreements') ? OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference', 'date'])
                ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title), 'date' => $r->date ? bs_date($r->date) : '', 'url' => route('accounts.office-records.print', $r)])->values() : [],
            'advances' => Office::uses('advances') && $user->can('advances:view') ? Advance::open()->with('settlements', 'party:id,name')->latest('date')->limit(200)->get()
                ->filter(fn ($a) => $a->unsettled() > 0.004)
                ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind, 'party' => $a->party?->name, 'amount' => $a->amount, 'unsettled' => $a->unsettled(), 'bs' => $a->date ? bs_date($a->date) : ''])->values() : null,
            'advancesUrl' => Office::uses('advances') && $user->can('advances:view') ? route('accounts.advances.index') : null,
            'partyTypes' => $partyTypes,
            'nextParty' => $partyTypes->mapWithKeys(fn ($type) => [$type => Party::nextCode($type)]),
            'can' => ['create' => $user->can('vouchers:create'), 'delete' => $user->can('vouchers:delete'), 'accounts' => $user->can('ledger:create')],
        ]);
    }

    /** An account as the voucher form lists it. */
    public static function account(LedgerAccount $a)
    {
        return ['id' => $a->id, 'code' => $a->code, 'name' => __($a->name), 'type' => $a->type, 'money' => self::isMoney($a)];
    }

    /** Cash, bank or QR: the system ones, or the ledger of a cash / bank account registered under Cash & bank. */
    public static function isMoney(LedgerAccount $a)
    {
        return in_array($a->system, LedgerAccount::MONEY, true) || ! empty($a->money_account_id);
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
        $draft = $request->boolean('draft');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'date' => [$draft ? 'nullable' : 'required', 'date'],
            // Receipt and payment name who paid or was paid; a journal may.
            'party_id' => [! $draft && in_array($type, ['receipt', 'payment'], true) ? 'required' : 'nullable', $this->ours('parties')],
            'narration' => [$draft ? 'nullable' : 'required', 'string', 'max:255'],
            'reference' => 'nullable|string|max:100',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', Rule::exists('office_records', 'id')->where('office_id', Office::currentId())->where('module', 'agreements')],
            'reference_note' => 'nullable|string|max:500',
            'voucher_id' => ['nullable', $this->ours('vouchers')],
            // The simple form of receipt / payment / contra: one money account, one other.
            'money_account' => ['nullable', 'integer'],
            'other_account' => ['nullable', 'integer', 'different:money_account'],
            'amount' => ['nullable', 'numeric', 'min:0.01'],
            'lines' => ['nullable', 'array'],
            'lines.*.account' => 'nullable|integer',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'files' => 'nullable|array|max:6',
            'files.*' => 'file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ], [
            'party_id.required' => $type === 'receipt' ? __('Select who the money came from. Add a new party if missing.') : __('Select who the money was paid to. Add a new party if missing.'),
            'narration.required' => __('Write the description of the transaction.'),
        ]);
        if (collect($request->file('files', []))->sum(fn ($f) => $f->getSize()) > 12 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => __('Attach up to 12 MB in all.')]);
        }

        $allowed = self::postable()->keyBy('id');
        $moneyIds = $allowed->filter(fn ($a) => self::isMoney($a))->keys()->all();
        $entries = $this->entries($data, $allowed, $moneyIds, $draft);
        $voucher = ! empty($data['voucher_id']) ? Voucher::where('status', 'draft')->find($data['voucher_id']) : null;
        if ($voucher && $voucher->type !== $data['type']) {
            $voucher->number = Voucher::nextNumber($data['type']);
        }

        $voucher = DB::transaction(function () use ($data, $entries, $voucher, $draft, $request) {
            $files = collect($voucher?->files ?? [])->concat(collect($request->file('files', []))->map(fn ($f) => [
                'name' => $f->getClientOriginalName(), 'path' => $f->store('uploads/vouchers', 'public'),
            ]))->values()->all();
            $voucher ??= new Voucher(['number' => Voucher::nextNumber($data['type'])]);
            $voucher->fill([
                'type' => $data['type'], 'status' => $draft ? 'draft' : 'posted', 'date' => $data['date'] ?? today(),
                'party_id' => $data['party_id'] ?? null, 'narration' => $data['narration'] ?? null, 'reference' => $data['reference'] ?? null,
                'minute_id' => $data['minute_id'] ?? null, 'agreement_id' => $data['agreement_id'] ?? null,
                'reference_note' => $data['reference_note'] ?? null, 'files' => $files,
                'amount' => round(collect($entries)->sum('debit'), 2), 'created_by' => Auth::id(),
            ])->save();
            $voucher->entries()->delete();
            $voucher->entries()->createMany($entries);

            return $voucher;
        });

        return redirect()->back()->with([
            'alert-type' => 'success',
            'message' => $draft ? __('Kept as a draft. Nothing in the books has changed.') : __(':number posted', ['number' => $voucher->number]),
        ]);
    }

    public function show(Voucher $voucher)
    {
        $this->allow('view');

        $voucher->load(['entries.account', 'creator', 'minute', 'agreement', 'party']);

        return view('accounts.vouchers.show', compact('voucher'));
    }

    /** A posted voucher taken back with its reason: an opposite voucher posts. */
    public function reverse(Request $request, Voucher $voucher)
    {
        $this->allow('delete');
        abort_unless($voucher->status === 'posted' && ! $voucher->reversal_of, 404);
        $data = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(fn () => $voucher->load('entries')->reverse($data['reason']));

        return redirect()->route('accounts.vouchers.index')->with(['alert-type' => 'success', 'message' => __(':number reversed', ['number' => $voucher->number])]);
    }

    /**
     * Only a draft is cancelled ("मस्यौदा रद्द गर्नुहोस्"); a posted voucher
     * is reversed. The cancelled draft stays on the list as "रद्द गरिएको",
     * soft-deleted so nothing in the books ever reads it.
     */
    public function destroy(Voucher $voucher)
    {
        $this->allow('delete');

        if ($voucher->status !== 'draft') {
            return back()->with(['alert-type' => 'warning', 'message' => __('A posted voucher is not deleted: reverse it with a reason.')]);
        }
        $voucher->update(['status' => 'cancelled']);
        $voucher->delete();

        return redirect()->route('accounts.vouchers.index')->with(['alert-type' => 'success', 'message' => __('Draft cancelled')]);
    }

    // ------------------------------------------------------------------

    /**
     * The debit and credit lines the form comes to, checked to balance and
     * to suit the voucher: a receipt debits a money account, a payment
     * credits one, a contra touches nothing else. A draft may be unfinished.
     */
    protected function entries(array $data, $allowed, array $moneyIds, bool $draft = false)
    {
        $fail = fn ($message) => throw ValidationException::withMessages(['amount' => $message]);
        $type = $data['type'];

        // The simple form: one money account and one other, as lines.
        // (Blank journal rows sent along with it do not count as lines.)
        $hasLines = collect($data['lines'] ?? [])->contains(fn ($l) => ! empty($l['account']));
        if (! $hasLines && ! empty($data['money_account'])) {
            $money = (int) $data['money_account'];
            $other = (int) ($data['other_account'] ?? 0);
            $amount = round((float) ($data['amount'] ?? 0), 2);
            $data['lines'] = match ($type) {
                'receipt' => [['account' => $money, 'debit' => $amount], ['account' => $other, 'credit' => $amount]],
                default => [['account' => $other, 'debit' => $amount], ['account' => $money, 'credit' => $amount]],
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

        if ($lines->contains(fn ($l) => ! $allowed->has($l['ledger_account_id']) || ($l['debit'] > 0 && $l['credit'] > 0))) {
            $fail(__('Each line is a debit or a credit on one account.'));
        }
        if ($draft) {
            return $lines->all();
        }
        if ($lines->count() < 2) {
            $fail(__('A voucher needs at least two lines.'));
        }
        if (abs($lines->sum('debit') - $lines->sum('credit')) > 0.004) {
            $fail(__('Debits (:debit) and credits (:credit) must be equal.', ['debit' => money($lines->sum('debit')), 'credit' => money($lines->sum('credit'))]));
        }
        $isMoney = fn ($l) => in_array($l['ledger_account_id'], $moneyIds, true);
        match ($type) {
            'receipt' => $lines->contains(fn ($l) => $isMoney($l) && $l['debit'] > 0) || $fail(__('A receipt brings money into cash, bank or QR: debit one of them.')),
            'payment' => $lines->contains(fn ($l) => $isMoney($l) && $l['credit'] > 0) || $fail(__('A payment takes money out of cash, bank or QR: credit one of them.')),
            'contra' => $lines->every($isMoney) || $fail(__('A contra voucher moves money between cash, bank and QR only.')),
            default => null,
        };

        return $lines->all();
    }

    protected function data(Voucher $v)
    {
        return [
            'id' => $v->id, 'number' => $v->number, 'type' => $v->type, 'status' => $v->status,
            'date' => $v->date?->toDateString(), 'bs' => $v->date ? bs_date($v->date) : '',
            'party' => $v->party?->name, 'partyId' => $v->party_id, 'narration' => $v->narration, 'reference' => $v->reference, 'amount' => $v->amount,
            'minuteId' => $v->minute_id, 'minute' => $v->minute?->label, 'agreementId' => $v->agreement_id,
            'agreement' => $v->agreement ? trim(($v->agreement->reference ? $v->agreement->reference.' · ' : '').$v->agreement->title) : null, 'note' => $v->reference_note,
            'lines' => $v->entries->map(fn ($e) => ['account' => $e->ledger_account_id, 'name' => $e->account ? __($e->account->name) : '', 'code' => $e->account?->code, 'debit' => $e->debit, 'credit' => $e->credit])->values(),
            'files' => collect($v->files ?? [])->map(fn ($f) => ['name' => $f['name'], 'url' => asset('storage/'.$f['path'])])
                ->when($v->attachment, fn ($c) => $c->push(['name' => $v->attachment_name, 'url' => asset('storage/'.$v->attachment)]))->values(),
            'reversalOf' => $v->original?->number, 'reason' => $v->reversal_reason, 'reversedBy' => $v->reverser?->name, 'by' => $v->creator?->name,
            'reverse' => $v->status === 'posted' && ! $v->reversal_of ? route('accounts.vouchers.reverse', $v) : null,
            'destroy' => $v->status === 'draft' ? route('accounts.vouchers.destroy', $v) : null,
            'show' => route('accounts.vouchers.show', $v),
        ];
    }
}
