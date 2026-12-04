<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The office modules of the Nepal Connect design that the app kept thinly:
 *
 *   minutes        a meeting's opening statement, attendance (name and
 *                  post), proposals with their decisions, the signed copy,
 *                  and its approval
 *   advances       four kinds (advance given / received, deposit given /
 *                  held), the party, due date, reference, linked agreement,
 *                  documents, and settlement bit by bit (advance_settlements)
 *   register_entries (irregularities) become the audit register: audits,
 *                  their findings, and recoveries assessed from them, with
 *                  evidence, responses, collections and resolution
 *                  (register_events)
 */
return new class extends Migration
{
    public function up()
    {
        // Safe to run again after a run that stopped halfway (MySQL keeps what it added).
        if (! Schema::hasColumn('minutes', 'opening')) {
        Schema::table('minutes', function (Blueprint $table) {
            $table->text('opening')->nullable()->after('summary');
            $table->json('attendees')->nullable()->after('opening');
            $table->json('agenda')->nullable()->after('attendees');
            $table->string('status', 20)->default('recorded')->after('agenda');
            $table->json('files')->nullable()->after('status');
            $table->boolean('signed')->default(false)->after('files');
            $table->timestamp('approved_at')->nullable()->after('signed');
            $table->foreignId('approved_by')->nullable()->after('approved_at');
        });
        }

        if (! Schema::hasColumn('advances', 'party_id')) {
        Schema::table('advances', function (Blueprint $table) {
            $table->foreignId('party_id')->nullable()->after('name');
            $table->date('due_date')->nullable()->after('amount');
            $table->string('reference', 100)->nullable()->after('due_date');
            $table->foreignId('agreement_id')->nullable()->after('reference');
            $table->json('files')->nullable()->after('settle_note');
        });
        }
        // The new kinds are longer than the old column allowed.
        Schema::table('advances', fn (Blueprint $table) => $table->string('kind', 20)->change());
        // The old two kinds are the given advance and the deposit held.
        DB::table('advances')->where('kind', 'advance')->update(['kind' => 'given']);
        DB::table('advances')->where('kind', 'deposit')->update(['kind' => 'deposit-held']);

        Schema::create('advance_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('advance_id')->index();
            $table->date('date');
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('reference', 100)->nullable();
            $table->string('description')->nullable();
            $table->json('files')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::table('register_entries', function (Blueprint $table) {
            $table->string('record_type', 20)->default('finding')->after('kind');
            $table->foreignId('parent_id')->nullable()->after('record_type');
            $table->string('fiscal_year', 20)->nullable()->after('date');
            $table->string('audit_type', 20)->nullable()->after('fiscal_year');
            $table->string('auditor')->nullable()->after('audit_type');
            $table->date('report_date')->nullable()->after('auditor');
            $table->text('findings')->nullable()->after('report_date');
            $table->text('recommendations')->nullable()->after('findings');
            $table->date('deadline')->nullable()->after('recommendations');
            $table->string('status', 30)->default('open')->after('deadline');
            $table->json('files')->nullable()->after('status');
        });
        DB::table('register_entries')->whereNotNull('cleared_on')->update(['status' => 'resolved']);

        Schema::create('register_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->nullable()->index();
            $table->foreignId('register_entry_id')->index();
            // evidence | resolution | collection
            $table->string('action', 20);
            $table->date('date');
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('description')->nullable();
            $table->json('files')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('register_events');
        Schema::table('register_entries', fn (Blueprint $table) => $table->dropColumn(['record_type', 'parent_id', 'fiscal_year', 'audit_type', 'auditor', 'report_date', 'findings', 'recommendations', 'deadline', 'status', 'files']));
        Schema::dropIfExists('advance_settlements');
        DB::table('advances')->where('kind', 'given')->update(['kind' => 'advance']);
        DB::table('advances')->where('kind', 'deposit-held')->update(['kind' => 'deposit']);
        Schema::table('advances', fn (Blueprint $table) => $table->dropColumn(['party_id', 'due_date', 'reference', 'agreement_id', 'files']));
        Schema::table('minutes', fn (Blueprint $table) => $table->dropColumn(['opening', 'attendees', 'agenda', 'status', 'files', 'signed', 'approved_at', 'approved_by']));
    }
};
