<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A voucher's party (when it has one) and its supporting documents, several per voucher. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('party_id')->nullable()->after('type');
            $table->json('files')->nullable()->after('attachment_name');
        });
    }

    public function down()
    {
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropColumn(['party_id', 'files']));
    }
};
