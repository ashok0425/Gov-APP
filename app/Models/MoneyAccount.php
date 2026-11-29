<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * One of the office's own bank accounts or wallets (eSewa, Khalti...) that
 * money is received into. A payment names the one it landed in; the books
 * still post it to Bank or QR / digital wallet.
 */
class MoneyAccount extends Model
{
    use Audited, BelongsToOffice;

    public const KINDS = ['bank' => 'Bank account', 'wallet' => 'Wallet / QR'];

    protected $fillable = ['kind', 'name', 'bank_name', 'account_number', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    /** A bank account counts once it names the bank and at least four digits of its number. */
    public function getUsableAttribute()
    {
        return $this->kind !== 'bank'
            || (trim((string) $this->bank_name) !== '' && strlen(preg_replace('/\s+/', '', (string) $this->account_number)) >= 4);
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
}
