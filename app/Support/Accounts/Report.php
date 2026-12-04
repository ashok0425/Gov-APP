<?php

namespace App\Support\Accounts;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Party;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * The sums the dashboard and the reports screen show, for one period.
 * "Income" and "Expense" are what was invoiced; "Received" and "Paid out"
 * are what actually changed hands. Money out is split by kind: expenses,
 * purchases and staff salary.
 *
 * Filters narrow every figure alike:
 *  - show: income | expense | purchase | salary (one side or kind only)
 *  - party, category, item: ids. With a category or item, "invoiced"
 *    counts only the matching lines, not the whole bills they sit on;
 *    received/paid out are the payments on bills that have such lines.
 */
class Report
{
    public const SHOW = ['income', 'expense', 'purchase', 'salary', 'asset'];

    public function __construct(public Period $period, public array $filters = [])
    {
        $this->filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function summary()
    {
        $invoiced = $this->invoiced(['invoices.type', 'invoices.kind'])->get();
        $moved = $this->payments()
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')->pluck('total', 'type');

        $income = (float) $invoiced->where('type', 'income')->sum('total');
        $byKind = collect(Invoice::KINDS)->mapWithKeys(fn ($kind) => [
            $kind => round((float) $invoiced->where('type', 'expense')->where('kind', $kind)->sum('total'), 2),
        ])->all();
        $expense = round((float) $invoiced->where('type', 'expense')->whereNotIn('kind', Invoice::CAPITAL_KINDS)->sum('total'), 2);
        $received = (float) ($moved['income'] ?? 0);
        $paidOut = (float) ($moved['expense'] ?? 0);

        return [
            'income' => $income,
            'expense' => $expense,
            'by_kind' => $byKind,
            'net' => round($income - $expense, 2),
            'received' => $received,
            'paid_out' => $paidOut,
            'cash_flow' => round($received - $paidOut, 2),
            'income_count' => (int) $invoiced->where('type', 'income')->sum('count'),
            'expense_count' => (int) $invoiced->where('type', 'expense')->sum('count'),
        ];
    }

    /** Outstanding right now, whatever the period: owed to us and owed by us. */
    public static function outstanding()
    {
        $totals = [];

        foreach (['customer', 'supplier'] as $type) {
            $parties = Party::ofType($type)->withBalance()->get();
            $totals[$type] = (float) $parties->sum(fn ($party) => max(0, $party->balance));
        }

        // Walk-in invoices have no party but can still be part-paid.
        $walkIn = Invoice::whereNull('party_id')->whereColumn('paid', '<', 'total')
            ->selectRaw('type, COALESCE(SUM(total - paid), 0) as due')->groupBy('type')->pluck('due', 'type');

        return [
            'receivable' => round($totals['customer'] + (float) ($walkIn['income'] ?? 0), 2),
            'payable' => round($totals['supplier'] + (float) ($walkIn['expense'] ?? 0), 2),
        ];
    }

    /**
     * One row per day, week or month in the period: income, expense (all
     * money out, also split as out_expense/out_purchase/out_salary), net,
     * received, paid out. Grouped by date in SQL, bucketed here, so it runs
     * the same on MySQL and on the SQLite the tests use.
     */
    public function timeline($groupBy)
    {
        $invoiced = $this->invoiced(['invoices.date', 'invoices.type', 'invoices.kind'])->get();

        $moved = $this->payments()
            ->selectRaw('date, type, SUM(amount) as total')
            ->groupBy('date', 'type')->get();

        $first = collect([$invoiced->min('date'), $moved->min('date')])->filter()->min();
        $last = collect([$invoiced->max('date'), $moved->max('date')])->filter()->max();

        $blank = ['income' => 0.0, 'expense' => 0.0, 'received' => 0.0, 'paid_out' => 0.0]
            + collect(Invoice::KINDS)->mapWithKeys(fn ($kind) => ["out_{$kind}" => 0.0])->all();

        $rows = [];
        foreach ($this->period->buckets($groupBy, \Carbon\Carbon::parse($first ?? today()), \Carbon\Carbon::parse($last ?? today())) as $key => $label) {
            $rows[$key] = ['label' => $label] + $blank;
        }

        foreach ($invoiced as $row) {
            $key = Period::bucketKey($row->date, $groupBy);
            if (isset($rows[$key])) {
                if (! ($row->type === 'expense' && in_array($row->kind, Invoice::CAPITAL_KINDS, true))) {
                    $rows[$key][$row->type] += (float) $row->total;
                }
                if ($row->type === 'expense') {
                    $rows[$key]['out_'.($row->kind ?: 'expense')] += (float) $row->total;
                }
            }
        }

        foreach ($moved as $row) {
            $key = Period::bucketKey($row->date, $groupBy);
            if (isset($rows[$key])) {
                $rows[$key][$row->type === 'income' ? 'received' : 'paid_out'] += (float) $row->total;
            }
        }

        return collect($rows)->map(function ($row) {
            $row['net'] = round($row['income'] - $row['expense'], 2);

            return $row;
        });
    }

    /**
     * Line amounts per category for one side of the books. Lines are before
     * the invoice-level discount and tax, so these add up to the subtotals.
     */
    public function byCategory($type)
    {
        return $this->lines($type)
            ->leftJoin('account_categories', 'account_categories.id', '=', 'invoice_lines.account_category_id')
            ->groupBy('invoice_lines.account_category_id', 'account_categories.name')
            ->orderByDesc(DB::raw('SUM(invoice_lines.amount)'))
            ->get([
                'invoice_lines.account_category_id',
                DB::raw('account_categories.name as name'),
                DB::raw('SUM(invoice_lines.amount) as amount'),
                DB::raw('COUNT(DISTINCT invoices.id) as invoices'),
            ])
            ->map(fn ($row) => [
                'name' => $row->name ?? __('Uncategorised'),
                'amount' => (float) $row->amount,
                'invoices' => (int) $row->invoices,
            ]);
    }

    /** Line amounts per item for one side of the books. */
    public function byItem($type, $limit = 10)
    {
        return $this->lines($type)
            ->groupBy('invoice_lines.description')
            ->orderByDesc(DB::raw('SUM(invoice_lines.amount)'))
            ->limit($limit)
            ->get([
                'invoice_lines.description',
                DB::raw('SUM(invoice_lines.quantity) as quantity'),
                DB::raw('SUM(invoice_lines.amount) as amount'),
            ]);
    }

    /** The entries themselves, oldest first: every bill the filters keep. */
    public function entries()
    {
        return $this->filterInvoices($this->period->apply(Invoice::query()))
            ->with('party')
            ->orderBy('date')->orderBy('id');
    }

    /** Whether a category or item filter is on: sums then come from lines. */
    protected function byLines()
    {
        return isset($this->filters['category']) || isset($this->filters['item']);
    }

    /**
     * What was invoiced in the period, grouped by $columns (invoices.*), as
     * rows with the bare column names plus total and count.
     */
    protected function invoiced(array $columns)
    {
        if ($this->byLines()) {
            return $this->lines()
                ->selectRaw(implode(', ', $columns).', SUM(invoice_lines.amount) as total, COUNT(DISTINCT invoices.id) as count')
                ->groupBy($columns);
        }

        $names = array_map(fn ($column) => str_replace('invoices.', '', $column), $columns);

        return $this->filterInvoices($this->period->apply(Invoice::query()))
            ->selectRaw(implode(', ', $names).', COALESCE(SUM(total), 0) as total, COUNT(*) as count')
            ->groupBy($names);
    }

    /** Invoice lines in the period, filtered, joined to their invoice. */
    protected function lines($type = null)
    {
        return $this->filterInvoices(
            InvoiceLine::query()
                ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')->whereNull('invoices.deleted_at')
                ->where('invoices.stage', '<>', Invoice::SAVED)
                ->when($type, fn ($q) => $q->where('invoices.type', $type))
                ->when($this->period->from, fn ($q) => $q->whereDate('invoices.date', '>=', $this->period->from->toDateString()))
                ->when($this->period->to, fn ($q) => $q->whereDate('invoices.date', '<=', $this->period->to->toDateString())),
            'invoices.',
            true,
        );
    }

    /** Payments in the period, on bills the filters keep. */
    protected function payments()
    {
        $query = $this->period->apply(Payment::query())
            ->when($this->filters['party'] ?? null, fn ($q, $party) => $q->where('party_id', $party));

        if (array_diff_key($this->filters, ['party' => true])) {
            $query->whereIn('invoice_id', $this->filterInvoices(Invoice::query()->select('id')));
        }

        return $query;
    }

    /**
     * The filters on an invoices query. $prefix for joined queries; $onLines
     * when the query is over lines, so category/item match the line itself.
     */
    protected function filterInvoices($query, $prefix = '', $onLines = false)
    {
        $show = $this->filters['show'] ?? null;
        $category = $this->filters['category'] ?? null;
        $item = $this->filters['item'] ?? null;

        $query
            ->when($show === 'income', fn ($q) => $q->where($prefix.'type', 'income'))
            ->when(in_array($show, Invoice::KINDS, true), fn ($q) => $q->where($prefix.'type', 'expense')->where($prefix.'kind', $show))
            ->when($this->filters['party'] ?? null, fn ($q, $party) => $q->where($prefix.'party_id', $party));

        if ($onLines) {
            return $query
                ->when($category, fn ($q) => $q->where('invoice_lines.account_category_id', $category))
                ->when($item, fn ($q) => $q->where('invoice_lines.account_item_id', $item));
        }

        return $query
            ->when($category, fn ($q) => $q->whereIn($prefix.'id', InvoiceLine::select('invoice_id')->where('account_category_id', $category)))
            ->when($item, fn ($q) => $q->whereIn($prefix.'id', InvoiceLine::select('invoice_id')->where('account_item_id', $item)));
    }
}
