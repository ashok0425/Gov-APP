<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Money that actually changed hands: received from a customer, or paid out
 * to a supplier. Against one invoice, or — when it settles an opening
 * balance or is an advance — against the party alone.
 */
class Payment extends Model
{
    public const METHODS = ['cash', 'bank', 'cheque', 'online', 'other'];

    protected $fillable = [
        'type', 'invoice_id', 'party_id', 'date', 'amount', 'method', 'reference', 'note', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }
}
