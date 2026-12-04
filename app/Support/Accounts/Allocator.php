<?php

namespace App\Support\Accounts;

use App\Models\Invoice;
use App\Models\PaymentAllocation;

/**
 * Which lines of an invoice its payments have paid.
 *
 * A line's share of the bill ("payable") is its amount with the invoice's
 * discount and tax spread over the lines in proportion. A payment either
 * names the lines it pays, or is spread over the lines in order, first line
 * first, until it runs out.
 */
class Allocator
{
    /**
     * Each line's share of $total, by line key. The rounding is made up on
     * the last line with an amount, so the shares always add up to $total.
     */
    public static function shares(array $amounts, float $total)
    {
        $subtotal = round(array_sum($amounts), 2);
        $shares = array_map(fn () => 0.0, $amounts);

        if ($subtotal <= 0) {
            return $shares;
        }

        $last = null;
        foreach ($amounts as $key => $amount) {
            $shares[$key] = round($amount * $total / $subtotal, 2);
            if ($amount > 0) {
                $last = $key;
            }
        }

        $shares[$last] = round($shares[$last] + $total - array_sum($shares), 2);

        return $shares;
    }

    /** $amount laid over what is $left on each line, in order: line key => part. */
    public static function spread(float $amount, array $left)
    {
        $parts = [];

        foreach ($left as $key => $room) {
            if ($amount <= 0) {
                break;
            }
            $part = round(min($amount, $room), 2);
            if ($part > 0) {
                $parts[$key] = $part;
                $amount = round($amount - $part, 2);
            }
        }

        return $parts;
    }

    /**
     * Works out every line's share and paid figure again after the invoice
     * or its payments changed. Lines a payment named keep it as far as they
     * still have room; whatever no longer fits — a removed line, a smaller
     * one — goes to the other lines in order.
     */
    public static function rebuild(Invoice $invoice)
    {
        $lines = $invoice->lines()->orderBy('id')->get()->keyBy('id');
        $payments = $invoice->payments()->with('allocations')->get();

        $payable = static::shares($lines->map->amount->all(), (float) $invoice->total);
        $left = $payable;
        $kept = [];

        foreach ($payments as $payment) {
            $kept[$payment->id] = [];
            foreach ($payment->allocations as $allocation) {
                $lineId = $allocation->invoice_line_id;
                $part = round(min($allocation->amount, $left[$lineId] ?? 0), 2);
                if ($part > 0) {
                    $kept[$payment->id][$lineId] = round(($kept[$payment->id][$lineId] ?? 0) + $part, 2);
                    $left[$lineId] = round($left[$lineId] - $part, 2);
                }
            }
        }

        foreach ($payments as $payment) {
            $rest = round($payment->amount - array_sum($kept[$payment->id]), 2);
            foreach (static::spread($rest, $left) as $lineId => $part) {
                $kept[$payment->id][$lineId] = round(($kept[$payment->id][$lineId] ?? 0) + $part, 2);
                $left[$lineId] = round($left[$lineId] - $part, 2);
            }
        }

        PaymentAllocation::whereIn('payment_id', $payments->modelKeys())->delete();
        foreach ($kept as $paymentId => $parts) {
            foreach ($parts as $lineId => $amount) {
                PaymentAllocation::create(['payment_id' => $paymentId, 'invoice_line_id' => $lineId, 'amount' => $amount]);
            }
        }

        foreach ($lines as $lineId => $line) {
            $line->update([
                'payable' => $payable[$lineId],
                'paid' => round($payable[$lineId] - $left[$lineId], 2),
            ]);
        }
    }
}
