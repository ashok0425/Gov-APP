<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Customers and suppliers as the Nepal Connect design keeps them: an ID for
 * each (CUS-0001 / SUP-0001), the opening balance with its date and due
 * date (set once, when added), and corrections to a customer or supplier
 * already on bills asked for with a reason and applied once approved.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->date('opening_date')->nullable()->after('opening_balance');
            $table->date('opening_due_date')->nullable()->after('opening_date');
        });

        Schema::create('party_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('party_id')->index();
            $table->json('original');
            $table->json('proposed');
            $table->string('reason');
            $table->string('status', 20)->default('pending');
            $table->string('review_note')->nullable();
            $table->foreignId('requested_by')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        // Every customer and supplier gets an ID.
        foreach (['customer' => 'CUS-', 'supplier' => 'SUP-'] as $type => $prefix) {
            foreach (DB::table('parties')->where('type', $type)->get(['id', 'office_id', 'code'])->groupBy('office_id') as $rows) {
                $taken = $rows->pluck('code')->filter()->map(fn ($c) => strtolower($c))->all();
                $n = 1;
                foreach ($rows->filter(fn ($r) => blank($r->code)) as $row) {
                    do {
                        $code = $prefix.str_pad($n++, 4, '0', STR_PAD_LEFT);
                    } while (in_array(strtolower($code), $taken, true));
                    $taken[] = strtolower($code);
                    DB::table('parties')->where('id', $row->id)->update(['code' => $code]);
                }
            }
        }

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('party_corrections');
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn(['opening_date', 'opening_due_date']));
        Permission::whereIn('name', ['customers:approve', 'payees:approve'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
