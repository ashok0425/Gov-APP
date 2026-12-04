<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * The cash-flow class one cash transaction was given on the reports page
 * (operating, investing, financing, or split between them), with the
 * fingerprint of the transaction it was given for: when the transaction
 * changes, the class no longer applies and the report asks again.
 */
class ReportCashFlow extends Model
{
    use BelongsToOffice;

    public const CATEGORIES = ['operating', 'investing', 'financing'];

    protected $fillable = ['ref', 'fingerprint', 'category', 'parts'];

    protected $casts = ['parts' => 'array'];
}
