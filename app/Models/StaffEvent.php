<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A line in a staff member's history (सम्बन्धित हिसाब / इतिहास): registered,
 * details corrected, attendance recorded or corrected, payroll approved or
 * reversed — numbered OEV-0001… per office, as the reference numbers its
 * office events.
 */
class StaffEvent extends Model
{
    use BelongsToOffice;

    /** action => [ne, en] */
    public const ACTIONS = [
        'created' => ['दर्ता', 'Registered'],
        'update' => ['दर्ता विवरण सच्याउने', 'Edit registered details'],
        'attendance' => ['हाजिरी राख्ने', 'Record attendance'],
        'attendance-update' => ['हाजिरी सच्याउने', 'Correct attendance'],
        'payroll' => ['तलब गणना / स्वीकृत', 'Payroll approved'],
        'reverse' => ['स्वीकृत तलब हिसाब रद्द', 'Payroll reversed'],
    ];

    protected $fillable = ['worker_id', 'number', 'action', 'date', 'amount', 'reason', 'details', 'payroll_id', 'user_id'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'details' => 'array',
    ];

    protected static function booted()
    {
        static::creating(function (StaffEvent $event) {
            $last = static::pluck('number')->map(fn ($n) => (int) substr((string) $n, 4))->max() ?? 0;
            $event->number ??= 'OEV-'.str_pad($last + 1, 4, '0', STR_PAD_LEFT);
            $event->user_id ??= auth()->id();
        });
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function log(Worker $worker, string $action, $date, array $details = [], ?string $reason = null, float $amount = 0, ?int $payrollId = null)
    {
        return static::create([
            'worker_id' => $worker->id, 'action' => $action, 'date' => $date, 'amount' => round($amount, 2),
            'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'details' => $details ?: null, 'payroll_id' => $payrollId,
        ]);
    }
}
