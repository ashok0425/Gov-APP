<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The product catalogue as the Nepal Connect design keeps it (सामान / वर्ग /
 * एकाइ): a product's barcode, whether it is sold or only bought, whether
 * its expiry is followed (with the opening stock's batch and expiry, and how
 * many days ahead to warn), active or not, and a description; units with
 * the same active / description. Every product gets a SKU.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('stock_products', function (Blueprint $table) {
            $table->string('barcode', 60)->nullable()->after('sku');
            $table->boolean('sellable')->default(true)->after('min_stock');
            $table->boolean('track_expiry')->default(false)->after('sellable');
            $table->unsignedSmallInteger('expiry_alert_days')->default(30)->after('track_expiry');
            $table->string('opening_batch', 60)->nullable()->after('expiry_alert_days');
            $table->date('opening_expiry')->nullable()->after('opening_batch');
            $table->boolean('active')->default(true)->after('opening_expiry');
            $table->string('description')->nullable()->after('active');
        });
        Schema::table('units', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('name');
            $table->string('description')->nullable()->after('active');
        });

        foreach (DB::table('stock_products')->get(['id', 'office_id', 'sku'])->groupBy('office_id') as $rows) {
            $taken = $rows->pluck('sku')->filter()->map(fn ($c) => strtolower($c))->all();
            $n = 1;
            foreach ($rows->filter(fn ($r) => blank($r->sku)) as $row) {
                do {
                    $sku = 'ITM-'.str_pad($n++, 4, '0', STR_PAD_LEFT);
                } while (in_array(strtolower($sku), $taken, true));
                $taken[] = strtolower($sku);
                DB::table('stock_products')->where('id', $row->id)->update(['sku' => $sku]);
            }
        }
    }

    public function down()
    {
        Schema::table('stock_products', fn (Blueprint $table) => $table->dropColumn(['barcode', 'sellable', 'track_expiry', 'expiry_alert_days', 'opening_batch', 'opening_expiry', 'active', 'description']));
        Schema::table('units', fn (Blueprint $table) => $table->dropColumn(['active', 'description']));
    }
};
