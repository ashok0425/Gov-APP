<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Whoever is on the other side of an invoice. A customer pays us — a school
 * renames them "Student" in invoice settings, a clinic "Patient". The other
 * side ("supplier" in the data, "Payee" on screen) is anyone we pay, and its
 * role says which: a supplier, a landlord... Staff are not parties: they
 * are paid from the staff screen (Worker).
 */
class Party extends Model
{
    use BelongsToOffice;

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
        'tax_number', 'opening_balance', 'note', 'status',
    ];

    protected $casts = [
        'opening_balance' => 'float',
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
            ->selectSub(Payment::selectRaw('COALESCE(SUM(amount), 0)')->whereColumn('party_id', 'parties.id'), 'settled');
    }

    /** Still owed, opening balance included: by them, or for a supplier to them. */
    public function getBalanceAttribute()
    {
        $billed = $this->billed ?? $this->invoices()->sum('total');
        $settled = $this->settled ?? $this->payments()->sum('amount');

        return round($this->opening_balance + $billed - $settled, 2);
    }

    /** What this place calls the kind of party: Customer, Student, Supplier... */
    public static function label($type, $plural = false)
    {
        $settings = InvoiceSetting::current();
        $field = ($type === 'supplier' ? 'supplier_label' : 'customer_label').($plural ? '_plural' : '');

        return __($settings->{$field});
    }
}
