<?php

namespace App\Support\Accounts;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * The date range a list or report is looking at, read off the filter bar:
 * a preset (today, this week, this month...) or a custom from/to. Every
 * accounts screen goes through here so "this week" means the same thing on
 * all of them.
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
            'this_week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            'last_week' => [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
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

        return ($this->from?->format('Y-m-d') ?? '…').' – '.($this->to?->format('Y-m-d') ?? '…');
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
     * The buckets a report groups by — one per day, ISO week or month —
     * from the start of the range to its end, so empty days still show as
     * rows of zero. Keys are what bucketKey() returns for a date.
     */
    public function buckets($groupBy, Carbon $fallbackFrom, Carbon $fallbackTo)
    {
        $from = ($this->from ?? $fallbackFrom)->copy();
        $to = ($this->to ?? $fallbackTo)->copy();

        $step = match ($groupBy) {
            'weekly' => '1 week',
            'monthly' => '1 month',
            default => '1 day',
        };

        $start = match ($groupBy) {
            'weekly' => $from->startOfWeek(),
            'monthly' => $from->startOfMonth(),
            default => $from,
        };

        $buckets = [];

        foreach (CarbonPeriod::create($start, $step, $to) as $date) {
            $buckets[self::bucketKey($date, $groupBy)] = self::bucketLabel($date, $groupBy);
        }

        return $buckets;
    }

    public static function bucketKey($date, $groupBy)
    {
        $date = Carbon::parse($date);

        return match ($groupBy) {
            'weekly' => $date->copy()->startOfWeek()->toDateString(),
            'monthly' => $date->format('Y-m'),
            default => $date->toDateString(),
        };
    }

    public static function bucketLabel(Carbon $date, $groupBy)
    {
        return match ($groupBy) {
            'weekly' => $date->copy()->startOfWeek()->format('d M').' – '.$date->copy()->endOfWeek()->format('d M Y'),
            'monthly' => $date->format('M Y'),
            default => $date->format('D, d M Y'),
        };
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
