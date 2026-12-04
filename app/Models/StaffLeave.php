<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Days a staff member was on leave, from from_date to to_date (a single
 * day may be half a day). Paid leave costs the office like a day worked;
 * unpaid leave comes off a monthly salary. Every day in the run counts but
 * the person's weekly day off.
 */
class StaffLeave extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    protected $fillable = ['worker_id', 'from_date', 'to_date', 'days', 'paid', 'reason', 'labour_entry_id', 'payroll_id', 'created_by'];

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

    /** Leave days from $from to $to for $worker: every day but their weekly day off. */
    public static function countDays(Worker $worker, $from, $to)
    {
        $count = 0;
        for ($day = Carbon::parse($from)->startOfDay(), $end = Carbon::parse($to)->startOfDay(); $day->lte($end); $day->addDay()) {
            $count += $worker->isDayOff($day) ? 0 : 1;
        }

        return $count;
    }

    /**
     * How many of this leave's days fall between $from and $to: the days
     * that overlap (not the weekly day off), or the half day when it is one.
     */
    public function daysWithin($from, $to)
    {
        $start = max($this->from_date->copy()->startOfDay(), Carbon::parse($from)->startOfDay());
        $end = min($this->to_date->copy()->startOfDay(), Carbon::parse($to)->startOfDay());

        if ($start->gt($end)) {
            return 0.0;
        }

        $days = $this->worker ? (float) self::countDays($this->worker, $start, $end) : (float) ((int) $start->diffInDays($end) + 1);

        // A half day is the only leave shorter than its run.
        return min($days, (float) $this->days);
    }
}
