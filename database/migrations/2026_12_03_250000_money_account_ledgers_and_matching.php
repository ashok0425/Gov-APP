<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash & bank as in the reference: every registered cash or bank account
 * keeps its own balance (a ledger account of its own under cash or bank),
 * carries its full bank details and who is responsible for it; the bank
 * reconciliation ticks the transactions the statement shows; a cash count
 * names the cash account it counted; a collection / payment can name the
 * decision or agreement behind it.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('money_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('money_accounts', 'holder')) {
                $table->string('holder')->nullable()->after('bank_name');
            }
            if (! Schema::hasColumn('money_accounts', 'bank_account_type')) {
                // current | savings | other
                $table->string('bank_account_type', 20)->nullable()->after('account_number');
            }
            if (! Schema::hasColumn('money_accounts', 'responsible')) {
                $table->string('responsible')->nullable()->after('bank_account_type');
            }
            if (! Schema::hasColumn('money_accounts', 'note')) {
                $table->string('note', 500)->nullable()->after('responsible');
            }
        });

        Schema::table('ledger_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('ledger_accounts', 'money_account_id')) {
                $table->foreignId('money_account_id')->nullable()->index();
            }
        });

        Schema::table('bank_reconciliations', function (Blueprint $table) {
            if (! Schema::hasColumn('bank_reconciliations', 'cleared')) {
                $table->text('cleared')->nullable();
            }
            if (! Schema::hasColumn('bank_reconciliations', 'cleared_balance')) {
                $table->decimal('cleared_balance', 14, 2)->nullable();
            }
        });

        Schema::table('cash_counts', function (Blueprint $table) {
            if (! Schema::hasColumn('cash_counts', 'ledger_account_id')) {
                $table->foreignId('ledger_account_id')->nullable();
            }
        });

        foreach (['payments', 'payment_drafts'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'minute_id')) {
                    $table->foreignId('minute_id')->nullable();
                }
                if (! Schema::hasColumn($name, 'agreement_id')) {
                    $table->foreignId('agreement_id')->nullable();
                }
                if (! Schema::hasColumn($name, 'reference_note')) {
                    $table->string('reference_note', 500)->nullable();
                }
            });
        }
    }

    public function down()
    {
        foreach (['payments', 'payment_drafts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['minute_id', 'agreement_id', 'reference_note']));
        }
        Schema::table('cash_counts', fn (Blueprint $table) => $table->dropColumn('ledger_account_id'));
        Schema::table('bank_reconciliations', fn (Blueprint $table) => $table->dropColumn(['cleared', 'cleared_balance']));
        Schema::table('ledger_accounts', fn (Blueprint $table) => $table->dropColumn('money_account_id'));
        Schema::table('money_accounts', fn (Blueprint $table) => $table->dropColumn(['holder', 'bank_account_type', 'responsible', 'note']));
    }
};
