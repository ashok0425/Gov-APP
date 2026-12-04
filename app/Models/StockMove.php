<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Stock coming in (positive) or going out (negative). */
class StockMove extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    protected $fillable = ['stock_product_id', 'invoice_id', 'return_id', 'adjustment_id', 'date', 'quantity', 'location', 'note', 'minute_id', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'float',
    ];

    /** The purchase or sale this move came from; none for a move made by hand. */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Only moves made by hand; those of a bill or a return follow it. */
    public function shouldAudit()
    {
        return ! $this->invoice_id && ! $this->return_id;
    }

    public function auditLabel()
    {
        return ($this->product?->name ?? '#'.$this->stock_product_id).' '.($this->quantity > 0 ? '+' : '').($this->quantity + 0);
    }

    public function productReturn()
    {
        return $this->belongsTo(ProductReturn::class, 'return_id');
    }

    public function product()
    {
        return $this->belongsTo(StockProduct::class, 'stock_product_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }
}
