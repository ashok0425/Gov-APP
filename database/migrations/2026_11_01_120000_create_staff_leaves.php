<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff leave: a run of days (or half of one) a staff member was off, paid
 * or unpaid. Unpaid leave comes off a monthly salary; paid leave of a daily
 * worker is owed like a day worked, and labour_entry_id says when it was
 * paid. Staff may have so many paid leave days a (BS) year.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('staff_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('days', 6, 1);
            $table->boolean('paid')->default(true);
            $table->string('reason')->nullable();
            $table->foreignId('labour_entry_id')->nullable()->constrained('labour_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['worker_id', 'from_date', 'to_date']);
        });

        Schema::table('workers', function (Blueprint $table) {
            $table->unsignedSmallInteger('leave_allowance')->nullable()->after('joined_on');
        });
    }

    public function down()
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->dropColumn('leave_allowance');
        });

        Schema::dropIfExists('staff_leaves');
    }
};
