<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day work rests on a minute-book decision: the decision a daily worker is
 * taken on under, which their wages are then paid against.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->foreignId('minute_id')->nullable()->after('pay_type')->constrained('minutes')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('minute_id');
        });
    }
};
