<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One thing that is sold or paid for under a category — "Grade 5 monthly
 * fee", "Electricity bill". Its rate prefills an invoice line.
 */
class AccountItem extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    protected $fillable = ['account_category_id', 'stock_product_id', 'name', 'rate', 'unit', 'description', 'status'];

    protected $casts = [
        'rate' => 'float',
        'status' => 'boolean',
    ];

    /** The stock it is counted in, when it is kept in stock. */
    public function stockProduct()
    {
        return $this->belongsTo(StockProduct::class);
    }

    public function category()
    {
        return $this->belongsTo(AccountCategory::class, 'account_category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
