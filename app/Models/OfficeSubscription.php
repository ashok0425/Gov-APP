<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One paid period of the service for an office, set by the super admin.
 * Adding or removing one moves the office's expiry date to its latest.
 */
class OfficeSubscription extends Model
{
    protected $fillable = ['office_id', 'plan', 'starts_on', 'expires_on', 'amount', 'note', 'created_by'];

    protected $casts = [
        'starts_on' => 'date',
        'expires_on' => 'date',
        'amount' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::saved(fn ($subscription) => $subscription->office?->refreshExpiry());
        static::deleted(fn ($subscription) => $subscription->office?->refreshExpiry());
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
