<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A shop's books on top of the office's: the supplier's own bill number on
 * a purchase, batch and expiry on what was bought, products with a code and
 * a reorder level, a credit limit per customer, sales and purchase returns,
 * a chart of accounts with vouchers, and a trail of who changed what.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('invoices', function (Blueprint $table) {
            // The number printed on the supplier's bill, not ours.
            $table->string('bill_number', 60)->nullable()->after('number');
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->string('batch', 60)->nullable()->after('rate');
            $table->date('expiry_date')->nullable()->after('batch')->index();
        });

        Schema::table('stock_products', function (Blueprint $table) {
            $table->string('sku', 60)->nullable()->after('name');
            $table->decimal('min_stock', 14, 2)->default(0)->after('quantity');
        });

        Schema::table('parties', function (Blueprint $table) {
            $table->decimal('credit_limit', 14, 2)->nullable()->after('opening_balance');
        });

        Schema::table('invoice_settings', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->after('business_name');
            $table->string('business_type', 60)->nullable()->after('owner_name');
            $table->string('bill_title', 60)->nullable()->after('business_type');
        });

        Schema::create('product_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            // sales: a customer brings goods back; purchase: we send them back.
            $table->string('type', 20)->index();
            $table->string('number', 30);
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('account_item_id')->nullable()->constrained('account_items')->nullOnDelete();
            $table->date('date');
            $table->string('description');
            $table->decimal('quantity', 14, 2);
            $table->decimal('rate', 14, 2);
            $table->decimal('amount', 14, 2);
            // Paid back in money at once; the rest comes off the party's balance.
            $table->decimal('refunded', 14, 2)->default(0);
            $table->string('refund_method', 20)->nullable();
            // Goods fit to sell again go back on the shelf.
            $table->boolean('restock')->default(true);
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('stock_moves', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->after('invoice_id')->constrained('product_returns')->cascadeOnDelete();
        });

        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            // asset | liability | equity | income | expense
            $table->string('type', 20);
            // The accounts the books post to by themselves: cash, bank, sales...
            $table->string('system', 30)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->index(['office_id', 'system']);
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            // receipt | payment | journal | contra
            $table->string('type', 20)->index();
            $table->string('number', 30);
            $table->date('date');
            $table->string('narration')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->foreignId('minute_id')->nullable()->constrained('minutes')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('voucher_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // created | updated | deleted
            $table->string('action', 20);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('label')->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('voucher_entries');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('ledger_accounts');
        Schema::table('stock_moves', fn (Blueprint $table) => $table->dropConstrainedForeignId('return_id'));
        Schema::dropIfExists('product_returns');
        Schema::table('invoice_settings', fn (Blueprint $table) => $table->dropColumn(['owner_name', 'business_type', 'bill_title']));
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('credit_limit'));
        Schema::table('stock_products', fn (Blueprint $table) => $table->dropColumn(['sku', 'min_stock']));
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropIndex(['expiry_date']);
            $table->dropColumn(['batch', 'expiry_date']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('bill_number'));
    }
};
