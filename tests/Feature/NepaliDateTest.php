<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\User;
use App\Models\Worker;
use App\Support\Accounts\Period;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dates are kept in AD and shown and picked in Bikram Sambat. 1 Nov 2026 is
 * Sunday 15 Kartik 2083; Kartik 2083 runs 18 Oct – 16 Nov 2026.
 */
class NepaliDateTest extends TestCase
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

    public function test_dates_show_in_bs(): void
    {
        $this->assertSame('2083-07-15', bs_date('2026-11-01'));
        $this->assertSame('Sun, 15 Kartik 2083', bs_date('2026-11-01', 'D, j F Y'));
        $this->assertSame('2083-07-15 14:05', bs_datetime('2026-11-01 14:05:00'));
        $this->assertSame('', bs_date(null));

        app()->setLocale('ne');
        $this->assertSame('आइतबार, १५ कात्तिक २०८३', bs_date('2026-11-01', 'l, j F Y'));
        $this->assertSame('2083-07-15', bs_date('2026-11-01'), 'numeric dates keep Latin digits');
    }

    public function test_bs_months_and_years(): void
    {
        $this->assertSame('2026-10-18', Bs::startOfMonth('2026-11-01')->toDateString());
        $this->assertSame('2026-11-16', Bs::endOfMonth('2026-11-01')->toDateString());
        $this->assertSame('2026-09-17', Bs::addMonths('2026-11-01', -1)->toDateString());
        $this->assertSame('2026-04-14', Bs::startOfYear('2026-11-01')->toDateString());
        $this->assertSame('2027-04-13', Bs::endOfYear('2026-11-01')->toDateString());
        $this->assertSame([2083, 7, 15], Bs::parts('2026-11-01'));
        $this->assertSame('2026-11-01', Bs::toAd(2083, 7, 15)->toDateString());
    }

    public function test_period_presets_follow_the_bs_calendar(): void
    {
        $month = Period::make('this_month');
        $this->assertSame(['2026-10-18', '2026-11-16'], [$month->from->toDateString(), $month->to->toDateString()]);

        $last = Period::make('last_month');
        $this->assertSame(['2026-09-17', '2026-10-17'], [$last->from->toDateString(), $last->to->toDateString()]);

        $year = Period::make('this_year');
        $this->assertSame(['2026-04-14', '2027-04-13'], [$year->from->toDateString(), $year->to->toDateString()]);

        // Weeks run Sunday to Saturday; 1 Nov 2026 is a Sunday.
        $week = Period::make('this_week');
        $this->assertSame(['2026-11-01', '2026-11-07'], [$week->from->toDateString(), $week->to->toDateString()]);

        $this->assertSame('2083-07-01 – 2083-07-15', Period::make('custom', '2026-10-18', '2026-11-01')->label());
    }

    public function test_monthly_buckets_are_bs_months(): void
    {
        $buckets = Period::make('custom', '2026-09-20', '2026-11-01')
            ->buckets('monthly', today(), today());

        $this->assertSame(['2083-06' => 'Aswin 2083', '2083-07' => 'Kartik 2083'], $buckets);
        $this->assertSame('2083-07', Period::bucketKey('2026-10-18', 'monthly'));
        $this->assertSame('2083-06', Period::bucketKey('2026-10-17', 'monthly'));
    }

    public function test_forms_pick_bs_and_post_ad(): void
    {
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense']))
            ->assertOk()
            ->assertSee('data-bs-date', false)
            ->assertSee('value="2083-07-15"', false)   // what people see
            ->assertSee('name="date" value="2026-11-01"', false); // what the form posts
    }

    public function test_attendance_sheet_is_a_bs_month(): void
    {
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'rate' => 800, 'joined_on' => '2026-10-01', 'minute_id' => \App\Models\Minute::create(['number' => 'D1', 'date' => today(), 'title' => 'Hire day workers'])->id]);
        $ram = Worker::firstOrFail();

        // 1 Kartik (18 Oct), today (15 Kartik), and 30 Kartik (16 Nov), the last day.
        Carbon::setTestNow('2026-11-16 10:00:00');
        foreach (['2026-10-18', '2026-11-01', '2026-11-16'] as $date) {
            $this->post(route('accounts.labour.mark'), ['date' => $date, 'marks' => [$ram->id => '1']])
                ->assertSessionHasNoErrors();
        }

        $response = $this->get(route('accounts.labour.index'))->assertOk()->assertSee('Kartik 2083');
        $this->assertSame(30, $response->viewData('daysInMonth'));
        $this->assertSame([1, 15, 30], $response->viewData('sheet')->get($ram->id)->keys()->sort()->values()->all());
    }
}
