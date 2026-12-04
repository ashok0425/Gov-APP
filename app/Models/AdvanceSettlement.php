<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A bill or evidence handed in against an advance or deposit, with the
 * amount on the bill (if any). A record only: it moves no money and settles
 * nothing — an expense-settlement voucher picks it and settles up to it.
 */
class AdvanceSettlement extends Model
{
    use BelongsToOffice;

    protected $fillable = ['advance_id', 'date', 'amount', 'reference', 'description', 'files', 'created_by'];

    protected $casts = ['date' => 'date', 'amount' => 'float', 'files' => 'array'];

    public function advance()
    {
        return $this->belongsTo(Advance::class);
    }

    /** What the expense-settlement vouchers posted against this bill come to. */
    public function applied()
    {
        return round((float) Voucher::where('advance_settlement_id', $this->id)->where('status', 'posted')->sum('amount'), 2);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
