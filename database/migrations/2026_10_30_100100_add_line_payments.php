<?php

use App\Support\Accounts\Allocator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying a bill item by item. Each line knows its share of the invoice
 * total (after the invoice's discount and tax) and how much of that has been
 * paid; each payment says which lines it went to.
 *
 * Payments made before this are spread over their invoice's lines in order,
 * which is also what a payment with no lines picked does from now on.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('payable', 14, 2)->default(0)->after('amount');
            $table->decimal('paid', 14, 2)->default(0)->after('payable');
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->constrained('invoice_lines')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });

        DB::table('invoices')->orderBy('id')->select(['id', 'total'])->chunk(200, function ($invoices) {
            foreach ($invoices as $invoice) {
                $lines = DB::table('invoice_lines')->where('invoice_id', $invoice->id)->orderBy('id')->get(['id', 'amount']);
                $payable = Allocator::shares($lines->pluck('amount', 'id')->all(), (float) $invoice->total);

                foreach ($payable as $lineId => $share) {
                    DB::table('invoice_lines')->where('id', $lineId)->update(['payable' => $share]);
                }

                $left = $payable;
                $payments = DB::table('payments')->where('invoice_id', $invoice->id)
                    ->orderBy('date')->orderBy('id')->get(['id', 'amount']);

                foreach ($payments as $payment) {
                    foreach (Allocator::spread((float) $payment->amount, $left) as $lineId => $amount) {
                        DB::table('payment_allocations')->insert([
                            'payment_id' => $payment->id,
                            'invoice_line_id' => $lineId,
                            'amount' => $amount,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $left[$lineId] = round($left[$lineId] - $amount, 2);
                    }
                }

                foreach ($payable as $lineId => $share) {
                    DB::table('invoice_lines')->where('id', $lineId)->update(['paid' => round($share - $left[$lineId], 2)]);
                }
            }
        });
    }

    public function down()
    {
        Schema::dropIfExists('payment_allocations');

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropColumn(['payable', 'paid']);
        });
    }
};
