<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * How invoices are numbered and printed, and what the two kinds of party are
 * called here. One row per office, made on first use.
 */
class InvoiceSetting extends Model
{
    use Audited, BelongsToOffice;

    protected $guarded = ['id'];

    protected $casts = [
        'default_tax_percent' => 'float',
        'show_signature' => 'boolean',
        'funds' => 'array',
        'bill_signatures' => 'array',
    ];

    /** The signature lines a bill can print, by key: [ne, en] for sales and for purchases. */
    public const SIGN_LINES = [
        'prepared' => [['तयार गर्ने', 'Prepared by'], ['तयार गर्ने', 'Prepared by']],
        'approved' => [['स्वीकृत गर्ने', 'Approved by'], ['स्वीकृत गर्ने', 'Approved by']],
        'goods' => [['सामान बुझ्ने', 'Goods received by'], ['सामान बुझ्ने', 'Goods received by']],
        'fundsReceived' => [['रकम बुझ्ने', 'Amount received by'], ['भुक्तानी गर्ने', 'Paid by']],
        'fundsPaid' => [['रकम बुझाउने', 'Amount paid by'], ['रकम बुझ्ने', 'Payment received by']],
    ];

    /** The lines ticked for sales or purchases (all, until someone chooses). */
    public function signKeys(string $side): array
    {
        $chosen = ($this->bill_signatures ?? [])[$side] ?? null;

        return is_array($chosen) ? array_values(array_intersect(array_keys(self::SIGN_LINES), $chosen)) : array_keys(self::SIGN_LINES);
    }

    /**
     * The labels a bill prints: the lines ticked, and the money lines only
     * once something was received or paid, as in the reference.
     */
    public function signLabels(string $side, bool $paid, bool $nepali): array
    {
        $i = $side === 'purchases' ? 1 : 0;

        return collect($this->signKeys($side))
            ->reject(fn ($k) => ! $paid && in_array($k, ['fundsReceived', 'fundsPaid'], true))
            ->map(fn ($k) => self::SIGN_LINES[$k][$i][$nepali ? 0 : 1])->values()->all();
    }

    /** The column defaults, for the stand-in used when no office is open. */
    protected $attributes = [
        'currency' => 'Rs.',
        'income_prefix' => 'INV-',
        'expense_prefix' => 'BILL-',
        'number_padding' => 4,
        'default_tax_percent' => 0,
        'default_due_days' => 0,
        'customer_label' => 'Customer',
        'customer_label_plural' => 'Customers',
        'supplier_label' => 'Payee',
        'supplier_label_plural' => 'Payees',
        'show_signature' => 1,
    ];

    protected static $current;

    public static function current()
    {
        // Held per office: a super admin can open another one mid-request.
        if (static::$current && static::$current->office_id === Office::currentId()) {
            return static::$current;
        }

        // A super admin who has not opened an office yet: defaults, unsaved.
        if (! Office::currentId() && Auth::check()) {
            return new static;
        }

        $settings = static::query()->first();

        if (! $settings) {
            $office = Office::current();
            $settings = static::create([
                'business_name' => $office?->name ?? cms('meta_title'),
                'address' => $office?->address ?? cms('address'),
                'phone' => $office?->phone ?? cms('phone1'),
                'email' => $office?->email ?? cms('email1'),
            ]);
            // create() does not read back the column defaults.
            $settings->refresh();
        }

        return static::$current = $settings;
    }

    /**
     * Stands unsaved settings in for the real ones for the rest of this
     * request, so money() and the party labels follow a preview too.
     */
    public static function pretend(self $settings)
    {
        static::$current = $settings;
    }

    public static function forget()
    {
        static::$current = null;
    }

    public function prefixFor($type)
    {
        return $type === 'expense' ? $this->expense_prefix : $this->income_prefix;
    }

    /** Each page's own series, as the reference numbers them. */
    public const SIDE_PREFIXES = ['sales' => 'SAL-', 'purchases' => 'PUR-', 'income' => 'INC-', 'expenses' => 'EXP-'];

    /**
     * The prefix for a page's entries: its own series (SAL-, PUR-, INC-,
     * EXP-) while the type's prefix is the untouched default; once the super
     * admin sets a prefix for the type, that one, shared by the type's pages.
     */
    public function prefixForSide($side)
    {
        $type = in_array($side, ['purchases', 'expenses'], true) ? 'expense' : 'income';
        $default = $type === 'expense' ? 'BILL-' : 'INV-';
        $set = $this->prefixFor($type);

        return $set !== null && $set !== '' && $set !== $default ? $set : (self::SIDE_PREFIXES[$side] ?? $set);
    }
}
