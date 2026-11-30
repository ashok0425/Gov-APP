<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The audit register (लेखापरीक्षण / बेरुजु / असुली). An irregularity entry is
 * an audit (the report: fiscal year, type, auditor, findings and
 * recommendations), a finding raised in one (who is responsible, how much,
 * by when), or a recovery assessed from a finding (how much is to be
 * collected; collections come in as events). Evidence, responses and the
 * resolution are events too. An asset entry is something the office owns,
 * kept here only where the assets & supplies module is off.
 */
class RegisterEntry extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const KINDS = ['irregularity' => 'Irregularity (to recover)', 'asset' => 'Asset (owned)'];

    public const RECORD_TYPES = [
        'audit' => ['लेखापरीक्षण', 'Audit'],
        'finding' => ['बेरुजु / कैफियत', 'Finding'],
        'recovery' => ['असुली', 'Recovery'],
    ];

    public const AUDIT_TYPES = ['internal' => ['आन्तरिक', 'Internal'], 'external' => ['बाह्य', 'External'], 'other' => ['अन्य', 'Other']];

    public const STATUSES = [
        'open' => ['खुला', 'Open'],
        'evidence' => ['प्रमाण / जवाफ बुझाइएको', 'Evidence / response submitted'],
        'review' => ['समीक्षामा', 'Under review'],
        'resolved' => ['फर्छ्योट', 'Resolved'],
    ];

    protected $fillable = [
        'kind', 'record_type', 'parent_id', 'date', 'fiscal_year', 'audit_type', 'auditor', 'report_date', 'findings', 'recommendations',
        'deadline', 'status', 'files', 'title', 'amount', 'responsible', 'minute_id', 'note', 'cleared_on',
    ];

    protected $casts = [
        'date' => 'date',
        'report_date' => 'date',
        'deadline' => 'date',
        'cleared_on' => 'date',
        'amount' => 'float',
        'files' => 'array',
    ];

    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function events()
    {
        return $this->hasMany(RegisterEvent::class)->orderBy('date')->orderBy('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('cleared_on');
    }

    /** Collected on a recovery. */
    public function collected()
    {
        return round($this->events->where('action', 'collection')->sum('amount'), 2);
    }

    public function auditLabel()
    {
        return $this->title;
    }
}
