<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * A return whose original bill cannot be found (नगद बिल हराएको, etc.): never
 * guessed onto a bill and never posted. It waits for the owner's review and
 * moves no stock and no money either way.
 */
class ReturnRequest extends Model
{
    use Audited, BelongsToOffice;

    protected $fillable = ['type', 'number', 'party_id', 'party_name', 'date', 'items', 'total', 'reason', 'evidence', 'status', 'decided_by', 'decided_at', 'decision_note', 'created_by'];

    protected $casts = ['date' => 'date', 'items' => 'array', 'total' => 'float', 'decided_at' => 'datetime'];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** RR-0001 for a sales return request, PRR-0001 for a purchase one. */
    public static function nextNumber($type)
    {
        $prefix = $type === 'purchase' ? 'PRR-' : 'RR-';
        $n = static::where('type', $type)->count() + 1;

        return $prefix.str_pad($n, 4, '0', STR_PAD_LEFT);
    }
}
