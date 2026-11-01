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
    ];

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
}
