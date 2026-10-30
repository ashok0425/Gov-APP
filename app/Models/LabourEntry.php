<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Days a worker put in at a daily rate. Owed until paid, when the wage goes
 * into the books as an expense bill.
 */
class LabourEntry extends Model
{
    use BelongsToOffice;

    protected $fillable = ['worker_id', 'date', 'worker', 'work', 'rate', 'days', 'amount', 'minute_id', 'invoice_id', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'rate' => 'float',
        'days' => 'float',
        'amount' => 'float',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /** The attendance days this payment paid. */
    public function attendances()
    {
        return $this->hasMany(Attendance::class)->orderBy('date');
    }

    public function getIsPaidAttribute()
    {
        return $this->invoice_id !== null;
    }
}
