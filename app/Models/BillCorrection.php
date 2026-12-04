<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A request to correct an issued sales or purchase bill: the reason, the
 * bill as it stood, and the form data asked for. The owner approves (the
 * change is then made) or rejects it; either way it stays as history.
 */
class BillCorrection extends Model
{
    use BelongsToOffice;

    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = ['invoice_id', 'requested_by', 'reason', 'before', 'payload', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = [
        'before' => 'array',
        'payload' => 'array',
        'decided_at' => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
