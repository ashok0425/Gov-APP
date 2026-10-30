<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Stock coming in (positive) or going out (negative). */
class StockMove extends Model
{
    use BelongsToOffice;

    protected $fillable = ['date', 'quantity', 'note', 'minute_id', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'float',
    ];

    public function product()
    {
        return $this->belongsTo(StockProduct::class, 'stock_product_id');
    }

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }
}
