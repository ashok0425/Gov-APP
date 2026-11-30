<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\User;
use App\Support\Accounts\ReportTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The reports page of the Nepal Connect design: every card, and every table report opening. */
class ReportsHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_report_opens(): void
    {
        InvoiceSetting::forget();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Everything office', 'status' => 1]);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        Office::within($office, fn () => Invoice::record('income', [], [['Timber', 1, 4500]]));

        $this->get(route('accounts.reports.hub'))->assertOk()->assertSee('Balance Sheet')->assertSee('Member Report');
        foreach (array_keys(ReportTables::REPORTS) as $key) {
            $this->get(route('accounts.reports.table', [$key, 'period' => 'all']))->assertOk();
        }
        $this->get(route('accounts.reports.table', ['sales', 'period' => 'all']))->assertSee('4,500.00');
        $this->get(route('accounts.reports.table', 'nonsense'))->assertNotFound();
    }
}
