<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use App\Models\Minute;
use App\Models\Office;
use App\Models\Payroll;
use App\Models\StaffEvent;
use App\Models\StaffLeave;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Worker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Staff pay worked out from attendance, as the Nepal Connect reference does
 * it (staffPayroll / payrollPreview): attendance per person per day with
 * its rules, a payroll for a period that leaves the net owed on a salary
 * bill (paid from Payables), reversal, approval requests, the staff view.
 *
 * Today is Sun 1 Nov 2026 (15 Kartik 2083).
 */
class StaffPayrollTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-01 10:00:00');
        InvoiceSetting::forget();

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Forest Group']);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function monthly(array $extra = []): Worker
    {
        $this->post(route('accounts.labour.workers.store'), $extra + [
            'name' => 'Gita', 'pay_type' => 'monthly', 'rate' => 30000, 'joined_on' => '2026-10-01',
        ])->assertSessionHasNoErrors();

        return Worker::latest('id')->firstOrFail();
    }

    protected function daily(): Worker
    {
        $minute = Minute::create(['number' => 'D1', 'date' => today(), 'title' => 'Hire day workers']);
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'rate' => 1000, 'joined_on' => '2026-10-01', 'minute_id' => $minute->id])->assertSessionHasNoErrors();

        return Worker::latest('id')->firstOrFail();
    }

    protected function attend(Worker $w, string $date, string $status = 'present', $hours = 0, array $extra = [])
    {
        return $this->post(route('accounts.labour.act', $w), ['action' => 'attendance', 'date' => $date, 'attendance' => $status, 'overtime_hours' => $hours] + $extra);
    }

    /** 1–30 Oct: present, but two half days, a paid and an unpaid leave, one absence; 2 h overtime once. */
    protected function october(Worker $w): void
    {
        $special = ['2026-10-05' => 'half', '2026-10-06' => 'half', '2026-10-10' => 'paid-leave', '2026-10-11' => 'leave', '2026-10-12' => 'absent'];
        for ($d = Carbon::parse('2026-10-01'); $d->lte(Carbon::parse('2026-10-30')); $d->addDay()) {
            $key = $d->toDateString();
            $this->attend($w, $key, $special[$key] ?? 'present', $key === '2026-10-02' ? 2 : 0)->assertSessionHasNoErrors();
        }
    }

    protected function payroll(Worker $w, array $extra = [])
    {
        return $this->post(route('accounts.labour.act', $w), $extra + [
            'action' => 'payroll', 'start_date' => '2026-10-01', 'end_date' => '2026-10-30', 'overtime_rate' => 150, 'allowance' => 500, 'deduction' => 200,
            'date' => '2026-11-01', 'due_date' => '2026-11-10', 'description' => 'Kartik salary',
        ]);
    }

    public function test_a_payroll_is_worked_out_from_attendance_and_left_owed_in_payables(): void
    {
        $gita = $this->monthly();
        $this->october($gita);

        // The live panel: 30 days; 25 full + 2 half + 1 paid leave = 27 credited.
        $preview = $this->postJson(route('accounts.labour.preview', $gita), ['start_date' => '2026-10-01', 'end_date' => '2026-10-30', 'overtime_rate' => 150, 'allowance' => 500, 'deduction' => 200])
            ->assertOk()->json();
        $this->assertSame([30, 30], [$preview['summary']['period_days'], $preview['summary']['recorded']]);
        $c = $preview['calc'];
        $this->assertEquals([25, 2, 1, 2, 27], [$c['full_days'], $c['half_days'], $c['paid_leave'], $c['unpaid_days'], $c['credited_days']]);
        // 30,000 ÷ 30 × 27 = 27,000; overtime 2 × 150; + 500 allowance; − 200.
        $this->assertEquals([27000, 300, 27800, 27600], [$c['earned'], $c['overtime_amount'], $c['gross'], $c['net']]);

        $this->payroll($gita)->assertSessionHasNoErrors();

        $payroll = Payroll::firstOrFail();
        $this->assertSame(['PAY-0001', 'approved', 27800.0, 200.0, 27600.0], [$payroll->number, $payroll->state, $payroll->gross, $payroll->deduction, $payroll->net]);
        // An unpaid salary bill for the net, to the staff member as payee, with its due date.
        $bill = $payroll->invoice;
        $this->assertSame(['expense', 'salary', 27800.0, 200.0, 27600.0, 0.0], [$bill->type, $bill->kind, $bill->subtotal, $bill->discount, $bill->total, $bill->paid]);
        $this->assertSame(['Gita', 'STAFF-'.$gita->id, '2026-11-10'], [$bill->party->name, $bill->party->code, $bill->due_date->toDateString()]);
        // The deductions go to a liability by a journal, so salary expense is the gross.
        $voucher = Voucher::with('entries.account')->findOrFail($payroll->voucher_id);
        $this->assertSame([200.0, 200.0], [$voucher->entries->sum('debit'), $voucher->entries->sum('credit')]);
        $this->assertSame('salary', $voucher->entries->firstWhere('debit', 200.0)->account->system);
        $this->assertSame('liability', $voucher->entries->firstWhere('credit', 200.0)->account->type);
        $this->assertSame(30, Attendance::where('payroll_id', $payroll->id)->count());
        $this->assertSame(27600.0, Worker::unpaidTotals()[$gita->id]['amount']);

        // Paid from Receivables / Payables, like any bill.
        $this->get(route('accounts.receivables.index', ['side' => 'payable']))->assertOk()->assertSee($bill->number);
        $this->post(route('accounts.receivables.store'), ['side' => 'payable', 'invoice_id' => $bill->id, 'date' => '2026-11-01', 'amount' => 10000, 'method' => 'cash'])
            ->assertSessionHasNoErrors();
        $this->assertSame('part-paid', $payroll->fresh()->state);

        // The same period cannot be worked out again; its days cannot change.
        $this->payroll($gita)->assertSessionHasErrors('payroll');
        $this->assertSame('part-paid', $this->postJson(route('accounts.labour.preview', $gita), ['start_date' => '2026-10-15', 'end_date' => '2026-10-31'])->json('existing.status'));
        $this->post(route('accounts.labour.act', $gita), ['action' => 'attendance-update', 'date' => '2026-10-12', 'attendance' => 'present', 'reason' => 'Was here'])
            ->assertSessionHasErrors('attendance');
        // And a payroll with money paid on it is not reversed.
        $this->post(route('accounts.labour.act', $gita), ['action' => 'reverse', 'payroll_id' => $payroll->id, 'date' => '2026-11-01', 'reason' => 'Wrong'])
            ->assertSessionHasErrors('payroll_id');

        // The old pay button now sends people to Payables.
        $this->post(route('accounts.labour.pay', $gita))->assertSessionHas('alert-type', 'warning');
        $this->assertSame(1, Invoice::count());

        $this->get(route('accounts.labour.index'))->assertOk()->assertSee('PAY-0001')->assertSee('id="staffPayrollPreview"', false);
    }

    public function test_payroll_is_refused_when_it_cannot_be_worked_out(): void
    {
        $gita = $this->monthly();
        $ask = fn (array $extra) => $this->payroll($gita, $extra);

        // No attendance at all; then monthly staff need every day of the period.
        $ask([])->assertSessionHasErrors(['payroll' => 'छानिएको अवधिमा यस कर्मचारीको हाजिरी भेटिएन। हाजिरी राख्नुहोस् वा अवधि जाँच्नुहोस्। / No attendance found for this employee and period. Record attendance or check the dates.']);
        $this->attend($gita, '2026-10-01');
        $ask([])->assertSessionHasErrors(['payroll' => 'छानिएको अवधिका सबै दिनको हाजिरी पूरा छैन। छुटेको दिनको हाजिरी वा बिदा राख्नुहोस्। / Attendance is incomplete for this period. Record missing attendance or leave.']);
        $this->assertTrue($this->postJson(route('accounts.labour.preview', $gita), ['start_date' => '2026-10-01', 'end_date' => '2026-10-30'])->json('needsAttendance'));

        // A period over 62 days; a description is required.
        $ask(['start_date' => '2026-08-01'])->assertSessionHasErrors('payroll');
        $ask(['description' => ''])->assertSessionHasErrors('description');

        // Overtime without an hourly rate; nothing left after deductions.
        $this->attend($gita, '2026-10-02', 'present', 1.5);
        $one = ['start_date' => '2026-10-01', 'end_date' => '2026-10-02'];
        $ask($one + ['overtime_rate' => 0])->assertSessionHasErrors(['payroll' => 'ओभरटाइमको प्रतिघण्टा दर राख्नुहोस्। / Enter the overtime hourly rate.']);
        $ask($one + ['deduction' => 99999])->assertSessionHasErrors(['payroll' => 'कट्टीपछि तलब शून्यभन्दा बढी हुनुपर्छ। / Net pay must be positive.']);
        $ask($one)->assertSessionHasNoErrors();
        // 30,000 ÷ 2 days × 2 credited (a two-day period), + 1.5 h × 150 + 500 − 200.
        $this->assertSame(30525.0, Payroll::firstOrFail()->net);
        $this->assertSame(0, Payroll::where('status', '!=', 'approved')->count());
    }

    public function test_attendance_follows_the_reference_rules(): void
    {
        $gita = $this->monthly();

        $this->attend($gita, '2026-09-30')->assertSessionHasErrors(['attendance' => 'हाजिरी मिति कर्मचारी दर्ताभन्दा अगाडि छ। / Attendance precedes registration.']);
        $this->attend($gita, '2026-11-02')->assertSessionHasErrors('attendance');
        $this->attend($gita, '2026-10-20', 'absent', 2)->assertSessionHasErrors(['attendance' => 'उपस्थित वा आधा दिनमा मात्र ओभरटाइम राख्नुहोस्। / Overtime requires attendance.']);
        $this->attend($gita, '2026-10-20', 'present', 25)->assertSessionHasErrors('overtime_hours');
        $this->attend($gita, '2026-10-20', 'present', 1.255)->assertSessionHasErrors('attendance');
        $this->attend($gita, '2026-10-20', 'half', 1.25)->assertSessionHasNoErrors();

        // A day is recorded once; changing it is a correction, with a reason.
        $this->attend($gita, '2026-10-20')->assertSessionHasErrors(['attendance' => 'यस दिनको हाजिरी छ। सच्याउने विकल्प प्रयोग गर्नुहोस्। / Attendance exists; use Correct attendance.']);
        $fix = ['action' => 'attendance-update', 'date' => '2026-10-20', 'attendance' => 'present', 'overtime_hours' => 0];
        $this->post(route('accounts.labour.act', $gita), $fix)->assertSessionHasErrors('reason');
        $this->post(route('accounts.labour.act', $gita), ['date' => '2026-10-21', 'reason' => 'x'] + $fix)->assertSessionHasErrors('attendance');
        $this->post(route('accounts.labour.act', $gita), $fix + ['reason' => 'Stayed all day'])->assertSessionHasNoErrors();

        $day = Attendance::firstOrFail();
        $this->assertSame(['present', 0.0, 1.0, 'Stayed all day'], [$day->status, $day->overtime_hours, $day->days, $day->reason]);
        $this->assertSame(['created', 'attendance', 'attendance-update'], StaffEvent::orderBy('id')->pluck('action')->all());
        $this->assertSame('OEV-0003', StaffEvent::latest('id')->value('number'));

        // The day sheet marks everyone at once (monthly staff too) and leaves recorded days alone.
        $this->post(route('accounts.labour.mark'), ['date' => '2026-10-21', 'marks' => [$gita->id => 'paid-leave']])->assertSessionHasNoErrors();
        $this->post(route('accounts.labour.mark'), ['date' => '2026-10-21', 'marks' => [$gita->id => 'absent']])->assertSessionHas('alert-type', 'warning');
        $this->assertSame('paid-leave', Attendance::whereDate('date', '2026-10-21')->value('status'));
        $this->get(route('accounts.labour.index', ['date' => '2026-10-22']))->assertOk()->assertSee('name="marks['.$gita->id.']"', false);
    }

    public function test_a_payroll_can_be_reversed_until_it_is_paid(): void
    {
        $gita = $this->monthly();
        $this->october($gita);
        $this->payroll($gita)->assertSessionHasNoErrors();
        $payroll = Payroll::firstOrFail();
        $bill = $payroll->invoice;

        $this->post(route('accounts.labour.act', $gita), ['action' => 'reverse', 'payroll_id' => $payroll->id, 'date' => '2026-11-01'])->assertSessionHasErrors('reason');
        $this->post(route('accounts.labour.act', $gita), ['action' => 'reverse', 'payroll_id' => $payroll->id, 'date' => '2026-11-01', 'reason' => 'Wrong allowance'])
            ->assertSessionHasNoErrors();

        $payroll->refresh();
        $this->assertSame(['reversed', 'Wrong allowance'], [$payroll->state, $payroll->reversal_reason]);
        // The record stays; the bill is cancelled, the journal reversed, the days freed.
        $this->assertSoftDeleted($bill);
        $this->assertSame('reversed', Voucher::findOrFail($payroll->voucher_id)->status);
        $this->assertSame(0, Attendance::whereNotNull('payroll_id')->count());
        $this->assertArrayNotHasKey($gita->id, Worker::unpaidTotals()->all());
        $this->assertSame('reverse', StaffEvent::latest('id')->value('action'));

        // The days can be corrected again, and the period worked out afresh.
        $this->post(route('accounts.labour.act', $gita), ['action' => 'attendance-update', 'date' => '2026-10-12', 'attendance' => 'present', 'reason' => 'Was here'])
            ->assertSessionHasNoErrors();
        $this->payroll($gita, ['allowance' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['PAY-0002', 28100.0], [Payroll::latest('id')->value('number'), (float) Payroll::latest('id')->value('net')]);
    }

    public function test_daily_staff_are_paid_their_rate_for_credited_days_and_leave_on_the_register_counts(): void
    {
        $ram = $this->daily();
        $this->attend($ram, '2026-10-01')->assertSessionHasNoErrors();
        $this->attend($ram, '2026-10-02', 'half')->assertSessionHasNoErrors();
        $this->attend($ram, '2026-10-03', 'paid-leave')->assertSessionHasNoErrors();
        // Leave on the older register still counts: two paid days.
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $ram->id, 'from_date' => '2026-10-04', 'to_date' => '2026-10-05', 'paid' => '1'])->assertSessionHasNoErrors();
        // A day on leave is not marked as well.
        $this->attend($ram, '2026-10-04')->assertSessionHasErrors('attendance');

        // Daily staff need not have every day: 1 + ½ + 1 + 2 = 4.5 days × 1,000.
        $this->payroll($ram, ['end_date' => '2026-10-10', 'allowance' => 0, 'deduction' => 0, 'overtime_rate' => 0])->assertSessionHasNoErrors();
        $p = Payroll::firstOrFail();
        $this->assertSame([4.5, 4500.0, 'daily'], [$p->credited_days, $p->net, $p->pay_type]);
        $this->assertSame(1, StaffLeave::where('payroll_id', $p->id)->count());
        $this->assertNull($p->voucher_id);
    }

    public function test_monthly_staff_are_paid_their_weekly_day_off(): void
    {
        // Off on Saturdays: 3 Oct is a Saturday.
        $gita = $this->monthly(['weekly_off' => 6]);
        foreach (['2026-10-01', '2026-10-02', '2026-10-04'] as $day) {
            $this->attend($gita, $day)->assertSessionHasNoErrors();
        }
        $this->payroll($gita, ['end_date' => '2026-10-04', 'allowance' => 0, 'deduction' => 0])->assertSessionHasNoErrors();
        $this->assertSame([4.0, 30000.0], [Payroll::firstOrFail()->credited_days, Payroll::firstOrFail()->net]);
    }

    public function test_days_paid_on_an_older_salary_bill_are_not_paid_again(): void
    {
        $ram = $this->daily();
        $this->attend($ram, '2026-10-01');
        $bill = Invoice::record('expense', ['kind' => 'salary'], [['Wages', 1, 1000]], 1000);
        $entry = LabourEntry::create(['worker_id' => $ram->id, 'date' => today(), 'worker' => 'Ram', 'work' => 'Wages', 'rate' => 1000, 'days' => 1, 'amount' => 1000, 'invoice_id' => $bill->id]);
        Attendance::query()->update(['labour_entry_id' => $entry->id]);

        $this->payroll($ram, ['end_date' => '2026-10-01', 'allowance' => 0, 'deduction' => 0])->assertSessionHasErrors('payroll');
    }

    public function test_without_approval_rights_a_payroll_waits_as_an_approval_request(): void
    {
        $gita = $this->monthly();
        $this->october($gita);

        // A clerk who may record and ask, not approve.
        $this->post(route('offices.users.store', $this->office), [
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => 'secret123', 'permissions' => ['labour:view', 'labour:create'],
        ])->assertSessionHasNoErrors();
        $clerk = User::where('email', 'clerk@example.com')->firstOrFail();
        $this->flushSession();
        $this->actingAs($clerk)->withSession(['office_id' => $this->office->id]);

        $this->payroll($gita)->assertSessionHasNoErrors()->assertSessionHas('alert-type', 'info');
        $this->assertSame(0, Payroll::count());
        $request = ApprovalRequest::firstOrFail();
        $this->assertSame(['APR-00001', 'labour', 'payroll', 'pending'], [$request->number, $request->module, $request->action, $request->status]);
        // The panel shows the period is waiting; asking again is refused.
        $this->assertSame('pending', $this->postJson(route('accounts.labour.preview', $gita), ['start_date' => '2026-10-01', 'end_date' => '2026-10-30'])->json('existing.status'));
        $this->payroll($gita)->assertSessionHasErrors('payroll');

        // Approved by someone who may: then it posts.
        $this->flushSession();
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'Checked'])->assertSessionHasNoErrors();
        $this->assertSame(27600.0, Payroll::firstOrFail()->net);
    }

    public function test_the_staff_view_has_history_attendance_and_payslips(): void
    {
        $gita = $this->monthly();
        $this->october($gita);
        $this->payroll($gita)->assertSessionHasNoErrors();

        $view = $this->getJson(route('accounts.labour.workers.show', $gita))->assertOk()->json();
        $this->assertSame('STF-'.str_pad($gita->id, 4, '0', STR_PAD_LEFT), $view['code']);
        $this->assertCount(30, $view['attendance']);
        $this->assertSame('payroll', $view['events'][0]['action']);
        $slip = $view['payrolls'][0];
        $this->assertEquals([27000, 300, 500, 27800, 200, 27600, 0, 27600], [$slip['earned'], $slip['overtime'], $slip['allowance'], $slip['gross'], $slip['deduction'], $slip['net'], $slip['paid'], $slip['outstanding']]);

        // The old sub-pages are part of the one page now.
        foreach (['accounts.labour.workers', 'accounts.labour.leaves', 'accounts.labour.payroll'] as $route) {
            $this->get(route($route))->assertRedirect(route('accounts.labour.index', ['open' => 'records']));
        }
        $this->get(route('accounts.labour.voucher', ['status' => 'due']))->assertOk()->assertSee('PAY-0001')->assertSee('27,600.00');
    }

    public function test_staff_records_keep_documents_and_links(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $minute = Minute::create(['number' => 'M9', 'date' => today(), 'title' => 'Hire a guard']);
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Hari', 'pay_type' => 'monthly', 'rate' => 18000, 'joined_on' => '2026-11-01', 'minute_id' => $minute->id, 'ref_note' => 'Letter 12',
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $hari = Worker::firstOrFail();
        $this->assertSame([$minute->id, 'Letter 12', 'cv.pdf'], [$hari->minute_id, $hari->ref_note, $hari->files[0]['name']]);

        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Too many', 'pay_type' => 'monthly', 'rate' => 1,
            'files' => array_map(fn ($i) => \Illuminate\Http\UploadedFile::fake()->create("f{$i}.pdf", 10, 'application/pdf'), range(1, 6)),
        ])->assertSessionHasErrors('files');
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Too big', 'pay_type' => 'monthly', 'rate' => 1,
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf')],
        ])->assertSessionHasErrors('files.0');
    }
}
