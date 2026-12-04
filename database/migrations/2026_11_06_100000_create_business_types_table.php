<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kinds of business — Shop, Government office, School... Each carries the
 * modules its businesses start with, and groups them in the super admin's
 * sidebar.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->string('description')->nullable();
            $table->json('modules')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::table('offices', function (Blueprint $table) {
            $table->foreignId('business_type_id')->nullable()->after('id')->constrained('business_types')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_type_id');
        });
        Schema::dropIfExists('business_types');
    }
};
