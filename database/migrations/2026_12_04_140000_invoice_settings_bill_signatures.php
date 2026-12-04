<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * बिलको हस्ताक्षर सेटिङ, as in the reference: which signature lines a sale
 * or purchase bill prints (prepared, approved, goods received, amount
 * received, amount paid), chosen once per office on the bill page.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->json('bill_signatures')->nullable();
        });
    }

    public function down()
    {
        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->dropColumn('bill_signatures');
        });
    }
};
