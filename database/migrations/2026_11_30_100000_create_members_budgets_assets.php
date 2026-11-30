<?php

use App\Support\Accounts\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The three office modules of the Nepal Connect design the app had no
 * screen for:
 *
 *   members  (सदस्य व्यवस्थापन)  registration, renewal, photo, ID cards
 *   budgets  (वार्षिक बजेट)      estimated income → sectors → programs → approval
 *   assets   (सम्पत्ति / जिन्सी)  fixed assets and supplies, acquired, paid,
 *                                depreciated, issued and disposed, posted
 *                                to the books through asset_events
 *
 * Offices that keep the minute book get all three switched on; offices with
 * the old irregularities & assets register get assets, and the assets in
 * that register are copied over (as registered, nothing posted).
 */
return new class extends Migration
{
    public const MODULES = ['members', 'budgets', 'assets'];

    public function up()
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('membership_no', 60);
            $table->string('name');
            $table->date('joined_on');
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->string('photo')->nullable();
            // The card's own fields the office added (custom_1...).
            $table->json('extra')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['office_id', 'membership_no']);
        });

        // One ID card design per office.
        Schema::create('member_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->unique();
            $table->json('settings')->nullable();
            $table->string('background')->nullable();
            $table->string('signature')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('fiscal_year', 20)->nullable();
            $table->string('title');
            $table->decimal('opening', 14, 2)->default(0);
            $table->string('description')->nullable();
            // [{name, amount}], [{name, amount}], [{name, amount, sector}] (sector: index into sectors).
            $table->json('incomes')->nullable();
            $table->json('sectors')->nullable();
            $table->json('programs')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('minute_id')->nullable();
            $table->string('decision_no', 100)->nullable();
            $table->date('decision_date')->nullable();
            $table->string('signed_file')->nullable();
            $table->string('signed_name')->nullable();
            $table->foreignId('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('code', 30);
            $table->string('kind', 20)->default('asset');
            $table->string('name');
            $table->date('date');
            $table->decimal('cost', 14, 2)->default(0);
            $table->decimal('quantity', 14, 3)->default(1);
            $table->string('unit', 40)->nullable();
            $table->string('location')->nullable();
            $table->string('reference')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->json('files')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('asset_id')->index();
            // acquire | pay | depreciate | issue | dispose | update | reverse
            $table->string('action', 20);
            $table->date('date');
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('quantity', 14, 3)->nullable();
            $table->string('basis', 20)->nullable();
            $table->string('period', 7)->nullable();
            $table->foreignId('party_id')->nullable();
            $table->foreignId('invoice_id')->nullable();
            $table->foreignId('payment_id')->nullable();
            $table->string('method', 20)->nullable();
            $table->foreignId('money_account_id')->nullable();
            $table->foreignId('budget_id')->nullable();
            $table->unsignedInteger('budget_program')->nullable();
            $table->foreignId('agreement_id')->nullable();
            $table->foreignId('reverses_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->text('description')->nullable();
            $table->json('files')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (DB::table('offices')->get(['id', 'modules']) as $office) {
            $modules = json_decode($office->modules ?? '[]', true) ?: [];
            $add = [];
            if (in_array('minutes', $modules, true)) {
                $add = self::MODULES;
            }
            if (in_array('registers', $modules, true)) {
                $add[] = 'assets';
            }
            if ($add) {
                DB::table('offices')->where('id', $office->id)->update(['modules' => json_encode(array_values(array_unique([...$modules, ...$add])))]);
            }
        }

        // The assets kept in the old register, copied as registered assets.
        $count = [];
        foreach (DB::table('register_entries')->where('kind', 'asset')->whereNull('deleted_at')->orderBy('id')->get() as $entry) {
            $n = $count[$entry->office_id] = ($count[$entry->office_id] ?? 0) + 1;
            DB::table('assets')->insert([
                'office_id' => $entry->office_id,
                'code' => 'AS-'.str_pad($n, 3, '0', STR_PAD_LEFT),
                'kind' => 'asset',
                'name' => $entry->title,
                'date' => $entry->date,
                'cost' => $entry->amount,
                'quantity' => 1,
                'unit' => 'थान',
                'location' => $entry->responsible,
                'description' => $entry->note,
                'status' => $entry->cleared_on ? 'disposed' : 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        foreach (['asset_events', 'assets', 'budgets', 'member_cards', 'members'] as $table) {
            Schema::dropIfExists($table);
        }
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
