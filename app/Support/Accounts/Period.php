<?php

namespace App\Support\Accounts;

use App\Support\Bs;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * The date range a list or report is looking at, read off the filter bar:
 * a preset (today, this week, this month...) or a custom from/to. Every
 * accounts screen goes through here so "this week" means the same thing on
 * all of them. Months and years are Bikram Sambat (Baisakh to Chaitra) and
 * weeks run Sunday to Saturday, as the office keeps them.
 */
class Period
{
    public const PRESETS = [
        'today', 'yesterday', 'this_week', 'last_week',
        'this_month', 'last_month', 'this_year', 'all', 'custom',
    ];

    public function __construct(
        public string $preset,
        public ?Carbon $from,
        public ?Carbon $to,
    ) {
    }

    public static function fromRequest(Request $request, $default = 'this_month')
    {
        $preset = in_array($request->query('period'), self::PRESETS, true)
            ? $request->query('period')
            : $default;

        // A from or to typed in by hand wins over whatever preset was showing.
        if ($request->filled('from') || $request->filled('to')) {
            $preset = 'custom';
        }

        return self::make($preset, $request->query('from'), $request->query('to'));
    }

    public static function make($preset, $from = null, $to = null)
    {
        $today = today();

        [$start, $end] = match ($preset) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'this_week' => [self::weekStart($today), self::weekStart($today)->addDays(6)],
            'last_week' => [self::weekStart($today)->subWeek(), self::weekStart($today)->subDay()],
            'this_month' => [Bs::startOfMonth($today), Bs::endOfMonth($today)],
            'last_month' => [Bs::addMonths($today, -1), Bs::endOfMonth(Bs::addMonths($today, -1))],
            'this_year' => [Bs::startOfYear($today), Bs::endOfYear($today)],
            'custom' => [self::date($from), self::date($to)],
            default => [null, null],
        };

        if ($start && $end && $start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        return new self($preset, $start?->startOfDay(), $end?->endOfDay());
    }

    /** Narrows a query on a date column to the range. */
    public function apply($query, $column = 'date')
    {
        return $query
            ->when($this->from, fn ($q) => $q->whereDate($column, '>=', $this->from->toDateString()))
            ->when($this->to, fn ($q) => $q->whereDate($column, '<=', $this->to->toDateString()));
    }

    public function label()
    {
        if (! $this->from && ! $this->to) {
            return __('All time');
        }

        if ($this->preset !== 'custom') {
            return __(self::presetLabels()[$this->preset]);
        }

        return (Bs::format($this->from) ?: '…').' – '.(Bs::format($this->to) ?: '…');
    }

    public static function presetLabels()
    {
        return [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'this_week' => 'This week',
            'last_week' => 'Last week',
            'this_month' => 'This month',
            'last_month' => 'Last month',
            'this_year' => 'This year',
            'all' => 'All time',
        ];
    }

    /**
     * The buckets a report groups by — one per day, week or BS month —
     * from the start of the range to its end, so empty days still show as
     * rows of zero. Keys are what bucketKey() returns for a date.
     */
    public function buckets($groupBy, Carbon $fallbackFrom, Carbon $fallbackTo)
    {
        $from = ($this->from ?? $fallbackFrom)->copy();
        $to = ($this->to ?? $fallbackTo)->copy();

        $buckets = [];

        // BS months aren't a fixed length, so step from one month's first day to the next.
        if ($groupBy === 'monthly') {
            for ($month = Bs::startOfMonth($from); $month->lte($to); $month = Bs::addMonths($month, 1)) {
                $buckets[self::bucketKey($month, $groupBy)] = self::bucketLabel($month, $groupBy);
            }

            return $buckets;
        }

        $start = $groupBy === 'weekly' ? self::weekStart($from) : $from->startOfDay();

        foreach (CarbonPeriod::create($start, $groupBy === 'weekly' ? '1 week' : '1 day', $to) as $date) {
            $buckets[self::bucketKey($date, $groupBy)] = self::bucketLabel($date, $groupBy);
        }

        return $buckets;
    }

    public static function bucketKey($date, $groupBy)
    {
        $date = Carbon::parse($date);

        return match ($groupBy) {
            'weekly' => self::weekStart($date)->toDateString(),
            'monthly' => Bs::format($date, 'Y-m'),
            default => $date->toDateString(),
        };
    }

    public static function bucketLabel(Carbon $date, $groupBy)
    {
        return match ($groupBy) {
            'weekly' => Bs::format(self::weekStart($date), 'j F').' – '.Bs::format(self::weekStart($date)->addDays(6), 'j F Y'),
            'monthly' => Bs::monthLabel($date),
            default => Bs::format($date, 'D, j F Y'),
        };
    }

    /** The Sunday a week starts on. */
    protected static function weekStart(Carbon $date)
    {
        return $date->copy()->startOfWeek(Carbon::SUNDAY)->startOfDay();
    }

    protected static function date($value)
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
