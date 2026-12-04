<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Wages or salary paid to a staff member, as it went into the books (a
 * salary bill): the days paid for a daily worker, or one BS month
 * (bs_month, "2083-07") of a monthly salary.
 */
class LabourEntry extends Model
{
    use BelongsToOffice;

    protected $fillable = ['worker_id', 'date', 'worker', 'work', 'rate', 'days', 'bs_month', 'amount', 'minute_id', 'invoice_id', 'created_by'];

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
