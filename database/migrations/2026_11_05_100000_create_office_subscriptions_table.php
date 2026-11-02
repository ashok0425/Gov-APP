<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each office has paid the service for, period by period. The office
 * keeps the latest expiry beside it, so lists and the header read it at once.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('office_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->cascadeOnDelete();
            $table->string('plan')->nullable();
            $table->date('starts_on');
            $table->date('expires_on');
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('offices', function (Blueprint $table) {
            $table->date('expires_on')->nullable()->after('status');
        });
    }

    public function down()
    {
        Schema::table('offices', fn (Blueprint $table) => $table->dropColumn('expires_on'));
        Schema::dropIfExists('office_subscriptions');
    }
};
