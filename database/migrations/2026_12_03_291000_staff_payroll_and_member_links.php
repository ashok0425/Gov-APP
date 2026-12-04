<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff pay worked out from attendance (the Nepal Connect "तलब गणना"):
 *  - attendance is kept per person per day for monthly staff too, with its
 *    status (present, half day, absent, unpaid / paid leave), overtime hours
 *    and, for a correction, the reason; the payroll that covers the day;
 *  - payrolls: a period's pay worked out from that attendance, posted as an
 *    unpaid salary bill (paid later from Payables) and reversible;
 *  - staff events: the history shown on a staff member's card;
 *  - staff and members can point to a meeting decision and an agreement,
 *    with a reference note; staff records can carry up to five documents.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('attendances', 'status')) {
                    // present | half | absent | leave (unpaid) | paid-leave
                    $table->string('status', 12)->default('present')->after('days');
                }
                if (! Schema::hasColumn('attendances', 'overtime_hours')) {
                    $table->decimal('overtime_hours', 5, 2)->default(0)->after('status');
                }
                if (! Schema::hasColumn('attendances', 'note')) {
                    $table->string('note')->nullable()->after('work');
                }
                if (! Schema::hasColumn('attendances', 'reason')) {
                    // Why a day already recorded was corrected.
                    $table->string('reason')->nullable()->after('note');
                }
                if (! Schema::hasColumn('attendances', 'payroll_id')) {
                    $table->unsignedBigInteger('payroll_id')->nullable()->index()->after('labour_entry_id');
                }
                if (! Schema::hasColumn('attendances', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->unsignedBigInteger('updated_by')->nullable();
                }
            });
            // Days marked before: a full day is present, a half day half.
            DB::table('attendances')->where('days', '<', 1)->where('days', '>', 0)->update(['status' => 'half']);
        }

        if (Schema::hasTable('staff_leaves') && ! Schema::hasColumn('staff_leaves', 'payroll_id')) {
            Schema::table('staff_leaves', function (Blueprint $table) {
                $table->unsignedBigInteger('payroll_id')->nullable()->index()->after('labour_entry_id');
            });
        }

        if (! Schema::hasTable('payrolls')) {
            Schema::create('payrolls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->foreignId('worker_id')->index();
                $table->string('number', 30)->nullable();
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedSmallInteger('period_days');
                $table->unsignedSmallInteger('recorded_days')->default(0);
                $table->decimal('full_days', 6, 1)->default(0);
                $table->decimal('half_days', 6, 1)->default(0);
                $table->decimal('paid_leave', 6, 1)->default(0);
                $table->decimal('unpaid_days', 6, 1)->default(0);
                $table->decimal('credited_days', 6, 1)->default(0);
                $table->string('pay_type', 10);
                $table->decimal('base', 14, 2)->default(0);
                $table->decimal('earned', 14, 2)->default(0);
                $table->decimal('overtime_hours', 8, 2)->default(0);
                $table->decimal('overtime_rate', 14, 2)->default(0);
                $table->decimal('overtime_amount', 14, 2)->default(0);
                $table->decimal('allowance', 14, 2)->default(0);
                $table->decimal('deduction', 14, 2)->default(0);
                $table->decimal('gross', 14, 2)->default(0);
                $table->decimal('net', 14, 2)->default(0);
                $table->date('date');
                $table->date('due_date')->nullable();
                $table->text('description')->nullable();
                $table->string('fund')->nullable();
                $table->string('budget_program', 30)->nullable();
                $table->unsignedBigInteger('agreement_id')->nullable();
                $table->unsignedBigInteger('minute_id')->nullable();
                $table->string('ref_note')->nullable();
                // The salary bill (net, payable) and the journal for the deductions.
                $table->unsignedBigInteger('invoice_id')->nullable()->index();
                $table->unsignedBigInteger('voucher_id')->nullable();
                // approved | reversed
                $table->string('status', 12)->default('approved');
                $table->date('reversed_on')->nullable();
                $table->string('reversal_reason')->nullable();
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('staff_events')) {
            Schema::create('staff_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('office_id')->nullable()->index();
                $table->foreignId('worker_id')->index();
                $table->string('number', 20)->nullable();
                // created | update | attendance | attendance-update | payroll | reverse
                $table->string('action', 20);
                $table->date('date');
                $table->decimal('amount', 14, 2)->default(0);
                $table->string('reason')->nullable();
                $table->json('details')->nullable();
                $table->unsignedBigInteger('payroll_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('workers')) {
            Schema::table('workers', function (Blueprint $table) {
                if (! Schema::hasColumn('workers', 'agreement_id')) {
                    $table->unsignedBigInteger('agreement_id')->nullable();
                }
                if (! Schema::hasColumn('workers', 'ref_note')) {
                    $table->string('ref_note')->nullable();
                }
                if (! Schema::hasColumn('workers', 'files')) {
                    $table->json('files')->nullable();
                }
            });
        }

        if (Schema::hasTable('members')) {
            Schema::table('members', function (Blueprint $table) {
                if (! Schema::hasColumn('members', 'minute_id')) {
                    $table->unsignedBigInteger('minute_id')->nullable();
                }
                if (! Schema::hasColumn('members', 'agreement_id')) {
                    $table->unsignedBigInteger('agreement_id')->nullable();
                }
                if (! Schema::hasColumn('members', 'ref_note')) {
                    $table->string('ref_note')->nullable();
                }
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('staff_events');
        Schema::dropIfExists('payrolls');
        foreach (['attendances' => ['status', 'overtime_hours', 'note', 'reason', 'payroll_id', 'created_by', 'updated_by'], 'staff_leaves' => ['payroll_id'],
            'workers' => ['agreement_id', 'ref_note', 'files'], 'members' => ['minute_id', 'agreement_id', 'ref_note']] as $name => $columns) {
            if (Schema::hasTable($name)) {
                Schema::table($name, function (Blueprint $table) use ($name, $columns) {
                    foreach ($columns as $column) {
                        if (Schema::hasColumn($name, $column)) {
                            $table->dropColumn($column);
                        }
                    }
                });
            }
        }
    }
};
