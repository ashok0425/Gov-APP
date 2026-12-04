<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Nepal Connect reference keeps around the annual budget and assets:
 *
 *   budget_revisions   स्वीकृत बजेट संशोधन / रकमान्तर — an approved budget's
 *                      program changed by a signed meeting decision (transfer,
 *                      increase, decrease), with the figures before and after
 *   budgets.plans      कार्ययोजना — one work plan per program of an approved
 *                      budget, kept with it as the reference keeps planData
 *   budgets / assets   "आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्" — the decision,
 *                      the agreement and a note behind the budget or the asset
 *   asset_events.fund  "कोष — आवश्यक भए": the fund an acquisition,
 *                      depreciation or supplies issue is charged to
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('budget_revisions')) {
            Schema::create('budget_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->foreignId('budget_id')->index();
                // transfer | increase | decrease
                $table->string('kind', 20);
                // Program indexes into budgets.programs; the source only for a transfer.
                $table->unsignedInteger('source_program')->nullable();
                $table->unsignedInteger('target_program');
                $table->decimal('amount', 14, 2);
                $table->date('date');
                $table->foreignId('minute_id')->nullable();
                $table->string('funding_source')->nullable();
                $table->text('reason');
                // {incomes, sectors, programs} as they were and as they became.
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->foreignId('created_by')->nullable();
                $table->timestamps();
            });
        }

        foreach (['budgets', 'assets'] as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($name) {
                if ($name === 'budgets' && ! Schema::hasColumn('budgets', 'plans')) {
                    // {program index: {estimate, reason, location, responsible, minute_id, agreement_id, start, end, progress, percent, target}}
                    $table->json('plans')->nullable();
                }
                if (! Schema::hasColumn($name, 'ref_minute_id')) {
                    $table->foreignId('ref_minute_id')->nullable();
                }
                if (! Schema::hasColumn($name, 'ref_agreement_id')) {
                    $table->foreignId('ref_agreement_id')->nullable();
                }
                if (! Schema::hasColumn($name, 'ref_note')) {
                    $table->string('ref_note', 500)->nullable();
                }
            });
        }

        if (Schema::hasTable('asset_events') && ! Schema::hasColumn('asset_events', 'fund')) {
            Schema::table('asset_events', function (Blueprint $table) {
                $table->string('fund', 100)->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('budget_revisions');
        foreach (['budgets', 'assets'] as $name) {
            if (Schema::hasTable($name)) {
                Schema::table($name, function (Blueprint $table) use ($name) {
                    $table->dropColumn(array_merge($name === 'budgets' ? ['plans'] : [], ['ref_minute_id', 'ref_agreement_id', 'ref_note']));
                });
            }
        }
        if (Schema::hasTable('asset_events') && Schema::hasColumn('asset_events', 'fund')) {
            Schema::table('asset_events', function (Blueprint $table) {
                $table->dropColumn('fund');
            });
        }
    }
};
