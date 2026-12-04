<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The registers an office such as a community forest user group keeps
 * beside its cash book, each a module the office can switch on:
 *
 * - the minute book, whose decisions money and registers can point to;
 * - labour attendance, paid out as an expense bill with a voucher to sign;
 * - advances handed out and deposits held, until settled;
 * - audit irregularities to recover, and the fixed assets owned;
 * - stock of whatever the office holds (timber, firewood...);
 * - how income is split into funds, kept with the invoice settings.
 *
 * Member dues need no table: they are income bills to members.
 */
return new class extends Migration
{
    /** The modules offices had before these; existing offices keep just those. */
    protected $before = ['income', 'expense', 'customers', 'payees', 'categories', 'item_payments', 'reports'];

    public function up()
    {
        Schema::create('minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            // "Decision no. 4" — whatever the book itself says.
            $table->string('number', 50);
            $table->date('date');
            $table->string('title');
            $table->text('summary')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('minute_id')->nullable()->after('party_id')->constrained('minutes')->nullOnDelete();
        });

        Schema::create('labour_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->date('date');
            $table->string('worker');
            $table->string('work');
            $table->decimal('rate', 14, 2);
            $table->decimal('days', 8, 2);
            $table->decimal('amount', 14, 2);
            $table->foreignId('minute_id')->nullable()->constrained('minutes')->nullOnDelete();
            // The expense bill the wage was paid on. None yet: still owed.
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            // advance (money we handed out) | deposit (money we hold)
            $table->string('kind', 10);
            $table->date('date');
            $table->string('name');
            $table->decimal('amount', 14, 2);
            $table->string('purpose')->nullable();
            $table->foreignId('minute_id')->nullable()->constrained('minutes')->nullOnDelete();
            $table->date('settled_on')->nullable();
            $table->string('settle_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('register_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            // irregularity (to recover) | asset (owned)
            $table->string('kind', 15);
            $table->date('date');
            $table->string('title');
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('responsible')->nullable();
            $table->foreignId('minute_id')->nullable()->constrained('minutes')->nullOnDelete();
            $table->string('note')->nullable();
            // Recovered, for an irregularity; written off or sold, for an asset.
            $table->date('cleared_on')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 30);
            // Kept in step with the moves below.
            $table->decimal('quantity', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->foreignId('stock_product_id')->constrained('stock_products')->cascadeOnDelete();
            $table->date('date');
            // In is positive, out negative.
            $table->decimal('quantity', 14, 2);
            $table->string('note')->nullable();
            $table->foreignId('minute_id')->nullable()->constrained('minutes')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoice_settings', function (Blueprint $table) {
            // [{name, percent}], each a share of income.
            $table->json('funds')->nullable();
        });

        // Null meant "every module"; spell out what that was, so the new
        // registers only appear where someone switches them on.
        DB::table('offices')->whereNull('modules')->update(['modules' => json_encode($this->before)]);
    }

    public function down()
    {
        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->dropColumn('funds');
        });
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('stock_products');
        Schema::dropIfExists('register_entries');
        Schema::dropIfExists('advances');
        Schema::dropIfExists('labour_entries');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('minute_id');
        });
        Schema::dropIfExists('minutes');
    }
};
