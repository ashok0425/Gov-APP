<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * An income or expense entry kept unfinished: the form as it was left.
 * draft → completed (it became a bill) or cancelled (with a reason).
 */
class BillDraft extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['side', 'data', 'status', 'invoice_id', 'cancel_reason', 'cancelled_by', 'cancelled_at', 'created_by'];

    protected $casts = ['data' => 'array', 'cancelled_at' => 'datetime'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'draft');
    }
}
