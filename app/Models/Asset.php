<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something the office owns: a fixed asset (a computer, furniture, a
 * vehicle) or office supplies used up over time (paper, toner). Registering
 * it moves no money; what happens to it after — brought into the books,
 * paid for, depreciated, issued for use, sold or removed — is an AssetEvent.
 */
class Asset extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const KINDS = ['asset' => ['स्थिर सम्पत्ति', 'Fixed asset'], 'supply' => ['प्रयोग सामग्री', 'Office supplies']];

    public const STATUSES = [
        'active' => ['दर्ता भएको', 'Registered'],
        'in-use' => ['प्रयोगमा', 'In use'],
        'disposed' => ['बेचिएको / हटाइएको', 'Sold / removed'],
    ];

    protected $fillable = ['code', 'kind', 'name', 'date', 'cost', 'quantity', 'unit', 'location', 'reference', 'description', 'status', 'files', 'created_by',
        'ref_minute_id', 'ref_agreement_id', 'ref_note'];

    protected $casts = [
        'date' => 'date',
        'cost' => 'float',
        'quantity' => 'float',
        'files' => 'array',
    ];

    public function events()
    {
        return $this->hasMany(AssetEvent::class)->orderBy('date')->orderBy('id');
    }

    /** The events still standing: not reversed, and not reversals or edits. */
    public function live()
    {
        return $this->events->filter(fn ($e) => $e->counts());
    }

    public function acquisition()
    {
        return $this->live()->firstWhere('action', 'acquire');
    }

    public function disposal()
    {
        return $this->live()->firstWhere('action', 'dispose');
    }

    public function depreciated()
    {
        return round($this->live()->where('action', 'depreciate')->sum('amount'), 2);
    }

    public function issued()
    {
        return round($this->live()->where('action', 'issue')->sum('quantity'), 3);
    }

    public function unitCost()
    {
        return $this->quantity > 0 ? $this->cost / $this->quantity : 0.0;
    }

    /** What it stands at in the books: cost less depreciation, or the supplies not yet used. */
    public function bookValue()
    {
        if ($this->kind === 'supply') {
            return round(max(0, $this->quantity - $this->issued()) * $this->unitCost(), 2);
        }

        return round(max(0, $this->cost - $this->depreciated()), 2);
    }

    /** Still owed on the acquisition bill. */
    public function due()
    {
        $invoice = $this->acquisition()?->invoice;

        return $invoice ? $invoice->due : 0.0;
    }

    /** AST-0001, AST-0002… as the reference numbers them (older AS-001 codes stay as they were). */
    public static function nextCode()
    {
        $n = (int) static::withTrashed()->where('code', 'like', 'AST-%')->count() + 1;
        do {
            $code = 'AST-'.str_pad($n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /** What an approval request checks has not changed since it was filed: the record and its postings. */
    public function approvalFingerprint()
    {
        return [
            $this->fresh()?->getAttributes(),
            $this->events()->get(['id', 'action', 'amount', 'reversed_at'])->map->getAttributes()->all(),
        ];
    }

    public function auditLabel()
    {
        return $this->code.' '.$this->name;
    }
}
