<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** A collection or payment written down but not yet posted: nothing in the books moves. */
class PaymentDraft extends Model
{
    use BelongsToOffice;

    protected $fillable = ['type', 'invoice_id', 'party_id', 'date', 'amount', 'method', 'money_account_id', 'reference', 'note', 'attachment', 'attachment_name', 'minute_id', 'agreement_id', 'reference_note', 'created_by', 'cancelled_at', 'cancel_reason', 'cancelled_by'];

    protected $casts = ['date' => 'date', 'amount' => 'float', 'cancelled_at' => 'datetime'];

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

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Still open: not cancelled. */
    public function scopeOpen($query)
    {
        return $query->whereNull('cancelled_at');
    }
}
