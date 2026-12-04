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

    /**
     * Not money: tax deducted at source that settles part of a bill. On
     * income, tds is advance tax we claim back and tds_final is tax borne;
     * on an expense, tds is tax we deducted and now owe the tax office.
     */
    public const TAX_METHODS = ['tds', 'tds_final'];

    protected $fillable = [
        'type', 'number', 'invoice_id', 'party_id', 'date', 'amount', 'method', 'money_account_id', 'reference', 'note',
        'attachment', 'attachment_name', 'reversed_at', 'reversal_reason', 'reversed_by', 'created_by',
        // The decision (minute) or agreement behind it, and a note — as the reference's step 3.
        'minute_id', 'agreement_id', 'reference_note',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'reversed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($payment) {
            $payment->office_id ??= $payment->invoice?->office_id ?? $payment->party?->office_id;
            // Each collection and payment numbered: RCV-00001, PAY-00001.
            $payment->number ??= static::nextNumber($payment->type, $payment->office_id);
        });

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

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function agreement()
    {
        return $this->belongsTo(OfficeRecord::class, 'agreement_id');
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

    public static function nextNumber($type, $officeId = null)
    {
        $prefix = $type === 'expense' ? 'PAY-' : 'RCV-';
        $n = static::withoutGlobalScopes()->where('office_id', $officeId ?? Office::currentId())->where('number', 'like', $prefix.'%')->pluck('number')
            ->map(fn ($number) => (int) substr($number, strlen($prefix)))->max() + 1;

        return $prefix.str_pad($n, 5, '0', STR_PAD_LEFT);
    }

    public function reverser()
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }
}
