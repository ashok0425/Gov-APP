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
        'plans', 'ref_minute_id', 'ref_agreement_id', 'ref_note',
    ];

    /** A work plan's कामको अवस्था. */
    public const PLAN_STATUSES = [
        'not-started' => ['सुरु नभएको', 'Not started'],
        'ongoing' => ['सञ्चालनमा', 'Ongoing'],
        'completed' => ['सम्पन्न', 'Completed'],
    ];

    protected $casts = [
        'opening' => 'float',
        'incomes' => 'array',
        'sectors' => 'array',
        'programs' => 'array',
        'plans' => 'array',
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

    public function revisions()
    {
        return $this->hasMany(BudgetRevision::class)->orderBy('date')->orderBy('id');
    }

    /** The page's language decides the wording: Nepali, or English. */
    public static function words($ne, $en)
    {
        return str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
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
            return static::words('आर्थिक वर्ष आवश्यक छ।', 'The fiscal year is required.');
        }
        $incomes = $b['incomes'] ?? [];
        $sectors = $b['sectors'] ?? [];
        $programs = $b['programs'] ?? [];
        if (! $incomes || collect($incomes)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0)) {
            return static::words('आम्दानीका स्रोत र रकम जाँच्नुहोस्।', 'Check the income sources and their amounts.');
        }
        if (collect($sectors)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0)) {
            return static::words('क्षेत्रगत बाँडफाँट जाँच्नुहोस्।', 'Check the sector allocation.');
        }
        if (collect($programs)->contains(fn ($x) => ! trim((string) $x['name']) || $x['amount'] < 0 || ! isset($sectors[$x['sector']]))) {
            return static::words('हरेक कार्यक्रमको नाम, रकम र क्षेत्र जाँच्नुहोस्।', "Check each program's name, amount and sector.");
        }
        $available = ($b['opening'] ?? 0) + collect($incomes)->sum('amount');
        if (collect($sectors)->sum('amount') > $available + 0.004) {
            return static::words('क्षेत्रगत बाँडफाँट उपलब्ध अनुमानित स्रोतभन्दा बढी भयो।', 'The sector budgets come to more than the income available.');
        }
        foreach ($sectors as $i => $sector) {
            if (collect($programs)->where('sector', $i)->sum('amount') > $sector['amount'] + 0.004) {
                return static::words($sector['name'].' को कार्यक्रम बजेट क्षेत्रगत सीमाभन्दा बढी छ।', 'The programs of '.$sector['name'].' come to more than its share.');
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

    /**
     * What income and expense entries linked to each program came to (an
     * income or expense entry names its program): [budget id => [index => [income, spent]]].
     */
    public static function actuals()
    {
        $out = [];
        Invoice::whereIn('type', ['income', 'expense'])->where('pos', 'like', '%budget_id%')->get(['id', 'type', 'total', 'tax_amount', 'pos'])
            ->each(function ($i) use (&$out) {
                $link = $i->pos['budget'] ?? null;
                if (! isset($link['budget_id'])) {
                    return;
                }
                $row = &$out[$link['budget_id']][$link['program']];
                $row ??= ['income' => 0.0, 'spent' => 0.0];
                $row[$i->type === 'income' ? 'income' : 'spent'] += round($i->total - $i->tax_amount, 2);
            });

        return $out;
    }

    /**
     * Signed agreements still open that name a program of this budget:
     * [index => what they still commit] — each agreement's amount less what
     * is already billed under it (bills / vouchers linked to it). The
     * reference holds a program's budget at no less than its spending plus
     * these outstanding commitments.
     */
    public function committed()
    {
        if (! Office::uses('agreements')) {
            return [];
        }
        $out = [];
        $billed = \App\Support\Accounts\ReportTables::agreementBilled();
        OfficeRecord::ofModule('agreements')->where('status', '!=', 'resolved')->get(['id', 'amount', 'status', 'data'])
            ->each(function ($a) use (&$out, $billed) {
                [$budget, $program] = array_pad(explode(':', (string) ($a->data['budget_program'] ?? '')), 2, null);
                if ((int) $budget === $this->id && $program !== null && $program !== '' && ! empty($a->data['files'])) {
                    $out[(int) $program] = round(($out[(int) $program] ?? 0) + max(0, (float) $a->amount - ($billed[$a->id] ?? 0)), 2);
                }
            });

        return $out;
    }

    public function auditLabel()
    {
        return trim($this->fiscal_year.' '.$this->title);
    }
}
