<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash & bank and vouchers as the Nepal Connect design keeps them: a
 * voucher (a transfer between cash and bank is a contra voucher) may be
 * kept as a draft, which posts nothing, carries a reference and a document,
 * and once posted is taken back by a reversal — an opposite voucher, with
 * its reason — rather than deleted. Bank accounts are reconciled against
 * the bank statement, and each reconciliation is kept.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('status', 20)->default('posted')->after('type');
            $table->string('reference', 100)->nullable()->after('narration');
            $table->string('attachment')->nullable()->after('reference');
            $table->string('attachment_name')->nullable()->after('attachment');
            $table->foreignId('reversal_of')->nullable()->after('attachment_name');
            $table->string('reversal_reason')->nullable()->after('reversal_of');
            $table->timestamp('reversed_at')->nullable()->after('reversal_reason');
            $table->foreignId('reversed_by')->nullable()->after('reversed_at');
        });

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('ledger_account_id');
            $table->date('statement_date');
            $table->decimal('statement_balance', 14, 2);
            $table->decimal('book_balance', 14, 2);
            $table->decimal('difference', 14, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('bank_reconciliations');
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropColumn(['status', 'reference', 'attachment', 'attachment_name', 'reversal_of', 'reversal_reason', 'reversed_at', 'reversed_by']));
    }
};
