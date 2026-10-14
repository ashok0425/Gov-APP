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
 * are what actually changed hands.
 */
class Report
{
    public function __construct(public Period $period)
    {
    }

    public function summary()
    {
        $invoiced = $this->period->apply(Invoice::query())
            ->selectRaw('type, COALESCE(SUM(total), 0) as total, COUNT(*) as count')
            ->groupBy('type')->get()->keyBy('type');

        $moved = $this->period->apply(Payment::query())
            ->selectRaw('type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('type')->pluck('total', 'type');

        $income = (float) ($invoiced['income']->total ?? 0);
        $expense = (float) ($invoiced['expense']->total ?? 0);
        $received = (float) ($moved['income'] ?? 0);
        $paidOut = (float) ($moved['expense'] ?? 0);

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => round($income - $expense, 2),
            'received' => $received,
            'paid_out' => $paidOut,
            'cash_flow' => round($received - $paidOut, 2),
            'income_count' => (int) ($invoiced['income']->count ?? 0),
            'expense_count' => (int) ($invoiced['expense']->count ?? 0),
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
     * One row per day, week or month in the period: income, expense, net,
     * received, paid out. Grouped by date in SQL, bucketed here, so it runs
     * the same on MySQL and on the SQLite the tests use.
     */
    public function timeline($groupBy)
    {
        $invoiced = $this->period->apply(Invoice::query())
            ->selectRaw('date, type, SUM(total) as total')
            ->groupBy('date', 'type')->get();

        $moved = $this->period->apply(Payment::query())
            ->selectRaw('date, type, SUM(amount) as total')
            ->groupBy('date', 'type')->get();

        $first = collect([$invoiced->min('date'), $moved->min('date')])->filter()->min();
        $last = collect([$invoiced->max('date'), $moved->max('date')])->filter()->max();

        $rows = [];
        foreach ($this->period->buckets($groupBy, \Carbon\Carbon::parse($first ?? today()), \Carbon\Carbon::parse($last ?? today())) as $key => $label) {
            $rows[$key] = ['label' => $label, 'income' => 0.0, 'expense' => 0.0, 'received' => 0.0, 'paid_out' => 0.0];
        }

        foreach ($invoiced as $row) {
            $key = Period::bucketKey($row->date, $groupBy);
            if (isset($rows[$key])) {
                $rows[$key][$row->type] += (float) $row->total;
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
        return InvoiceLine::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->leftJoin('account_categories', 'account_categories.id', '=', 'invoice_lines.account_category_id')
            ->where('invoices.type', $type)
            ->when($this->period->from, fn ($q) => $q->whereDate('invoices.date', '>=', $this->period->from->toDateString()))
            ->when($this->period->to, fn ($q) => $q->whereDate('invoices.date', '<=', $this->period->to->toDateString()))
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
        return InvoiceLine::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.type', $type)
            ->when($this->period->from, fn ($q) => $q->whereDate('invoices.date', '>=', $this->period->from->toDateString()))
            ->when($this->period->to, fn ($q) => $q->whereDate('invoices.date', '<=', $this->period->to->toDateString()))
            ->groupBy('invoice_lines.description')
            ->orderByDesc(DB::raw('SUM(invoice_lines.amount)'))
            ->limit($limit)
            ->get([
                'invoice_lines.description',
                DB::raw('SUM(invoice_lines.quantity) as quantity'),
                DB::raw('SUM(invoice_lines.amount) as amount'),
            ]);
    }
}
