<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receivables and payables as the Nepal Connect design keeps them: every
 * collection and payment has a number (RCV-00001 / PAY-00001) and may carry
 * a supporting document; one can be kept as a draft before it is posted;
 * and a posted one is taken back by a reversal with its reason, not
 * silently deleted.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('number', 30)->nullable()->after('type');
            $table->string('attachment')->nullable()->after('note');
            $table->string('attachment_name')->nullable()->after('attachment');
            $table->timestamp('reversed_at')->nullable()->after('attachment_name');
            $table->string('reversal_reason')->nullable()->after('reversed_at');
            $table->foreignId('reversed_by')->nullable()->after('reversal_reason');
        });

        Schema::create('payment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('type', 20);
            $table->foreignId('invoice_id')->nullable();
            $table->foreignId('party_id')->nullable();
            $table->date('date')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('method', 20)->nullable();
            $table->foreignId('money_account_id')->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->string('attachment')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        // Numbers for what is already there, in the order it was made.
        foreach (DB::table('payments')->orderBy('id')->get(['id', 'office_id', 'type'])->groupBy(fn ($p) => $p->office_id.'|'.$p->type) as $rows) {
            $n = 0;
            foreach ($rows as $row) {
                DB::table('payments')->where('id', $row->id)->update(['number' => ($row->type === 'expense' ? 'PAY-' : 'RCV-').str_pad(++$n, 5, '0', STR_PAD_LEFT)]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('payment_drafts');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn(['number', 'attachment', 'attachment_name', 'reversed_at', 'reversal_reason', 'reversed_by']));
    }
};
