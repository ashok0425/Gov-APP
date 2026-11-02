<?php

use App\Http\Controllers\OfficeController;
use App\Models\Office;
use App\Models\User;
use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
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

        foreach (Office::withoutGlobalScopes()->get() as $office) {
            $permissions = Permission::whereIn('name', OfficeController::adminPermissions($office))->get();
            foreach ($this->admins($office) as $admin) {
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

    /** The office's admins as they were known then: its logins holding user:create. */
    protected function admins(Office $office)
    {
        $permission = Permission::where('name', 'user:create')->value('id');
        if (! $permission) {
            return collect();
        }

        $ids = DB::table('model_has_permissions')->where('permission_id', $permission)
            ->where('model_type', User::class)->pluck('model_id');

        return User::withoutGlobalScopes()->where('office_id', $office->id)->whereIn('id', $ids)->get();
    }
};
