<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money out on trust, or held: an advance given (to staff, a contractor)
 * or received, a deposit given or held. As in the Nepal Connect reference,
 * registering it and handing in bills / evidence (AdvanceSettlement) are a
 * record only: its money moves with posted vouchers linked to it — the
 * registered amount paid out or received (advance-post), the balance
 * refunded (refund), an advance given settled against a bill
 * (expense-settlement). report() reads the figures from those.
 */
class Advance extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const KINDS = [
        'given' => ['दिएको पेश्की', 'Advance given'],
        'received' => ['लिएको पेश्की', 'Advance received'],
        'deposit-given' => ['दिएको धरौटी', 'Deposit given'],
        'deposit-held' => ['लिएको धरौटी', 'Deposit held'],
    ];

    /** The kinds the older screens sent. */
    public const OLD_KINDS = ['advance' => 'given', 'deposit' => 'deposit-held'];

    protected $fillable = [
        'kind', 'date', 'name', 'party_id', 'amount', 'due_date', 'reference', 'agreement_id', 'purpose', 'minute_id',
        'settled_on', 'settle_note', 'files', 'created_by', 'history',
    ];

    /** The postings linked to an advance (vouchers.advance_action): [ne, en]. */
    public const POSTINGS = [
        'advance-post' => ['मूल प्राप्ति / भुक्तानी', 'Original receipt / payment'],
        'refund' => ['रकम फिर्ता', 'Money refund'],
        'expense-settlement' => ['खर्च फर्छ्योटको हिसाब', 'Expense settlement posting'],
    ];

    /** Statuses report() gives: [ne, en]. */
    public const STATUSES = [
        'awaiting-money' => ['प्राप्ति / भुक्तानी जोड्न बाँकी', 'Receipt / payment pending'],
        'active' => ['फर्छ्योट बाँकी', 'Outstanding'],
        'resolved' => ['पूरा फर्छ्योट', 'Fully settled'],
        'review' => ['जोडिएको हिसाब जाँच्नुहोस्', 'Review linked entries'],
    ];

    /** kind => [system key, code, name, type] of the account that carries it in the books. */
    public const CONTROL = [
        'given' => ['advance_given', '1210', 'Advances given', 'asset'],
        'deposit-given' => ['deposit_given', '1211', 'Deposits given', 'asset'],
        'received' => ['advance_received', '2110', 'Advances received', 'liability'],
        'deposit-held' => ['deposit_held', '2111', 'Deposits held', 'liability'],
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'settled_on' => 'date',
        'amount' => 'float',
        'files' => 'array',
        'history' => 'array',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function settlements()
    {
        return $this->hasMany(AdvanceSettlement::class)->orderBy('date')->orderBy('id');
    }

    /** The vouchers posted for it (any status; report() counts the posted ones). */
    public function vouchers()
    {
        return $this->hasMany(Voucher::class, 'advance_id')->orderBy('date')->orderBy('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('settled_on');
    }

    /** Paid out by the office (an advance or deposit given), rather than received. */
    public function isGiven()
    {
        return in_array($this->kind, ['given', 'deposit-given'], true);
    }

    /** Per office, per request: [money account ids, expense account ids]. */
    protected static $accountIds = [];

    /** The ledger account that carries this kind (made when first needed). */
    public static function controlAccount($kind)
    {
        $kind = self::OLD_KINDS[$kind] ?? $kind;
        [$system, $code, $name, $type] = self::CONTROL[$kind] ?? self::CONTROL['given'];
        $account = LedgerAccount::where('system', $system)->first();
        if (! $account) {
            // A code already used by the office's own chart moves along.
            while (LedgerAccount::withTrashed()->where('code', $code)->exists()) {
                $code = (string) ((int) $code + 10);
            }
            $account = LedgerAccount::withoutEvents(fn () => LedgerAccount::forceCreate([
                'office_id' => Office::currentId(), 'code' => $code, 'name' => $name, 'type' => $type, 'system' => $system, 'status' => true,
            ]));
        }

        return $account;
    }

    /**
     * Office.advanceReport of the reference: what the posted vouchers linked
     * to it come to — the registered amount, what was paid out / received
     * (original), settled against bills, refunded, and the balance. A linked
     * voucher that does not fit (wrong accounts, unbalanced, before the
     * registration, another party) is not counted but flagged (invalid).
     * An advance settled before money was linked (the older evidence-based
     * settling, or "settle in full") stays settled: legacy.
     */
    public function report()
    {
        $vouchers = $this->relationLoaded('vouchers') ? $this->vouchers : $this->vouchers()->with('entries')->get();
        $control = self::controlAccount($this->kind)->id;
        $given = $this->isGiven();
        // Keyed by the newest account too: an account added since is seen.
        $key = Office::currentId().':'.LedgerAccount::withTrashed()->max('id');
        static::$accountIds[$key] ??= [
            LedgerAccount::whereIn('system', LedgerAccount::MONEY)->pluck('id')->all(),
            LedgerAccount::where('type', 'expense')->pluck('id')->all(),
        ];
        [$money, $expense] = static::$accountIds[$key];
        $original = $settled = $refunded = 0.0;
        $links = $invalid = [];

        foreach ($vouchers->where('status', 'posted') as $v) {
            $action = $v->advance_action;
            if (! isset(self::POSTINGS[$action])) {
                continue;
            }
            $lines = $v->entries;
            $delta = round($lines->where('ledger_account_id', $control)->sum(fn ($l) => $l->debit - $l->credit), 2);
            $amount = abs($delta);
            $sign = $action === 'advance-post' ? ($given ? 1 : -1) : ($action === 'refund' ? ($given ? -1 : 1) : -1);
            $balanced = $lines->count() && abs($lines->sum('debit') - $lines->sum('credit')) < 0.005;
            $shape = $action === 'expense-settlement'
                ? $this->kind === 'given' && $lines->every(fn ($l) => $l->ledger_account_id == $control || in_array($l->ledger_account_id, $expense))
                : $lines->every(fn ($l) => $l->ledger_account_id == $control || in_array($l->ledger_account_id, $money));
            if (! $balanced || ! $shape || $amount <= 0 || $delta * $sign <= 0 || abs($v->amount - $amount) > 0.005
                || $v->date->lt($this->date) || (int) $v->party_id !== (int) $this->party_id) {
                $invalid[] = $v->number;

                continue;
            }
            match ($action) {
                'advance-post' => $original = round($original + $amount, 2),
                'refund' => $refunded = round($refunded + $amount, 2),
                default => $settled = round($settled + $amount, 2),
            };
            $links[] = ['id' => $v->id, 'number' => $v->number, 'date' => $v->date->toDateString(), 'action' => $action, 'amount' => $amount, 'evidence' => $v->advance_settlement_id];
        }

        $overApplied = round(max(0, $settled + $refunded - $original), 2);
        $overfunded = round(max(0, $original - $this->amount), 2);
        $balance = round(max(0, $original - $settled - $refunded), 2);
        $legacy = ! $links && ! $invalid && $this->settled_on;
        $status = $invalid || $overApplied || $overfunded ? 'review'
            : ($legacy ? 'resolved' : ($original <= 0 ? 'awaiting-money' : ($balance <= 0.004 ? 'resolved' : 'active')));

        return [
            'registered' => round($this->amount, 2), 'original' => $original, 'settled' => $settled, 'refunded' => $refunded,
            'balance' => $legacy ? 0.0 : $balance, 'unfunded' => $legacy ? 0.0 : round(max(0, $this->amount - $original), 2),
            'overApplied' => $overApplied, 'overfunded' => $overfunded, 'invalid' => $invalid, 'links' => $links,
            'latest' => collect($links)->max('date') ?? $this->date?->toDateString(), 'status' => $status, 'legacy' => (bool) $legacy,
        ];
    }

    /** What is still out (बाँकी रकम): paid out or received and not yet settled or refunded. */
    public function unsettled()
    {
        return $this->report()['balance'];
    }

    /** What an approval request was filed against: the row and the bills handed in. */
    public function approvalFingerprint()
    {
        $fresh = static::withTrashed()->with('settlements')->find($this->id);

        // The vouchers linked to it too: an approved posting must still fit the balance it was asked against.
        return [$fresh?->only(['kind', 'date', 'name', 'party_id', 'amount', 'due_date', 'reference', 'agreement_id', 'purpose', 'settled_on', 'deleted_at']), $fresh?->settlements->map->only(['id', 'amount'])->all(),
            $fresh ? $fresh->vouchers()->get(['id', 'status'])->map->only(['id', 'status'])->all() : []];
    }

    public function auditLabel()
    {
        return $this->name;
    }
}
