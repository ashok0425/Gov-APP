<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A collection / payment draft is cancelled with its reason, as in the
 * reference ('रद्द गरिएको'), and stays in the records instead of vanishing.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('payment_drafts', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('cancelled_by')->nullable();
        });
    }

    public function down()
    {
        Schema::table('payment_drafts', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'cancelled_by']);
        });
    }
};
