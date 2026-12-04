<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    use BelongsToOffice;

    protected $fillable = [
        'account_item_id', 'account_category_id', 'description', 'quantity', 'rate', 'batch', 'expiry_date', 'amount',
        'payable', 'paid',
    ];

    protected $casts = [
        'quantity' => 'float',
        'expiry_date' => 'date',
        'rate' => 'float',
        'amount' => 'float',
        'payable' => 'float',
        'paid' => 'float',
    ];

    protected static function booted()
    {
        static::creating(fn ($line) => $line->office_id ??= $line->invoice?->office_id);
    }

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

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * Still owed on this line: its share of the invoice total ("payable",
     * discount and tax spread in) less what payments have put on it.
     */
    public function getDueAttribute()
    {
        return max(0.0, round($this->payable - $this->paid, 2));
    }
}
