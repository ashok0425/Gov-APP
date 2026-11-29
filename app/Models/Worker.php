<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use App\Support\Bs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Someone on the office's staff: paid by the day for the days marked
 * present, or a fixed salary by the (BS) month from the day they started.
 * Leave (StaffLeave) is paid or unpaid: unpaid days come off a monthly
 * salary, paid days of a daily worker are owed like days worked. Each has
 * a weekly day off (weekly_off, 0 Sunday … 6 Saturday) that leave never
 * counts, and may have so many paid leave days a BS month or year.
 */
class Worker extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    public const PAY_TYPES = ['daily', 'monthly'];

    public const LEAVE_PERIODS = ['month', 'year'];

    /** Nepal's usual weekly holiday. */
    public const DEFAULT_WEEKLY_OFF = 6;

    /** No one is owed for more months than this in one go. */
    protected const MAX_MONTHS = 240;

    protected $fillable = ['name', 'phone', 'address', 'note', 'work', 'pay_type', 'minute_id', 'rate', 'joined_on', 'weekly_off', 'leave_allowance', 'leave_period', 'status'];

    protected $casts = [
        'rate' => 'float',
        'status' => 'boolean',
        'joined_on' => 'date',
        'weekly_off' => 'integer',
        'leave_allowance' => 'integer',
    ];

    /**
     * Whether this login may take on and mark day-wise staff: day work rests
     * on a minute-book decision, so it needs the minute book, on for the
     * office and open to the login.
     */
    public static function dayWorkAllowed()
    {
        return Office::uses('minutes') && (bool) Auth::user()?->can('minutes:view');
    }

    /** The minute-book decision a daily worker was taken on under. */
    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function entries()
    {
        return $this->hasMany(LabourEntry::class);
    }

    public function leaves()
    {
        return $this->hasMany(StaffLeave::class)->orderByDesc('from_date');
    }

    /** Whether $date is this person's weekly day off. */
    public function isDayOff($date)
    {
        return $this->weekly_off !== null && (int) \Carbon\Carbon::parse($date)->dayOfWeek === $this->weekly_off;
    }

    /** "Saturday", in the screen's language; null with no day off. */
    public function getWeeklyOffNameAttribute()
    {
        return $this->weekly_off === null ? null : self::dayNames()[$this->weekly_off];
    }

    /** Sunday first, as the week runs in Nepal. */
    public static function dayNames()
    {
        return [__('Sunday'), __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday')];
    }

    /** Paid leave days taken in the BS year $date falls in (this year by default). */
    public function paidLeaveThisYear($date = null)
    {
        return $this->paidLeaveBetween(Bs::startOfYear($date ?? today()), Bs::endOfYear($date ?? today()));
    }

    /**
     * Paid leave taken in the allowance's period — this BS month or year —
     * that $date falls in.
     */
    public function paidLeaveThisPeriod($date = null)
    {
        $date ??= today();

        return $this->leave_period === 'year'
            ? $this->paidLeaveThisYear($date)
            : $this->paidLeaveBetween(Bs::startOfMonth($date), Bs::endOfMonth($date));
    }

    /** Paid leave days left this period; null when no allowance is set. */
    public function leaveLeft()
    {
        return $this->leave_allowance === null ? null : $this->leave_allowance - $this->paidLeaveThisPeriod();
    }

    /** "this month" or "this year", for the allowance. */
    public function getLeavePeriodLabelAttribute()
    {
        return $this->leave_period === 'year' ? __('a year') : __('a month');
    }

    protected function paidLeaveBetween($from, $to)
    {
        return (float) $this->leaves()->where('paid', true)->overlapping($from, $to)->get()
            ->each(fn ($leave) => $leave->setRelation('worker', $this))
            ->sum(fn ($leave) => $leave->daysWithin($from, $to));
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** Staff whose days are marked on the attendance sheet. */
    public function scopeDaily($query)
    {
        return $query->where('pay_type', '!=', 'monthly');
    }

    public function scopeMonthly($query)
    {
        return $query->where('pay_type', 'monthly');
    }

    public function isMonthly()
    {
        return $this->pay_type === 'monthly';
    }

    /** "Daily wage" or "Monthly salary". */
    public function getPayLabelAttribute()
    {
        return $this->isMonthly() ? __('Monthly salary') : __('Daily wage');
    }

    /**
     * The BS months a monthly staff member is owed: every month since they
     * started that has ended and isn't paid. A first month started part-way
     * through is paid for the days worked; unpaid leave comes off by the
     * day. Staff switched off stop earning; pay them before switching them off.
     *
     * @return \Illuminate\Support\Collection<int, object{key: string, label: string, days: float, leave: float, amount: float}>
     */
    public function unpaidMonths()
    {
        if (! $this->isMonthly() || ! $this->status) {
            return collect();
        }

        $started = ($this->joined_on ?? $this->created_at ?? today())->copy()->startOfDay();
        $paid = $this->entries()->whereNotNull('bs_month')->pluck('bs_month')->flip();
        $unpaidLeave = $this->leaves()->where('paid', false)->get()->each(fn ($leave) => $leave->setRelation('worker', $this));
        $months = collect();

        for ($month = Bs::startOfMonth($started), $n = 0; $n < self::MAX_MONTHS; $month = Bs::addMonths($month, 1), $n++) {
            $end = Bs::endOfMonth($month)->startOfDay();
            if ($end->gt(today())) {
                break;
            }

            $key = Bs::format($month, 'Y-m');
            if ($paid->has($key)) {
                continue;
            }

            $length = (int) $month->diffInDays($end) + 1;
            $from = max($month, $started);
            $leave = (float) $unpaidLeave->sum(fn ($l) => $l->daysWithin($from, $end));
            $worked = max(0, (int) $from->diffInDays($end) + 1 - $leave);

            $months->push((object) [
                'key' => $key,
                'label' => Bs::monthLabel($month),
                'days' => $worked,
                'leave' => $leave,
                'amount' => round($this->rate * $worked / $length, 2),
            ]);
        }

        return $months;
    }

    /**
     * Pays everything owed now as one salary bill, paid in cash: every
     * unpaid day and paid leave day for daily staff, every unpaid month for
     * monthly staff (one labour entry each, so no month is paid twice).
     * Null when nothing is owed.
     */
    public function payOwed($minuteId = null): ?Invoice
    {
        // Day work is paid against the decision it was taken on under.
        return $this->isMonthly() ? $this->payMonths($minuteId) : $this->payDays($minuteId ?? $this->minute_id);
    }

    protected function payDays($minuteId)
    {
        $days = Attendance::unpaid()->where('worker_id', $this->id)->orderBy('date')->get();
        $leave = StaffLeave::owed()->where('worker_id', $this->id)->orderBy('from_date')->get();

        if ($days->isEmpty() && $leave->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($days, $leave, $minuteId) {
            $leaveDays = (float) $leave->sum('days');
            $total = round($days->sum(fn ($day) => $day->amount) + $leaveDays * $this->rate, 2);
            $count = $days->sum('days') + $leaveDays;
            $dates = $days->pluck('date')->merge($leave->pluck('from_date'))->merge($leave->pluck('to_date'))->sort()->values();
            $span = bs_date($dates->first()).($dates->count() > 1 && ! $dates->first()->eq($dates->last()) ? ' – '.bs_date($dates->last()) : '');

            // One bill line per rate, should the rate have changed in between;
            // paid leave on a line of its own, at today's rate.
            $lines = $days->groupBy(fn ($day) => (string) $day->rate)->map(fn ($group, $rate) => [
                __('Wages').' — '.$this->name.' ('.$span.')', $group->sum('days'), (float) $rate,
            ])->values()->all();
            if ($leaveDays > 0) {
                $lines[] = [__('Paid leave').' — '.$this->name, $leaveDays, $this->rate];
            }

            $invoice = Invoice::record('expense', [
                'kind' => 'salary',
                'minute_id' => $minuteId,
                'note' => __('Wages').': '.$this->name,
            ], $lines, $total);

            $entry = LabourEntry::create([
                'worker_id' => $this->id,
                'date' => today(),
                'worker' => $this->name,
                'work' => trim(($this->work ?: __('Daily labour')).' · '.$span),
                'rate' => $count > 0 ? round($total / $count, 2) : 0,
                'days' => $count,
                'amount' => $total,
                'minute_id' => $minuteId,
                'invoice_id' => $invoice->id,
                'created_by' => Auth::id(),
            ]);

            Attendance::whereIn('id', $days->modelKeys())->update(['labour_entry_id' => $entry->id]);
            StaffLeave::whereIn('id', $leave->modelKeys())->update(['labour_entry_id' => $entry->id]);

            return $invoice;
        });
    }

    protected function payMonths($minuteId)
    {
        $months = $this->unpaidMonths();

        if ($months->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($months, $minuteId) {
            $invoice = Invoice::record('expense', [
                'kind' => 'salary',
                'minute_id' => $minuteId,
                'note' => __('Salary').': '.$this->name,
            ], $months->map(fn ($month) => [__('Salary').' — '.$this->name.' ('.$month->label.')', 1, $month->amount])->all(), round($months->sum('amount'), 2));

            foreach ($months as $month) {
                LabourEntry::create([
                    'worker_id' => $this->id,
                    'date' => today(),
                    'worker' => $this->name,
                    'work' => trim(($this->work ?: __('Monthly salary')).' · '.$month->label),
                    'rate' => $month->days > 0 ? round($month->amount / $month->days, 2) : 0,
                    'days' => $month->days,
                    'bs_month' => $month->key,
                    'amount' => $month->amount,
                    'minute_id' => $minuteId,
                    'invoice_id' => $invoice->id,
                    'created_by' => Auth::id(),
                ]);
            }

            return $invoice;
        });
    }

    /**
     * What every worker is owed: worker id => [days, amount], plus months
     * for monthly staff. Daily staff from their unpaid attendance and any
     * paid leave not yet paid for.
     */
    public static function unpaidTotals()
    {
        $totals = Attendance::unpaid()
            // "owed", not "amount": an attendance's own amount accessor would shadow it.
            ->selectRaw('worker_id, SUM(days) as days, SUM(days * rate) as owed')
            ->groupBy('worker_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->worker_id => ['days' => (float) $row->days, 'amount' => round((float) $row->owed, 2)]]);

        $leave = StaffLeave::owed()->with('worker')->get()->filter(fn ($l) => $l->worker && ! $l->worker->isMonthly());
        foreach ($leave->groupBy('worker_id') as $workerId => $rows) {
            $days = (float) $rows->sum('days');
            $amount = round($rows->sum(fn ($l) => $l->days * $l->worker->rate), 2);
            $owed = $totals[$workerId] ?? ['days' => 0.0, 'amount' => 0.0];
            $totals[$workerId] = ['days' => $owed['days'] + $days, 'amount' => round($owed['amount'] + $amount, 2)];
        }

        foreach (static::active()->monthly()->get() as $worker) {
            $months = $worker->unpaidMonths();
            if ($months->isNotEmpty()) {
                $totals[$worker->id] = [
                    'days' => (float) $months->sum('days'),
                    'amount' => round($months->sum('amount'), 2),
                    'months' => $months->count(),
                ];
            }
        }

        return $totals;
    }
}
