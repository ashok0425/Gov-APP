<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Stock follows the books: an item may be kept in stock (stock_product_id),
 * and a purchase or sale of it moves that stock — a move tied to its bill
 * (invoice_id), redone when the bill changes and gone with it.
 *
 * And every part of the books gets the full view/add/edit/delete: member
 * dues, staff, stock and the minute book gain the actions they lacked.
 * Whoever could add in a part gets the new ones, so office admins keep
 * running the whole part; deleting leave moves from staff "edit" to
 * "delete", so whoever could edit staff gets delete too.
 */
return new class extends Migration
{
    /** The permissions this adds => who already held which, gets them. */
    protected const NEW = [
        'dues:edit' => ['dues:create'],
        'dues:delete' => ['dues:create'],
        'labour:delete' => ['labour:create', 'labour:edit'],
        'stock:edit' => ['stock:create'],
        'minutes:edit' => ['minutes:create'],
    ];

    public function up()
    {
        Schema::table('account_items', function (Blueprint $table) {
            $table->foreignId('stock_product_id')->nullable()->after('account_category_id')->constrained('stock_products')->nullOnDelete();
        });

        Schema::table('stock_moves', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('stock_product_id')->constrained('invoices')->cascadeOnDelete();
        });

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $ids = Permission::pluck('id', 'name');
        foreach (self::NEW as $name => $fromNames) {
            $from = collect($fromNames)->map(fn ($n) => $ids[$n] ?? null)->filter()->all();

            foreach (['model_has_permissions' => ['model_type', 'model_id'], 'role_has_permissions' => ['role_id']] as $table => $owner) {
                $holders = DB::table($table)->whereIn('permission_id', $from)->get($owner)->unique(fn ($row) => implode(':', (array) $row));
                foreach ($holders as $holder) {
                    DB::table($table)->insertOrIgnore(['permission_id' => $ids[$name]] + (array) $holder);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Permission::whereIn('name', array_keys(self::NEW))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('stock_moves', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
        });

        Schema::table('account_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_product_id');
        });
    }
};
