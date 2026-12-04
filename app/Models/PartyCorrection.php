<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A correction to a customer or supplier that is already on bills: what it
 * was, what it should become and why. Applied only once approved, and only
 * if the party has not changed since.
 */
class PartyCorrection extends Model
{
    use BelongsToOffice;

    protected $fillable = ['party_id', 'original', 'proposed', 'reason', 'status', 'review_note', 'requested_by', 'decided_by', 'decided_at', 'audit_log_id', 'direct'];

    protected $casts = [
        'original' => 'array',
        'proposed' => 'array',
        'decided_at' => 'datetime',
        'direct' => 'boolean',
    ];

    public function party()
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
