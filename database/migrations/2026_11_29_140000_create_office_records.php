<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The office registers of the Nepal Connect design that the books had no
 * screen for: letters in and out (पत्र दर्ता / चलानी), documents and
 * agreements (सम्झौता / कागजात), the work plan (कार्ययोजना) and document
 * writing (कागजात लेखन / प्रिन्ट). One table, a row per record, the module
 * saying which register it belongs to.
 *
 * Offices that keep the minute book (the office kind) get the four switched
 * on; any office can switch them on or off from the offices screen.
 */
return new class extends Migration
{
    public const MODULES = ['letters', 'agreements', 'plans', 'writing'];

    public function up()
    {
        Schema::create('office_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('module', 30)->index();
            $table->string('number', 60)->nullable();
            $table->unsignedInteger('sequence')->nullable();
            $table->string('kind', 30)->nullable();
            $table->date('date')->nullable();
            $table->string('title');
            $table->string('party')->nullable();
            $table->string('second_party')->nullable();
            $table->string('reference')->nullable();
            $table->string('responsible')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->unsignedTinyInteger('progress')->nullable();
            $table->string('status', 30)->default('active');
            $table->longText('body')->nullable();
            // Files kept with the record, and anything a register adds (signatory, post...).
            $table->json('data')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['office_id', 'module', 'date']);
        });

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DB::table('offices')->get(['id', 'modules']) as $office) {
            $modules = json_decode($office->modules ?? '[]', true) ?: [];
            if (in_array('minutes', $modules, true)) {
                DB::table('offices')->where('id', $office->id)->update(['modules' => json_encode(array_values(array_unique([...$modules, ...self::MODULES])))]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('office_records');
        Permission::where(function ($q) {
            foreach (self::MODULES as $group) {
                $q->orWhere('name', 'like', "{$group}:%");
            }
        })->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DB::table('offices')->get(['id', 'modules']) as $office) {
            $modules = json_decode($office->modules ?? '[]', true) ?: [];
            DB::table('offices')->where('id', $office->id)->update(['modules' => json_encode(array_values(array_diff($modules, self::MODULES)))]);
        }
    }
};
