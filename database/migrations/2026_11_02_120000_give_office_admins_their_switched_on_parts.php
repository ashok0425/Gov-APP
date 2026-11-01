<?php

use App\Http\Controllers\OfficeController;
use App\Models\Office;
use Illuminate\Database\Migrations\Migration;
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

        foreach (Office::all() as $office) {
            $names = OfficeController::adminPermissions($office);
            $permissions = Permission::whereIn('name', $names)->get();

            foreach (OfficeController::officeAdmins($office) as $admin) {
                $admin->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        // Permissions given here can't be told apart from ones given by hand.
    }
};
