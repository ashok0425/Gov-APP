<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use App\Models\User;
use App\Support\Accounts\Permissions;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Returns as the Nepal Connect design keeps them:
 *
 *   return_refunds   money paid back (or received back) on a return after
 *                    the day it was made, each with its own date, method
 *                    and account
 *   return_requests  goods brought back when the original bill cannot be
 *                    found: a request with the reason and evidence, for the
 *                    owner to review. It moves no stock and no money.
 *
 * Deciding those requests is returns:approve, given to whoever may already
 * delete returns (the office admins).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('return_refunds')) {
            Schema::create('return_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->string('type', 20);
                $table->string('return_number', 40)->index();
                $table->foreignId('party_id')->nullable()->index();
                $table->date('date');
                $table->decimal('amount', 14, 2);
                $table->string('method', 20);
                $table->foreignId('money_account_id')->nullable();
                $table->string('reference', 100)->nullable();
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('return_requests')) {
            Schema::create('return_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->string('type', 20);
                $table->string('number', 40);
                $table->foreignId('party_id')->nullable();
                $table->string('party_name', 150)->nullable();
                $table->date('date');
                $table->json('items');
                $table->decimal('total', 14, 2)->default(0);
                $table->text('reason');
                $table->text('evidence')->nullable();
                $table->string('status', 20)->default('pending');
                $table->foreignId('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_note', 300)->nullable();
                $table->foreignId('created_by')->nullable();
                $table->timestamps();
            });
        }

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $approve = Permission::where('name', 'returns:approve')->first();
        User::permission('returns:delete')->get()->each(fn ($user) => $user->givePermissionTo($approve));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('return_refunds');
        Permission::where('name', 'returns:approve')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
