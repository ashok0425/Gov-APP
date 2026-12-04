<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * स्वीकृत बजेट संशोधन / रकमान्तर: an approved budget changed by a signed
 * meeting decision — money moved between two programs (the total stays),
 * or one program given more or less. It changes the plan of the budget, not
 * the cash; the figures before and after are kept as its history.
 */
class BudgetRevision extends Model
{
    use BelongsToOffice;

    public const KINDS = [
        'transfer' => ['रकमान्तर — कुल बजेट उही', 'Transfer — same total'],
        'increase' => ['कार्यक्रम बजेट थप्ने', 'Increase program budget'],
        'decrease' => ['कार्यक्रम बजेट घटाउने', 'Decrease program budget'],
    ];

    protected $fillable = [
        'budget_id', 'kind', 'source_program', 'target_program', 'amount', 'date', 'minute_id',
        'funding_source', 'reason', 'before', 'after', 'created_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'date' => 'date',
        'before' => 'array',
        'after' => 'array',
    ];

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }

    public function minute()
    {
        return $this->belongsTo(Minute::class)->withTrashed();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
