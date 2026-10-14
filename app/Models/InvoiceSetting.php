<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How invoices are numbered and printed, and what the two kinds of party are
 * called here. A single row, made on first use.
 */
class InvoiceSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'default_tax_percent' => 'float',
        'show_signature' => 'boolean',
    ];

    protected static $current;

    public static function current()
    {
        if (static::$current) {
            return static::$current;
        }

        $settings = static::query()->first();

        if (! $settings) {
            $settings = static::create([
                'business_name' => cms('meta_title'),
                'address' => cms('address'),
                'phone' => cms('phone1'),
                'email' => cms('email1'),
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
