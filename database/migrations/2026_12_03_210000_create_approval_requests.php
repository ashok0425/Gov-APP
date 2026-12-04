<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * स्वीकृति अनुरोध (approval requests), as the reference's NCAccess keeps
 * them: an office action that needs review (settling an advance, editing a
 * record already posted…) is filed as APR-00001… with what was asked, and
 * runs only when someone allowed to approve says yes. The record's
 * fingerprint is kept so an approval of stale data is refused.
 *
 * Also creates the new "<group>:approve" permissions of the office modules.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('approval_requests')) {
            Schema::create('approval_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->string('number', 20);
                $table->string('module', 40)->index();
                $table->string('action', 40);
                $table->json('action_label')->nullable();
                $table->string('record_type');
                $table->unsignedBigInteger('record_id');
                $table->string('record_label')->nullable();
                $table->json('payload')->nullable();
                $table->string('handler');
                $table->string('source_hash', 64);
                $table->string('status', 20)->default('pending')->index();
                $table->text('reason')->nullable();
                $table->text('note')->nullable();
                $table->foreignId('requested_by')->nullable();
                $table->foreignId('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->index(['record_type', 'record_id']);
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (Permissions::names() as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down()
    {
        Schema::dropIfExists('approval_requests');
    }
};
