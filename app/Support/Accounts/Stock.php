<?php

namespace App\Support\Accounts;

use App\Models\InvoiceLine;
use App\Models\StockProduct;

/**
 * Which purchases are still on the shelf. Goods go out first in, first out,
 * so what is left of a product is what came in last: its newest purchase
 * lines, as far back as the count on hand reaches. Their batch numbers and
 * expiry dates are the ones that matter.
 */
class Stock
{
    /**
     * product id => [[batch, expiry_date, quantity on hand, invoice_id, number, date], ...]
     * newest first. Only purchase lines with a batch or an expiry.
     */
    public static function batches()
    {
        $products = StockProduct::where('quantity', '>', 0)->pluck('quantity', 'id');
        if ($products->isEmpty()) {
            return collect();
        }

        $lines = InvoiceLine::query()
            ->join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', 'expense')->where('invoices.kind', 'purchase')->whereNull('invoices.deleted_at')
            ->whereIn('account_items.stock_product_id', $products->keys())
            ->orderByDesc('invoices.date')->orderByDesc('invoice_lines.id')
            ->get([
                'account_items.stock_product_id as product_id', 'invoice_lines.quantity', 'invoice_lines.batch',
                'invoice_lines.expiry_date', 'invoices.id as invoice_id', 'invoices.number', 'invoices.date',
            ]);

        return $lines->groupBy('product_id')->map(function ($rows, $productId) use ($products) {
            $left = (float) $products[$productId];
            $onHand = [];

            foreach ($rows as $row) {
                if ($left <= 0) {
                    break;
                }
                $quantity = min($left, (float) $row->quantity);
                $left -= $quantity;

                if ($row->batch || $row->expiry_date) {
                    $onHand[] = [
                        'batch' => $row->batch,
                        'expiry_date' => $row->expiry_date ? \Carbon\Carbon::parse($row->expiry_date) : null,
                        'quantity' => round($quantity, 2),
                        'invoice_id' => $row->invoice_id,
                        'number' => $row->number,
                        'date' => \Carbon\Carbon::parse($row->date),
                    ];
                }
            }

            return collect($onHand);
        })->filter(fn ($batches) => $batches->isNotEmpty());
    }

    /** product id => the soonest expiry among what is on hand. */
    public static function nextExpiry()
    {
        return static::batches()->map(fn ($batches) => $batches->pluck('expiry_date')->filter()->sort()->first())->filter();
    }

    /** Batches on hand that expire within $days (or have expired), soonest first. */
    public static function expiring($days = 30)
    {
        $limit = today()->addDays($days);
        $names = StockProduct::pluck('name', 'id');
        $units = StockProduct::pluck('unit', 'id');

        return static::batches()
            ->flatMap(fn ($batches, $productId) => $batches->map(fn ($b) => $b + [
                'product_id' => $productId,
                'product' => $names[$productId] ?? '',
                'unit' => $units[$productId] ?? '',
            ]))
            ->filter(fn ($b) => $b['expiry_date'] && $b['expiry_date']->lte($limit))
            ->sortBy(fn ($b) => $b['expiry_date']->timestamp)
            ->values();
    }

    /** ok | low | out */
    public static function status(StockProduct $product)
    {
        if ($product->quantity <= 0) {
            return 'out';
        }

        return $product->min_stock > 0 && $product->quantity <= $product->min_stock ? 'low' : 'ok';
    }
}
