<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An annual budget, built the way the Nepal Connect design builds it:
 *
 *   1. estimated income: the opening balance usable and each income source
 *   2. sector allocation: what each sector gets, never more than (1)
 *   3. programs inside each sector, never more than the sector's share
 *
 * then approved by a meeting decision with the signed copy kept. An
 * incomplete one is a draft kept half done; once approved it is locked.
 */
class Budget extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const STATUSES = [
        'incomplete' => ['अधुरो मस्यौदा', 'Incomplete draft'],
        'draft' => ['तयारीमा', 'Preparing'],
        'approved' => ['स्वीकृत', 'Approved'],
    ];

    protected $fillable = [
        'fiscal_year', 'title', 'opening', 'description', 'incomes', 'sectors', 'programs', 'status',
        'minute_id', 'decision_no', 'decision_date', 'signed_file', 'signed_name', 'approved_by', 'approved_at', 'created_by',
    ];

    protected $casts = [
        'opening' => 'float',
        'incomes' => 'array',
        'sectors' => 'array',
        'programs' => 'array',
        'decision_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Opening plus every income source. */
    public function getAvailableAttribute()
    {
        return round($this->opening + collect($this->incomes ?? [])->sum('amount'), 2);
    }

    public function getAllocatedAttribute()
    {
        return round(collect($this->sectors ?? [])->sum('amount'), 2);
    }

    /**
     * What is wrong with a budget's figures, or null: names, amounts, and
     * the rule that sectors fit in the income and programs in their sector.
     *
     * @param  array{fiscal_year: ?string, opening: float, incomes: array, sectors: array, programs: array}  $b
     */
    public static function problem(array $b)
    {
        if (! trim((string) ($b['fiscal_year'] ?? ''))) {
            return __('The fiscal year is required.');
        }
        $incomes = $b['incomes'] ?? [];
        $sectors = $b['sectors'] ?? [];
        $programs = $b['programs'] ?? [];
        if (! $incomes || collect($incomes)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0)) {
            return __('Check the income sources and their amounts.');
        }
        if (collect($sectors)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0)) {
            return __('Check the sector allocation.');
        }
        if (collect($programs)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0 || ! isset($sectors[$x['sector']]))) {
            return __('Check each program\'s name, amount and sector.');
        }
        $available = ($b['opening'] ?? 0) + collect($incomes)->sum('amount');
        if (collect($sectors)->sum('amount') > $available + 0.004) {
            return __('The sector budgets come to more than the income available.');
        }
        foreach ($sectors as $i => $sector) {
            if (collect($programs)->where('sector', $i)->sum('amount') > $sector['amount'] + 0.004) {
                return __('The programs of :sector come to more than its share.', ['sector' => $sector['name']]);
            }
        }

        return null;
    }

    /** Programs of approved budgets, as "budget id:program index" => label, for linking spending to them. */
    public static function programOptions()
    {
        return static::where('status', 'approved')->orderByDesc('fiscal_year')->get()
            ->flatMap(fn ($b) => collect($b->programs ?? [])->mapWithKeys(fn ($p, $i) => [
                $b->id.':'.$i => $b->fiscal_year.' / '.(($b->sectors[$p['sector']]['name'] ?? '') ? $b->sectors[$p['sector']]['name'].' / ' : '').$p['name'],
            ]))->all();
    }

    public function auditLabel()
    {
        return trim($this->fiscal_year.' '.$this->title);
    }
}
