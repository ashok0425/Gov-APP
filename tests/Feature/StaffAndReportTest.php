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
 * The report splits money out into expenses, purchases and salary, and
 * filters it all. (Staff pay itself — payrolls from attendance — is in
 * StaffPayrollTest.)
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
