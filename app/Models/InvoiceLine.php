<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    protected $fillable = [
        'account_item_id', 'account_category_id', 'description', 'quantity', 'rate', 'amount',
    ];

    protected $casts = [
        'quantity' => 'float',
        'rate' => 'float',
        'amount' => 'float',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function item()
    {
        return $this->belongsTo(AccountItem::class, 'account_item_id');
    }

    public function category()
    {
        return $this->belongsTo(AccountCategory::class, 'account_category_id');
    }
}
