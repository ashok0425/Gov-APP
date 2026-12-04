<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * प्रतिवेदन (Reports) as in the reference: "खाता र नगदप्रवाहको वर्गीकरण
 * मिलाउनुहोस्". Each account can be put in another class for the financial
 * statements, given a cash-flow class (operating / investing / financing)
 * and counted as cash or not; one cash transaction can be given its own
 * cash-flow class or split. These are report settings only: no posting changes.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('ledger_accounts')) {
            Schema::table('ledger_accounts', function (Blueprint $table) {
                if (! Schema::hasColumn('ledger_accounts', 'report_class')) {
                    $table->string('report_class', 20)->nullable();
                }
                if (! Schema::hasColumn('ledger_accounts', 'cash_flow_class')) {
                    $table->string('cash_flow_class', 20)->nullable();
                }
                if (! Schema::hasColumn('ledger_accounts', 'cash_equivalent')) {
                    $table->boolean('cash_equivalent')->nullable();
                }
            });
        }

        if (! Schema::hasTable('report_cash_flows')) {
            Schema::create('report_cash_flows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                // The transaction, as the books know it: "payment:12", "voucher:4"...
                $table->string('ref', 60);
                // What the transaction looked like when classified: a changed one asks again.
                $table->string('fingerprint', 64);
                $table->string('category', 20);
                $table->json('parts')->nullable();
                $table->timestamps();
                $table->unique(['office_id', 'ref']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('report_cash_flows');
        if (Schema::hasTable('ledger_accounts')) {
            Schema::table('ledger_accounts', function (Blueprint $table) {
                foreach (['report_class', 'cash_flow_class', 'cash_equivalent'] as $column) {
                    if (Schema::hasColumn('ledger_accounts', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
