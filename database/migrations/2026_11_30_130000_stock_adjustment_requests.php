<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stock as the Nepal Connect design keeps it: saleable and damaged stock
 * counted apart (a move says where it lands), and stock adjustments asked
 * for with a reason — a physical count that differs, or a cost that was
 * wrong — and applied only once someone who may approve accepts them.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('stock_moves', function (Blueprint $table) {
            $table->string('location', 20)->default('saleable')->after('quantity');
            $table->foreignId('adjustment_id')->nullable()->after('return_id');
        });
        Schema::table('stock_products', function (Blueprint $table) {
            $table->decimal('damaged', 14, 3)->default(0)->after('quantity');
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('number', 30);
            $table->foreignId('stock_product_id');
            // count: the shelf holds another number; value: the cost per unit was wrong.
            $table->string('kind', 10)->default('count');
            $table->string('location', 20)->default('saleable');
            $table->string('batch', 60)->nullable();
            $table->date('date');
            $table->decimal('before', 14, 3)->default(0);
            $table->decimal('after', 14, 3)->default(0);
            $table->decimal('delta', 14, 3)->default(0);
            $table->decimal('value_delta', 14, 2)->default(0);
            $table->string('reason');
            $table->string('note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('review_note')->nullable();
            $table->foreignId('requested_by')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('stock_adjustments');
        Schema::table('stock_products', fn (Blueprint $table) => $table->dropColumn('damaged'));
        Schema::table('stock_moves', fn (Blueprint $table) => $table->dropColumn(['location', 'adjustment_id']));
        Permission::where('name', 'stock:approve')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
