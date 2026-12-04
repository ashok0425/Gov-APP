<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** One side of a voucher: an account, debited or credited. */
class VoucherEntry extends Model
{
    use BelongsToOffice;

    protected $fillable = ['ledger_account_id', 'debit', 'credit'];

    protected $casts = [
        'debit' => 'float',
        'credit' => 'float',
    ];

    protected static function booted()
    {
        static::creating(fn ($entry) => $entry->office_id ??= $entry->voucher?->office_id);
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class);
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
