<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The part of a payment that went to one invoice line. */
class PaymentAllocation extends Model
{
    protected $fillable = ['payment_id', 'invoice_line_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function line()
    {
        return $this->belongsTo(InvoiceLine::class, 'invoice_line_id');
    }
}
