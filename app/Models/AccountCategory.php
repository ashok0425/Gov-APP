<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A heading money is filed under — "Tuition fees", "Rent", "Salaries". Each
 * belongs to one side of the books, income or expense, and holds the items
 * an invoice line picks from.
 */
class AccountCategory extends Model
{
    public const TYPES = ['income', 'expense'];

    protected $fillable = ['type', 'name', 'description', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function items()
    {
        return $this->hasMany(AccountItem::class)->orderBy('name');
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
