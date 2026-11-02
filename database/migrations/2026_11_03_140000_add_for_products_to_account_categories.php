<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product categories are kept apart from the other sales categories (fees,
 * services...): a category is a product category when it is marked so. The
 * ones already holding products are marked now.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('account_categories', function (Blueprint $table) {
            $table->boolean('for_products')->default(false)->after('type');
        });

        $withProducts = DB::table('account_items')->whereNotNull('stock_product_id')->distinct()->pluck('account_category_id');
        DB::table('account_categories')->whereIn('id', $withProducts)->update(['for_products' => true]);
    }

    public function down()
    {
        Schema::table('account_categories', fn (Blueprint $table) => $table->dropColumn('for_products'));
    }
};
