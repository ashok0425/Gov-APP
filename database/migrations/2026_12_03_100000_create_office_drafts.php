<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * कार्यालय अभिलेख (Office Records) as in the reference: a meeting, letter or
 * agreement form kept unfinished (मस्यौदा) by the person writing it, to be
 * opened and finished later. A draft is never a record: saving the form
 * for real removes it.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('office_drafts')) {
            return;
        }
        Schema::create('office_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->string('module', 30);
            $table->json('data');
            $table->foreignId('created_by')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('office_drafts');
    }
};
