<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Goods coming back. A sales return: the customer brings goods back, the
 * sale shrinks and, if they can be sold again, the stock grows. A purchase
 * return: we send goods back to the supplier, what we owe shrinks and the
 * stock goes down. Money paid back at once is "refunded"; the rest comes off
 * the party's balance.
 */
class ProductReturn extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = ['sales' => 'Sales return', 'purchase' => 'Purchase return'];

    protected $fillable = [
        'type', 'number', 'invoice_id', 'party_id', 'account_item_id', 'date', 'description',
        'quantity', 'rate', 'amount', 'refunded', 'refund_method', 'restock', 'reason', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'float',
        'rate' => 'float',
        'amount' => 'float',
        'refunded' => 'float',
        'restock' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function (ProductReturn $return) {
            $products = StockMove::where('return_id', $return->id)->pluck('stock_product_id');
            StockMove::where('return_id', $return->id)->delete();
            StockProduct::whereIn('id', $products)->get()->each->refreshQuantity();
        });
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function item()
    {
        return $this->belongsTo(AccountItem::class, 'account_item_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute()
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** Puts the goods back on the shelf, or takes them off, as the return says. */
    public function syncStock()
    {
        $touched = StockMove::where('return_id', $this->id)->pluck('stock_product_id');
        StockMove::where('return_id', $this->id)->forceDelete();

        $product = $this->item?->stock_product_id;
        $moves = $this->type === 'purchase' || $this->restock;

        if ($product && $moves) {
            StockMove::create([
                'stock_product_id' => $product,
                'return_id' => $this->id,
                'date' => $this->date,
                'quantity' => ($this->type === 'purchase' ? -1 : 1) * $this->quantity,
                'note' => $this->type_label.' '.$this->number,
                'created_by' => $this->created_by,
            ]);
            $touched->push($product);
        }

        StockProduct::whereIn('id', $touched->unique())->get()->each->refreshQuantity();

        return $this;
    }

    public static function nextNumber($type)
    {
        $prefix = $type === 'purchase' ? 'PR-' : 'SR-';
        $count = static::where('type', $type)->count() + 1;

        do {
            $number = $prefix.str_pad($count++, 3, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('number', $number)->exists());

        return $number;
    }
}
