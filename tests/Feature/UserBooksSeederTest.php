<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Office;
use App\Models\Party;
use App\Models\StaffLeave;
use App\Models\User;
use App\Models\Worker;
use Carbon\Carbon;
use Database\Seeders\UserBooksSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** The sample books go to the one login's office, once, and nowhere else. */
class UserBooksSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function login($email, ?Office $office)
    {
        $user = new User;
        $user->forceFill([
            'name' => 'Ashok', 'email' => $email, 'phone' => '98'.random_int(10000000, 99999999),
            'password' => bcrypt('secret'), 'role' => 2, 'status' => 1, 'office_id' => $office?->id,
        ])->save();

        return $user;
    }

    /** Run on any day: a weekday, a Saturday (the day off), the 1st and last of a BS month. */
    public static function days(): array
    {
        return [['2026-11-02'], ['2026-11-07'], ['2026-10-18'], ['2026-11-16']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('days')]
    public function test_it_fills_that_office_once_and_leaves_others_alone($today): void
    {
        Carbon::setTestNow($today.' 10:00:00');

        $mine = Office::create(['name' => 'Ashok Store']);
        $other = Office::create(['name' => 'Someone else']);
        $this->login(UserBooksSeeder::EMAIL, $mine);

        $this->seed(UserBooksSeeder::class);
        Auth::logout();

        Office::within($mine, function () {
            // (Staff on a salary bill are payees too: STAFF-…)
            $this->assertSame(6, Party::where(fn ($q) => $q->whereNull('code')->orWhere('code', 'not like', 'STAFF-%'))->count());
            $this->assertSame(4, Invoice::ofType('income')->count());
            $this->assertSame(2, Invoice::ofType('expense')->ofKind('purchase')->count());
            $this->assertSame(3, Invoice::ofType('expense')->ofKind('expense')->count());
            $this->assertSame(2, Invoice::ofType('expense')->ofKind('salary')->count());
            $this->assertSame(3, Worker::count());
            $this->assertSame(3, StaffLeave::count());

            // Payrolls: last month's salary still owed; the helper's wages paid; the other helper not worked out yet.
            $owed = Worker::unpaidTotals();
            $manager = Worker::where('pay_type', 'monthly')->firstOrFail();
            $this->assertArrayHasKey($manager->id, $owed->all());
            $this->assertArrayNotHasKey(Worker::where('name', 'Ramesh Tamang')->value('id'), $owed->all());
            $this->assertSame(['paid'], \App\Models\Payroll::where('worker_id', Worker::where('name', 'Ramesh Tamang')->value('id'))->get()->pluck('state')->all());
            $this->assertGreaterThan(0, Worker::where('name', 'Kamal Magar')->firstOrFail()->attendances()->count());

            // Every bill adds up.
            Invoice::with('lines')->get()->each(fn ($invoice) => $this->assertEqualsWithDelta($invoice->subtotal, $invoice->lines->sum('amount'), 0.01));
        });

        Office::within($other, fn () => $this->assertSame(0, Invoice::count() + Party::count() + Worker::count()));

        // A second run adds nothing.
        $this->seed(UserBooksSeeder::class);
        Office::within($mine, fn () => $this->assertSame(11, Invoice::count()));
    }

    public function test_it_seeds_nothing_without_that_login_or_its_office(): void
    {
        $this->seed(UserBooksSeeder::class);
        $this->assertSame(0, Invoice::withoutGlobalScope('office')->count());

        $this->login(UserBooksSeeder::EMAIL, null);
        $this->seed(UserBooksSeeder::class);
        $this->assertSame(0, Invoice::withoutGlobalScope('office')->count());
    }
}
