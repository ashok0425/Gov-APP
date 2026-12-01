<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Income and expense entries kept unfinished (मस्यौदा / अधुरो विवरण), as in
 * the reference: the form as it was left, to be completed later or
 * cancelled with a reason. A draft never touches the books.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('bill_drafts')) {
            return;
        }
        Schema::create('bill_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('side', 20);
            $table->json('data');
            $table->string('status', 20)->default('draft');
            $table->foreignId('invoice_id')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('bill_drafts');
    }
};
