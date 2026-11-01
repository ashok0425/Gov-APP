<?php

namespace App\Support;

use Anuzpandey\LaravelNepaliDate\LaravelNepaliDate;
use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

/**
 * Bikram Sambat at the edges. The database keeps every date in AD; screens
 * show and pick BS. Conversion itself is anuzpandey/laravel-nepali-date —
 * this only adds what the books need on top: where a BS month or year starts
 * and ends, and a formatter that never takes a page down over one bad date.
 *
 * The browser picker (@sajanm/nepali-date-picker) converts with its own
 * table; both agree on every day of AD 1944–2033.
 */
class Bs
{
    /** [year, month, day] in BS. */
    public static function parts(DateTimeInterface|string $date): array
    {
        $bs = LaravelNepaliDate::from(self::ad($date))->toNepaliDateArray();

        return [(int) $bs->year, (int) $bs->month, (int) $bs->day];
    }

    /** The AD day for a BS year, month and day. */
    public static function toAd(int $year, int $month, int $day): Carbon
    {
        $ad = LaravelNepaliDate::from(sprintf('%04d-%02d-%02d', $year, $month, $day))
            ->toEnglishDate(format: 'Y-m-d', locale: 'en');

        return Carbon::parse($ad)->startOfDay();
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return LaravelNepaliDate::daysInMonth($month, $year);
    }

    /** First day (AD) of the BS month the date falls in. */
    public static function startOfMonth(DateTimeInterface|string $date): Carbon
    {
        [$year, $month] = self::parts($date);

        return self::toAd($year, $month, 1);
    }

    public static function endOfMonth(DateTimeInterface|string $date): Carbon
    {
        [$year, $month] = self::parts($date);

        return self::toAd($year, $month, self::daysInMonth($year, $month))->endOfDay();
    }

    public static function startOfYear(DateTimeInterface|string $date): Carbon
    {
        return self::toAd(self::parts($date)[0], 1, 1);
    }

    public static function endOfYear(DateTimeInterface|string $date): Carbon
    {
        $year = self::parts($date)[0];

        return self::toAd($year, 12, self::daysInMonth($year, 12))->endOfDay();
    }

    /** First day (AD) of the BS month $months away from the date's month. */
    public static function addMonths(DateTimeInterface|string $date, int $months): Carbon
    {
        [$year, $month] = self::parts($date);
        $index = $year * 12 + ($month - 1) + $months;

        return self::toAd(intdiv($index, 12), $index % 12 + 1, 1);
    }

    /**
     * The date in BS, using the package's format letters (Y m d j n F D l).
     * Numbers stay in Latin digits so tables line up with the amounts; a
     * format that names the month or weekday comes out in Nepali when the
     * admin is in Nepali. A date outside the calendar falls back to AD.
     */
    public static function format(DateTimeInterface|string|null $date, string $format = 'Y-m-d'): string
    {
        if (! $date) {
            return '';
        }

        $locale = app()->getLocale() === 'ne' && preg_match('/[FMDl]/', $format) ? 'np' : 'en';

        try {
            return LaravelNepaliDate::from(self::ad($date))->toNepaliDate(format: $format, locale: $locale);
        } catch (Throwable) {
            return Carbon::parse($date)->format('Y-m-d');
        }
    }

    /** "Kartik 2083". */
    public static function monthLabel(DateTimeInterface|string $date): string
    {
        return self::format($date, 'F Y');
    }

    private static function ad(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : Carbon::parse($date)->format('Y-m-d');
    }
}
