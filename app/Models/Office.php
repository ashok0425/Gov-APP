<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One customer of the service, with books of its own. Staff logins belong
 * to one office; a super admin belongs to none and opens one at a time.
 * Each office switches on only the parts of the accounts it uses — a small
 * office may keep just income and expenses, with no categories or payees.
 */
class Office extends Model
{
    use SoftDeletes;

    /** Module key => name on the office screen. */
    public const MODULES = [
        'income' => 'Sales',
        'expense' => 'Expense & Purchase',
        'customers' => 'Customers',
        'payees' => 'Suppliers',
        'categories' => 'Categories & items',
        'item_payments' => 'Pay item by item',
        'reports' => 'Reports',
        'minutes' => 'Minute book',
        'member_dues' => 'Member dues',
        'labour' => 'Staff, attendance & salary',
        'advances' => 'Advances & deposits',
        'registers' => 'Irregularities & assets',
        'funds' => 'Fund split',
        // The office registers of the Nepal Connect design.
        'letters' => 'Letters register',
        'agreements' => 'Documents & agreements',
        'plans' => 'Work plan',
        'writing' => 'Document writing / print',
        'members' => 'Members & ID cards',
        'budgets' => 'Annual budget',
        'assets' => 'Assets & supplies',
        // A shop's books.
        'pos' => 'POS / sales bill',
        'inventory' => 'Products & inventory',
        'returns' => 'Sales & purchase returns',
        'other_income' => 'Other income',
        'receivables' => 'Receivables & payables',
        'cash_bank' => 'Cash & bank',
        'vouchers' => 'Vouchers',
        'ledger' => 'Ledger & chart of accounts',
        'audit' => 'Audit trail',
        // The shared website, for offices that post on it.
        'posts' => 'Website posts & media',
        'post_categories' => 'Post categories & organizations',
    ];

    /**
     * Website permissions (the part before the colon) => the module an
     * office login needs on to use them. Without it, whatever was ticked
     * for the login stays off.
     */
    public const WEBSITE_MODULES = [
        'post' => 'posts', 'notice' => 'posts', 'page' => 'posts', 'banners' => 'posts', 'attachment' => 'posts',
        'category' => 'post_categories', 'subcategory' => 'post_categories', 'organization' => 'post_categories',
    ];

    /**
     * The accounting every office keeps; the rest are optional, switched on
     * for the kind of office it is (a shop, a ward office...).
     */
    public const COMMON_MODULES = [
        'income', 'expense', 'customers', 'payees', 'categories', 'reports',
        'other_income', 'receivables', 'cash_bank', 'vouchers', 'ledger', 'audit',
    ];

    /** The digital system (the website): its posts and its menu. */
    public const DIGITAL_MODULES = ['posts', 'post_categories'];

    /**
     * MODULES as the super admin ticks them: the digital system first, then
     * the accounting system, common and optional:
     * ['digital' => [...], 'common' => [...], 'optional' => [...]].
     */
    public static function moduleGroups()
    {
        $all = collect(self::MODULES);

        return [
            'digital' => $all->only(self::DIGITAL_MODULES)->all(),
            'common' => $all->only(self::COMMON_MODULES)->all(),
            'optional' => $all->except(array_merge(self::COMMON_MODULES, self::DIGITAL_MODULES))->all(),
        ];
    }

    /** Each module's icon on the office screen. */
    public const MODULE_ICONS = [
        'income' => 'fas fa-arrow-up', 'expense' => 'fas fa-arrow-down', 'customers' => 'fas fa-user', 'payees' => 'fas fa-truck',
        'categories' => 'fas fa-tags', 'item_payments' => 'fas fa-list-ul', 'reports' => 'fas fa-chart-bar', 'minutes' => 'fas fa-book',
        'member_dues' => 'fas fa-hand-holding-usd', 'labour' => 'fas fa-user-tie', 'advances' => 'fas fa-exchange-alt',
        'registers' => 'fas fa-clipboard-check', 'funds' => 'fas fa-percentage', 'pos' => 'fas fa-cash-register',
        'letters' => 'fas fa-envelope-open-text', 'agreements' => 'fas fa-file-signature', 'plans' => 'fas fa-tasks', 'writing' => 'fas fa-pen-nib',
        'members' => 'fas fa-id-card', 'budgets' => 'fas fa-coins', 'assets' => 'fas fa-boxes',
        'inventory' => 'fas fa-warehouse', 'returns' => 'fas fa-undo-alt', 'other_income' => 'fas fa-plus',
        'receivables' => 'fas fa-file-invoice-dollar', 'cash_bank' => 'fas fa-university', 'vouchers' => 'fas fa-file-invoice',
        'ledger' => 'fas fa-book-open', 'audit' => 'fas fa-history', 'posts' => 'fas fa-photo-video', 'post_categories' => 'fas fa-sitemap',
    ];

