<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use App\Support\Bs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Someone on the office's staff: paid by the day (a daily wage) or a monthly
 * salary. Their attendance is kept day by day (present, half day, absent,
 * paid or unpaid leave, overtime); a payroll for a period works the pay out
 * from it (see Payroll) and leaves it owed on a salary bill, paid from
 * Receivables / Payables. Leave recorded on the older leave register
 * (StaffLeave) still counts for the days it covers. Each has a weekly day
 * off (weekly_off, 0 Sunday … 6 Saturday) that leave never counts and that
 * a monthly salary pays, and may have so many paid leave days a BS month
 * or year.
 */
class Worker extends Model
{
    use SoftDeletes;

    use BelongsToOffice;

    public const PAY_TYPES = ['daily', 'monthly'];

    public const LEAVE_PERIODS = ['month', 'year'];

    /** Nepal's usual weekly holiday. */
    public const DEFAULT_WEEKLY_OFF = 6;

    protected $fillable = ['name', 'phone', 'address', 'note', 'work', 'pay_type', 'minute_id', 'rate', 'joined_on', 'weekly_off', 'leave_allowance', 'leave_period', 'status', 'agreement_id', 'ref_note', 'files'];

    protected $casts = [
        'rate' => 'float',
        'status' => 'boolean',
        'joined_on' => 'date',
        'weekly_off' => 'integer',
        'leave_allowance' => 'integer',
        'files' => 'array',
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

    /** Sunday first, as the week runs in Nepal; in Nepali unless the screen is in English. */
    public static function dayNames($lang = null)
    {
        $lang ??= str_starts_with(app()->getLocale(), 'en') ? 'en' : 'ne';

        return $lang === 'en'
            ? ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
            : ['आइतबार', 'सोमबार', 'मङ्गलबार', 'बुधबार', 'बिहीबार', 'शुक्रबार', 'शनिबार'];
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

    /** Paid leave on the leave register plus days recorded as paid leave in attendance. */
    protected function paidLeaveBetween($from, $to)
    {
        $register = (float) $this->leaves()->where('paid', true)->overlapping($from, $to)->get()
            ->each(fn ($leave) => $leave->setRelation('worker', $this))
            ->sum(fn ($leave) => $leave->daysWithin($from, $to));

        return $register + $this->attendances()->where('status', 'paid-leave')
            ->whereDate('date', '>=', \Carbon\Carbon::parse($from)->toDateString())->whereDate('date', '<=', \Carbon\Carbon::parse($to)->toDateString())->count();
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

    public function payrolls()
    {
        return $this->hasMany(Payroll::class)->orderByDesc('start_date');
    }

    public function events()
    {
        return $this->hasMany(StaffEvent::class)->orderByDesc('id');
    }

    /** "STF-0007": how the reference shows a staff record. */
    public function getCodeAttribute()
    {
        return 'STF-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Each day from $from to $to that counts for pay, date => [status,
     * overtime, source]: the attendance recorded that day; else leave
     * recorded on the leave register (paid → paid leave, unpaid → unpaid
     * leave, an unpaid half day → half a day worked); else, for monthly
     * staff, their weekly day off ("off", paid). Days with none of these
     * are missing.
     *
     * @return array<string, array{status: string, overtime: float, source: string}>
     */
    public function dayStatuses($from, $to): array
    {
        $from = \Carbon\Carbon::parse($from)->startOfDay();
        $to = \Carbon\Carbon::parse($to)->startOfDay();
        $rows = $this->attendances()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get()
            ->keyBy(fn ($a) => $a->date->toDateString());
        $leaves = $this->leaves()->overlapping($from, $to)->get();
        $started = ($this->joined_on ?? $this->created_at)?->copy()->startOfDay();
        $out = [];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $key = $day->toDateString();
            if ($row = $rows->get($key)) {
                $out[$key] = ['status' => $row->status, 'overtime' => (float) $row->overtime_hours, 'source' => 'attendance'];
            } elseif (! $this->isDayOff($day) && ($leave = $leaves->first(fn ($l) => $l->covers($day)))) {
                $out[$key] = ['status' => $leave->paid ? 'paid-leave' : ($leave->days < 1 ? 'half' : 'leave'), 'overtime' => 0.0, 'source' => 'leave'];
            } elseif ($this->isMonthly() && $this->isDayOff($day) && (! $started || $day->gte($started))) {
                $out[$key] = ['status' => 'off', 'overtime' => 0.0, 'source' => 'off'];
            }
        }

        return $out;
    }

    /**
     * Whether any day from $from to $to was paid on a salary bill of the
     * old kind (wages paid at once, before payrolls): a day or leave paid,
     * or a BS month of salary paid.
     */
    public function paidTheOldWay($from, $to): bool
    {
        $f = \Carbon\Carbon::parse($from)->toDateString();
        $t = \Carbon\Carbon::parse($to)->toDateString();
        $paid = fn ($q) => $q->whereNotNull('labour_entry_id')->whereHas('entry', fn ($e) => $e->whereNotNull('invoice_id'));

        return $paid($this->attendances()->whereDate('date', '>=', $f)->whereDate('date', '<=', $t))->exists()
            || $paid($this->leaves()->getQuery()->overlapping($f, $t))->exists()
            || $this->entries()->whereNotNull('invoice_id')->whereIn('bs_month', Payroll::bsMonths($f, $t))->exists();
    }

    /** The payee a salary bill is made out to: this staff member (made once). */
    public function payee(): Party
    {
        $code = 'STAFF-'.$this->id;
        $party = Party::where('code', $code)->first();
        if ($party) {
            $party->name === $this->name || $party->update(['name' => $this->name]);

            return $party;
        }

        return Party::create([
            'type' => 'supplier', 'role' => 'other', 'name' => $this->name, 'code' => $code, 'phone' => $this->phone,
            'address' => $this->address, 'note' => 'कर्मचारी / Staff — '.($this->work ?: ''), 'status' => true,
        ]);
    }

    /**
     * Pay still owed: worker id => [amount, bills], the outstanding on each
     * payroll's salary bill (paid from Receivables / Payables).
     */
    public static function unpaidTotals()
    {
        return Payroll::active()->with('invoice')->get()->groupBy('worker_id')
            ->map(fn ($rows) => ['amount' => round($rows->sum(fn ($p) => $p->outstanding), 2), 'bills' => $rows->filter(fn ($p) => $p->outstanding > 0)->count()])
            ->filter(fn ($row) => $row['amount'] > 0);
    }
}
