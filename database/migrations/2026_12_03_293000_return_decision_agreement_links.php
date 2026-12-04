<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A purchase or sales return may point to the decision (minute book) and/or
 * the agreement it was made under, with a note on how — the Nepal Connect
 * "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्" block. Kept on every line of the
 * return, like its reason.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('product_returns')) {
            return;
        }
        Schema::table('product_returns', function (Blueprint $table) {
            if (! Schema::hasColumn('product_returns', 'minute_id')) {
                $table->foreignId('minute_id')->nullable()->index();
            }
            if (! Schema::hasColumn('product_returns', 'agreement_id')) {
                $table->foreignId('agreement_id')->nullable()->index();
            }
            if (! Schema::hasColumn('product_returns', 'reference_note')) {
                $table->text('reference_note')->nullable();
            }
        });
    }

    public function down()
    {
        if (Schema::hasTable('product_returns') && Schema::hasColumn('product_returns', 'minute_id')) {
            Schema::table('product_returns', function (Blueprint $table) {
                $table->dropIndex(['minute_id']);
                $table->dropIndex(['agreement_id']);
                $table->dropColumn(['minute_id', 'agreement_id', 'reference_note']);
            });
        }
    }
};
