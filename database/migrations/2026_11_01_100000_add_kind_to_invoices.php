<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money going out is either an expense (rent, electricity, a repair) or a
 * purchase (goods bought from a supplier). Both stay "expense" to the books
 * and the reports; kind only says which list and form an entry belongs to.
 * Everything already entered was an expense.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('kind', 20)->nullable()->after('type')->index();
        });

        DB::table('invoices')->where('type', 'expense')->update(['kind' => 'expense']);
    }

    public function down()
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
