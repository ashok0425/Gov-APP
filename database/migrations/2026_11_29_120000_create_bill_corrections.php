<?php

use App\Http\Controllers\OfficeController;
use App\Models\Office;
use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Issued sales and purchase bills are locked: a correction is asked for with
 * a reason, and the owner (whoever holds income:approve / expense:approve)
 * approves or rejects it. Every request, and what it changed, stays as the
 * bill's change history.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('bill_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('invoice_id')->index();
            $table->foreignId('requested_by')->nullable();
            $table->string('reason', 300);
            // The bill as it was, and the form data asked for.
            $table->json('before');
            $table->json('payload');
            // pending | approved | rejected
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();
        });

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('bill_corrections');
        Permission::whereIn('name', ['income:approve', 'expense:approve'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
