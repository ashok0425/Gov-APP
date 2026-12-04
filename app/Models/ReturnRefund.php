<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Money paid back (sales) or received back (purchase) on a return after the day it was made. */
class ReturnRefund extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['type', 'return_number', 'party_id', 'date', 'amount', 'method', 'money_account_id', 'reference', 'note', 'created_by'];

    protected $casts = ['date' => 'date', 'amount' => 'float'];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function moneyAccount()
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
