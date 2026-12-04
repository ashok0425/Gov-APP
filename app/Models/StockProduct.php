<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something the office keeps a count of: timber in cft, firewood in stacks.
 * A product not kept in stock (keep_stock off: a service, a made-to-order
 * item) is still on the catalogue, but has no count, cost or expiry.
 */
class StockProduct extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    protected $fillable = [
        'name', 'sku', 'barcode', 'unit', 'quantity', 'damaged', 'min_stock',
        'sellable', 'keep_stock', 'track_expiry', 'expiry_alert_days', 'opening_batch', 'opening_expiry', 'active', 'description',
    ];

    protected $casts = [
        'quantity' => 'float', 'damaged' => 'float', 'min_stock' => 'float',
        'sellable' => 'boolean', 'keep_stock' => 'boolean', 'track_expiry' => 'boolean', 'active' => 'boolean', 'opening_expiry' => 'date',
    ];

    protected $attributes = ['keep_stock' => true];

    /** The next free SKU: ITM-0001. */
    public static function nextSku()
    {
        $n = 1;
        do {
            $sku = 'ITM-'.str_pad($n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('sku', $sku)->exists());

        return $sku;
    }

    /** The sales and purchase items counted here. */
    public function items()
    {
        return $this->hasMany(AccountItem::class);
    }

    /**
     * What an approval request (Approvals) checks has not changed since it
     * was filed: the product itself, not its stock, which purchases move.
     */
    public function approvalFingerprint(): array
    {
        return $this->fresh()?->only(['name', 'sku', 'unit', 'sellable', 'active']) ?? [];
    }

    /** What one unit cost: the purchase item's rate, when one is linked. */
    public function getCostAttribute()
    {
        $bought = $this->items->first(fn ($item) => $item->category?->type === 'expense');

        return $bought ? (float) $bought->rate : null;
    }

    /** Its entries on the audit trail, oldest first: the form's change history. */
    public function auditTrail()
    {
        return AuditLog::where('subject_type', 'StockProduct')->where('subject_id', $this->id)->with('user:id,name')->orderBy('id')->get();
    }

    /**
     * Whether its name is guarded: once it holds stock, had opening stock or
     * is on a bill, a new name is only a spelling correction with a reason.
     */
    public function nameProtected()
    {
        return abs((float) $this->quantity) > 0.0005 || abs((float) $this->damaged) > 0.0005
            || $this->openingMoves()->exists()
            || InvoiceLine::whereIn('account_item_id', $this->items()->pluck('id'))->exists();
    }

    /** The opening-stock move (its note is written in the language of the day it was made). */
    public function openingMoves()
    {
        return $this->hasMany(StockMove::class)->whereNull('invoice_id')->whereNull('return_id')->whereNull('adjustment_id')
            ->whereIn('note', ['Opening stock', 'सुरुको मौज्दात']);
    }

    public function moves()
    {
        return $this->hasMany(StockMove::class)->orderByDesc('date')->orderByDesc('id');
    }

    /**
     * Re-adds the moves: what can be sold, and apart from it what is damaged.
     * A product not kept in stock counts nothing, whatever bills moved it.
     */
    public function refreshQuantity()
    {
        if ($this->keep_stock === false) {
            $this->quantity = $this->damaged = 0;
            $this->save();

            return $this;
        }
        $this->quantity = round($this->moves()->where('location', '!=', 'damaged')->sum('quantity'), 3);
        $this->damaged = round($this->moves()->where('location', 'damaged')->sum('quantity'), 3);
        $this->save();

        return $this;
    }
}
