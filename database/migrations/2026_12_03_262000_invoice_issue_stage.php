<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sale or purchase is first saved ("जारी गर्न बाँकी" — it can be corrected
 * freely and touches neither stock nor the books), then issued ("जारी
 * गरिएको बिल"). Every bill made before this is issued already.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'stage')) {
                $table->string('stage', 10)->default('issued')->index();
            }
            if (! Schema::hasColumn('invoices', 'issued_at')) {
                $table->timestamp('issued_at')->nullable();
            }
            if (! Schema::hasColumn('invoices', 'issued_by')) {
                $table->foreignId('issued_by')->nullable();
            }
        });
    }

    public function down()
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'stage')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropIndex(['stage']);
                $table->dropColumn(['stage', 'issued_at', 'issued_by']);
            });
        }
    }
};
