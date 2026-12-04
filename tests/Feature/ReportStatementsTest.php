<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\ReportCashFlow;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * प्रतिवेदन (Reports) as in the Nepal Connect reference: the financial
 * statements (trial balance, income & expenditure, profit & loss, balance
 * sheet, cash flow by operating / investing / financing), the
 * classification setup that blocks print and CSV until the cash flow adds
 * up, and the table reports' filters and columns.
 */
class ReportStatementsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Report office', 'status' => 1]);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
    }

    /** Sale 4,500 (3,000 received), expense 1,000 paid, capital 20,000 and a 5,000 loan into cash. */
    protected function books()
    {
        return Office::within($this->office, function () {
            Invoice::record('income', [], [['Timber', 1, 4500]], 3000);
            Invoice::record('expense', ['kind' => 'expense'], [['Rent', 1, 1000]], 1000);
            $cash = LedgerAccount::systemAccount('cash');
            $capital = LedgerAccount::systemAccount('capital');
            $loan = LedgerAccount::create(['code' => '2201', 'name' => 'Bank loan', 'type' => 'liability', 'status' => true]);
            foreach ([[$capital, 20000, 'RV-1'], [$loan, 5000, 'RV-2']] as [$account, $amount, $number]) {
                $voucher = Voucher::create(['type' => 'receipt', 'number' => $number, 'date' => today(), 'narration' => 'In', 'amount' => $amount]);
                $voucher->entries()->createMany([
                    ['ledger_account_id' => $cash->id, 'debit' => $amount, 'credit' => 0],
                    ['ledger_account_id' => $account->id, 'debit' => 0, 'credit' => $amount],
                ]);
            }

            return $loan;
        });
    }

    public function test_statements_add_up_as_the_reference_draws_them(): void
    {
        $this->books();
        $ledger = Office::within($this->office, fn () => new Ledger);
        $to = today()->endOfDay();

        $ie = Office::within($this->office, fn () => $ledger->financialStatement('income-expenditure', null, $to, false));
        $this->assertSame(3500.0, $ie['net']);
        $this->assertSame(['Surplus / deficit', '', 3500.0], end($ie['rows']));

        $sheet = Office::within($this->office, fn () => $ledger->financialStatement('balance-sheet', null, $to, false));
        $this->assertSame(0.0, $sheet['difference']);
        $this->assertSame(28500.0, $sheet['total_assets']);
        $this->assertContains(['Capital / funds', 'Accumulated income/expenditure result', 3500.0], $sheet['rows']);

        $trial = Office::within($this->office, fn () => $ledger->financialStatement('trial', null, $to, false));
        $total = end($trial['rows']);
        $this->assertSame($total[5], $total[6]);
        $this->assertSame([], $trial['issues']);

        // The loan is neither operating nor financing until someone says so.
        $flow = Office::within($this->office, fn () => $ledger->financialStatement('cash-flow', null, $to, false));
        $this->assertSame(['operating' => 2000.0, 'investing' => 0.0, 'financing' => 20000.0, 'unclassified' => 5000.0], $flow['totals']);
        $this->assertSame(27000.0, $flow['closing']);
        $this->assertSame(0.0, $flow['difference']);
        $this->assertNotEmpty($flow['issues']);
    }

    public function test_classification_unblocks_the_cash_flow_and_splits_must_add_up(): void
    {
        $loan = $this->books();

        $this->get(route('accounts.reports.cash-flow'))->assertOk()
            ->assertSee('Configure account and cash-flow classifications')->assertSee('Accounting/classification requires review')
            ->assertSee('Classification pending')->assertViewHas('financial', fn ($f) => $f['blocked'] === true);

        $this->post(route('accounts.reports.classify'), ['accounts' => [$loan->id => ['group' => 'liability', 'flow' => 'financing', 'cash' => 0]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('financing', $loan->fresh()->cash_flow_class);
        $page = $this->get(route('accounts.reports.cash-flow'))->assertOk()->assertDontSee('Classification pending');
        $this->assertFalse($page->viewData('financial')['blocked']);

        // A cash account must be an asset.
        $this->post(route('accounts.reports.classify'), ['accounts' => [$loan->id => ['group' => 'liability', 'cash' => 1]]])
            ->assertSessionHasErrors('accounts');

        // One transaction split between operating and financing: the parts must make its net.
        $ref = Office::within($this->office, fn () => (new Ledger)->cashTransactions(null, today()->endOfDay())->firstWhere('net', 5000.0)['ref']);
        $this->post(route('accounts.reports.classify'), ['flows' => [$ref => ['category' => 'split', 'parts' => ['operating' => 1000, 'investing' => 0, 'financing' => 3000]]]])
            ->assertSessionHasErrors('flows');
        $this->post(route('accounts.reports.classify'), ['flows' => [$ref => ['category' => 'split', 'parts' => ['operating' => 1000, 'investing' => 0, 'financing' => 4000]]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Office::within($this->office, fn () => ReportCashFlow::count()));
        $flow = Office::within($this->office, fn () => (new Ledger)->financialStatement('cash-flow', null, today()->endOfDay(), false));
        $this->assertSame(3000.0, $flow['totals']['operating']);
        $this->assertSame(24000.0, $flow['totals']['financing']);
    }

    public function test_every_statement_opens_with_its_period_note(): void
    {
        $this->books();
        foreach (['trial-balance' => 'Opening Dr', 'income-expenditure' => 'Surplus / deficit', 'profit-loss' => 'Gross profit / loss', 'balance-sheet' => 'Balance Sheet is as of the end date', 'cash-flow' => 'Financing activities'] as $route => $text) {
            $this->get(route('accounts.reports.'.$route))->assertOk()->assertSee('Period: From opening')->assertSee($text)->assertSee('Choose period - Print');
        }
        $this->get(route('accounts.reports.hub'))->assertSee('reports\/income-expenditure', false)->assertSee('reports\/trial-balance', false);
    }

    public function test_table_reports_filter_by_period_and_show_the_reference_columns(): void
    {
        Office::within($this->office, function () {
            Invoice::record('income', [], [['Timber', 1, 4500]], 1000);
            Minute::create(['number' => 'D-1', 'date' => today(), 'title' => 'Board', 'status' => 'recorded',
                'agenda' => [['proposal' => 'Buy chairs', 'decision' => 'Approved'], ['proposal' => 'Fix roof', 'decision' => 'Later']]]);
        });

        // All periods by default, with the reference's filters.
        $this->get(route('accounts.reports.table', 'sales'))->assertOk()
            ->assertSee('Search records - Print')->assertSee('Number or name')->assertSee('Outstanding')->assertSee('Partial')
            ->assertSee('All periods')->assertSee('Clear filters')->assertSee('Print filtered')->assertSee('4,500.00')
            ->assertSee('data-due="3500"', false);

        // Dates the wrong way round.
        $this->get(route('accounts.reports.table', ['sales', 'period' => 'custom', 'from' => today()->toDateString(), 'to' => today()->subDays(3)->toDateString()]))
            ->assertOk()->assertSee('Invalid date range.')->assertDontSee('4,500.00');
        $this->get(route('accounts.reports.table', ['sales', 'period' => 'last_month']))->assertOk()->assertDontSee('4,500.00');

        // One row per agenda item, with proposal and decision.
        $meetings = $this->get(route('accounts.reports.table', 'meetings'))->assertOk()->assertSee('Proposal')->assertSee('Fix roof');
        $this->assertCount(2, $meetings->viewData('rows'));

        $this->get(route('accounts.reports.table', 'ledger'))->assertOk()->assertSee('Debit')->assertSee('Accounts receivable');
        $this->get(route('accounts.reports.table', 'cash'))->assertOk()->assertSee('Cash in hand');
        $this->get(route('accounts.reports.table', 'dues'))->assertOk()->assertSee('Total')->assertSee('shared ledger');
    }
}
