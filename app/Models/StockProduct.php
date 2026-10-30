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
