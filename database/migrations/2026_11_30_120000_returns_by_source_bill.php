<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returns as the Nepal Connect design keeps them: one return (one number)
 * against one issued bill, a row per bill line sent back, each with its
 * share of the bill's discount and tax, the goods' condition, how the money
 * is settled (against the balance, as credit, or refunded now) and, for a
 * refund, the method, account, date and cheque / reference.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('product_returns', function (Blueprint $table) {
            $table->foreignId('invoice_line_id')->nullable()->after('invoice_id');
            $table->string('batch', 60)->nullable()->after('description');
            $table->date('expiry_date')->nullable()->after('batch');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('amount');
            $table->decimal('tax_amount', 14, 2)->default(0)->after('discount_amount');
            $table->string('condition', 20)->default('saleable')->after('restock');
            $table->string('handling', 20)->default('balance')->after('condition');
            $table->foreignId('money_account_id')->nullable()->after('refund_method');
            $table->date('refund_date')->nullable()->after('money_account_id');
            $table->string('refund_reference', 100)->nullable()->after('refund_date');
            $table->string('details')->nullable()->after('reason');
        });
        Schema::table('product_returns', fn (Blueprint $table) => $table->decimal('quantity', 14, 3)->change());
    }

    public function down()
    {
        Schema::table('product_returns', fn (Blueprint $table) => $table->decimal('quantity', 14, 2)->change());
        Schema::table('product_returns', function (Blueprint $table) {
            $table->dropColumn(['invoice_line_id', 'batch', 'expiry_date', 'discount_amount', 'tax_amount', 'condition', 'handling', 'money_account_id', 'refund_date', 'refund_reference', 'details']);
        });
    }
};
