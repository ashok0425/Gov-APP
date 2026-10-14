<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day-to-day books for whoever runs this admin — a school, a clinic, a shop,
 * a palika office. Deliberately not double-entry: money comes in (income) or
 * goes out (expense), each entry is an invoice with lines filed under a
 * category's items, and payments against it say how much is still owed.
 *
 * Who is on the other side is a "party": a customer (or student, patient,
 * member — invoice settings rename it) for income, a payee for expenses —
 * a supplier, but just as often an employee drawing a salary or a landlord.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('account_categories', function (Blueprint $table) {
            $table->id();
            // income | expense
            $table->string('type', 10);
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();

            $table->index(['type', 'status']);
        });

        Schema::create('account_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_category_id')->constrained('account_categories')->cascadeOnDelete();
            $table->string('name');
            // Prefilled on an invoice line; the line can still change it.
            $table->decimal('rate', 14, 2)->default(0);
            $table->string('unit', 30)->nullable();
            $table->string('description')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            // customer | supplier (shown as "Payee")
            $table->string('type', 10);
            // What a payee is to us: supplier, employee, landlord, service, other.
            $table->string('role', 20)->nullable();
            $table->string('name');
            // Roll number, patient id, member no. — whatever the place calls it.
            $table->string('code', 50)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('tax_number', 50)->nullable();
            // Owed before these books started: by them for a customer, to them
            // for a supplier.
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();

            $table->index(['type', 'name']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // income | expense
            $table->string('type', 10);
            $table->unsignedInteger('sequence');
            $table->string('number', 50);
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->date('date');
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            // Kept in step with the payments below by Invoice::refreshPaid().
            $table->decimal('paid', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'sequence']);
            $table->index(['type', 'date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('account_item_id')->nullable()->constrained('account_items')->nullOnDelete();
            // Copied off the item so reports by category survive the item
            // being renamed, moved or deleted.
            $table->foreignId('account_category_id')->nullable()->constrained('account_categories')->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('rate', 14, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // income (received) | expense (paid out)
            $table->string('type', 10);
            // Null when the money settles an opening balance or sits as an
            // advance rather than against one invoice.
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->default('cash');
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'date']);
        });

        Schema::create('invoice_settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('logo')->nullable();
            $table->string('currency', 20)->default('Rs.');
            $table->string('income_prefix', 20)->default('INV-');
            $table->string('expense_prefix', 20)->default('BILL-');
            $table->unsignedTinyInteger('number_padding')->default(4);
            $table->decimal('default_tax_percent', 5, 2)->default(0);
            $table->unsignedSmallInteger('default_due_days')->default(0);
            $table->string('customer_label', 30)->default('Customer');
            $table->string('customer_label_plural', 30)->default('Customers');
            $table->string('supplier_label', 30)->default('Payee');
            $table->string('supplier_label_plural', 30)->default('Payees');
            $table->text('terms')->nullable();
            $table->string('footer_note')->nullable();
            $table->boolean('show_signature')->default(1);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('invoice_settings');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('account_items');
        Schema::dropIfExists('account_categories');
    }
};
