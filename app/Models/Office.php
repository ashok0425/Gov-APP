<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * One customer of the service, with books of its own. Staff logins belong
 * to one office; a super admin belongs to none and opens one at a time.
 * Each office switches on only the parts of the accounts it uses — a small
 * office may keep just income and expenses, with no categories or payees.
 */
class Office extends Model
{
    /** Module key => name on the office screen. */
    public const MODULES = [
        'income' => 'Sales',
        'expense' => 'Expense & Purchase',
        'customers' => 'Customers',
        'payees' => 'Payees',
        'categories' => 'Categories & items',
        'item_payments' => 'Pay item by item',
        'reports' => 'Reports',
        'minutes' => 'Minute book',
        'member_dues' => 'Member dues',
        'labour' => 'Staff, attendance & salary',
        'advances' => 'Advances & deposits',
        'registers' => 'Irregularities & assets',
        'funds' => 'Fund split',
    ];

    /**
     * Parts that come with another rather than being switched on by
     * themselves: stock follows the items, so it is on wherever they are.
     */
    public const PART_OF = [
        'stock' => 'categories',
    ];

    protected $fillable = ['name', 'phone', 'email', 'address', 'modules', 'status'];

    protected $casts = [
        'modules' => 'array',
        'status' => 'boolean',
    ];

    /** Set by within(), for work with no login behind it: seeders, jobs. */
    protected static $forced;

    /** Offices already looked up this request, by id. */
    protected static $found = [];

    protected static function booted()
    {
        static::saved(fn ($office) => static::$found = []);
        static::deleted(fn ($office) => static::$found = []);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    public function hasModule($key)
    {
        $key = self::PART_OF[$key] ?? $key;

        return $this->modules === null || in_array($key, $this->modules, true);
    }

    /**
     * The office whose books this request works in: the login's own office,
     * or for a super admin the one opened from the offices screen.
     */
    public static function current()
    {
        if (static::$forced) {
            return static::$forced;
        }

        $user = Auth::user();
        if (! $user) {
            return null;
        }

        $id = $user->office_id ?? ($user->isSuperAdmin() ? session('office_id') : null);
        if (! $id) {
            return null;
        }

        return static::$found[$id] ??= static::find($id);
    }

    public static function currentId()
    {
        return static::current()?->id;
    }

    /** Whether the current office uses $key. No office, no modules. */
    public static function uses($key)
    {
        return (bool) static::current()?->hasModule($key);
    }

    /** Runs $callback with $office's books in play, login or not. */
    public static function within(self $office, callable $callback)
    {
        $before = static::$forced;
        static::$forced = $office;
        InvoiceSetting::forget();

        try {
            return $callback();
        } finally {
            static::$forced = $before;
            InvoiceSetting::forget();
        }
    }
}
