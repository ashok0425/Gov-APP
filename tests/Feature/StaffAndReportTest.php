<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LabourEntry;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use App\Models\Worker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Staff are paid by the day or by the (BS) month, as salary; the report
 * splits money out into expenses, purchases and salary, and filters it all.
 *
 * Today is 1 Nov 2026 = 15 Kartik 2083. Ashwin 2083 ran 17 Sep – 17 Oct
 * 2026 (31 days); Bhadra 2083 ran 17 Aug – 16 Sep (31 days).
 */
class StaffAndReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-01 10:00:00');
        InvoiceSetting::forget();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $office = Office::create(['name' => 'Forest Group']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_monthly_staff_are_owed_each_ended_bs_month_once(): void
    {
        // Started 1 Sep 2026: 16 of Bhadra's 31 days, then all of Ashwin. Kartik hasn't ended.
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Gita', 'pay_type' => 'monthly', 'rate' => 31000, 'joined_on' => '2026-09-01',
        ])->assertSessionHasNoErrors();
        $gita = Worker::firstOrFail();

        $months = $gita->unpaidMonths();
        $this->assertSame(['2083-05', '2083-06'], $months->pluck('key')->all());
        $this->assertSame([16000.0, 31000.0], $months->pluck('amount')->all());
        $this->assertSame(['days' => 47.0, 'amount' => 47000.0, 'months' => 2], Worker::unpaidTotals()[$gita->id]);

        // Kartik 2083 has 30 days: Rs 31,000 a month is about Rs 1,033.33 a day.
        $this->get(route('accounts.labour.workers'))->assertOk()->assertSee('2 months')->assertSee('47,000.00')->assertSee('≈ 1,033.33 /day', false);

        // Monthly staff are not on the attendance sheet.
        $this->get(route('accounts.labour.index'))->assertOk()->assertDontSee('name="marks['.$gita->id.']"', false);

        $this->post(route('accounts.labour.pay', $gita))->assertSessionHasNoErrors();

        $bill = Invoice::firstOrFail();
        $this->assertSame(['expense', 'salary', 47000.0, 47000.0], [$bill->type, $bill->kind, $bill->total, $bill->paid]);
        $this->assertSame(['2083-05', '2083-06'], LabourEntry::orderBy('bs_month')->pluck('bs_month')->all());

        // Paid months are never owed again.
        $this->assertTrue($gita->fresh()->unpaidMonths()->isEmpty());
        $this->post(route('accounts.labour.pay', $gita));
        $this->assertSame(1, Invoice::count());
    }

    public function test_daily_wages_are_salary_too(): void
    {
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'rate' => 800, 'minute_id' => \App\Models\Minute::create(['number' => 'D1', 'date' => today(), 'title' => 'Hire day workers'])->id]);
        $ram = Worker::firstOrFail();
        $this->assertSame('daily', $ram->pay_type);

        $this->post(route('accounts.labour.mark'), ['date' => '2026-11-01', 'marks' => [$ram->id => '1']]);
        $this->post(route('accounts.labour.pay', $ram))->assertSessionHasNoErrors();

        $this->assertSame('salary', Invoice::firstOrFail()->kind);
    }

    public function test_unpaid_leave_comes_off_a_monthly_salary_and_paid_leave_counts_against_the_allowance(): void
    {
        // From 1 Ashwin (17 Sep 2026); Ashwin has 31 days.
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Gita', 'pay_type' => 'monthly', 'rate' => 31000, 'joined_on' => '2026-09-17', 'leave_allowance' => 12, 'leave_period' => 'year',
        ])->assertSessionHasNoErrors();
        $gita = Worker::firstOrFail();

        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $gita->id, 'from_date' => '2026-09-20', 'to_date' => '2026-09-22', 'paid' => '0', 'reason' => 'Family'])
            ->assertSessionHasNoErrors();
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $gita->id, 'from_date' => '2026-10-01', 'to_date' => '2026-10-02', 'paid' => '1'])
            ->assertSessionHasNoErrors();
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $gita->id, 'from_date' => '2026-10-05', 'half_day' => '1', 'paid' => '1'])
            ->assertSessionHasNoErrors();

        // No overlapping leave.
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $gita->id, 'from_date' => '2026-09-22', 'to_date' => '2026-09-23', 'paid' => '1'])
            ->assertSessionHasErrors('from_date');

        $ashwin = $gita->unpaidMonths()->firstWhere('key', '2083-06');
        $this->assertSame([3.0, 28.0, 28000.0], [$ashwin->leave, (float) $ashwin->days, $ashwin->amount]);

        // The form starts on "Paid", so it can be saved as it opens.
        $this->assertMatchesRegularExpression('/name="paid" value="1"\s+checked/', $this->get(route('accounts.labour.leaves'))->getContent());

        $this->assertSame(2.5, $gita->paidLeaveThisYear());
        $this->assertSame(9.5, $gita->leaveLeft());
        $this->get(route('accounts.labour.leaves'))->assertOk()->assertSee('Family')->assertSee('9.5');
        $this->get(route('accounts.labour.workers'))->assertOk()->assertSee('Paid leave left: 9.5 of 12 a year');

        // Once the month is paid, its leave stays.
        $this->post(route('accounts.labour.pay', $gita));
        $leave = \App\Models\StaffLeave::where('paid', false)->firstOrFail();
        $this->delete(route('accounts.labour.leaves.destroy', $leave));
        $this->assertModelExists($leave);
    }

    public function test_the_weekly_day_off_is_never_leave_and_allowances_can_be_monthly(): void
    {
        // Off on Saturdays, 2 paid leave days a BS month.
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Sita', 'rate' => 700, 'minute_id' => \App\Models\Minute::create(['number' => 'D1', 'date' => today(), 'title' => 'Hire day workers'])->id, 'weekly_off' => 6, 'leave_allowance' => 2, 'leave_period' => 'month',
        ])->assertSessionHasNoErrors();
        $sita = Worker::firstOrFail();
        $this->assertSame([6, 'month'], [$sita->weekly_off, $sita->leave_period]);

        // Fri 30 Oct – Sun 1 Nov: Saturday doesn't count.
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $sita->id, 'from_date' => '2026-10-30', 'to_date' => '2026-11-01', 'paid' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2.0, \App\Models\StaffLeave::firstOrFail()->days);

        // Leave on the day off alone is refused.
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $sita->id, 'from_date' => '2026-11-07', 'paid' => '1'])
            ->assertSessionHasErrors('from_date');

        // Both days fall in Kartik: this month's allowance is used up.
        $this->assertSame(0.0, $sita->fresh()->leaveLeft());
        $this->get(route('accounts.labour.workers'))->assertOk()->assertSee('off on Saturday')->assertSee('Paid leave left: 0 of 2 a month');
        $this->get(route('accounts.labour.index'))->assertOk()->assertSee('title="Day off"', false);

        // Paid leave of a daily worker is owed for the 2 days, not 3.
        $this->assertSame(['days' => 2.0, 'amount' => 1400.0], Worker::unpaidTotals()[$sita->id]);
    }

    public function test_daily_staff_are_paid_for_paid_leave_and_are_not_marked_on_leave_days(): void
    {
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'rate' => 800, 'minute_id' => \App\Models\Minute::create(['number' => 'D1', 'date' => today(), 'title' => 'Hire day workers'])->id]);
        $ram = Worker::firstOrFail();

        $this->post(route('accounts.labour.mark'), ['date' => '2026-10-30', 'marks' => [$ram->id => '1']]);
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $ram->id, 'from_date' => '2026-10-31', 'to_date' => '2026-11-01', 'paid' => '1'])
            ->assertSessionHasNoErrors();

        // A day already marked can't be leave; a leave day isn't marked.
        $this->post(route('accounts.labour.leaves.store'), ['worker_id' => $ram->id, 'from_date' => '2026-10-30', 'paid' => '1'])
            ->assertSessionHasErrors('from_date');
        $this->post(route('accounts.labour.mark'), ['date' => '2026-11-01', 'marks' => [$ram->id => '1']]);
        $this->assertSame(1, \App\Models\Attendance::count());

        $this->get(route('accounts.labour.index'))->assertOk()->assertSee('On leave (paid)');
        $this->assertSame(['days' => 3.0, 'amount' => 2400.0], Worker::unpaidTotals()[$ram->id]);

        $this->post(route('accounts.labour.pay', $ram))->assertSessionHasNoErrors();
        $this->assertSame(2400.0, Invoice::firstOrFail()->total);
        $this->assertSame(0, \App\Models\StaffLeave::owed()->count());
        $this->assertArrayNotHasKey($ram->id, Worker::unpaidTotals()->all());
    }

    public function test_a_decision_added_from_the_popup_comes_back_as_json(): void
    {
        $this->postJson(route('accounts.minutes.store'), ['number' => '7', 'date' => '2026-11-01', 'title' => 'Buy seedlings'])
            ->assertCreated()
            ->assertJson(['label' => '7 — Buy seedlings (2083-07-15)']);

        $this->postJson(route('accounts.minutes.store'), ['number' => '', 'date' => '2026-11-01', 'title' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['number', 'title']);

        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense']))
            ->assertOk()->assertSee('data-minute-modal', false)->assertSee('id="minuteModal"', false);
    }

    public function test_the_report_splits_money_out_and_filters_everything(): void
    {
        $seeds = AccountCategory::create(['type' => 'expense', 'name' => 'Seedlings', 'status' => 1]);
        $sapling = AccountItem::create(['account_category_id' => $seeds->id, 'name' => 'Sal sapling', 'rate' => 20, 'status' => 1]);
        $nursery = Party::create(['type' => 'supplier', 'name' => 'Green Nursery', 'status' => 1]);

        Invoice::record('income', [], [['Timber', 1, 5000]]);
        Invoice::record('expense', [], [['Electricity', 1, 500]]);
        Invoice::record('expense', ['kind' => 'salary'], [['Salary', 1, 9000]]);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'expense', 'kind' => 'purchase', 'date' => '2026-11-01', 'party_id' => $nursery->id,
            'lines' => [
                ['account_item_id' => $sapling->id, 'description' => '', 'quantity' => 100, 'rate' => 20],
                ['description' => 'Transport', 'quantity' => 1, 'rate' => 300],
            ],
        ])->assertSessionHasNoErrors();

        $everything = $this->get(route('accounts.reports.index', ['period' => 'this_month']))->assertOk();
        $summary = $everything->viewData('summary');
        $this->assertSame(5000.0, $summary['income']);
        $this->assertSame(['expense' => 500.0, 'purchase' => 2300.0, 'salary' => 9000.0, 'asset' => 0.0], $summary['by_kind']);
        $this->assertSame(11800.0, $summary['expense']);
        $this->assertSame(4, $everything->viewData('entries')->count());
        $everything->assertSee('Staff salary')->assertSee('Green Nursery');

        // One kind only.
        $purchases = $this->get(route('accounts.reports.index', ['period' => 'this_month', 'show' => 'purchase']));
        $this->assertSame(0.0, $purchases->viewData('summary')['income']);
        $this->assertSame(2300.0, $purchases->viewData('summary')['expense']);
        $this->assertSame(1, $purchases->viewData('entries')->count());

        // A party.
        $this->assertSame(2300.0, $this->get(route('accounts.reports.index', ['period' => 'this_month', 'party' => $nursery->id]))->viewData('summary')['expense']);

        // An item counts only its own lines, not the transport on the same bill.
        $byItem = $this->get(route('accounts.reports.index', ['period' => 'this_month', 'item' => $sapling->id]));
        $this->assertSame(2000.0, $byItem->viewData('summary')['expense']);
        $this->assertSame(2000.0, $this->get(route('accounts.reports.index', ['period' => 'this_month', 'category' => $seeds->id]))->viewData('summary')['by_kind']['purchase']);

        $this->get(route('accounts.reports.export', ['period' => 'this_month', 'show' => 'salary']))->assertOk();
    }
}
