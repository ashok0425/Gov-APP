<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Staff keep an address and a description / purpose, as the Nepal Connect staff form has them. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->string('address')->nullable()->after('phone');
            $table->text('note')->nullable()->after('address');
        });
    }

    public function down()
    {
        Schema::table('workers', fn (Blueprint $table) => $table->dropColumn(['address', 'note']));
    }
};
