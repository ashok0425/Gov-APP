<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Days a staff member was on leave, from from_date to to_date (a single
 * day may be half a day). Paid leave costs the office like a day worked;
 * unpaid leave comes off a monthly salary. Every calendar day in the run
 * counts.
 */
class StaffLeave extends Model
{
    use BelongsToOffice;

    protected $fillable = ['worker_id', 'from_date', 'to_date', 'days', 'paid', 'reason', 'labour_entry_id', 'created_by'];

    protected $casts = [
        'from_date' => 'date',
        'to_date' => 'date',
        'days' => 'float',
        'paid' => 'boolean',
    ];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function entry()
    {
        return $this->belongsTo(LabourEntry::class, 'labour_entry_id');
    }

    /** Leave touching the days from $from to $to. */
    public function scopeOverlapping($query, $from, $to)
    {
        return $query->whereDate('from_date', '<=', Carbon::parse($to)->toDateString())
            ->whereDate('to_date', '>=', Carbon::parse($from)->toDateString());
    }

    /** Daily workers' paid leave not yet paid for. */
    public function scopeOwed($query)
    {
        return $query->where('paid', true)->whereNull('labour_entry_id');
    }

    /** Whether $date falls in this leave. */
    public function covers($date)
    {
        $date = Carbon::parse($date)->startOfDay();

        return $date->betweenIncluded($this->from_date, $this->to_date);
    }

    /**
     * How many of this leave's days fall between $from and $to: the whole
     * days that overlap, or the half day when it is one.
     */
    public function daysWithin($from, $to)
    {
        $start = max($this->from_date->copy()->startOfDay(), Carbon::parse($from)->startOfDay());
        $end = min($this->to_date->copy()->startOfDay(), Carbon::parse($to)->startOfDay());

        if ($start->gt($end)) {
            return 0.0;
        }

        $overlap = (int) $start->diffInDays($end) + 1;
        $length = (int) $this->from_date->diffInDays($this->to_date) + 1;

        // A half day is the only leave shorter than its calendar run.
        return min((float) $overlap, $this->days * $overlap / $length);
    }
}
