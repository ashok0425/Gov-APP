<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * "accounts:view/create/edit/delete" covered every part of the books. Each
 * part gets permissions of its own; whoever held an accounts permission
 * gets the same action on every part, so nobody can do less than before.
 * "accounts:view" stays, now for the overview; "accounts:settings" becomes
 * "settings:edit" and "funds:settings".
 */
return new class extends Migration
{
    public function up()
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $ids = Permission::pluck('id', 'name');
        $old = ['view', 'create', 'edit', 'delete', 'settings'];

        foreach (['model_has_permissions' => ['model_type', 'model_id'], 'role_has_permissions' => ['role_id']] as $table => $owner) {
            foreach ($old as $action) {
                $holders = DB::table($table)->where('permission_id', $ids["accounts:{$action}"] ?? 0)->get();

                // Settings come only from the old settings permission: "edit"
                // on the books never let anyone change the invoice settings.
                $targets = $action === 'settings'
                    ? collect(['settings:edit', 'funds:settings'])
                    : Permissions::names()->filter(fn ($name) => str_ends_with($name, ":{$action}") && $name !== 'settings:edit');

                foreach ($holders as $holder) {
                    foreach ($targets as $name) {
                        $row = ['permission_id' => $ids[$name]] + collect($owner)->mapWithKeys(fn ($column) => [$column => $holder->{$column}])->all();
                        DB::table($table)->insertOrIgnore($row);
                    }
                }
            }
        }

        Permission::whereIn('name', ['accounts:create', 'accounts:edit', 'accounts:delete', 'accounts:settings'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['accounts:create', 'accounts:edit', 'accounts:delete', 'accounts:settings'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        Permission::whereIn('name', Permissions::names()->reject(fn ($name) => $name === 'accounts:view'))->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
