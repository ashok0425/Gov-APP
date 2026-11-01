<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff, not just day labour: a worker is paid by the day (attendance) or
 * by the month (a fixed salary from a start date). A monthly salary paid is
 * a labour entry for one BS month, so the same month is never paid twice.
 *
 * Wages and salaries become their own kind of money out ("salary"), and
 * "employee" stops being a kind of supplier: staff live on the staff screen.
 * Suppliers already marked employee keep their history, as "other".
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->string('pay_type', 10)->default('daily')->after('work');
            $table->date('joined_on')->nullable()->after('rate');
        });

        Schema::table('labour_entries', function (Blueprint $table) {
            // "2083-07": the BS month a monthly salary was for.
            $table->string('bs_month', 7)->nullable()->after('days');
            $table->index(['worker_id', 'bs_month']);
        });

        DB::table('invoices')
            ->whereIn('id', DB::table('labour_entries')->whereNotNull('invoice_id')->select('invoice_id'))
            ->update(['kind' => 'salary']);

        DB::table('parties')->where('role', 'employee')->update(['role' => 'other']);
    }

    public function down()
    {
        DB::table('invoices')->where('kind', 'salary')->update(['kind' => 'expense']);

        Schema::table('labour_entries', function (Blueprint $table) {
            $table->dropIndex(['worker_id', 'bs_month']);
            $table->dropColumn('bs_month');
        });

        Schema::table('workers', function (Blueprint $table) {
            $table->dropColumn(['pay_type', 'joined_on']);
        });
    }
};
