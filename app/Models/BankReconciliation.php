<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A bank account checked against its statement on a day: what the bank
 * says, what the books say, and which transactions the statement showed
 * (cleared — kept by their ledger line keys) adding up to it.
 */
class BankReconciliation extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['ledger_account_id', 'statement_date', 'statement_balance', 'book_balance', 'cleared_balance', 'cleared', 'difference', 'note', 'created_by'];

    protected $casts = [
        'statement_date' => 'date',
        'statement_balance' => 'float',
        'book_balance' => 'float',
        'difference' => 'float',
        'cleared_balance' => 'float',
    ];

    /** The ledger line keys ticked as shown on the statement. */
    public function getClearedKeysAttribute()
    {
        return json_decode($this->cleared ?: '[]', true) ?: [];
    }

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
