<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One account in the chart of accounts. The system accounts (cash, bank,
 * sales, receivable...) are made for each office the first time the books
 * need them, and bills, payments and returns post to them by themselves;
 * the office adds its own accounts for vouchers.
 */
class LedgerAccount extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = [
        'asset' => 'Asset',
        'liability' => 'Liability',
        'equity' => 'Equity',
        'income' => 'Income',
        'expense' => 'Expense',
    ];

    /** key => [code, name, type] */
    public const SYSTEM = [
        'cash' => ['1001', 'Cash in hand', 'asset'],
        'bank' => ['1002', 'Bank account', 'asset'],
        'digital' => ['1003', 'QR / digital wallet', 'asset'],
        'inventory' => ['1101', 'Inventory / stock', 'asset'],
        'fixed_assets' => ['1301', 'Fixed assets', 'asset'],
        'depreciation_acc' => ['1302', 'Accumulated depreciation', 'asset'],
        'supplies' => ['1303', 'Office supplies', 'asset'],
        'receivable' => ['1201', 'Accounts receivable', 'asset'],
        // Tax a payer deducted from our income (TDS): claimed back against our own tax.
        'advance_tax' => ['1202', 'Advance tax (TDS) receivable', 'asset'],
        'payable' => ['2001', 'Accounts payable', 'liability'],
        'tax' => ['2101', 'VAT / tax payable', 'liability'],
        // Tax we deducted from what we paid others (TDS): to deposit with the tax office.
        'tds_payable' => ['2102', 'TDS payable', 'liability'],
        'capital' => ['3001', 'Owner capital', 'equity'],
        'opening' => ['3002', 'Opening balance equity', 'equity'],
        'sales' => ['4001', 'Sales revenue', 'income'],
        'other_income' => ['4002', 'Other income', 'income'],
        'sales_returns' => ['4101', 'Sales returns', 'income'],
        'cogs' => ['5001', 'Cost of goods sold', 'expense'],
        'expense' => ['5101', 'Operating expenses', 'expense'],
        'salary' => ['5102', 'Salary & wages', 'expense'],
        'stock_loss' => ['5103', 'Stock loss / damage', 'expense'],
        'depreciation' => ['5104', 'Depreciation', 'expense'],
        'supplies_used' => ['5105', 'Supplies used', 'expense'],
        'disposal' => ['5106', 'Loss / (gain) on asset disposal', 'expense'],
        'income_tax' => ['5107', 'Income tax', 'expense'],
    ];

    /** Money accounts: where cash, bank and QR payments land. */
    public const MONEY = ['cash', 'bank', 'digital'];

    /**
     * Kept by the bills themselves: a voucher on them would leave the bills
     * saying one thing and the ledger another.
     */
    public const CONTROL = ['receivable', 'payable', 'inventory', 'fixed_assets', 'depreciation_acc', 'supplies'];

    protected $fillable = ['code', 'name', 'type', 'system', 'opening_balance', 'status'];

    protected $casts = [
        'opening_balance' => 'float',
        'status' => 'boolean',
        'cash_equivalent' => 'boolean',
    ];

    /**
     * The reports' cash-flow classes (प्रतिवेदन → वर्गीकरण). An account's
     * report_class, cash_flow_class and cash_equivalent are report settings
     * only, set on the reports page: postings never change because of them.
     */
    public const CASH_FLOW_CLASSES = [
        'operating' => ['सञ्चालन', 'Operating'],
        'investing' => ['लगानी', 'Investing'],
        'financing' => ['वित्तीय व्यवस्था', 'Financing'],
        'unclassified' => ['वर्गीकरण बाँकी', 'Unclassified'],
    ];

    /** The class the financial statements put this account in. */
    public function getReportGroupAttribute()
    {
        return $this->report_class ?: $this->type;
    }

    /** Counted as cash in the cash flow: cash, bank and QR unless set otherwise. */
    public function getIsCashEquivalentAttribute()
    {
        return $this->cash_equivalent === null
            ? in_array($this->system, self::MONEY, true) || $this->money_account_id
            : (bool) $this->cash_equivalent;
    }

    /** Per office, per request. */
    protected static $made = [];

    /** Makes the system accounts this office lacks. */
    public static function ensureSystem()
    {
        $officeId = Office::currentId();
        if (! $officeId || isset(static::$made[$officeId])) {
            return;
        }

        $have = static::whereNotNull('system')->pluck('system')->all();
        foreach (self::SYSTEM as $key => [$code, $name, $type]) {
            if (! in_array($key, $have, true)) {
                // Quietly: the trail needn't list the books setting themselves up.
                static::withoutEvents(fn () => static::forceCreate([
                    'office_id' => $officeId, 'code' => $code, 'name' => $name, 'type' => $type, 'system' => $key, 'status' => true,
                ]));
            }
        }

        static::$made[$officeId] = true;
    }

    public static function forgetMade()
    {
        static::$made = [];
    }

    /** The system account for $key. */
    public static function systemAccount($key)
    {
        static::ensureSystem();

        return static::where('system', $key)->first();
    }

    /** The money account a payment method lands in. */
    public static function keyForMethod($method)
    {
        return match ($method) {
            'bank', 'cheque' => 'bank',
            'online' => 'digital',
            default => 'cash',
        };
    }

    public function entries()
    {
        return $this->hasMany(VoucherEntry::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** Assets and expenses grow on the debit side; the rest on the credit. */
    public function getDebitNormalAttribute()
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    public function getTypeLabelAttribute()
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    public function getDisplayNameAttribute()
    {
        return $this->code.' — '.__($this->name);
    }
}
