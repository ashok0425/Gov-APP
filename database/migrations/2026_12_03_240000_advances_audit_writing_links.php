<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advances & deposits, the audit register and document writing, as the
 * Nepal Connect reference keeps them:
 *
 *   vouchers         advance_id / advance_action / advance_settlement_id — the
 *                    money an advance was paid out or received with, refunded,
 *                    or settled against a bill (advance-post | refund |
 *                    expense-settlement). An advance's balance is read from
 *                    these posted vouchers only; bills handed in are a record.
 *   advances         history — the corrections made, each with its reason.
 *   register_entries the recovery decision (person/organisation code, decision
 *                    or letter number and date), a finding's reference, the
 *                    receivable invoice a recovery was booked as, and the
 *                    corrections made with their reasons.
 *   offices          the designed letterhead image and footer the super admin
 *                    sets for document writing.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('vouchers')) {
            Schema::table('vouchers', function (Blueprint $table) {
                if (! Schema::hasColumn('vouchers', 'advance_id')) {
                    $table->foreignId('advance_id')->nullable()->index();
                }
                if (! Schema::hasColumn('vouchers', 'advance_action')) {
                    $table->string('advance_action', 30)->nullable();
                }
                if (! Schema::hasColumn('vouchers', 'advance_settlement_id')) {
                    $table->foreignId('advance_settlement_id')->nullable();
                }
            });
        }

        if (Schema::hasTable('advances') && ! Schema::hasColumn('advances', 'history')) {
            Schema::table('advances', function (Blueprint $table) {
                $table->json('history')->nullable();
            });
        }

        if (Schema::hasTable('register_entries')) {
            Schema::table('register_entries', function (Blueprint $table) {
                foreach ([
                    'person_code' => fn () => $table->string('person_code', 100)->nullable(),
                    'decision_reference' => fn () => $table->string('decision_reference', 100)->nullable(),
                    'decision_date' => fn () => $table->date('decision_date')->nullable(),
                    'reference' => fn () => $table->string('reference', 100)->nullable(),
                    'invoice_id' => fn () => $table->foreignId('invoice_id')->nullable()->index(),
                    'history' => fn () => $table->json('history')->nullable(),
                ] as $column => $add) {
                    if (! Schema::hasColumn('register_entries', $column)) {
                        $add();
                    }
                }
            });
        }

        if (Schema::hasTable('offices')) {
            Schema::table('offices', function (Blueprint $table) {
                if (! Schema::hasColumn('offices', 'letterhead_image')) {
                    $table->string('letterhead_image')->nullable();
                }
                if (! Schema::hasColumn('offices', 'letterhead_footer')) {
                    $table->string('letterhead_footer', 500)->nullable();
                }
            });
        }
    }

    public function down()
    {
        foreach ([
            'vouchers' => ['advance_id', 'advance_action', 'advance_settlement_id'],
            'advances' => ['history'],
            'register_entries' => ['person_code', 'decision_reference', 'decision_date', 'reference', 'invoice_id', 'history'],
            'offices' => ['letterhead_image', 'letterhead_footer'],
        ] as $table => $columns) {
            $have = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if ($have) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($have));
            }
        }
    }
};
