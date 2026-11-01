<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The audit and asset register. An irregularity is money an audit found
 * owed, open until recovered; an asset is something the office owns, held
 * until written off or sold.
 */
class RegisterEntry extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    public const KINDS = ['irregularity' => 'Irregularity (to recover)', 'asset' => 'Asset (owned)'];

    protected $fillable = ['kind', 'date', 'title', 'amount', 'responsible', 'minute_id', 'note', 'cleared_on'];

    protected $casts = [
        'date' => 'date',
        'cleared_on' => 'date',
        'amount' => 'float',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('cleared_on');
    }
}
