<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The audit register (लेखापरीक्षण / बेरुजु / असुली). An irregularity entry is
 * an audit (the report: fiscal year, type, auditor, report date, findings
 * and recommendations), a finding raised in one (reference, who is
 * responsible, the related amount, by when), or a recovery decided from a
 * finding (responsible person / organisation and code, the decision or
 * letter number and date, the amount). As in the Nepal Connect reference a
 * decided recovery is booked once, in full, as a receivable invoice
 * (invoice_id) and collected in Receivables: what is collected is what that
 * invoice has been paid. Evidence, responses and the resolution are events.
 * An asset entry is something the office owns, kept here only where the
 * assets & supplies module is off.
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
        'person_code', 'decision_reference', 'decision_date', 'reference', 'invoice_id', 'history',
    ];

    protected $casts = [
        'date' => 'date',
        'report_date' => 'date',
        'deadline' => 'date',
        'cleared_on' => 'date',
        'decision_date' => 'date',
        'amount' => 'float',
        'files' => 'array',
        'history' => 'array',
    ];

    /** The status a card shows, per type ([ne, en]); recoveries read theirs from the money. */
    public const SHOWN = [
        'open' => ['खुला', 'Open'],
        'evidence' => ['प्रमाण / जवाफ बुझाएको', 'Evidence / response submitted'],
        'resolved' => ['फर्छ्योट', 'Resolved'],
        'recoverable' => ['असुल गर्न बाँकी', 'Recovery outstanding'],
        'recovered' => ['पूर्ण असुल', 'Fully recovered'],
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

    /** The receivable invoice a recovery was booked as. */
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * auditRecoveryReport of the reference: the decided amount, what the
     * receivable invoice was booked for and has been paid, what is left.
     * A recovery collected before the invoice link (the older "collection"
     * events) keeps those collections.
     */
    public function recoveryReport()
    {
        $registered = round((float) $this->amount, 2);
        $invoice = $this->invoice_id ? $this->invoice : null;
        $collected = $invoice ? round(min($invoice->total, $invoice->paid), 2) : round($this->events->where('action', 'collection')->sum('amount'), 2);
        $outstanding = round(max(0, $registered - $collected), 2);

        return [
            'registered' => $registered, 'assessed' => $invoice ? round($invoice->total, 2) : 0.0, 'collected' => $collected, 'outstanding' => $outstanding,
            'invoice' => $invoice?->number, 'invoiceId' => $invoice?->id,
            'status' => $registered > 0 && $outstanding <= 0.004 ? 'recovered' : 'recoverable',
        ];
    }

    /** Collected on a recovery. */
    public function collected()
    {
        return $this->recoveryReport()['collected'];
    }

    /** The status a card shows: a recovery by its money (or resolved), others open / evidence / resolved. */
    public function shownStatus()
    {
        if ($this->status === 'resolved') {
            return 'resolved';
        }
        if ($this->record_type === 'recovery') {
            return $this->recoveryReport()['status'];
        }

        return $this->status === 'evidence' ? 'evidence' : 'open';
    }

    public function auditLabel()
    {
        return $this->title;
    }
}
