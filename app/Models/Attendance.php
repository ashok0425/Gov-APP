<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * One staff member's attendance on one day (monthly and daily staff alike):
 * present, half day, absent, unpaid leave or paid leave, with any overtime
 * hours. A day is recorded once; changing it is a correction with a reason.
 * Once a payroll covers the day (payroll_id) it stays as it is until that
 * payroll is reversed. Days paid the old way (before payrolls) point to the
 * labour entry that paid them.
 */
class Attendance extends Model
{
    use BelongsToOffice;

    /** status => [ne, en, days credited for pay]. */
    public const STATUSES = [
        'present' => ['उपस्थित', 'Present', 1.0],
        'absent' => ['अनुपस्थित', 'Absent', 0.0],
        'leave' => ['बेतलबी बिदा', 'Unpaid leave', 0.0],
        'paid-leave' => ['तलबसहित बिदा', 'Paid leave', 1.0],
        'half' => ['आधा दिन', 'Half day', 0.5],
    ];

    /** Only a day worked can have overtime. */
    public const OVERTIME_STATUSES = ['present', 'half'];

    protected $fillable = ['worker_id', 'date', 'days', 'status', 'overtime_hours', 'rate', 'work', 'note', 'reason', 'labour_entry_id', 'payroll_id', 'created_by', 'updated_by'];

    protected $casts = [
        'date' => 'date',
        'days' => 'float',
        'rate' => 'float',
        'overtime_hours' => 'float',
    ];

    protected $attributes = ['status' => 'present', 'overtime_hours' => 0];

    /** `days` follows the status: the share of a day worked. */
    protected static function booted()
    {
        static::saving(function (Attendance $a) {
            $a->status = array_key_exists($a->status, self::STATUSES) ? $a->status : 'present';
            $a->days = in_array($a->status, ['present', 'half'], true) ? self::STATUSES[$a->status][2] : 0;
            if (! in_array($a->status, self::OVERTIME_STATUSES, true)) {
                $a->overtime_hours = 0;
            }
        });
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function entry()
    {
        return $this->belongsTo(LabourEntry::class, 'labour_entry_id');
    }

    public function payroll()
    {
        return $this->belongsTo(Payroll::class);
    }

    /** Not paid the old way, nor covered by a payroll still standing. */
    public function scopeUnpaid($query)
    {
        return $query->where(fn ($q) => $q->whereNull('labour_entry_id')
            ->orWhereHas('entry', fn ($e) => $e->whereNull('invoice_id')))
            ->whereNull('payroll_id');
    }

    /** Paid the old way, on a salary bill that still stands. */
    public function getIsPaidAttribute()
    {
        return (bool) ($this->labour_entry_id && $this->entry?->invoice_id);
    }

    /** Covered by a payroll (so it cannot change), or paid the old way. */
    public function getIsLockedAttribute()
    {
        return ($this->payroll_id && $this->payroll?->is_active) || $this->is_paid;
    }

    public function getAmountAttribute()
    {
        return round($this->days * $this->rate, 2);
    }

    public static function label($status, $lang = 'ne')
    {
        return self::STATUSES[$status][$lang === 'en' ? 1 : 0] ?? $status;
    }
}
