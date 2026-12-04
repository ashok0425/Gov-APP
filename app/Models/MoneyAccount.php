<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the office's own cash boxes, bank accounts or wallets (eSewa,
 * Khalti...). Each keeps a balance of its own: it has a ledger account of
 * its own under Cash in hand, Bank account or QR / digital wallet, and the
 * payments, refunds, transfers and vouchers that name it post there. Money
 * that names no account stays on the general cash / bank ledger.
 */
class MoneyAccount extends Model
{
    use Audited, BelongsToOffice;

    public const KINDS = ['cash' => 'Cash', 'bank' => 'Bank account', 'wallet' => 'Wallet / QR'];

    /** Kind => the system ledger it sits under. */
    public const PARENTS = ['cash' => 'cash', 'bank' => 'bank', 'wallet' => 'digital'];

    /** A bank account's own type, as the bank calls it. */
    public const BANK_TYPES = ['current' => ['चालु', 'Current'], 'savings' => ['बचत', 'Savings'], 'other' => ['अन्य', 'Other']];

    protected $fillable = ['kind', 'name', 'bank_name', 'holder', 'account_number', 'bank_account_type', 'responsible', 'note', 'status'];

    protected $casts = ['status' => 'boolean'];

    protected static function booted()
    {
        // Its own ledger from the start, at zero; renamed with it.
        static::created(fn ($account) => $account->ensureLedger());
        static::updated(function ($account) {
            $ledger = $account->ledgerAccount;
            if ($ledger && $ledger->name !== $account->label) {
                LedgerAccount::withoutEvents(fn () => $ledger->forceFill(['name' => $account->label])->save());
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    /** Its own ledger account. */
    public function ledgerAccount()
    {
        return $this->hasOne(LedgerAccount::class, 'money_account_id');
    }

    /** The system ledger key it sits under: cash, bank or digital. */
    public function getParentKeyAttribute()
    {
        return self::PARENTS[$this->kind] ?? 'bank';
    }

    /** Makes its ledger account when it has none: code 1002-01 and on, under its parent. */
    public function ensureLedger()
    {
        $existing = LedgerAccount::withoutGlobalScopes()->withTrashed()->where('money_account_id', $this->id)->first();
        if ($existing) {
            return $existing;
        }
        $parent = LedgerAccount::SYSTEM[$this->parent_key][0];
        $taken = LedgerAccount::withoutGlobalScopes()->where('office_id', $this->office_id)->where('code', 'like', $parent.'-%')->pluck('code')
            ->map(fn ($code) => (int) substr($code, strlen($parent) + 1))->max();

        // Quietly: the trail lists the account being added, not the books setting up its ledger.
        return LedgerAccount::withoutEvents(fn () => LedgerAccount::forceCreate([
            'office_id' => $this->office_id, 'code' => $parent.'-'.str_pad(($taken ?: 0) + 1, 2, '0', STR_PAD_LEFT),
            'name' => $this->label, 'type' => 'asset', 'status' => true, 'money_account_id' => $this->id, 'opening_balance' => 0,
        ]));
    }

    /** Every account of the current office has its ledger (those added before ledgers were kept per account too). */
    public static function ensureLedgers()
    {
        if (! Office::currentId() || ! \Illuminate\Support\Facades\Schema::hasColumn('ledger_accounts', 'money_account_id')) {
            return;
        }
        $have = LedgerAccount::withTrashed()->whereNotNull('money_account_id')->pluck('money_account_id')->all();
        static::whereNotIn('id', $have)->get()->each->ensureLedger();
    }

    /** A bank account counts once it names the bank and at least four digits of its number. */
    public function getUsableAttribute()
    {
        return $this->kind !== 'bank'
            || (trim((string) $this->bank_name) !== '' && strlen(preg_replace('/\s+/', '', (string) $this->account_number)) >= 4);
    }

    /** Bank name, holder and number all given — what the reference asks of a bank account money is posted to. */
    public function getCompleteAttribute()
    {
        return $this->kind !== 'bank' || (trim((string) $this->bank_name) !== '' && trim((string) $this->holder) !== '' && trim((string) $this->account_number) !== '');
    }

    /** "Nabil Bank · Main account · …1234" */
    public function getLabelAttribute()
    {
        return collect([
            $this->bank_name,
            $this->name,
            $this->account_number ? '…'.substr(preg_replace('/\s+/', '', $this->account_number), -4) : null,
        ])->filter()->implode(' · ');
    }

    /** Bank, number and holder, for the line under the account. */
    public function getDetailsAttribute()
    {
        return collect([$this->bank_name, $this->account_number, $this->holder])->filter()->implode(' · ');
    }
}
