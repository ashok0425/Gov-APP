<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The counter, as the Nepal Connect design has it:
 *  - its bills are marked as made there, with what it took (method, tendered,
 *    change, cheque still to clear, reference description);
 *  - a cart can be parked as a held order (no stock, no money moves);
 *  - quantities go to three decimals (0.250 kg);
 *  - tax rates are kept as a list, each for sales, purchases or both and
 *    valid between two dates, instead of one default percentage;
 *  - money lands in a named bank or wallet account (bank, number), which the
 *    payment remembers; the books still post it to Bank / QR.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('kind')->index();
            $table->json('pos')->nullable()->after('source');
        });

        // Bills the old counter made said so in their note.
        DB::table('invoices')->where('type', 'income')->where('note', 'POS sale')->update(['source' => 'pos']);

        Schema::create('pos_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('party_id')->nullable();
            $table->json('cart');
            $table->decimal('discount', 14, 2)->default(0);
            $table->foreignId('tax_rate_id')->nullable();
            $table->timestamps();
        });

        Schema::table('invoice_lines', fn (Blueprint $table) => $table->decimal('quantity', 14, 3)->default(1)->change());
        Schema::table('stock_products', fn (Blueprint $table) => $table->decimal('quantity', 14, 3)->default(0)->change());
        Schema::table('stock_moves', fn (Blueprint $table) => $table->decimal('quantity', 14, 3)->change());

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('name', 60);
            $table->decimal('rate', 5, 2);
            // sales | purchases | both
            $table->string('applies_to', 20)->default('both');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // The one rate an office had becomes its first entry in the list.
        $now = now();
        foreach (DB::table('invoice_settings')->where('default_tax_percent', '>', 0)->get(['office_id', 'default_tax_percent']) as $row) {
            DB::table('tax_rates')->insert([
                'office_id' => $row->office_id, 'name' => 'VAT', 'rate' => $row->default_tax_percent,
                'applies_to' => 'both', 'status' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            // bank | wallet
            $table->string('kind', 20);
            $table->string('name');
            $table->string('bank_name')->nullable();
            $table->string('account_number', 40)->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('money_account_id')->nullable()->after('method');
        });
    }

    public function down()
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('money_account_id'));
        Schema::dropIfExists('money_accounts');
        Schema::dropIfExists('tax_rates');
        Schema::table('stock_moves', fn (Blueprint $table) => $table->decimal('quantity', 14, 2)->change());
        Schema::table('stock_products', fn (Blueprint $table) => $table->decimal('quantity', 14, 2)->default(0)->change());
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->decimal('quantity', 12, 2)->default(1)->change());
        Schema::dropIfExists('pos_holds');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn(['source', 'pos']);
        });
    }
};
