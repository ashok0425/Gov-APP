<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A tax rate an office charges (VAT 13%...), for sales, purchases or both,
 * from and until a date. The counter offers the ones in force today.
 */
class TaxRate extends Model
{
    use Audited, BelongsToOffice;

    public const APPLIES = ['both' => 'Sales and purchases', 'sales' => 'Sales only', 'purchases' => 'Purchases only'];

    protected $fillable = ['name', 'rate', 'applies_to', 'valid_from', 'valid_to', 'status'];

    protected $casts = [
        'rate' => 'float',
        'valid_from' => 'date',
        'valid_to' => 'date',
        'status' => 'boolean',
    ];

    /** Active, for $side (sales | purchases), and in force on $date (today by default). */
    public function scopeInForce($query, $side, $date = null)
    {
        $date = ($date ?? today())->toDateString();

        return $query->where('status', true)
            ->whereIn('applies_to', ['both', $side])
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date));
    }

    public function getLabelAttribute()
    {
        return $this->name.' '.($this->rate + 0).'%';
    }
}