    /** What each module does, for the office screen. */
    public const MODULE_NOTES = [
        'income' => 'Sales bills to customers',
        'expense' => 'Expenses and purchase bills',
        'customers' => 'Customer list and their dues',
        'payees' => 'Supplier list and what is owed to them',
        'categories' => 'Categories and items for bills',
        'item_payments' => 'Pay or collect line by line',
        'reports' => 'Sales, purchase, profit and loss, balance sheet',
        'minutes' => 'Meeting decisions',
        'member_dues' => 'Fees charged to members',
        'labour' => 'Staff, attendance, leave and salary',
        'advances' => 'Advances given and deposits held',
        'registers' => 'Irregularities and fixed assets',
        'funds' => 'Share income between funds',
        'letters' => 'Letters received and sent, numbered (दर्ता / चलानी)',
        'agreements' => 'Agreements and important documents',
        'plans' => 'Tasks, who does them, by when, budget and progress',
        'writing' => 'Write and print letters on the letterhead',
        'members' => 'Member registration, renewal, photos and ID cards',
        'budgets' => 'Estimated income, sector allocation, programs and approval',
        'assets' => 'Fixed assets and supplies: acquisition, depreciation, use and disposal',
        'pos' => 'Quick counter billing with a cart',
        'inventory' => 'Products, SKU, stock, batch and expiry',
        'returns' => 'Goods returned by customers or to suppliers',
        'other_income' => 'Commission, rent and other income',
        'receivables' => 'What customers owe and what you owe',
        'cash_bank' => 'Cash in hand, bank, QR and day closing',
        'vouchers' => 'Receipt, payment, journal and contra vouchers',
        'ledger' => 'Chart of accounts, general ledger, trial balance',
        'audit' => 'Who created, changed or deleted what',
        'posts' => 'Posts, notices, pages, banners and media on the website',
        'post_categories' => 'Website menu categories and organizations',
    ];

    /**
     * Parts that come with another rather than being switched on by
     * themselves: stock follows the items, so it is on wherever they are.
     */
    public const PART_OF = [
        'stock' => 'categories',
    ];

    protected $fillable = ['business_type_id', 'name', 'phone', 'email', 'address', 'modules', 'status'];

    protected $casts = [
        'modules' => 'array',
        'status' => 'boolean',
        'expires_on' => 'date',
        // Up to three photos for the POS banner, set by the super admin (paths on the public disk).
        'pos_banners' => 'array',
    ];

    /** Days before expiry when the office starts being warned. */
    public const EXPIRY_WARNING_DAYS = 15;

    /** Set by within(), for work with no login behind it: seeders, jobs. */
    protected static $forced;

    /** Offices already looked up this request, by id. */
    protected static $found = [];

    protected static function booted()
    {
        static::saved(fn ($office) => static::$found = []);
        static::deleted(fn ($office) => static::$found = []);
    }

    /** Its kind: Shop, Government office... */
    public function type()
    {
        return $this->belongsTo(BusinessType::class, 'business_type_id');
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(OfficeSubscription::class)->latest('expires_on')->latest('id');
    }

    /** Sets expires_on to the latest subscription's end, or none. */
    public function refreshExpiry()
    {
        $this->expires_on = $this->subscriptions()->max('expires_on');
        $this->saveQuietly();
        static::$found = [];
    }

    /**
     * The package running today, or failing that the latest one: the one
     * the office is shown as being on.
     */
    public function activeSubscription()
    {
        return $this->subscriptions()
            ->whereDate('starts_on', '<=', today())->whereDate('expires_on', '>=', today())
            ->first() ?? $this->subscriptions()->first();
    }

    /** Days left on the subscription: negative once expired, null with none. */
    public function daysLeft()
    {
        return $this->expires_on ? (int) today()->diffInDays($this->expires_on, false) : null;
    }

    /** 'none', 'expired', 'soon' or 'active'. */
    public function subscriptionState()
    {
        $days = $this->daysLeft();

        return match (true) {
            $days === null => 'none',
            $days < 0 => 'expired',
            $days <= self::EXPIRY_WARNING_DAYS => 'soon',
            default => 'active',
        };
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

    /**
     * Whether the current office keeps products. Its goods are then managed
     * on the products screen alone: the sales and purchase items behind each
     * product are made there, so the separate items screens are not shown.
     */
    public static function usesProducts()
    {
        return static::uses('inventory') && \Illuminate\Support\Facades\Route::has('accounts.products.index');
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
