<?php

namespace App\Support\Accounts;

use App\Models\InvoiceSetting;

/**
 * The office's funds and their share of a period's income. The share is
 * of income received — money actually in hand — not of what was billed.
 * Whatever the funds leave over stays general money.
 */
class Funds
{
    public static function forPeriod(Period $period)
    {
        $base = (new Report($period))->summary()['received'];
        $funds = collect(InvoiceSetting::current()->funds ?? [])->map(fn ($fund) => $fund + [
            'amount' => round($base * $fund['percent'] / 100, 2),
        ]);

        return [
            'base' => $base,
            'funds' => $funds,
            'general' => round($base - $funds->sum('amount'), 2),
            'generalPercent' => max(0, 100 - $funds->sum('percent')),
        ];
    }
}
