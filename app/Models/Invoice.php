<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use App\Support\Accounts\Allocator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One entry in the books. An income invoice bills a customer; an expense
 * invoice records money going out — kind says whether it was an expense
 * (rent, a repair) or a purchase of goods from a supplier. The party is
 * optional — a walk-in cash sale or a petty expense has nobody to chase.
 */
class Invoice extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = ['income', 'expense'];

    /** What an expense-side entry was: kept apart in lists, forms and reports. */
    public const KINDS = ['expense', 'purchase', 'salary', 'asset'];

    /** Kinds that buy something kept (an asset), not spent: out of the expense totals. */
    public const CAPITAL_KINDS = ['asset'];

    /** The kinds entered on the income/expense form; salary comes from the staff screen. */
    public const FORM_KINDS = ['expense', 'purchase'];

    /** Income that is not a sale of goods: commission, rent, service fees. */
    public const INCOME_KINDS = ['other'];

    /**
     * A sale or purchase saved but not yet issued: it can be corrected freely
     * and counts nowhere — not in stock, the books, receivables or reports —
     * until it is issued. Hidden from every query by the "issued" scope;
     * the Sales / Purchases pages ask for it with withSaved().
     */
    public const SAVED = 'saved';

    public const ISSUED = 'issued';

    protected $fillable = [
        'type', 'kind', 'sequence', 'number', 'bill_number', 'party_id', 'minute_id', 'date', 'due_date',
        'subtotal', 'discount', 'tax_percent', 'tax_amount', 'total', 'paid',
        'note', 'created_by', 'source', 'client_ref', 'pos', 'stage', 'issued_at', 'issued_by',
    ];

    protected $casts = [
        'pos' => 'array',
        'date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'float',
        'discount' => 'float',
        'tax_percent' => 'float',
        'tax_amount' => 'float',
        'total' => 'float',
        'paid' => 'float',
        'issued_at' => 'datetime',
    ];

    /** Money out made anywhere (labour, stock...) is an expense unless told otherwise. */
    protected static function booted()
    {
        // Not issued yet: nowhere in the money or the stock (see SAVED).
        static::addGlobalScope('issued', fn ($query) => $query->where($query->getModel()->qualifyColumn('stage'), '<>', self::SAVED));

        static::saving(function (Invoice $invoice) {
            $invoice->kind = $invoice->type === 'expense'
                ? (in_array($invoice->kind, self::KINDS, true) ? $invoice->kind : 'expense')
                : (in_array($invoice->kind, self::INCOME_KINDS, true) ? $invoice->kind : null);
        });

        // Its payments and stock moves go with it (marked deleted, like the
        // bill), and the stock is counted again.
        static::deleting(function (Invoice $invoice) {
            $invoice->payments()->get()->each->delete();
            // Wages paid on it are owed again (the database did this when bills were wiped).
            LabourEntry::where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
            $products = StockMove::where('invoice_id', $invoice->id)->pluck('stock_product_id')->unique();
            StockMove::where('invoice_id', $invoice->id)->delete();
            StockProduct::whereIn('id', $products)->get()->each->refreshQuantity();
        });
    }

    /**
     * Moves the stock of the items on this bill that are kept in stock: a
     * purchase brings it in, a sale takes it out (other money out doesn't
     * touch stock). Redone from the lines as they stand, so call it after
     * every save; the stock counts follow.
     */
    public function syncStock()
    {
        // Worked out again from the lines: the old moves are replaced, not kept.
        $touched = StockMove::where('invoice_id', $this->id)->pluck('stock_product_id');
        StockMove::where('invoice_id', $this->id)->forceDelete();

        $sign = match (true) {
            $this->type === 'income' => -1,
            $this->kind === 'purchase' => 1,
            default => 0,
        };

        if ($sign !== 0) {
            // Only products kept in stock move it (keep_stock off: a service-like product, nothing counted).
            $lines = $this->lines()->with('item.stockProduct')->get()->filter(fn ($line) => $line->item?->stockProduct && $line->item->stockProduct->keep_stock !== false);
            $this->loadMissing('party');

            foreach ($lines->groupBy(fn ($line) => $line->item->stock_product_id) as $productId => $group) {
                StockMove::create([
                    'stock_product_id' => $productId,
                    'invoice_id' => $this->id,
                    'date' => $this->date,
                    'quantity' => $sign * round($group->sum('quantity'), 3),
                    'note' => trim(self::kindLabel($this->type, $this->kind).' '.$this->number.($this->party ? ' — '.$this->party->name : '')),
                    'minute_id' => $this->minute_id,
                    'created_by' => $this->created_by,
                ]);
                $touched->push($productId);
            }
        }

        StockProduct::whereIn('id', $touched->unique())->get()->each->refreshQuantity();

        return $this;
    }

    /** Also the bills saved but not issued yet. */
    public function scopeWithSaved($query)
    {
        return $query->withoutGlobalScope('issued');
    }

    /** A link to a bill reaches it whether issued or not (the Sales / Purchases pages issue it). */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query->withoutGlobalScope('issued'), $value, $field);
    }

    public function getIsSavedAttribute()
    {
        return $this->stage === self::SAVED;
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    /** The minute-book decision behind this entry, if any. */
    public function minute()
    {
        return $this->belongsTo(Minute::class);
    }

    /**
     * A plain entry made by another screen — a wage paid, a member's dues —
     * with $lines as [description, quantity, rate] and $paid handed over
     * at once, in cash.
     */
    public static function record($type, array $attributes, array $lines, $paid = 0)
    {
        [$sequence, $number] = static::nextNumber($type);

        $rows = collect($lines)->map(fn ($line) => [
            'description' => $line[0],
            'quantity' => $line[1],
            'rate' => $line[2],
            'amount' => round($line[1] * $line[2], 2),
        ]);
        $total = round($rows->sum('amount'), 2);

        $invoice = static::create($attributes + [
            'type' => $type,
            'sequence' => $sequence,
            'number' => $number,
            'date' => today(),
            'subtotal' => $total,
            'total' => $total,
            'created_by' => auth()->id(),
        ]);
        $invoice->lines()->createMany($rows->all());

        $paid = round(min((float) $paid, $total), 2);
        if ($paid > 0) {
            $invoice->payments()->create([
                'type' => $type,
                'party_id' => $invoice->party_id,
                'date' => $invoice->date,
                'amount' => $paid,
                'method' => 'cash',
                'created_by' => auth()->id(),
            ]);
        }

        return $invoice->refreshPaid();
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public function attachments()
    {
        return $this->hasMany(InvoiceAttachment::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderBy('date')->orderBy('id');
    }

    /** Who issued a sale or purchase saved first. */
    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /** Expenses or purchases; nothing narrows when kind is empty. */
    public function scopeOfKind($query, $kind)
    {
        // "sale": income that is a sale, not other income.
        if ($kind === 'sale') {
            return $query->whereNull('kind');
        }

        return $query->when($kind, fn ($q) => $q->where('kind', $kind));
    }

    /** What the screens call an entry: "Income", "Expense" or "Purchase". */
    public static function kindLabel($type, $kind = null, $plural = false)
    {
        return match (true) {
            $type === 'income' && $kind === 'other' => __('Other income'),
            $type === 'income' => __('Sales'),
            $kind === 'purchase' => $plural ? __('Purchases') : __('Purchase'),
            $kind === 'salary' => __('Staff salary'),
            $kind === 'asset' => $plural ? __('Asset purchases') : __('Asset purchase'),
            default => $plural ? __('Expenses') : __('Expense'),
        };
    }

    /** paid | partial | unpaid | overdue */
    public function scopeWithStatus($query, $status)
    {
        return match ($status) {
            'paid' => $query->whereColumn('paid', '>=', 'total'),
            'partial' => $query->where('paid', '>', 0)->whereColumn('paid', '<', 'total'),
            'unpaid' => $query->where('paid', '<=', 0)->where('total', '>', 0),
            'overdue' => $query->whereColumn('paid', '<', 'total')
                ->whereNotNull('due_date')
                ->where('due_date', '<', now()->toDateString()),
            default => $query,
        };
    }

    public function getDueAttribute()
    {
        return max(0.0, round($this->total - $this->paid, 2));
    }

    public function getStatusAttribute()
    {
        if ($this->paid >= $this->total) {
            return 'paid';
        }

        return $this->paid > 0 ? 'partial' : 'unpaid';
    }

    public function getIsOverdueAttribute()
    {
        return $this->due > 0 && $this->due_date && $this->due_date->lt(today());
    }

    /**
     * Re-adds the payments made against this invoice, and works out again
     * which lines they paid.
     */
    public function refreshPaid()
    {
        $this->paid = round($this->payments()->sum('amount'), 2);
        $this->save();

        Allocator::rebuild($this);

        return $this;
    }

    /**
     * The next free sequence and number for a type. $side (sales, purchases,
     * income, expenses) numbers that page's entries in its own series — SAL-,
     * PUR-, INC-, EXP- — unless the super admin set the prefix for the type.
     * The sequence stays one count per type; the number counts its prefix.
     */
    public static function nextNumber($type, $side = null)
    {
        $settings = InvoiceSetting::current();
        // Deleted bills keep their numbers: a number is never handed out twice.
        $all = static::withTrashed()->withoutGlobalScope('issued')->where('type', $type);
        $sequence = (int) (clone $all)->max('sequence') + 1;
        $prefix = $side ? $settings->prefixForSide($side) : $settings->prefixFor($type);

        $last = (clone $all)->where('number', 'like', $prefix.'%')->pluck('number')
            ->filter(fn ($number) => str_starts_with((string) $number, $prefix))
            ->map(fn ($number) => substr((string) $number, strlen($prefix)))
            ->filter(fn ($suffix) => ctype_digit($suffix))
            ->map(fn ($suffix) => (int) $suffix)->max() ?? 0;

        return [
            $sequence,
            $prefix.str_pad($last + 1, $settings->number_padding, '0', STR_PAD_LEFT),
        ];
    }
}
