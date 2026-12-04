<?php

namespace App\Support\Accounts;

use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Payment;
use App\Models\ProductReturn;
use App\Models\StockMove;
use App\Models\VoucherEntry;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The double-entry view of the books. Nothing is posted twice by hand: every
 * bill, payment, return and stock adjustment already in the books is turned
 * into its debits and credits here, and vouchers add theirs. Each posting is
 * [date, account_id, debit, credit, label, group, url]; a null date is an
 * opening balance, before everything else.
 *
 *   Sale            Dr Receivable          Cr Sales (+ Cr VAT payable)
 *                   Dr Cost of goods sold  Cr Inventory (at average cost)
 *   Purchase        Dr Inventory / Expense (+ Dr VAT)   Cr Payable
 *   Money in        Dr Cash / Bank / QR    Cr Receivable
 *   Money out       Dr Payable             Cr Cash / Bank / QR
 *   Sales return    Dr Sales returns       Cr Receivable (goods back: Dr Inventory Cr COGS)
 *   Purchase return Dr Payable             Cr Inventory
 *   Stock lost      Dr Stock loss          Cr Inventory
 *   Asset bought    Dr Fixed assets / Supplies          Cr Payable (a bill of kind asset)
 *   Asset events    opening, depreciation, supplies used, disposal: see AssetEvent
 */
class Ledger
{
    /** @var Collection<int, LedgerAccount> by id */
    public Collection $accounts;

    /** system key => account id */
    protected array $ids = [];

    /** stock product id => average cost */
    protected ?array $costs = null;

    /** Products not kept in stock (keep_stock off), as id => true: bought as expense, sold without a cost of goods. */
    protected ?array $untracked = null;

    protected ?Collection $all = null;

    /**
     * The transaction the postings being made belong to ("invoice:12",
     * "payment:4", "voucher:9"...): the reports' cash flow classifies money
     * by transaction. Set by each source while it posts.
     */
    protected ?string $ref = null;

    /** ref => cash-flow class a transaction has by its nature (an asset bought or sold: investing). */
    protected array $hints = [];

    public function __construct()
    {
        LedgerAccount::ensureSystem();
        \App\Models\MoneyAccount::ensureLedgers();
        $this->accounts = LedgerAccount::orderBy('code')->get()->keyBy('id');
        $this->ids = $this->accounts->whereNotNull('system')->mapWithKeys(fn ($a) => [$a->system => $a->id])->all();
        $this->moneyLedgers = $this->accounts->whereNotNull('money_account_id')->mapWithKeys(fn ($a) => [$a->money_account_id => $a->id])->all();
    }

    /** money account id => its own ledger account id (cash & bank: each registered account keeps its balance). */
    protected array $moneyLedgers = [];

    /** Kinds of the money accounts, loaded once. */
    protected ?array $moneyKinds = null;

    /** Every ledger money sits in: cash, bank and QR, and each registered cash / bank account's own. */
    public function moneyIds()
    {
        return array_values(array_unique(array_merge(
            collect(LedgerAccount::MONEY)->map(fn ($k) => $this->id($k))->filter()->all(),
            array_values($this->moneyLedgers)
        )));
    }

    /**
     * Where money paid by $method lands: the named cash / bank account's own
     * ledger when it has one of the matching sort (cash with a cash account,
     * the rest with a bank or wallet), else the general cash / bank / QR one.
     */
    public function moneyFor($method, $moneyAccountId = null)
    {
        $key = LedgerAccount::keyForMethod($method);
        if (! $moneyAccountId || ! isset($this->moneyLedgers[$moneyAccountId])) {
            return $key;
        }
        $this->moneyKinds ??= \App\Models\MoneyAccount::pluck('kind', 'id')->all();
        $kind = $this->moneyKinds[$moneyAccountId] ?? null;

        return ($key === 'cash') === ($kind === 'cash') ? (int) $this->moneyLedgers[$moneyAccountId] : $key;
    }

    public function id($key)
    {
        return $this->ids[$key] ?? null;
    }

    /** Every posting up to $to (all when null), oldest first. */
    public function postings(?Carbon $to = null)
    {
        $this->all ??= $this->build();

        return $to
            ? $this->all->filter(fn ($p) => ! $p['date'] || $p['date']->lte($to))
            : $this->all;
    }

