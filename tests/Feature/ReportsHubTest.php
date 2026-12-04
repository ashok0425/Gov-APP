<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\OfficeRecord;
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

    /** The agreement report counts the bills linked to an agreement (pos.agreement_id), as the reference's contractReport. */
    public function test_agreement_report_counts_linked_bills(): void
    {
        InvoiceSetting::forget();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Agreements office', 'status' => 1]);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        $rows = Office::within($office, function () {
            $agreement = OfficeRecord::create(['module' => 'agreements', 'title' => 'Road works', 'date' => today(), 'amount' => 50000, 'status' => 'active']);
            $bill = Invoice::record('expense', ['kind' => 'purchase'], [['Gravel', 2, 6000]], 5000);
            $bill->update(['pos' => ['agreement_id' => $agreement->id, 'agreement_label' => 'Road works']]);

            return ReportTables::build('agreements', null, null)['rows'];
        });

        $this->assertCount(1, $rows);
        $this->assertSame([50000.0, 12000.0, 5000.0, 7000.0, 0.0], array_slice($rows[0], 6));
    }
}
