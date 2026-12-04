<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A voucher may point to the agreement it was paid or received under (an
 * "agreements" office record), beside the decision it already links, with a
 * short note on how — "item 3 of agreement 12", as the Nepal Connect form
 * asks under "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्".
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('vouchers')) {
            return;
        }
        Schema::table('vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('vouchers', 'agreement_id')) {
                $table->foreignId('agreement_id')->nullable()->index();
            }
            if (! Schema::hasColumn('vouchers', 'reference_note')) {
                $table->string('reference_note', 500)->nullable();
            }
        });
    }

    public function down()
    {
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->dropColumn(['agreement_id', 'reference_note']);
            });
        }
    }
};
