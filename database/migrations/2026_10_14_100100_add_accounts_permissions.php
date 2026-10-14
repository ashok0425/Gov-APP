<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The accounts module's checkboxes on the Employee screen. PermissionSeeder
 * makes the same rows on a fresh install; this brings an existing one level.
 */
return new class extends Migration
{
    protected $names = [
        'accounts:view',
        'accounts:create',
        'accounts:edit',
        'accounts:delete',
        'accounts:settings',
    ];

    public function up()
    {
        foreach ($this->names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Permission::whereIn('name', $this->names)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
