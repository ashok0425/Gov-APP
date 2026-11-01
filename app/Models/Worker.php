<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use App\Support\Bs;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone on the office's staff: paid by the day for the days marked
 * present, or a fixed salary by the (BS) month from the day they started.
 */
class Worker extends Model
{
    use BelongsToOffice;

    public const PAY_TYPES = ['daily', 'monthly'];

    /** No one is owed for more months than this in one go. */
    protected const MAX_MONTHS = 240;

    protected $fillable = ['name', 'phone', 'work', 'pay_type', 'rate', 'joined_on', 'status'];

    protected $casts = [
        'rate' => 'float',
        'status' => 'boolean',
        'joined_on' => 'date',
    ];

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function entries()
    {
        return $this->hasMany(LabourEntry::class);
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
     * through is paid for the days worked. Staff switched off stop earning;
     * pay them before switching them off.
     *
     * @return \Illuminate\Support\Collection<int, object{key: string, label: string, days: int, amount: float}>
     */
    public function unpaidMonths()
    {
        if (! $this->isMonthly() || ! $this->status) {
            return collect();
        }

        $started = ($this->joined_on ?? $this->created_at ?? today())->copy()->startOfDay();
        $paid = $this->entries()->whereNotNull('bs_month')->pluck('bs_month')->flip();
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
            $worked = (int) max($month, $started)->diffInDays($end) + 1;

            $months->push((object) [
                'key' => $key,
                'label' => Bs::monthLabel($month),
                'days' => $worked,
                'amount' => round($this->rate * $worked / $length, 2),
            ]);
        }

        return $months;
    }

    /**
     * What every worker is owed: worker id => [days, amount], plus months
     * for monthly staff. Daily staff from their unpaid attendance.
     */
    public static function unpaidTotals()
    {
        $totals = Attendance::unpaid()
            // "owed", not "amount": an attendance's own amount accessor would shadow it.
            ->selectRaw('worker_id, SUM(days) as days, SUM(days * rate) as owed')
            ->groupBy('worker_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->worker_id => ['days' => (float) $row->days, 'amount' => round((float) $row->owed, 2)]]);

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
