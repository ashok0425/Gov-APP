<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A heading money is filed under — "Tuition fees", "Rent", "Salaries". Each
 * belongs to one side of the books, income or expense, and holds the items
 * an invoice line picks from.
 */
class AccountCategory extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = ['income', 'expense'];

    protected $fillable = ['type', 'name', 'description', 'status', 'for_products'];

    protected $casts = ['status' => 'boolean', 'for_products' => 'boolean'];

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
