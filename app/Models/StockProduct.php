<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Something the office keeps a count of: timber in cft, firewood in stacks. */
class StockProduct extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    protected $fillable = ['name', 'sku', 'unit', 'quantity', 'damaged', 'min_stock'];

    protected $casts = ['quantity' => 'float', 'damaged' => 'float', 'min_stock' => 'float'];

    /** The sales and purchase items counted here. */
    public function items()
    {
        return $this->hasMany(AccountItem::class);
    }

    /** What one unit cost: the purchase item's rate, when one is linked. */
    public function getCostAttribute()
    {
        $bought = $this->items->first(fn ($item) => $item->category?->type === 'expense');

        return $bought ? (float) $bought->rate : null;
    }

    public function moves()
    {
        return $this->hasMany(StockMove::class)->orderByDesc('date')->orderByDesc('id');
    }

    /** Re-adds the moves: what can be sold, and apart from it what is damaged. */
    public function refreshQuantity()
    {
        $this->quantity = round($this->moves()->where('location', '!=', 'damaged')->sum('quantity'), 3);
        $this->damaged = round($this->moves()->where('location', 'damaged')->sum('quantity'), 3);
        $this->save();

        return $this;
    }
}
