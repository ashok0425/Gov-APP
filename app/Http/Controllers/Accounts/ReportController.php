<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\Party;
use App\Support\Accounts\Period;
use App\Support\Accounts\Report;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;

/**
 * Income against expense for a period, row by day, week or month, and
 * broken down by category — on screen and as an Excel workbook. Money out
 * shows as expenses, purchases and staff salary; every figure follows the
 * filters (what to show, party, category, item).
 */
class ReportController extends Controller
{
    use GuardsAccounts;

    public const GROUPS = ['daily', 'weekly', 'monthly'];

    /** Entries listed on screen; the Excel file has them all. */
    public const ENTRY_LIMIT = 200;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'reports';
            $this->needs('reports');

            return $next($request);
        });
    }

    /** Every report, one card each, grouped as the Nepal Connect design groups them. */
    public function hub()
    {
        $this->allow('view');

        return view('accounts.reports.hub', ['tables' => \App\Support\Accounts\ReportTables::available(auth()->user())]);
    }

    /** One of the table reports, between two dates, to read, print or export. */
    public function table(Request $request, $key)
    {
        $this->allow('view');
        $report = \App\Support\Accounts\ReportTables::available(auth()->user())->get($key);
        abort_unless($report, 404);

        $period = Period::fromRequest($request, 'this_year');
        $data = \App\Support\Accounts\ReportTables::build($key, $period->from, $period->to);

        return view('accounts.reports.table', [
            'key' => $key, 'report' => $report, 'period' => $period,
            'heads' => $data['heads'], 'money' => $data['money'], 'rows' => collect($data['rows'])->values(), 'note' => $data['note'],
        ]);
    }

    /** Net sales − cost of goods = gross profit; − running costs = net profit. */
    public function profitLoss(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_month');

        return view('accounts.reports.profit-loss', [
            'period' => $period,
            'pl' => (new \App\Support\Accounts\Ledger)->profitLoss($period),
        ]);
    }

    /** What the business owns against what it owes and its owners' stake. */
    public function balanceSheet(Request $request)
    {
        $this->allow('view');

        $asOf = $request->filled('date') ? \Carbon\Carbon::parse($request->query('date'))->endOfDay() : today()->endOfDay();

        return view('accounts.reports.balance-sheet', [
            'asOf' => $asOf,
            'sheet' => (new \App\Support\Accounts\Ledger)->balanceSheet($asOf),
        ]);
    }

    /** Cash, bank and QR: received and paid out, by where it came from. */
    public function cashFlow(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request, 'this_month');

        return view('accounts.reports.cash-flow', [
            'period' => $period,
            'flow' => (new \App\Support\Accounts\Ledger)->cashFlow($period),
        ]);
    }

    /** Stock on hand, its cost value, and what is low. */
    public function stock()
    {
        $this->allow('view');

        $costs = (new \App\Support\Accounts\Ledger)->averageCosts();
        $products = \App\Models\StockProduct::with('items.category')->orderBy('name')->get();

        return view('accounts.reports.stock', [
            'products' => $products,
            'costs' => $costs,
            'value' => $products->sum(fn ($p) => max(0, $p->quantity) * ($costs[$p->id] ?? 0)),
        ]);
    }

    /** Goods on hand that have expired or will soon. */
    public function expiry(Request $request)
    {
        $this->allow('view');

        $days = max(1, min(365, (int) $request->query('days', 60)));

        return view('accounts.reports.expiry', [
            'days' => $days,
            'batches' => \App\Support\Accounts\Stock::expiring($days),
        ]);
    }

    public function index(Request $request)
    {
        $this->allow('view');

        [$period, $groupBy, $report] = $this->build($request);

        // The entries behind the figures; a long period shows the latest ones.
        $entries = $report->entries()->reorder()->orderByDesc('date')->orderByDesc('id')->limit(self::ENTRY_LIMIT + 1)->get();

        return view('accounts.reports.index', [
            'period' => $period,
            'groupBy' => $groupBy,
            'filters' => $report->filters,
            'entries' => $entries->take(self::ENTRY_LIMIT),
            'moreEntries' => $entries->count() > self::ENTRY_LIMIT,
            'parties' => Party::orderBy('type')->orderBy('name')->get(['id', 'type', 'name']),
            'categories' => AccountCategory::orderBy('type')->orderBy('name')->get(['id', 'type', 'name']),
            'items' => AccountItem::with('category:id,type')->orderBy('name')->get(['id', 'account_category_id', 'name']),
            'summary' => $report->summary(),
            'timeline' => $report->timeline($groupBy),
            'incomeCategories' => $report->byCategory('income'),
            'expenseCategories' => $report->byCategory('expense'),
            'topIncomeItems' => $report->byItem('income', 8),
            'topExpenseItems' => $report->byItem('expense', 8),
        ]);
    }

    public function export(Request $request)
    {
        $this->allow('view');

        [$period, $groupBy, $report] = $this->build($request);
        $summary = $report->summary();
        $timeline = $report->timeline($groupBy);

        $xlsx = new SimpleXlsx;

        $xlsx->sheet(__('Summary'), [__('Measure'), __('Amount')], [
            [__('Period'), $period->label()],
            [__('Sales (invoiced)'), $summary['income']],
            [__('Expense (billed)'), $summary['expense']],
            ['  '.__('Expenses'), $summary['by_kind']['expense']],
            ['  '.__('Purchases'), $summary['by_kind']['purchase']],
            ['  '.__('Staff salary'), $summary['by_kind']['salary']],
            ['  '.__('Asset purchases'), $summary['by_kind']['asset']],
            [__('Net profit / loss'), $summary['net']],
            [__('Received'), $summary['received']],
            [__('Paid out'), $summary['paid_out']],
            [__('Net cash flow'), $summary['cash_flow']],
        ]);

        $columns = ['income', 'out_expense', 'out_purchase', 'out_salary', 'expense', 'net', 'received', 'paid_out'];
        $xlsx->sheet(__(ucfirst($groupBy)),
            [__('Period'), __('Sales'), __('Expenses'), __('Purchases'), __('Staff salary'), __('Total out'), __('Net'), __('Received'), __('Paid out')],
            $timeline->map(fn ($row) => array_merge([$row['label']], array_map(fn ($column) => $row[$column], $columns)))->values(),
            array_merge([__('Total')], array_map(fn ($column) => $timeline->sum($column), $columns))
        );

        foreach (['income' => __('Sales by category'), 'expense' => __('Expense by category')] as $type => $title) {
            $rows = $report->byCategory($type);
            $xlsx->sheet($title, [__('Category'), __('Invoices'), __('Amount')],
                $rows->map(fn ($row) => [$row['name'], $row['invoices'], $row['amount']]),
                [__('Total'), $rows->sum('invoices'), $rows->sum('amount')]
            );
        }

        $invoices = $report->entries()->get();
        $xlsx->sheet(__('Transactions'),
            [__('Date'), __('Type'), __('Number'), __('Party'), __('Total'), __('Paid'), __('Due')],
            $invoices->map(fn ($invoice) => [
                bs_date($invoice->date),
                Invoice::kindLabel($invoice->type, $invoice->kind),
                $invoice->number,
                $invoice->party?->name ?? __('Walk-in'),
                $invoice->total, $invoice->paid, $invoice->due,
            ])
        );

        return $xlsx->download('report-'.$groupBy.'-'.str($period->label())->slug().'.xlsx');
    }

    protected function build(Request $request)
    {
        $period = Period::fromRequest($request);

        $groupBy = in_array($request->query('group'), self::GROUPS, true) ? $request->query('group') : null;

        // Left to choose: days for a month or less, weeks up to a quarter,
        // months beyond — and never thousands of daily rows.
        $days = $period->from && $period->to ? (int) $period->from->diffInDays($period->to) + 1 : null;
        if (! $groupBy) {
            $groupBy = $days === null || $days > 92 ? 'monthly' : ($days > 31 ? 'weekly' : 'daily');
        }
        if ($groupBy === 'daily' && ($days === null || $days > 400)) {
            $groupBy = 'monthly';
        }

        $filters = [
            'show' => in_array($request->query('show'), Report::SHOW, true) ? $request->query('show') : null,
            'party' => $request->integer('party') ?: null,
            'category' => $request->integer('category') ?: null,
            'item' => $request->integer('item') ?: null,
        ];

        return [$period, $groupBy, new Report($period, $filters)];
    }
}
