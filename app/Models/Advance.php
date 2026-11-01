<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money out on trust: an advance handed to a worker or contractor, or a
 * deposit taken from one and held. Open until settled.
 */
class Advance extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    public const KINDS = ['advance' => 'Advance paid', 'deposit' => 'Deposit held'];

    protected $fillable = ['kind', 'date', 'name', 'amount', 'purpose', 'minute_id', 'settled_on', 'settle_note', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'settled_on' => 'date',
        'amount' => 'float',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('settled_on');
    }
}
