<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Stock coming in (positive) or going out (negative). */
class StockMove extends Model
{
    use BelongsToOffice;

    protected $fillable = ['stock_product_id', 'invoice_id', 'date', 'quantity', 'note', 'minute_id', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'float',
    ];

    /** The purchase or sale this move came from; none for a move made by hand. */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product()
    {
        return $this->belongsTo(StockProduct::class, 'stock_product_id');
    }

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }
}
