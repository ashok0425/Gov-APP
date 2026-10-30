<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/** Someone the office hires by the day. */
class Worker extends Model
{
    use BelongsToOffice;

    protected $fillable = ['name', 'phone', 'work', 'rate', 'status'];

    protected $casts = [
        'rate' => 'float',
        'status' => 'boolean',
    ];

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** Unpaid days and what they come to, for every worker: worker id => [days, amount]. */
    public static function unpaidTotals()
    {
        return Attendance::unpaid()
            // "owed", not "amount": an attendance's own amount accessor would shadow it.
            ->selectRaw('worker_id, SUM(days) as days, SUM(days * rate) as owed')
            ->groupBy('worker_id')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->worker_id => ['days' => (float) $row->days, 'amount' => round((float) $row->owed, 2)]]);
    }
}
