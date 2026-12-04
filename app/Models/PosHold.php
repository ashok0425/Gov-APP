<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A cart parked at the counter to finish later. It moves no stock and no
 * money: opening it puts the lines back in the cart and drops the hold —
 * with the decision / agreement it was linked to and the reference note.
 */
class PosHold extends Model
{
    use BelongsToOffice;

    protected $fillable = ['user_id', 'party_id', 'cart', 'discount', 'tax_rate_id', 'minute_id', 'agreement_id', 'reference_note'];

    protected $casts = [
        'cart' => 'array',
        'discount' => 'float',
    ];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }
}
