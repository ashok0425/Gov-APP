<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each customer of the service is an office with books of its own. A staff
 * login belongs to one office; super admins belong to none and open any.
 * The office also says which parts of the accounts it uses.
 *
 * Books kept before offices existed move into a first office, together with
 * every login that is not a super admin, so nothing changes for them.
 */
return new class extends Migration
{
    protected $tables = [
        'account_categories', 'account_items', 'parties', 'invoices',
        'invoice_lines', 'invoice_attachments', 'payments', 'invoice_settings',
    ];

    public function up()
    {
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            // The module keys switched on; null means all of them.
            $table->json('modules')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('office_id')->nullable()->after('id')->constrained('offices')->nullOnDelete();
        });

        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('office_id')->nullable()->after('id')->constrained('offices')->cascadeOnDelete();
            });
        }

        // Invoice numbers run per office.
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['type', 'sequence']);
            $table->unique(['office_id', 'type', 'sequence']);
        });

        $hasBooks = collect($this->tables)->contains(fn ($name) => DB::table($name)->exists());
        if (! $hasBooks) {
            return;
        }

        $officeId = DB::table('offices')->insertGetId([
            'name' => DB::table('invoice_settings')->value('business_name')
                ?: DB::table('websites')->value('meta_title')
                ?: 'Main office',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->tables as $name) {
            DB::table($name)->update(['office_id' => $officeId]);
        }

        DB::table('users')->where(fn ($q) => $q->where('role', '!=', 1)->orWhereNull('role'))
            ->update(['office_id' => $officeId]);
    }

    public function down()
    {
        // MySQL leans on the per-office unique index for the foreign key, so
        // the key goes first.
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['office_id']);
            $table->dropUnique(['office_id', 'type', 'sequence']);
            $table->unique(['type', 'sequence']);
            $table->dropColumn('office_id');
        });

        foreach (array_merge(array_diff($this->tables, ['invoices']), ['users']) as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('office_id');
            });
        }

        Schema::dropIfExists('offices');
    }
};
