<?php

use App\Http\Controllers\OfficeController;
use App\Models\Office;
use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The shop parts' permissions (POS, returns, cash & bank, vouchers, ledger,
 * audit...). Each office admin gets those of the parts their office has on;
 * an office switches the rest on from the offices screen.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Office::all() as $office) {
            $permissions = Permission::whereIn('name', OfficeController::adminPermissions($office))->get();
            foreach (OfficeController::officeAdmins($office) as $admin) {
                $admin->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Permission::where(function ($q) {
            foreach (['pos', 'returns', 'cash', 'receivables', 'vouchers', 'ledger', 'audit'] as $group) {
                $q->orWhere('name', 'like', "{$group}:%");
            }
        })->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
