<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * स्वीकृति अनुरोध: an office action filed for review instead of being run
 * (see App\Support\Accounts\Approvals). Approving it replays the stored
 * action through its handler; rejecting it only closes it.
 */
class ApprovalRequest extends Model
{
    use BelongsToOffice;

    public const STATUSES = [
        'pending' => ['स्वीकृति बाँकी', 'Pending'],
        'approved' => ['स्वीकृत', 'Approved'],
        'rejected' => ['अस्वीकृत', 'Rejected'],
    ];

    protected $fillable = [
        'number', 'module', 'action', 'action_label', 'record_type', 'record_id', 'record_label', 'payload', 'handler',
        'source_hash', 'status', 'reason', 'note', 'requested_by', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'action_label' => 'array',
        'decided_at' => 'datetime',
    ];

    public function record()
    {
        return $this->morphTo();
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
