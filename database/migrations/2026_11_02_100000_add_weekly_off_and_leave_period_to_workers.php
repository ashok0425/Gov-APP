<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each staff member's weekly day off (0 Sunday … 6 Saturday), which leave
 * never counts, and whether their paid leave allowance is so many days a
 * (BS) month or a year. Allowances set before this were a year's.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->unsignedTinyInteger('weekly_off')->nullable()->after('joined_on');
            $table->string('leave_period', 5)->default('month')->after('leave_allowance');
        });

        DB::table('workers')->whereNotNull('leave_allowance')->update(['leave_period' => 'year']);
    }

    public function down()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->dropColumn(['weekly_off', 'leave_period']);
        });
    }
};
