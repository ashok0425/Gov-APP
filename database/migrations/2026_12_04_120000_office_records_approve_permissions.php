<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Meetings, letters and agreements answer to approval as the reference has
 * it (स्वीकृति अनुरोध): minutes:approve, letters:approve, agreements:approve.
 * Office admins have them through their office; other logins are given them
 * on the staff access screen.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Permission::whereIn('name', ['minutes:approve', 'letters:approve', 'agreements:approve'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