    /**
     * Per account for a period: opening (before $from), debit and credit in
     * it, and closing — as a signed debit-minus-credit figure.
     */
    public function balances(?Carbon $from = null, ?Carbon $to = null)
    {
        $rows = $this->accounts->map(fn ($a) => ['account' => $a, 'opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0]);

        foreach ($this->postings($to) as $p) {
            if (! $rows->has($p['account_id'])) {
                continue;
            }
            $row = $rows->get($p['account_id']);
            if ($from && (! $p['date'] || $p['date']->lt($from))) {
                $row['opening'] += $p['debit'] - $p['credit'];
            } else {
                $row['debit'] += $p['debit'];
                $row['credit'] += $p['credit'];
            }
            $rows->put($p['account_id'], $row);
        }

        return $rows->map(function ($row) {
            $row['closing'] = round($row['opening'] + $row['debit'] - $row['credit'], 2);
            $row['opening'] = round($row['opening'], 2);

            return $row;
        });
    }

    /** One account's lines in a period, with the balance carried along. */
    public function statement(LedgerAccount $account, Period $period)
    {
        $opening = 0.0;
        $lines = collect();

        foreach ($this->postings($period->to) as $p) {
            if ($p['account_id'] !== $account->id) {
                continue;
            }
            if ($period->from && (! $p['date'] || $p['date']->lt($period->from))) {
                $opening += $p['debit'] - $p['credit'];
            } else {
                $lines->push($p);
            }
        }

        $running = $opening;
        $lines = $lines->sortBy(fn ($p) => $p['date']?->timestamp ?? 0)->values()->map(function ($p) use (&$running) {
            $running += $p['debit'] - $p['credit'];
            $p['balance'] = round($running, 2);

            return $p;
        });

        return ['opening' => round($opening, 2), 'lines' => $lines, 'closing' => round($running, 2)];
    }

    /** Net sales, cost of goods, gross profit, other income, expenses, net profit. */
    public function profitLoss(Period $period)
    {
        $rows = $this->balances($period->from, $period->to);
        $move = fn ($key) => isset($this->ids[$key]) ? $rows[$this->ids[$key]]['credit'] - $rows[$this->ids[$key]]['debit'] : 0.0;

        $sales = $move('sales');
        $returns = -$move('sales_returns');
        $cogs = -$move('cogs');
        $netSales = $sales - $returns;
        $gross = $netSales - $cogs;

        $otherIncome = $rows->filter(fn ($r) => $r['account']->type === 'income' && ! in_array($r['account']->system, ['sales', 'sales_returns'], true))
            ->map(fn ($r) => ['account' => $r['account'], 'amount' => round($r['credit'] - $r['debit'], 2)])
            ->filter(fn ($r) => abs($r['amount']) > 0.004)->values();

        $expenses = $rows->filter(fn ($r) => $r['account']->type === 'expense' && $r['account']->system !== 'cogs')
            ->map(fn ($r) => ['account' => $r['account'], 'amount' => round($r['debit'] - $r['credit'], 2)])
            ->filter(fn ($r) => abs($r['amount']) > 0.004)->values();

        $net = $gross + $otherIncome->sum('amount') - $expenses->sum('amount');

        return [
            'sales' => round($sales, 2),
            'returns' => round($returns, 2),
            'net_sales' => round($netSales, 2),
            'cogs' => round($cogs, 2),
            'gross' => round($gross, 2),
            'other_income' => $otherIncome,
            'expenses' => $expenses,
            'net' => round($net, 2),
        ];
    }

    /** Assets against liabilities and equity, on $asOf. Profit to date sits in equity. */
    public function balanceSheet(Carbon $asOf)
    {
        $rows = $this->balances(null, $asOf);
        // In the class the reports put each account in (its own type unless set otherwise).
        $side = fn ($type, $sign) => $rows->filter(fn ($r) => $r['account']->report_group === $type)
            ->map(fn ($r) => ['account' => $r['account'], 'amount' => round($sign * $r['closing'], 2)])
            ->filter(fn ($r) => abs($r['amount']) > 0.004)->values();

        $profit = -$rows->filter(fn ($r) => in_array($r['account']->report_group, ['income', 'expense'], true))->sum('closing');

        $assets = $side('asset', 1);
        $liabilities = $side('liability', -1);
        $equity = $side('equity', -1);

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'profit' => round($profit, 2),
            'total_assets' => round($assets->sum('amount'), 2),
            'total_claims' => round($liabilities->sum('amount') + $equity->sum('amount') + $profit, 2),
        ];
    }

    /** Money in and out of cash, bank and QR in a period, by where it came from. */
    public function cashFlow(Period $period)
    {
        $money = $this->moneyIds();
        $opening = 0.0;
        $in = [];
        $out = [];

        foreach ($this->postings($period->to) as $p) {
            if (! in_array($p['account_id'], $money, true)) {
                continue;
            }
            if ($period->from && (! $p['date'] || $p['date']->lt($period->from))) {
                $opening += $p['debit'] - $p['credit'];
                continue;
            }
            // Money moved between cash and bank is neither in nor out.
            if ($p['group'] === 'Transfers') {
                continue;
            }
            if ($p['debit'] > 0) {
                $in[$p['group']] = ($in[$p['group']] ?? 0) + $p['debit'];
            }
            if ($p['credit'] > 0) {
                $out[$p['group']] = ($out[$p['group']] ?? 0) + $p['credit'];
            }
        }

        $totalIn = array_sum($in);
        $totalOut = array_sum($out);

        return [
            'opening' => round($opening, 2),
            'in' => $in,
            'out' => $out,
            'total_in' => round($totalIn, 2),
            'total_out' => round($totalOut, 2),
            'closing' => round($opening + $totalIn - $totalOut, 2),
        ];
    }

    /** What one unit of each stock product cost on average, from its purchases. */
    /** Is this stock product kept in stock (so bought into inventory and costed when sold)? */
    public function tracked($productId)
    {
        $this->untracked ??= \App\Models\StockProduct::where('keep_stock', false)->pluck('id')->flip()->all();

        return $productId && ! isset($this->untracked[$productId]);
    }

    public function averageCosts()
    {
        if ($this->costs !== null) {
            return $this->costs;
        }

        $bought = InvoiceLine::query()
            ->join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', 'expense')->where('invoices.kind', 'purchase')->whereNull('invoices.deleted_at')
            ->where('invoices.stage', '<>', \App\Models\Invoice::SAVED)
            ->whereNotNull('account_items.stock_product_id')
            ->groupBy('account_items.stock_product_id')
            ->selectRaw('account_items.stock_product_id as product, SUM(invoice_lines.amount) as amount, SUM(invoice_lines.quantity) as qty')
            ->get();

        $costs = [];
        foreach ($bought as $row) {
            if ($row->qty > 0) {
                $costs[$row->product] = round($row->amount / $row->qty, 4);
            }
        }

        // Nothing bought yet: the purchase item's own rate.
        $fallback = \App\Models\AccountItem::query()
            ->join('account_categories', 'account_categories.id', '=', 'account_items.account_category_id')
            ->where('account_categories.type', 'expense')->whereNull('account_items.deleted_at')
            ->whereNotNull('account_items.stock_product_id')
            ->pluck('account_items.rate', 'account_items.stock_product_id');
        foreach ($fallback as $product => $rate) {
            $costs[$product] ??= (float) $rate;
        }

        return $this->costs = $costs;
    }

    public static function averageCostOf($productId)
    {
        return (new static)->averageCosts()[$productId] ?? 0.0;
    }

    // ------------------------------------------------------------------
    // प्रतिवेदन (Reports): the financial statements as the Nepal Connect
    // reference draws them — trial balance, income & expenditure, profit &
    // loss, balance sheet, cash flow — each as head + rows, with what does
    // not add up as issues. Accounts sit in their report class (report_group)
    // and cash is what the office counts as cash (is_cash_equivalent).

    public const STATEMENTS = ['trial', 'income-expenditure', 'profit-loss', 'balance-sheet', 'cash-flow'];

    /** Accounts used in operating cash flow whatever their class (control and tax accounts). */
    public const OPERATING_ACCOUNTS = ['receivable', 'payable', 'inventory', 'supplies', 'tax', 'tds_payable', 'advance_tax'];

    /** Accounts whose money movement is investing. */
    public const INVESTING_ACCOUNTS = ['fixed_assets', 'depreciation_acc'];

    /**
     * Per account: opening (opening balances and everything before $from),
     * the period's debit and credit, closing on $to — signed debit − credit.
     */
    public function reportBalances(?Carbon $from, Carbon $to)
    {
        $rows = $this->accounts->map(fn ($a) => ['account' => $a, 'opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing' => 0.0]);

        foreach ($this->postings($to) as $p) {
            if (! $rows->has($p['account_id'])) {
                continue;
            }
            $row = $rows->get($p['account_id']);
            if (! $p['date'] || ($from && $p['date']->lt($from))) {
                $row['opening'] += $p['debit'] - $p['credit'];
            } else {
                $row['debit'] += $p['debit'];
                $row['credit'] += $p['credit'];
            }
            $row['closing'] += $p['debit'] - $p['credit'];
            $rows->put($p['account_id'], $row);
        }

        return $rows->map(function ($row) {
            foreach (['opening', 'debit', 'credit', 'closing'] as $k) {
                $row[$k] = round($row[$k], 2);
            }

            return $row;
        });
    }

    /**
     * One statement: ['head' => [...], 'rows' => [[...]], 'issues' => [[ne, en]], ...].
     * $to is the end date (today for "all periods"); $from null is "from the opening".
     */
    public function financialStatement($kind, ?Carbon $from, Carbon $to, $ne = true)
    {
        $l = fn ($n, $e) => $ne ? $n : $e;
        $name = fn ($a) => __($a->name);

        return match ($kind) {
            'trial' => $this->trialStatement($from, $to, $l, $name),
            'income-expenditure' => $this->incomeStatement($from, $to, $l, $name, false),
            'profit-loss' => $this->incomeStatement($from, $to, $l, $name, true),
            'balance-sheet' => $this->balanceStatement($to, $l, $name),
            'cash-flow' => $this->cashFlowStatement($from, $to, $l),
        };
    }

    protected function trialStatement($from, $to, $l, $name)
    {
        $rows = $this->reportBalances($from, $to)
            ->filter(fn ($r) => $r['opening'] || $r['debit'] || $r['credit'] || $r['closing'])
            ->map(fn ($r) => [$name($r['account']), max(0, $r['opening']), max(0, -$r['opening']), $r['debit'], $r['credit'], max(0, $r['closing']), max(0, -$r['closing'])])
            ->values()->all();
        $totals = [];
        for ($i = 1; $i <= 6; $i++) {
            $totals[] = round(array_sum(array_column($rows, $i)), 2);
        }
        $rows[] = array_merge([$l('जम्मा', 'Total')], $totals);
        $issues = abs($totals[4] - $totals[5]) > 0.005 ? [['अन्तिम सन्तुलन परीक्षण मिलेन', 'Closing trial balance does not balance']] : [];

        return [
            'head' => [$l('खाता', 'Account'), $l('सुरु डेबिट', 'Opening Dr'), $l('सुरु क्रेडिट', 'Opening Cr'), $l('अवधिको डेबिट', 'Period Dr'), $l('अवधिको क्रेडिट', 'Period Cr'), $l('अन्तिम डेबिट', 'Closing Dr'), $l('अन्तिम क्रेडिट', 'Closing Cr')],
            'money' => [1, 2, 3, 4, 5, 6], 'rows' => $rows, 'issues' => $issues, 'strong' => [count($rows) - 1],
        ];
    }

    /** Income & expenditure ($profit false) or profit & loss ($profit true): what was earned and spent, as booked. */
    protected function incomeStatement($from, $to, $l, $name, $profit)
    {
        $incomes = $costs = $expenses = [];
        foreach ($this->reportBalances($from, $to) as $r) {
            $delta = round($r['debit'] - $r['credit'], 2);
            if (abs($delta) < 0.005) {
                continue;
            }
            $a = $r['account'];
            if ($a->report_group === 'income') {
                $incomes[] = [$name($a), -$delta, $a->system];
            } elseif ($a->report_group === 'expense') {
                if ($a->system === 'cogs') {
                    $costs[] = [$name($a), $delta, $a->system];
                } else {
                    $expenses[] = [$name($a), $delta, $a->system];
                }
            }
        }
        $sum = fn ($rows) => round(array_sum(array_column($rows, 1)), 2);
        $income = $sum($incomes);
        $cost = $sum($costs);
        $expense = round($cost + $sum($expenses), 2);
        $rows = [];
        $strong = [];

        if ($profit) {
            $isSales = fn ($r) => in_array($r[2], ['sales', 'sales_returns'], true);
            $sales = array_values(array_filter($incomes, $isSales));
            $other = array_values(array_filter($incomes, fn ($r) => ! $isSales($r)));
            foreach ($sales as $r) {
                $rows[] = [$l('बिक्री आम्दानी', 'Sales revenue'), $r[0], $r[1]];
            }
            $strong[] = count($rows);
            $rows[] = [$l('खुद बिक्री', 'Net sales'), '', $sum($sales)];
            foreach ($costs as $r) {
                $rows[] = [$l('बिक्रीको लागत', 'Cost of sales'), $r[0], $r[1]];
            }
            $strong[] = count($rows);
            $rows[] = [$l('सकल नाफा / नोक्सान', 'Gross profit / loss'), '', round($sum($sales) - $cost, 2)];
            foreach ($other as $r) {
                $rows[] = [$l('अन्य आम्दानी', 'Other income'), $r[0], $r[1]];
            }
        } else {
            foreach ($incomes as $r) {
                $rows[] = [$l('आम्दानी', 'Income'), $r[0], $r[1]];
            }
        }
        $strong[] = count($rows);
        $rows[] = [$l('जम्मा आम्दानी', 'Total income'), '', $income];
        foreach ($profit ? $expenses : array_merge($costs, $expenses) as $r) {
            $rows[] = [$l('खर्च', 'Expense'), $r[0], $r[1]];
        }
        $strong[] = count($rows);
        $rows[] = [$l('जम्मा खर्च', 'Total expenses'), '', $expense];
        $strong[] = count($rows);
        $rows[] = [$profit ? $l('खुद नाफा / नोक्सान', 'Net profit / loss') : $l('बचत / घाटा', 'Surplus / deficit'), '', round($income - $expense, 2)];

        return [
            'head' => [$l('विवरण', 'Section'), $l('खाता', 'Account'), $l('रकम', 'Amount')],
            'money' => [2], 'rows' => $rows, 'issues' => [], 'strong' => $strong, 'net' => round($income - $expense, 2),
        ];
    }

    /** What is owned against what is owed and the funds, on $to; the income & expenditure result to date sits in the funds. */
    protected function balanceStatement($to, $l, $name)
    {
        $sections = ['asset' => [], 'liability' => [], 'equity' => []];
        $accumulated = 0.0;
        foreach ($this->reportBalances(null, $to) as $r) {
            $a = $r['account'];
            if (in_array($a->report_group, ['income', 'expense'], true)) {
                $accumulated -= $r['closing'];
                continue;
            }
            if (isset($sections[$a->report_group]) && abs($r['closing']) > 0.004) {
                $sections[$a->report_group][] = [$name($a), $a->report_group === 'asset' ? $r['closing'] : -$r['closing']];
            }
        }
        $sum = fn ($rows) => round(array_sum(array_column($rows, 1)), 2);
        $assets = $sum($sections['asset']);
        $liabilities = $sum($sections['liability']);
        $equity = round($sum($sections['equity']) + $accumulated, 2);
        $difference = round($assets - $liabilities - $equity, 2);
        $rows = [];
        $strong = [];
        foreach ([['asset', 'सम्पत्ति', 'Assets', $assets], ['liability', 'दायित्व', 'Liabilities', $liabilities], ['equity', 'पूँजी / कोष', 'Capital / funds', $equity]] as [$kind, $ne, $en, $total]) {
            foreach ($sections[$kind] as $r) {
                $rows[] = [$l($ne, $en), $r[0], $r[1]];
            }
            if ($kind === 'equity') {
                $rows[] = [$l($ne, $en), $l('सञ्चित आय–व्ययको नतिजा', 'Accumulated income/expenditure result'), round($accumulated, 2)];
            }
            $strong[] = count($rows);
            $rows[] = [$l($ne.' जम्मा', 'Total '.$en), '', $total];
        }
        $strong[] = count($rows);
        $rows[] = [$l('दायित्व + पूँजी / कोष', 'Liabilities + equity'), '', round($liabilities + $equity, 2)];
        $rows[] = [$l('मिलानको फरक', 'Difference'), '', $difference];
        $issues = abs($difference) > 0.005 ? [['वासलातको फरक: '.$difference, 'Balance sheet difference: '.$difference]] : [];

        return [
            'head' => [$l('विवरण', 'Section'), $l('खाता', 'Account'), $l('रकम', 'Amount')],
            'money' => [2], 'rows' => $rows, 'issues' => $issues, 'strong' => $strong,
            'difference' => $difference, 'total_assets' => $assets, 'total_claims' => round($liabilities + $equity, 2),
        ];
    }

    /** The cash-flow class an account's money movement falls in by default. */
    public function accountFlow(LedgerAccount $a)
    {
        if ($a->cash_flow_class) {
            return $a->cash_flow_class;
        }
        if ($a->report_group === 'equity') {
            return 'financing';
        }
        if (in_array($a->system, self::INVESTING_ACCOUNTS, true)) {
            return 'investing';
        }
        if (in_array($a->system, self::OPERATING_ACCOUNTS, true) || in_array($a->report_group, ['income', 'expense'], true)) {
            return 'operating';
        }

        return 'unclassified';
    }

    /**
     * Every transaction in the period that moved cash (as the office counts
     * cash) against something else: its net cash change, its class — set
     * by hand for this very transaction, or worked out from the accounts on
     * the other side — and whether a class set by hand went stale.
     */
    public function cashTransactions(?Carbon $from, Carbon $to)
    {
        $rules = \App\Models\ReportCashFlow::all()->keyBy('ref');
        $out = collect();

        $dated = $this->postings($to)->filter(fn ($p) => $p['date'] && (! $from || $p['date']->gte($from)));
        foreach ($dated->groupBy(fn ($p) => $p['ref'] ?? '') as $ref => $lines) {
            $cash = $lines->filter(fn ($p) => $this->accounts->get($p['account_id'])?->is_cash_equivalent);
            if ($cash->isEmpty()) {
                continue;
            }
            $other = $lines->reject(fn ($p) => $this->accounts->get($p['account_id'])?->is_cash_equivalent);
            if ($other->isEmpty()) {
                continue;
            }
            $net = round($cash->sum(fn ($p) => $p['debit'] - $p['credit']), 2);
            if (abs($net) < 0.005) {
                continue;
            }

            $fingerprint = md5(json_encode([$lines->first()['date']->toDateString(), $lines->map(fn ($p) => [$p['account_id'], $p['debit'], $p['credit']])->sortBy(fn ($x) => implode('|', $x))->values()->all()]));
            $flows = $other->map(fn ($p) => $this->accountFlow($this->accounts->get($p['account_id'])))->unique();
            $automatic = $this->hints[$ref] ?? ($flows->count() === 1 ? $flows->first() : 'unclassified');
            $rule = $rules->get($ref);
            $fresh = $rule && $rule->fingerprint === $fingerprint;
            $category = $fresh ? $rule->category : $automatic;
            $parts = null;
            if ($category === 'split') {
                $parts = collect(\App\Models\ReportCashFlow::CATEGORIES)->mapWithKeys(fn ($k) => [$k => round((float) ($rule->parts[$k] ?? 0), 2)])->all();
                if (abs(array_sum($parts) - $net) > 0.005) {
                    [$category, $parts] = ['unclassified', null];
                }
            } elseif (! in_array($category, \App\Models\ReportCashFlow::CATEGORIES, true)) {
                $category = 'unclassified';
            }

            $out->push([
                'ref' => $ref, 'date' => $lines->first()['date'], 'label' => $lines->first()['label'], 'url' => $lines->first()['url'],
                'net' => $net, 'category' => $category, 'parts' => $parts, 'automatic' => $automatic,
                'fingerprint' => $fingerprint, 'rule' => $fresh ? $rule : null, 'stale' => $rule && ! $fresh,
            ]);
        }

        return $out->sortBy(fn ($t) => $t['date']->timestamp)->values();
    }

    protected function cashFlowStatement($from, $to, $l)
    {
        $totals = ['operating' => 0.0, 'investing' => 0.0, 'financing' => 0.0, 'unclassified' => 0.0];
        $transactions = $this->cashTransactions($from, $to);
        foreach ($transactions as $t) {
            if ($t['parts']) {
                foreach ($t['parts'] as $k => $v) {
                    $totals[$k] += $v;
                }
            } else {
                $totals[$t['category']] += $t['net'];
            }
        }
        $totals = array_map(fn ($v) => round($v, 2), $totals);
        $cash = $this->reportBalances($from, $to)->filter(fn ($r) => $r['account']->is_cash_equivalent);
        $opening = round($cash->sum('opening'), 2);
        $closing = round($cash->sum('closing'), 2);
        $net = round(array_sum($totals), 2);
        $difference = round($closing - $opening - $net, 2);
        $unknown = $transactions->filter(fn ($t) => $t['category'] === 'unclassified' || $t['stale']);

        $issues = [];
        if ($unknown->isNotEmpty()) {
            $which = $unknown->map(fn ($t) => $t['label'])->implode(', ');
            $issues[] = ['नगदप्रवाहको वर्गीकरण छान्नुहोस्: '.$which, 'Cash-flow classification required: '.$which];
        }
        if (abs($difference) > 0.005) {
            $issues[] = ['नगदप्रवाह मिलानको फरक: '.$difference, 'Cash-flow reconciliation difference: '.$difference];
        }

        $rows = [
            [$l('सुरुको नगद / बैंक / नगदसरह', 'Opening cash / equivalents'), $opening],
            [$l('सञ्चालनबाट नगद प्रवाह', 'Operating activities'), $totals['operating']],
            [$l('लगानीबाट नगद प्रवाह', 'Investing activities'), $totals['investing']],
            [$l('वित्तीय व्यवस्थाबाट नगद प्रवाह', 'Financing activities'), $totals['financing']],
        ];
        if ($unknown->isNotEmpty()) {
            $rows[] = [$l('वर्गीकरण बाँकी नगद प्रवाह', 'Classification pending'), $totals['unclassified']];
        }
        $rows[] = [$l('खुद परिवर्तन', 'Net change'), $net];
        $rows[] = [$l('अन्तिम नगद / बैंक / नगदसरह', 'Closing cash / equivalents'), $closing];
        $rows[] = [$l('मिलानको फरक', 'Reconciliation difference'), $difference];

        return [
            'head' => [$l('विवरण', 'Description'), $l('रकम', 'Amount')],
            'money' => [1], 'rows' => $rows, 'issues' => $issues, 'strong' => [0, count($rows) - 3, count($rows) - 2],
            'opening' => $opening, 'closing' => $closing, 'net' => $net, 'difference' => $difference, 'totals' => $totals,
            'transactions' => $transactions,
        ];
    }

    // ------------------------------------------------------------------

    protected function build()
    {
        $out = collect();
        $add = function ($date, $key, $debit, $credit, $label, $group, $url = null) use ($out) {
            $id = is_int($key) ? $key : $this->id($key);
            if (! $id || (abs($debit) < 0.005 && abs($credit) < 0.005)) {
                return;
            }
            // A negative debit is a credit, and the other way round.
            if ($debit < 0 || $credit < 0) {
                [$debit, $credit] = [max(0, $debit) + max(0, -$credit), max(0, $credit) + max(0, -$debit)];
            }
            $out->push([
                'date' => $date ? Carbon::parse($date)->startOfDay() : null,
                'account_id' => $id,
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
                'label' => $label,
                'group' => $group,
                'url' => $url,
                'ref' => $this->ref,
            ]);
        };
        $pair = function ($date, $dr, $cr, $amount, $label, $group, $url = null) use ($add) {
            $add($date, $dr, $amount, 0, $label, $group, $url);
            $add($date, $cr, 0, $amount, $label, $group, $url);
        };

        $this->ref = 'opening';
        $this->openings($pair);
        $this->invoices($add, $pair);
        $this->payments($pair);
        $this->returns($pair);
        $this->stockMoves($pair);
        $this->vouchers($add);
        $this->assets($add, $pair);
        $this->ref = null;

        return $out->sortBy(fn ($p) => $p['date']?->timestamp ?? 0)->values();
    }

    /** What happens to assets after they are bought (the bill and its payments post themselves). */
    protected function assets(callable $add, callable $pair)
    {
        foreach (Asset::withTrashed()->with('events')->get() as $asset) {
            $live = $asset->live();
            if (! $live->firstWhere('action', 'acquire')) {
                continue;
            }
            $holding = $asset->kind === 'supply' ? 'supplies' : 'fixed_assets';
            $url = route('accounts.assets.index', ['asset' => $asset->id]);
            $label = $asset->code.' — '.$asset->name;

            foreach ($live as $e) {
                $this->ref = 'asset-event:'.$e->id;
                if ($asset->kind !== 'supply' && $e->action === 'dispose') {
                    $this->hints[$this->ref] = 'investing';
                }
                switch ($e->action) {
                    case 'acquire':
                        if ($e->basis === 'opening') {
                            $pair($e->date, $holding, 'opening', $asset->cost, $label, 'Assets', $url);
                        }
                        break;
                    case 'depreciate':
                        $pair($e->date, 'depreciation', 'depreciation_acc', $e->amount, $label.' · '.$e->period, 'Depreciation', $url);
                        break;
                    case 'issue':
                        $pair($e->date, 'supplies_used', 'supplies', round($e->quantity * $asset->unitCost(), 2), $label, 'Supplies used', $url);
                        break;
                    case 'dispose':
                        $money = $this->moneyFor($e->method, $e->money_account_id);
                        $carried = $asset->kind === 'supply' ? $asset->bookValue() : $asset->cost;
                        $written = $asset->kind === 'supply' ? 0.0 : $asset->depreciated();
                        $add($e->date, $money, $e->amount, 0, $label, 'Asset disposal', $url);
                        $add($e->date, 'depreciation_acc', $written, 0, $label, 'Asset disposal', $url);
                        $add($e->date, $holding, 0, $carried, $label, 'Asset disposal', $url);
                        // Loss is a debit; a gain (got more than it stood at) the other way.
                        $add($e->date, 'disposal', round($carried - $written - $e->amount, 2), 0, $label, 'Asset disposal', $url);
                        break;
                }
            }
        }
    }

    protected function openings(callable $pair)
    {
        foreach ($this->accounts as $account) {
            if ($account->system === 'opening' || abs($account->opening_balance) < 0.005) {
                continue;
            }
            $amount = $account->opening_balance;
            $account->debit_normal
                ? $pair(null, $account->id, 'opening', $amount, __('Opening balance'), 'Opening')
                : $pair(null, 'opening', $account->id, $amount, __('Opening balance'), 'Opening');
        }

        foreach (Party::where('opening_balance', '!=', 0)->get(['id', 'type', 'name', 'opening_balance']) as $party) {
            $label = __('Opening balance').' — '.$party->name;
            $party->type === 'supplier'
                ? $pair(null, 'opening', 'payable', $party->opening_balance, $label, 'Opening')
                : $pair(null, 'receivable', 'opening', $party->opening_balance, $label, 'Opening');
        }
    }

    protected function invoices(callable $add, callable $pair)
    {
        $costs = $this->averageCosts();
        // Bills that bought an asset: what they debit (fixed assets or supplies).
        $assetBills = AssetEvent::where('action', 'acquire')->whereNotNull('invoice_id')->with('asset:id,kind')->get()
            ->mapWithKeys(fn ($e) => [$e->invoice_id => $e->asset?->kind === 'supply' ? 'supplies' : 'fixed_assets'])->all();

        Invoice::with(['party:id,name', 'lines.item:id,stock_product_id'])->orderBy('date')->chunk(200, function ($invoices) use ($add, $pair, $costs, $assetBills) {
            foreach ($invoices as $invoice) {
                $this->ref = 'invoice:'.$invoice->id;
                $url = route('accounts.invoices.show', $invoice);
                $label = $invoice->number.($invoice->party ? ' — '.$invoice->party->name : '');
                $net = $invoice->total - $invoice->tax_amount;

                if ($invoice->type === 'income') {
                    $group = $invoice->kind === 'other' ? 'Other income' : 'Sales';
                    $add($invoice->date, 'receivable', $invoice->total, 0, $label, $group, $url);
                    // A booked audit recovery may name the account it is credited to (else Other income).
                    $credit = (int) ($invoice->pos['credit_account'] ?? 0);
                    $add($invoice->date, $credit && $this->accounts->has($credit) ? $credit : ($invoice->kind === 'other' ? 'other_income' : 'sales'), 0, $net, $label, $group, $url);
                    $add($invoice->date, 'tax', 0, $invoice->tax_amount, $label, $group, $url);

                    // What the goods sold cost us.
                    $cost = $invoice->lines->sum(fn ($line) => $this->tracked($line->item?->stock_product_id)
                        ? $line->quantity * ($costs[$line->item->stock_product_id] ?? 0) : 0);
                    $pair($invoice->date, 'cogs', 'inventory', round($cost, 2), $label, 'Cost of goods', $url);
                    // Tax we pay ourselves on this income.
                    $pair($invoice->date, 'income_tax', 'tax', (float) ($invoice->pos['self_tax'] ?? 0), $label, $group, $url);

                    continue;
                }

                if ($invoice->kind === 'asset') {
                    $add($invoice->date, 'payable', 0, $invoice->total, $label, 'Assets', $url);
                    $add($invoice->date, 'tax', $invoice->tax_amount, 0, $label, 'Assets', $url);
                    $add($invoice->date, $assetBills[$invoice->id] ?? 'fixed_assets', $net, 0, $label, 'Assets', $url);

                    continue;
                }

                $group = match ($invoice->kind) {
                    'purchase' => 'Purchases',
                    'salary' => 'Salary',
                    default => 'Expenses',
                };
                $add($invoice->date, 'payable', 0, $invoice->total, $label, $group, $url);
                $add($invoice->date, 'tax', $invoice->tax_amount, 0, $label, $group, $url);

                // A purchase stocks what is kept in stock; the rest (services, products not kept in stock) is spent.
                $stocked = 0.0;
                if ($invoice->kind === 'purchase' && $invoice->subtotal > 0) {
                    $share = $net / $invoice->subtotal;
                    $stocked = round($invoice->lines->filter(fn ($l) => $this->tracked($l->item?->stock_product_id))->sum('amount') * $share, 2);
                }
                $add($invoice->date, 'inventory', $stocked, 0, $label, $group, $url);
                $add($invoice->date, $invoice->kind === 'salary' ? 'salary' : 'expense', $net - $stocked, 0, $label, $group, $url);
                // Tax on this expense that we pay ourselves.
                $pair($invoice->date, 'expense', 'tax', (float) ($invoice->pos['self_tax'] ?? 0), $label, $group, $url);
            }
        });
    }

    protected function payments(callable $pair)
    {
        // Paying for a fixed asset is investing, not running the place.
        $fixedAssetBills = AssetEvent::where('action', 'acquire')->whereNotNull('invoice_id')
            ->whereHas('asset', fn ($q) => $q->withTrashed()->where('kind', '!=', 'supply'))->pluck('invoice_id')->flip()->all();

        Payment::with(['party:id,name', 'invoice:id,number'])->orderBy('date')->chunk(500, function ($payments) use ($pair, $fixedAssetBills) {
            foreach ($payments as $payment) {
                $this->ref = 'payment:'.$payment->id;
                if ($payment->invoice_id && isset($fixedAssetBills[$payment->invoice_id])) {
                    $this->hints[$this->ref] = 'investing';
                }
                $money = $this->moneyFor($payment->method, $payment->money_account_id);
                $label = ($payment->invoice?->number ?? __('Payment')).($payment->party ? ' — '.$payment->party->name : '');
                $url = $payment->invoice_id ? route('accounts.invoices.show', $payment->invoice_id) : null;

                // Tax deducted at source settles the bill without any money moving.
                if (in_array($payment->method, Payment::TAX_METHODS, true)) {
                    $payment->type === 'income'
                        ? $pair($payment->date, $payment->method === 'tds_final' ? 'income_tax' : 'advance_tax', 'receivable', $payment->amount, $label, 'Tax deducted at source', $url)
                        : $pair($payment->date, 'payable', 'tds_payable', $payment->amount, $label, 'Tax deducted at source', $url);

                    continue;
                }

                $payment->type === 'income'
                    ? $pair($payment->date, $money, 'receivable', $payment->amount, $label, 'Received from customers', $url)
                    : $pair($payment->date, 'payable', $money, $payment->amount, $label, 'Paid to suppliers & expenses', $url);
            }
        });
    }

    protected function returns(callable $pair)
    {
        $costs = $this->averageCosts();

        foreach (ProductReturn::with(['party:id,name', 'item:id,stock_product_id'])->get() as $return) {
            $this->ref = 'return:'.$return->id;
            $label = $return->number.' — '.$return->description;
            $product = $this->tracked($return->item?->stock_product_id) ? $return->item->stock_product_id : null;
            $money = $this->moneyFor($return->refund_method, $return->money_account_id);

            // The bill's tax comes back with the goods.
            $tax = (float) $return->tax_amount;
            if ($return->type === 'sales') {
                $pair($return->date, 'sales_returns', 'receivable', $return->amount - $tax, $label, 'Returns');
                $pair($return->date, 'tax', 'receivable', $tax, $label, 'Returns');
                if ($product && $return->restock) {
                    $pair($return->date, 'inventory', 'cogs', round($return->quantity * ($costs[$product] ?? 0), 2), $label, 'Returns');
                }
                $pair($return->date, 'receivable', $money, $return->refunded, $label, 'Refunds paid');
            } else {
                $pair($return->date, 'payable', $product ? 'inventory' : 'expense', $return->amount - $tax, $label, 'Returns');
                $pair($return->date, 'payable', 'tax', $tax, $label, 'Returns');
                $pair($return->date, $money, 'payable', $return->refunded, $label, 'Refunds received');
            }
        }

        // Money paid / received back on a return after its day.
        foreach (\App\Models\ReturnRefund::all() as $refund) {
            $this->ref = 'refund:'.$refund->id;
            $money = $this->moneyFor($refund->method, $refund->money_account_id);
            $label = $refund->return_number.' — '.__('Refund');
            if ($refund->type === 'sales') {
                $pair($refund->date, 'receivable', $money, $refund->amount, $label, 'Refunds paid');
            } else {
                $pair($refund->date, $money, 'payable', $refund->amount, $label, 'Refunds received');
            }
        }
    }

    protected function stockMoves(callable $pair)
    {
        $costs = $this->averageCosts();

        // Damaged stock is already written off: its count moves nothing in the books.
        foreach (StockMove::with('product:id,name')->whereNull('invoice_id')->whereNull('return_id')->where('location', '!=', 'damaged')->get() as $move) {
            $this->ref = 'stock:'.$move->id;
            $value = round(abs($move->quantity) * ($costs[$move->stock_product_id] ?? 0), 2);
            $label = ($move->product?->name ?? '').' — '.($move->note ?: __('Stock adjustment'));

            $move->quantity > 0
                ? $pair($move->date, 'inventory', 'opening', $value, $label, 'Stock adjustment')
                : $pair($move->date, 'stock_loss', 'inventory', $value, $label, 'Stock adjustment');
        }

        // What the stock is worth, corrected by an approved value adjustment.
        foreach (\App\Models\StockAdjustment::with('product:id,name')->where('kind', 'value')->where('status', 'approved')->get() as $adjustment) {
            $this->ref = 'adjustment:'.$adjustment->id;
            $label = ($adjustment->product?->name ?? '').' — '.$adjustment->number.' '.$adjustment->reason;
            $pair($adjustment->date, 'inventory', 'stock_loss', $adjustment->value_delta, $label, 'Stock adjustment');
        }
    }

    protected function vouchers(callable $add)
    {
        $money = $this->moneyIds();

        VoucherEntry::with('voucher')->get()->each(function ($entry) use ($add, $money) {
            $voucher = $entry->voucher;
            // A draft is written down, not posted.
            if (! $voucher || $voucher->status === 'draft') {
                return;
            }
            $this->ref = 'voucher:'.$voucher->id;
            $group = match ($voucher->type) {
                'contra' => 'Transfers',
                'receipt' => 'Other receipts',
                'payment' => 'Other payments',
                default => 'Journal',
            };
            // A journal touching cash still shows in the cash flow.
            if ($group === 'Journal' && in_array($entry->ledger_account_id, $money, true)) {
                $group = $entry->debit > 0 ? 'Other receipts' : 'Other payments';
            }
            $add($voucher->date, (int) $entry->ledger_account_id, $entry->debit, $entry->credit,
                $voucher->number.($voucher->narration ? ' — '.$voucher->narration : ''), $group,
                route('accounts.vouchers.show', $voucher));
        });
    }
}
