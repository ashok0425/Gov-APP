<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Something done on an audit-register entry: evidence or a response handed
 * in, or the resolution. "collection" is kept for the history of recoveries
 * collected here before they were booked as receivables.
 */
class RegisterEvent extends Model
{
    use BelongsToOffice;

    public const ACTIONS = [
        'evidence' => ['प्रमाण / जवाफ बुझाउने', 'Submit evidence / response'],
        'collection' => ['असुली रकम प्राप्त', 'Collection received'],
        'resolution' => ['फर्छ्योट विवरण राख्ने', 'Record resolution'],
    ];

    protected $fillable = ['register_entry_id', 'action', 'date', 'amount', 'reference', 'description', 'files', 'created_by'];

    protected $casts = ['date' => 'date', 'amount' => 'float', 'files' => 'array'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
