<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Whoever is on the other side of an invoice. A customer pays us — a school
 * renames them "Student" in invoice settings, a clinic "Patient". The other
 * side ("supplier" in the data, "Payee" on screen) is anyone we pay, and its
 * role says which: a supplier, a landlord... Staff are not parties: they
 * are paid from the staff screen (Worker).
 */
class Party extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = ['customer', 'supplier'];

    /** What a payee is to us. Customers have no role. */
    public const ROLES = [
        'supplier' => 'Supplier',
        'landlord' => 'Landlord',
        'service' => 'Service provider',
        'other' => 'Other',
    ];

    protected $fillable = [
        'type', 'role', 'name', 'code', 'phone', 'email', 'address',
        'tax_number', 'opening_balance', 'opening_date', 'opening_due_date', 'credit_limit', 'note', 'status',
    ];

    protected $casts = [
        'opening_balance' => 'float',
        'opening_date' => 'date',
        'opening_due_date' => 'date',
        'credit_limit' => 'float',
        'status' => 'boolean',
    ];

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    public function getRoleLabelAttribute()
    {
        return $this->role ? __(self::ROLES[$this->role] ?? ucfirst($this->role)) : null;
    }

    /** On a bill, a payment or a return, or carrying an opening balance: kept, not deleted. */
    public function inUse()
    {
        return abs((float) $this->opening_balance) > 0.004
            || $this->invoices()->exists()
            || Payment::where('party_id', $this->id)->exists()
            || ProductReturn::where('party_id', $this->id)->exists();
    }

    /** The next free ID: CUS-0001 for customers, SUP-0001 for suppliers. */
    public static function nextCode($type)
    {
        $prefix = $type === 'supplier' ? 'SUP-' : 'CUS-';
        $n = 1;
        do {
            $code = $prefix.str_pad($n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('type', $type)->where('code', $code)->exists());

        return $code;
    }

    /** The invoice type this party is billed on. */
    public function invoiceType()
    {
        return $this->type === 'supplier' ? 'expense' : 'income';
    }

    /**
     * Adds "billed" and "settled" columns, so a list can show what is still
     * owed without a query per row.
     */
    public function scopeWithBalance($query)
    {
        return $query->select('parties.*')
            ->selectSub(Invoice::selectRaw('COALESCE(SUM(total), 0)')->whereColumn('party_id', 'parties.id'), 'billed')
            ->selectSub(Payment::selectRaw('COALESCE(SUM(amount), 0)')->whereColumn('party_id', 'parties.id'), 'settled')
            ->selectSub(ProductReturn::selectRaw('COALESCE(SUM(amount - refunded), 0)')->whereColumn('party_id', 'parties.id'), 'returned')
            ->selectSub(ReturnRefund::selectRaw('COALESCE(SUM(amount), 0)')->whereColumn('party_id', 'parties.id'), 'refunded_later');
    }

    /** Still owed, opening balance included: by them, or for a supplier to them. */
    public function getBalanceAttribute()
    {
        $billed = $this->billed ?? $this->invoices()->sum('total');
        $settled = $this->settled ?? $this->payments()->sum('amount');
        // Goods sent back, less money paid back for them, come off the balance.
        $returned = $this->returned ?? ProductReturn::where('party_id', $this->id)->selectRaw('COALESCE(SUM(amount - refunded), 0) as r')->value('r');

        // Money paid back on a return later puts that much back on the balance.
        $later = $this->refunded_later ?? ReturnRefund::where('party_id', $this->id)->sum('amount');

        return round($this->opening_balance + $billed - $settled - (float) $returned + (float) $later, 2);
    }

    /** Customer or Supplier, the same in every office. */
    public static function label($type, $plural = false)
    {
        return $type === 'supplier'
            ? ($plural ? __('Suppliers') : __('Supplier'))
            : ($plural ? __('Customers') : __('Customer'));
    }
}
