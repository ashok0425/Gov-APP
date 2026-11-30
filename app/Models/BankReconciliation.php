<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** A bank account checked against its statement on a day: what the bank says, what the books say. */
class BankReconciliation extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['ledger_account_id', 'statement_date', 'statement_balance', 'book_balance', 'difference', 'note', 'created_by'];

    protected $casts = [
        'statement_date' => 'date',
        'statement_balance' => 'float',
        'book_balance' => 'float',
        'difference' => 'float',
    ];

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel()
    {
        return ($this->account?->name ?? '').' '.$this->statement_date?->toDateString();
    }
}
