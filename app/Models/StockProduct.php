<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Something the office keeps a count of: timber in cft, firewood in stacks. */
class StockProduct extends Model
{
    use BelongsToOffice;

    protected $fillable = ['name', 'unit', 'quantity'];

    protected $casts = ['quantity' => 'float'];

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

    /** Re-adds the moves. */
    public function refreshQuantity()
    {
        $this->quantity = round($this->moves()->sum('quantity'), 2);
        $this->save();

        return $this;
    }
}
