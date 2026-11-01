<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An office admin is marked as one: such a login can do everything its
 * office has switched on, now and whenever a part is switched on later.
 * The logins that run their office's staff today (user:create) are its
 * admins.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_office_admin')->default(false)->after('office_id');
        });

        $permission = DB::table('permissions')->where('name', 'user:create')->value('id');
        if ($permission) {
            $ids = DB::table('model_has_permissions')->where('permission_id', $permission)
                ->where('model_type', \App\Models\User::class)->pluck('model_id');
            DB::table('users')->whereIn('id', $ids)->whereNotNull('office_id')->update(['is_office_admin' => true]);
        }
    }

    public function down()
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_office_admin'));
    }
};
