<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products and inventory as the Nepal Connect design has them: a product
 * may be one the office does not keep in stock (स्टकमा राख्ने off — no
 * count, cost or expiry), and a stock adjustment request can point to the
 * meeting decision or the agreement behind it, with a note, and remembers
 * what the product looked like when it was asked so a stale request is
 * refused on approval.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('stock_products') && ! Schema::hasColumn('stock_products', 'keep_stock')) {
            Schema::table('stock_products', function (Blueprint $table) {
                $table->boolean('keep_stock')->default(true)->after('sellable');
            });
        }

        if (Schema::hasTable('stock_adjustments')) {
            Schema::table('stock_adjustments', function (Blueprint $table) {
                if (! Schema::hasColumn('stock_adjustments', 'minute_id')) {
                    $table->foreignId('minute_id')->nullable()->after('note');
                }
                if (! Schema::hasColumn('stock_adjustments', 'agreement_id')) {
                    $table->foreignId('agreement_id')->nullable()->after('minute_id');
                }
                if (! Schema::hasColumn('stock_adjustments', 'reference_note')) {
                    $table->text('reference_note')->nullable()->after('agreement_id');
                }
                if (! Schema::hasColumn('stock_adjustments', 'snapshot')) {
                    $table->string('snapshot', 64)->nullable()->after('reference_note');
                }
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('stock_products', 'keep_stock')) {
            Schema::table('stock_products', fn (Blueprint $table) => $table->dropColumn('keep_stock'));
        }
        foreach (['minute_id', 'agreement_id', 'reference_note', 'snapshot'] as $column) {
            if (Schema::hasColumn('stock_adjustments', $column)) {
                Schema::table('stock_adjustments', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
