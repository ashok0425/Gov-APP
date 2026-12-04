<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Goods coming back. A sales return: the customer brings goods back, the
 * sale shrinks and, if they can be sold again, the stock grows. A purchase
 * return: we send goods back to the supplier, what we owe shrinks and the
 * stock goes down. Money paid back at once is "refunded"; the rest comes off
 * the party's balance.
 */
class ProductReturn extends Model
{
    use SoftDeletes;

    use Audited, BelongsToOffice;

    public const TYPES = ['sales' => 'Sales return', 'purchase' => 'Purchase return'];

    /** How the money is settled: off what they owe / we owe, kept as credit, or paid back now. */
    public const HANDLING = [
        'balance' => ['बाँकी हिसाबमा मिलाउने', 'Adjust outstanding balance'],
        'credit' => ['अग्रिम / क्रेडिटमा राख्ने', 'Keep as advance / credit'],
        'refund' => ['रकम फिर्ता', 'Refund'],
    ];

    /** The goods' condition: only usable goods go back on the shelf. */
    public const CONDITIONS = [
        'saleable' => ['सही / प्रयोगयोग्य', 'Good / usable'],
        'damaged' => ['बिग्रेको / प्रयोग गर्न नमिल्ने', 'Damaged / unusable'],
    ];

    protected $fillable = [
        'type', 'number', 'invoice_id', 'invoice_line_id', 'party_id', 'account_item_id', 'date', 'description', 'batch', 'expiry_date',
        'quantity', 'rate', 'amount', 'discount_amount', 'tax_amount', 'refunded', 'refund_method', 'money_account_id', 'refund_date', 'refund_reference',
        'restock', 'condition', 'handling', 'reason', 'details', 'minute_id', 'agreement_id', 'reference_note', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'expiry_date' => 'date',
        'refund_date' => 'date',
        'discount_amount' => 'float',
        'tax_amount' => 'float',
        'quantity' => 'float',
        'rate' => 'float',
        'amount' => 'float',
        'refunded' => 'float',
        'restock' => 'boolean',
    ];

    protected static function booted()
    {
        static::deleting(function (ProductReturn $return) {
            $products = StockMove::where('return_id', $return->id)->pluck('stock_product_id');
            StockMove::where('return_id', $return->id)->delete();
            StockProduct::whereIn('id', $products)->get()->each->refreshQuantity();
        });
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function party()
    {
        return $this->belongsTo(Party::class);
    }

    public function item()
    {
        return $this->belongsTo(AccountItem::class, 'account_item_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The minute-book decision the return was made under, if any. */
    public function minute()
    {
        return $this->belongsTo(Minute::class)->withTrashed();
    }

    /** The agreement (an "agreements" office record) it was made under, if any. */
    public function agreement()
    {
        return $this->belongsTo(OfficeRecord::class, 'agreement_id')->withTrashed();
    }

    public function getTypeLabelAttribute()
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** Puts the goods back on the shelf, or takes them off, as the return says. */
    public function syncStock()
    {
        $touched = StockMove::where('return_id', $this->id)->pluck('stock_product_id');
        StockMove::where('return_id', $this->id)->forceDelete();

        $product = $this->item?->stock_product_id;
        // Damaged goods a customer brings back are kept apart, as damaged stock.
        $damaged = $this->type === 'sales' && ! $this->restock && $this->condition === 'damaged';
        $moves = $this->type === 'purchase' || $this->restock || $damaged;

        if ($product && $moves) {
            StockMove::create([
                'stock_product_id' => $product,
                'return_id' => $this->id,
                'date' => $this->date,
                'location' => $damaged ? 'damaged' : 'saleable',
                'quantity' => ($this->type === 'purchase' ? -1 : 1) * $this->quantity,
                'note' => $this->type_label.' '.$this->number,
                'created_by' => $this->created_by,
            ]);
            $touched->push($product);
        }

        StockProduct::whereIn('id', $touched->unique())->get()->each->refreshQuantity();

        return $this;
    }

    public function line()
    {
        return $this->belongsTo(InvoiceLine::class, 'invoice_line_id');
    }

    /**
     * The next return number: PRN-0001 for purchase returns, SRN-0001 for
     * sales returns. One number for all the lines of one return.
     */
    public static function nextNumber($type)
    {
        $prefix = $type === 'purchase' ? 'PRN-' : 'SRN-';
        $n = static::withTrashed()->where('number', 'like', $prefix.'%')->pluck('number')
            ->map(fn ($number) => (int) substr($number, strlen($prefix)))->max() + 1;

        do {
            $number = $prefix.str_pad($n++, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('number', $number)->exists());

        return $number;
    }

    /** How much of a bill line has come back already. */
    public static function returnedOn(InvoiceLine $line)
    {
        return (float) static::where('invoice_line_id', $line->id)->sum('quantity');
    }
}
