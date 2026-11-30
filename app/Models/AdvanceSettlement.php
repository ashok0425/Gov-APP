<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** A bill or evidence handed in against an advance or deposit, and the amount it accounts for. */
class AdvanceSettlement extends Model
{
    use BelongsToOffice;

    protected $fillable = ['advance_id', 'date', 'amount', 'reference', 'description', 'files', 'created_by'];

    protected $casts = ['date' => 'date', 'amount' => 'float', 'files' => 'array'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
