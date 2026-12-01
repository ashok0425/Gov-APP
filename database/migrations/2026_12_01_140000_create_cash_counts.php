<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The daily cash count (दैनिक नगद मिलान) of the reference: cash counted in
 * hand on a day against what the books say, the difference and its reason
 * kept. It records the count only; it posts nothing.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('cash_counts')) {
            return;
        }
        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->date('date');
            $table->decimal('opening', 14, 2)->default(0);
            $table->decimal('received', 14, 2)->default(0);
            $table->decimal('paid', 14, 2)->default(0);
            $table->decimal('book', 14, 2)->default(0);
            $table->decimal('counted', 14, 2);
            $table->decimal('difference', 14, 2)->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('cash_counts');
    }
};
