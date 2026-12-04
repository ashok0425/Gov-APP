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

    /** The periods the reports offer, as in the reference: all periods first. */
    public const PERIODS = ['all', 'this_week', 'last_week', 'this_month', 'last_month', 'custom'];

    /** Statement => [ne, en, subtitle ne, subtitle en]. */
    public const STATEMENTS = [
        'trial' => ['सन्तुलन परीक्षण', 'Trial Balance', 'डेबिट र क्रेडिट', 'Debits and credits'],
        'income-expenditure' => ['आय–व्यय', 'Income & Expenditure', 'आय र व्यय विवरण', 'Income and expenditure'],
        'profit-loss' => ['नाफा–नोक्सान', 'Profit & Loss', 'नाफा र नोक्सान', 'Profit and loss'],
        'balance-sheet' => ['वासलात', 'Balance Sheet', 'सम्पत्ति र दायित्व', 'Assets and liabilities'],
        'cash-flow' => ['नगद प्रवाह', 'Cash Flow', 'नगदको आवागमन', 'Money in and out'],
    ];

    /** One of the table reports, between two dates, to read, filter, print or export. */
    public function table(Request $request, $key)
    {
        $this->allow('view');
        $report = \App\Support\Accounts\ReportTables::available(auth()->user())->get($key);
        abort_unless($report, 404);

        [$period, $error] = $this->period($request);
        $data = $error ? ['heads' => \App\Support\Accounts\ReportTables::build($key, today(), today()->subDay())['heads'], 'money' => [], 'rows' => [], 'note' => null, 'due' => null, 'paid' => null]
            : \App\Support\Accounts\ReportTables::build($key, $period->from, $period->to);

        return view('accounts.reports.table', [
            'key' => $key, 'title' => [$report[1], $report[2]], 'subtitle' => [$report[3], $report[6] ?? $report[2]], 'period' => $period, 'error' => $error,
            'heads' => $data['heads'], 'money' => $data['money'], 'rows' => collect($data['rows'])->values(),
            'notes' => array_values(array_filter([$data['note']])), 'due' => $data['due'], 'paid' => $data['paid'],
            'statusFilter' => in_array($key, \App\Support\Accounts\ReportTables::WITH_STATUS, true),
            'partial' => ! in_array($key, \App\Support\Accounts\ReportTables::NO_PARTIAL, true),
            'financial' => null,
        ]);
    }

    public function trialBalance(Request $request)
    {
        return $this->statement($request, 'trial');
    }

    public function incomeExpenditure(Request $request)
    {
        return $this->statement($request, 'income-expenditure');
    }

    /** Net sales − cost of sales = gross profit; + other income − expenses = net profit. */
    public function profitLoss(Request $request)
    {
        return $this->statement($request, 'profit-loss');
    }

    /** What the office owns against what it owes and its funds, at the end date. */
    public function balanceSheet(Request $request)
    {
        // Older links ask for the sheet "as of" a date.
        if ($request->filled('date') && ! $request->filled('period')) {
            $request->query->add(['period' => 'custom', 'to' => $request->query('date')]);
        }

        return $this->statement($request, 'balance-sheet');
    }

    /** Opening cash, operating / investing / financing flows, closing cash. */
    public function cashFlow(Request $request)
    {
        return $this->statement($request, 'cash-flow');
    }

    /**
     * A financial statement as the reference shows it: the period from the
     * opening (or a date) to the end date, the statement as a table, and
     * what needs fixing first — print and CSV wait until nothing does.
     */
    protected function statement(Request $request, $kind)
    {
        $this->allow('view');
        $ne = str_starts_with(app()->getLocale(), 'ne');
        [$period, $error] = $this->period($request);
        $to = ($period->to ?? today())->copy()->endOfDay();
        $from = $period->from?->copy()->startOfDay();
        $ledger = new \App\Support\Accounts\Ledger;
        $value = $error ? ['head' => [], 'money' => [], 'rows' => [], 'issues' => [], 'strong' => []] : $ledger->financialStatement($kind, $from, $to, $ne);

        $l = fn ($n, $e) => $ne ? $n : $e;
        $note = $l('अवधि: ', 'Period: ').($from ? bs_date($from) : $l('सुरुदेखि', 'From opening')).' — '.bs_date($to)
            .($kind === 'balance-sheet' ? $l('। वासलात अन्तिम मितिको अवस्था हो।', '; Balance Sheet is as of the end date.') : '')
            .(in_array($kind, ['income-expenditure', 'profit-loss'], true) ? $l('। यो खातामा कायम आम्दानी/खर्च हो; नगदप्रवाह अलग प्रतिवेदनमा छ।', '; This statement uses recognized income/expenses; cash movements are shown separately.') : '');
        $issues = collect($value['issues'])->map(fn ($i) => $l($i[0], $i[1]))->all();
        if ($issues) {
            $note .= ' · '.$l('हिसाब/वर्गीकरण जाँच्न बाँकी: ', 'Accounting/classification requires review: ').implode(' | ', $issues);
        }

        $meta = self::STATEMENTS[$kind];
        $canConfigure = auth()->user()->can('ledger:edit') || auth()->user()->can('vouchers:create');

        return view('accounts.reports.table', [
            'key' => $kind, 'title' => [$meta[0], $meta[1]], 'subtitle' => [$meta[2], $meta[3]], 'period' => $period, 'error' => $error,
            'heads' => collect($value['head'])->map(fn ($h) => [$h, $h])->all(), 'money' => $value['money'], 'rows' => collect($value['rows']),
            'notes' => [[$note, $note]], 'due' => null, 'paid' => null, 'statusFilter' => false, 'partial' => false,
            'financial' => [
                'kind' => $kind, 'blocked' => (bool) $issues, 'strong' => $value['strong'] ?? [],
                'config' => $error ? null : [
                    'can' => $canConfigure,
                    'accounts' => $this->classifiable($ledger),
                    'transactions' => $ledger->cashTransactions($from, $to),
                    'flowOf' => fn ($a) => $ledger->accountFlow($a),
                ],
            ],
        ]);
    }

    /** The accounts the classification table lists: used, with an opening balance, or cash. */
    protected function classifiable(\App\Support\Accounts\Ledger $ledger)
    {
        $used = $ledger->postings()->pluck('account_id')->unique()->flip();

        return $ledger->accounts->filter(fn ($a) => $used->has($a->id) || abs($a->opening_balance) > 0.004 || $a->is_cash_equivalent || in_array($a->system, \App\Models\LedgerAccount::MONEY, true))->values();
    }

    /**
     * Saves the report classifications: each account's class, cash-flow
     * class and whether it is cash; each listed cash transaction's own
     * cash-flow class or split. Report settings only — postings stay as they are.
     */
    public function classify(Request $request)
    {
        $this->allow('view');
        abort_unless(auth()->user()->can('ledger:edit') || auth()->user()->can('vouchers:create'), 403);

        $data = $request->validate([
            'accounts' => 'array',
            'accounts.*.group' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Models\LedgerAccount::TYPES))],
            'accounts.*.flow' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Models\LedgerAccount::CASH_FLOW_CLASSES))],
            'accounts.*.cash' => 'nullable|boolean',
            'flows' => 'array',
            'flows.*.category' => ['nullable', \Illuminate\Validation\Rule::in(array_merge(\App\Models\ReportCashFlow::CATEGORIES, ['split']))],
            'flows.*.parts' => 'array',
            'flows.*.parts.*' => 'nullable|numeric',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $accounts = \App\Models\LedgerAccount::whereIn('id', array_keys($data['accounts'] ?? []))->get()->keyBy('id');
        foreach ($data['accounts'] ?? [] as $id => $rule) {
            $account = $accounts->get($id);
            if (! $account) {
                continue;
            }
            $group = ($rule['group'] ?? null) ?: $account->type;
            $cash = ! empty($rule['cash']);
            if ($cash && $group !== 'asset') {
                throw \Illuminate\Validation\ValidationException::withMessages(['accounts' => __('नगदप्रवाहमा समावेश खाता सम्पत्ति वर्गमा हुनुपर्छ। / Cash-equivalent accounts must be assets.').' ('.$account->display_name.')']);
            }
            // Kept only where it differs from what the account is anyway.
            $account->forceFill([
                'report_class' => $group === $account->type ? null : $group,
                'cash_flow_class' => ($rule['flow'] ?? null) ?: null,
                'cash_equivalent' => $cash === in_array($account->system, \App\Models\LedgerAccount::MONEY, true) ? null : $cash,
            ])->save();
        }

        $ledger = new \App\Support\Accounts\Ledger;
        $to = ! empty($data['to']) ? \Carbon\Carbon::parse($data['to'])->endOfDay() : today()->endOfDay();
        $from = ! empty($data['from']) ? \Carbon\Carbon::parse($data['from'])->startOfDay() : null;
        $transactions = $ledger->cashTransactions($from, $to)->keyBy('ref');
        foreach ($data['flows'] ?? [] as $ref => $rule) {
            $t = $transactions->get($ref);
            if (! $t) {
                continue;
            }
            $category = $rule['category'] ?? null;
            if (! $category) {
                \App\Models\ReportCashFlow::where('ref', $ref)->delete();
                continue;
            }
            $parts = null;
            if ($category === 'split') {
                $parts = collect(\App\Models\ReportCashFlow::CATEGORIES)->mapWithKeys(fn ($k) => [$k => round((float) ($rule['parts'][$k] ?? 0), 2)])->all();
                if (abs(array_sum($parts) - $t['net']) > 0.005) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['flows' => __('विभाजनको जम्मा खुद नगद परिवर्तनसँग मिलेन: / Cash-flow split does not match net cash: ').$t['label']]);
                }
            }
            \App\Models\ReportCashFlow::updateOrCreate(['ref' => $ref], ['fingerprint' => $t['fingerprint'], 'category' => $category, 'parts' => $parts]);
        }

        return back()->with(['alert-type' => 'success', 'message' => __('वर्गीकरण सुरक्षित भयो। / Classifications saved.')]);
    }

    /**
     * The period asked for — all periods unless chosen — and an error when
     * the dates chosen run backwards. Weeks and months run to today.
     */
    protected function period(Request $request)
    {
        $preset = in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : 'all';
        if ($preset === 'custom') {
            $from = $request->query('from');
            $to = $request->query('to');
            try {
                if ($from && $to && \Carbon\Carbon::parse($from)->gt(\Carbon\Carbon::parse($to))) {
                    return [Period::make('custom', $from, $to), true];
                }
            } catch (\Throwable $e) {
                return [Period::make('custom'), true];
            }

            return [Period::make('custom', $from, $to), false];
        }

        $period = Period::make($preset);
        if ($period->to && $period->to->gt(today()->endOfDay())) {
            $period->to = today()->endOfDay();
        }

        return [$period, false];
    }

    /** Stock on hand, its cost value, and what is low. */
    public function stock()
    {
        $this->allow('view');

        $costs = (new \App\Support\Accounts\Ledger)->averageCosts();
        $products = \App\Models\StockProduct::with('items.category')->where('keep_stock', true)->orderBy('name')->get();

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
