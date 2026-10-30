<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use App\Support\Accounts\Allocator;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry in the books. An income invoice bills a customer; an expense
 * invoice records a bill or purchase from a supplier. The party is optional
 * — a walk-in cash sale or a petty expense has nobody to chase.
 */
class Invoice extends Model
{
    use BelongsToOffice;

    public const TYPES = ['income', 'expense'];

    protected $fillable = [
        'type', 'sequence', 'number', 'party_id', 'date', 'due_date',
        'subtotal', 'discount', 'tax_percent', 'tax_amount', 'total', 'paid',
        'note', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'float',
        'discount' => 'float',
        'tax_percent' => 'float',
        'tax_amount' => 'float',
        'total' => 'float',
        'paid' => 'float',
    ];

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public function attachments()
    {
        return $this->hasMany(InvoiceAttachment::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderBy('date')->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /** paid | partial | unpaid | overdue */
    public function scopeWithStatus($query, $status)
    {
        return match ($status) {
            'paid' => $query->whereColumn('paid', '>=', 'total'),
            'partial' => $query->where('paid', '>', 0)->whereColumn('paid', '<', 'total'),
            'unpaid' => $query->where('paid', '<=', 0)->where('total', '>', 0),
            'overdue' => $query->whereColumn('paid', '<', 'total')
                ->whereNotNull('due_date')
                ->where('due_date', '<', now()->toDateString()),
            default => $query,
        };
    }

    public function getDueAttribute()
    {
        return max(0.0, round($this->total - $this->paid, 2));
    }

    public function getStatusAttribute()
    {
        if ($this->paid >= $this->total) {
            return 'paid';
        }

        return $this->paid > 0 ? 'partial' : 'unpaid';
    }

    public function getIsOverdueAttribute()
    {
        return $this->due > 0 && $this->due_date && $this->due_date->lt(today());
    }

    /**
     * Re-adds the payments made against this invoice, and works out again
     * which lines they paid.
     */
    public function refreshPaid()
    {
        $this->paid = round($this->payments()->sum('amount'), 2);
        $this->save();

        Allocator::rebuild($this);

        return $this;
    }

    /** The next free sequence and number for a type. */
    public static function nextNumber($type)
    {
        $settings = InvoiceSetting::current();
        $sequence = (int) static::where('type', $type)->max('sequence') + 1;

        return [
            $sequence,
            $settings->prefixFor($type).str_pad($sequence, $settings->number_padding, '0', STR_PAD_LEFT),
        ];
    }
}
