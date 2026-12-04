<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Cash counted in one cash account on a day, against the books: the figures as they stood, the difference and its reason. */
class CashCount extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['ledger_account_id', 'date', 'opening', 'received', 'paid', 'book', 'counted', 'difference', 'note', 'created_by'];

    protected $casts = ['date' => 'date', 'opening' => 'float', 'received' => 'float', 'paid' => 'float', 'book' => 'float', 'counted' => 'float', 'difference' => 'float'];

    /** The cash ledger counted: the general cash, or a cash box's own. */
    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
