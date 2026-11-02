<?php

use App\Http\Controllers\OfficeController;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Parts of the books switched on for an office after it was made (the
 * minute book, advances...) never reached its admin: they were given only
 * the parts on at the start, so those menus stayed hidden. Every office
 * admin gets the permissions of every part their office has on. Staff
 * logins are left as their admin set them.
 */
return new class extends Migration
{
    public function up()
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Office::withoutGlobalScopes()->get() as $office) {
            $names = OfficeController::adminPermissions($office);
            $permissions = Permission::whereIn('name', $names)->get();

            foreach ($this->admins($office) as $admin) {
                $admin->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        // Permissions given here can't be told apart from ones given by hand.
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
