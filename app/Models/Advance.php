<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money out on trust, or held: an advance given (to staff, a contractor)
 * or received, a deposit given or held. Settled bit by bit as bills and
 * evidence come in (AdvanceSettlement); open until nothing is left.
 */
class Advance extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const KINDS = [
        'given' => ['दिएको पेश्की', 'Advance given'],
        'received' => ['लिएको पेश्की', 'Advance received'],
        'deposit-given' => ['दिएको धरौटी', 'Deposit given'],
        'deposit-held' => ['लिएको धरौटी', 'Deposit held'],
    ];

    /** The kinds the older screens sent. */
    public const OLD_KINDS = ['advance' => 'given', 'deposit' => 'deposit-held'];

    protected $fillable = [
        'kind', 'date', 'name', 'party_id', 'amount', 'due_date', 'reference', 'agreement_id', 'purpose', 'minute_id',
        'settled_on', 'settle_note', 'files', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'settled_on' => 'date',
        'amount' => 'float',
        'files' => 'array',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function settlements()
    {
        return $this->hasMany(AdvanceSettlement::class)->orderBy('date')->orderBy('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('settled_on');
    }

    /** What is still to be accounted for. */
    public function unsettled()
    {
        return $this->settled_on ? 0.0 : round(max(0, $this->amount - $this->settlements->sum('amount')), 2);
    }

    public function auditLabel()
    {
        return $this->name;
    }
}
