<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money that actually changed hands: received from a customer, or paid out
 * to a supplier. Against one invoice, or — when it settles an opening
 * balance or is an advance — against the party alone.
 */
class Payment extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const METHODS = ['cash', 'bank', 'cheque', 'online', 'other'];

    protected $fillable = [
        'type', 'invoice_id', 'party_id', 'date', 'amount', 'method', 'money_account_id', 'reference', 'note', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
    ];

    protected static function booted()
    {
        static::creating(fn ($payment) => $payment->office_id ??= $payment->invoice?->office_id ?? $payment->party?->office_id);

        // How it was spread over lines is worked out, not kept: it goes when the payment does.
        static::deleted(fn ($payment) => $payment->allocations()->delete());
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /** The office's own bank account or wallet it landed in, when named. */
    public function moneyAccount()
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    /** The invoice lines this payment went to. */
    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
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
