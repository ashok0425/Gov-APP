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
     *
     * A sale that named its batch (the counter sells the soonest expiry
     * first) comes off that batch's purchases, oldest first, before the rest
     * of what is on hand is worked out.
     */
    public static function batches()
    {
        // Products not kept in stock have no batches.
        $products = StockProduct::where('keep_stock', true)->where('quantity', '>', 0)->pluck('quantity', 'id');
        if ($products->isEmpty()) {
            return collect();
        }

        $lines = InvoiceLine::query()
            ->join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', 'expense')->where('invoices.kind', 'purchase')->whereNull('invoices.deleted_at')
            ->where('invoices.stage', '<>', \App\Models\Invoice::SAVED)
            ->whereIn('account_items.stock_product_id', $products->keys())
            ->orderByDesc('invoices.date')->orderByDesc('invoice_lines.id')
            ->get([
                'account_items.stock_product_id as product_id', 'invoice_lines.quantity', 'invoice_lines.batch',
                'invoice_lines.expiry_date', 'invoices.id as invoice_id', 'invoices.number', 'invoices.date',
            ]);

        $sold = InvoiceLine::query()
            ->join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', 'income')->whereNull('invoices.deleted_at')
            ->where('invoices.stage', '<>', \App\Models\Invoice::SAVED)
            ->whereIn('account_items.stock_product_id', $products->keys())
            ->where(fn ($q) => $q->whereNotNull('invoice_lines.batch')->orWhereNotNull('invoice_lines.expiry_date'))
            ->get(['account_items.stock_product_id as product_id', 'invoice_lines.quantity', 'invoice_lines.batch', 'invoice_lines.expiry_date'])
            ->groupBy('product_id');

        return $lines->groupBy('product_id')->map(function ($rows, $productId) use ($products, $sold) {
            $rows = $rows->map(fn ($row) => [
                'quantity' => (float) $row->quantity,
                'batch' => $row->batch,
                'expiry' => $row->expiry_date ? substr((string) $row->expiry_date, 0, 10) : null,
                'row' => $row,
            ])->all();

            foreach ($sold[$productId] ?? [] as $sale) {
                $left = (float) $sale->quantity;
                $expiry = $sale->expiry_date ? substr((string) $sale->expiry_date, 0, 10) : null;
                for ($i = count($rows) - 1; $i >= 0 && $left > 0; $i--) {
                    if ($rows[$i]['batch'] == $sale->batch && $rows[$i]['expiry'] === $expiry) {
                        $take = min($left, $rows[$i]['quantity']);
                        $rows[$i]['quantity'] -= $take;
                        $left -= $take;
                    }
                }
            }

            $left = (float) $products[$productId];
            $onHand = [];

            foreach ($rows as $item) {
                if ($left <= 0) {
                    break;
                }
                $quantity = min($left, max(0, $item['quantity']));
                $left -= $quantity;
                $row = $item['row'];

                if ($quantity > 0 && ($row->batch || $row->expiry_date)) {
                    $onHand[] = [
                        'batch' => $row->batch,
                        'expiry_date' => $row->expiry_date ? \Carbon\Carbon::parse($row->expiry_date) : null,
                        'quantity' => round($quantity, 3),
                        'invoice_id' => $row->invoice_id,
                        'number' => $row->number,
                        'date' => \Carbon\Carbon::parse($row->date),
                    ];
                }
            }

            return collect($onHand);
        })->filter(fn ($batches) => $batches->isNotEmpty());
    }

    /**
     * What of a product can be sold, soonest expiry first: its batches on
     * hand that have not expired, then any stock with no batch (opening
     * stock, older purchases). Expired batches are left out.
     *
     * @return array<int, array{batch: ?string, expiry: ?string, quantity: float}>
     */
    public static function saleable(StockProduct $product, $batches = null)
    {
        if ($product->keep_stock === false) {
            // Not kept in stock: nothing counted. Callers show it as a service (see allocate()).
            return [];
        }
        $batches ??= static::batches();
        $lots = collect($batches[$product->id] ?? []);
        $today = today()->toDateString();

        $untracked = round(max(0, $product->quantity - $lots->sum('quantity')), 3);
        $usable = $lots->filter(fn ($b) => ! $b['expiry_date'] || $b['expiry_date']->toDateString() >= $today)
            ->sortBy(fn ($b) => [$b['expiry_date']?->toDateString() ?? '9999-12-31', $b['date']->toDateString()])
            ->map(fn ($b) => ['batch' => $b['batch'], 'expiry' => $b['expiry_date']?->toDateString(), 'quantity' => (float) $b['quantity']])
            ->values()->all();

        if ($untracked > 0) {
            $usable[] = ['batch' => null, 'expiry' => null, 'quantity' => $untracked];
        }

        return $usable;
    }

    /**
     * Splits $qty of $item over what can be sold of it, soonest expiry first.
     *
     * @return array<int, array{batch: ?string, expiry: ?string, quantity: float}>
     */
    public static function allocate(\App\Models\AccountItem $item, $qty, $batches = null)
    {
        // A service, or a product not kept in stock: sold without a stock check.
        if (! $item->stockProduct || $item->stockProduct->keep_stock === false) {
            return [['batch' => null, 'expiry' => null, 'quantity' => $qty]];
        }

        $parts = [];
        $left = $qty;
        foreach (static::saleable($item->stockProduct, $batches) as $lot) {
            if ($left <= 0.0000001) {
                break;
            }
            $take = round(min($left, $lot['quantity']), 3);
            if ($take <= 0) {
                continue;
            }
            $parts[] = ['batch' => $lot['batch'], 'expiry' => $lot['expiry'], 'quantity' => $take];
            $left = round($left - $take, 3);
        }

        // Never more out than is on the shelf (expired batches don't count).
        if ($left > 0.0005) {
            $available = round($qty - $left, 3);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lines' => __('Only :quantity :unit of :name can be sold (expired batches are held back).', [
                    'quantity' => $available + 0, 'unit' => $item->stockProduct->unit, 'name' => $item->name,
                ]),
            ]);
        }

        // One line per batch; stock with no batch stays one line.
        return collect($parts)->groupBy(fn ($p) => ($p['batch'] ?? '').'|'.($p['expiry'] ?? ''))
            ->map(fn ($g) => ['batch' => $g[0]['batch'], 'expiry' => $g[0]['expiry'], 'quantity' => round($g->sum('quantity'), 3)])
            ->values()->all();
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
        if ($product->keep_stock === false) {
            return 'ok';
        }
        if ($product->quantity <= 0) {
            return 'out';
        }

        return $product->min_stock > 0 && $product->quantity <= $product->min_stock ? 'low' : 'ok';
    }
}
