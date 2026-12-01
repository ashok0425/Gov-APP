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

    protected ?Collection $all = null;

    public function __construct()
    {
        LedgerAccount::ensureSystem();
        $this->accounts = LedgerAccount::orderBy('code')->get()->keyBy('id');
        $this->ids = $this->accounts->whereNotNull('system')->mapWithKeys(fn ($a) => [$a->system => $a->id])->all();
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
        $side = fn ($type, $sign) => $rows->filter(fn ($r) => $r['account']->type === $type)
            ->map(fn ($r) => ['account' => $r['account'], 'amount' => round($sign * $r['closing'], 2)])
            ->filter(fn ($r) => abs($r['amount']) > 0.004)->values();

        $profit = -$rows->filter(fn ($r) => in_array($r['account']->type, ['income', 'expense'], true))->sum('closing');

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
        $money = collect(LedgerAccount::MONEY)->map(fn ($k) => $this->id($k))->filter()->all();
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
    public function averageCosts()
    {
        if ($this->costs !== null) {
            return $this->costs;
        }

        $bought = InvoiceLine::query()
            ->join('account_items', 'account_items.id', '=', 'invoice_lines.account_item_id')
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', 'expense')->where('invoices.kind', 'purchase')->whereNull('invoices.deleted_at')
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
            ]);
        };
        $pair = function ($date, $dr, $cr, $amount, $label, $group, $url = null) use ($add) {
            $add($date, $dr, $amount, 0, $label, $group, $url);
            $add($date, $cr, 0, $amount, $label, $group, $url);
        };

        $this->openings($pair);
        $this->invoices($add, $pair);
        $this->payments($pair);
        $this->returns($pair);
        $this->stockMoves($pair);
        $this->vouchers($add);
        $this->assets($add, $pair);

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
                        $money = LedgerAccount::keyForMethod($e->method);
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
                $url = route('accounts.invoices.show', $invoice);
                $label = $invoice->number.($invoice->party ? ' — '.$invoice->party->name : '');
                $net = $invoice->total - $invoice->tax_amount;

                if ($invoice->type === 'income') {
                    $group = $invoice->kind === 'other' ? 'Other income' : 'Sales';
                    $add($invoice->date, 'receivable', $invoice->total, 0, $label, $group, $url);
                    $add($invoice->date, $invoice->kind === 'other' ? 'other_income' : 'sales', 0, $net, $label, $group, $url);
                    $add($invoice->date, 'tax', 0, $invoice->tax_amount, $label, $group, $url);

                    // What the goods sold cost us.
                    $cost = $invoice->lines->sum(fn ($line) => $line->item?->stock_product_id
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

                // A purchase stocks what is kept in stock; the rest is spent.
                $stocked = 0.0;
                if ($invoice->kind === 'purchase' && $invoice->subtotal > 0) {
                    $share = $net / $invoice->subtotal;
                    $stocked = round($invoice->lines->filter(fn ($l) => $l->item?->stock_product_id)->sum('amount') * $share, 2);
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
        Payment::with(['party:id,name', 'invoice:id,number'])->orderBy('date')->chunk(500, function ($payments) use ($pair) {
            foreach ($payments as $payment) {
                $money = LedgerAccount::keyForMethod($payment->method);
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
            $label = $return->number.' — '.$return->description;
            $product = $return->item?->stock_product_id;
            $money = LedgerAccount::keyForMethod($return->refund_method);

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
            $money = LedgerAccount::keyForMethod($refund->method);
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
            $value = round(abs($move->quantity) * ($costs[$move->stock_product_id] ?? 0), 2);
            $label = ($move->product?->name ?? '').' — '.($move->note ?: __('Stock adjustment'));

            $move->quantity > 0
                ? $pair($move->date, 'inventory', 'opening', $value, $label, 'Stock adjustment')
                : $pair($move->date, 'stock_loss', 'inventory', $value, $label, 'Stock adjustment');
        }

        // What the stock is worth, corrected by an approved value adjustment.
        foreach (\App\Models\StockAdjustment::with('product:id,name')->where('kind', 'value')->where('status', 'approved')->get() as $adjustment) {
            $label = ($adjustment->product?->name ?? '').' — '.$adjustment->number.' '.$adjustment->reason;
            $pair($adjustment->date, 'inventory', 'stock_loss', $adjustment->value_delta, $label, 'Stock adjustment');
        }
    }

    protected function vouchers(callable $add)
    {
        $money = collect(LedgerAccount::MONEY)->map(fn ($k) => $this->id($k))->all();

        VoucherEntry::with('voucher')->get()->each(function ($entry) use ($add, $money) {
            $voucher = $entry->voucher;
            // A draft is written down, not posted.
            if (! $voucher || $voucher->status === 'draft') {
                return;
            }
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
