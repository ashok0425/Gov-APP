<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The counter, as the Nepal Connect design has it:
 *  - a held order keeps the decision / agreement it was linked to and the
 *    reference description, and gives them back when it is opened again
 *    (the sale itself keeps them in its `pos` details);
 *  - up to three photos for the banner above the counter, set by the super
 *    admin on the client form only (the maroon design shows when none).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('pos_holds')) {
            Schema::table('pos_holds', function (Blueprint $table) {
                if (! Schema::hasColumn('pos_holds', 'minute_id')) {
                    $table->foreignId('minute_id')->nullable()->after('tax_rate_id');
                }
                if (! Schema::hasColumn('pos_holds', 'agreement_id')) {
                    $table->foreignId('agreement_id')->nullable()->after('minute_id');
                }
                if (! Schema::hasColumn('pos_holds', 'reference_note')) {
                    $table->text('reference_note')->nullable()->after('agreement_id');
                }
            });
        }

        if (Schema::hasTable('offices') && ! Schema::hasColumn('offices', 'pos_banners')) {
            Schema::table('offices', fn (Blueprint $table) => $table->json('pos_banners')->nullable());
        }
    }

    public function down()
    {
        if (Schema::hasColumn('offices', 'pos_banners')) {
            Schema::table('offices', fn (Blueprint $table) => $table->dropColumn('pos_banners'));
        }
        foreach (['reference_note', 'agreement_id', 'minute_id'] as $column) {
            if (Schema::hasColumn('pos_holds', $column)) {
                Schema::table('pos_holds', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
