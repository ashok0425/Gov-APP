<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\Accounts\Period;
use App\Support\Accounts\Report;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;

/**
 * Income against expense for a period, row by day, week or month, and
 * broken down by category — on screen and as an Excel workbook.
 */
class ReportController extends Controller
{
    use GuardsAccounts;

    public const GROUPS = ['daily', 'weekly', 'monthly'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'reports';
            $this->needs('reports');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');

        [$period, $groupBy, $report] = $this->build($request);

        return view('accounts.reports.index', [
            'period' => $period,
            'groupBy' => $groupBy,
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
            [__('Income (invoiced)'), $summary['income']],
            [__('Expense (billed)'), $summary['expense']],
            [__('Net profit / loss'), $summary['net']],
            [__('Received'), $summary['received']],
            [__('Paid out'), $summary['paid_out']],
            [__('Net cash flow'), $summary['cash_flow']],
        ]);

        $xlsx->sheet(__(ucfirst($groupBy)), [__('Period'), __('Income'), __('Expense'), __('Net'), __('Received'), __('Paid out')],
            $timeline->map(fn ($row) => [$row['label'], $row['income'], $row['expense'], $row['net'], $row['received'], $row['paid_out']])->values(),
            [__('Total'), $timeline->sum('income'), $timeline->sum('expense'), $timeline->sum('net'), $timeline->sum('received'), $timeline->sum('paid_out')]
        );

        foreach (['income' => __('Income by category'), 'expense' => __('Expense by category')] as $type => $title) {
            $rows = $report->byCategory($type);
            $xlsx->sheet($title, [__('Category'), __('Invoices'), __('Amount')],
                $rows->map(fn ($row) => [$row['name'], $row['invoices'], $row['amount']]),
                [__('Total'), $rows->sum('invoices'), $rows->sum('amount')]
            );
        }

        $invoices = $period->apply(Invoice::query())->with('party')->orderBy('date')->orderBy('id')->get();
        $xlsx->sheet(__('Transactions'),
            [__('Date'), __('Type'), __('Number'), __('Party'), __('Total'), __('Paid'), __('Due')],
            $invoices->map(fn ($invoice) => [
                $invoice->date->format('Y-m-d'),
                $invoice->type === 'income' ? __('Income') : __('Expense'),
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
        $days = $period->from && $period->to ? $period->from->diffInDays($period->to) + 1 : null;
        if (! $groupBy) {
            $groupBy = $days === null || $days > 92 ? 'monthly' : ($days > 31 ? 'weekly' : 'daily');
        }
        if ($groupBy === 'daily' && ($days === null || $days > 400)) {
            $groupBy = 'monthly';
        }

        return [$period, $groupBy, new Report($period)];
    }
}
