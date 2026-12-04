<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily labour kept day by day: the office's workers, and each day a worker
 * was present (or half a day). Paying a worker pays all their unpaid days at
 * once; the days point to the payroll entry, and its expense bill, that
 * paid them.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            // What they usually do, and for how much a day.
            $table->string('work')->nullable();
            $table->decimal('rate', 14, 2)->default(0);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::table('labour_entries', function (Blueprint $table) {
            $table->foreignId('worker_id')->nullable()->after('office_id')->constrained('workers')->nullOnDelete();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->constrained('offices')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->date('date');
            // 1 for a full day, 0.5 for half.
            $table->decimal('days', 3, 1)->default(1);
            // The rate that day, so a later raise does not reprice old days.
            $table->decimal('rate', 14, 2);
            $table->string('work')->nullable();
            // Set once paid.
            $table->foreignId('labour_entry_id')->nullable()->constrained('labour_entries')->nullOnDelete();
            $table->timestamps();

            $table->unique(['worker_id', 'date']);
            $table->index(['office_id', 'date']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('attendances');
        Schema::table('labour_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('worker_id');
        });
        Schema::dropIfExists('workers');
    }
};
