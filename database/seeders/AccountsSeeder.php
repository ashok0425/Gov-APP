<?php

namespace Database\Seeders;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo books to try the accounts screens with: income and expense
 * categories with their items, customers and payees (suppliers, staff, a
 * landlord), and about four months of invoices — paid, part-paid, unpaid
 * and overdue — with the payments against them.
 *
 * Re-runnable without doubling: categories, items and parties are matched
 * by name, and the invoices are only made while the books are still empty.
 * Fixed random seed, so every run tells the same story.
 */
class AccountsSeeder extends Seeder
{
    protected const INCOME = [
        'Tuition Fees' => [['Monthly tuition fee', 3500, 'month'], ['Exam fee', 800, 'term'], ['Admission fee', 5000, null]],
        'Transport' => [['School bus fee', 1500, 'month']],
        'Sales & Services' => [['Uniform set', 2200, 'set'], ['Books and stationery', 1800, 'set'], ['Consultation', 1000, 'visit']],
        'Other Income' => [['Hall rent', 6000, 'day'], ['Donation', 0, null]],
    ];

    protected const EXPENSE = [
        'Salaries' => [['Teacher salary', 30000, 'month'], ['Staff salary', 18000, 'month']],
        'Rent' => [['Building rent', 45000, 'month']],
        'Utilities' => [['Electricity bill', 4500, 'month'], ['Water bill', 900, 'month'], ['Internet', 1500, 'month']],
        'Purchases' => [['Stationery stock', 250, 'pcs'], ['Uniform stock', 1400, 'set']],
        'Repairs & Maintenance' => [['Plumbing repair', 3000, null], ['Computer repair', 2500, null]],
    ];

    protected const CUSTOMERS = [
        ['Aarav Shrestha', 'STU-001', '9841000001', 0],
        ['Sita Thapa', 'STU-002', '9841000002', 2000],
        ['Bikash Gurung', 'STU-003', '9841000003', 0],
        ['Anjali Rai', 'STU-004', '9841000004', 0],
        ['Roshan Karki', 'STU-005', '9841000005', 1500],
        ['Pooja Magar', 'STU-006', '9841000006', 0],
        ['Suman Adhikari', 'STU-007', '9841000007', 0],
        ['Nisha Tamang', 'STU-008', '9841000008', 0],
        ['Himal Traders', null, '061520011', 0],
    ];

    protected const PAYEES = [
        ['Everest Stationers', 'supplier', 'SUP-01', '015550101', 5000],
        ['Nepal Uniform House', 'supplier', 'SUP-02', '015550102', 0],
        ['Ramesh Bhandari', 'employee', 'EMP-01', '9851000001', 0],
        ['Gita Poudel', 'employee', 'EMP-02', '9851000002', 0],
        ['Hari Prasad Joshi', 'landlord', null, '9851000003', 0],
        ['Nepal Electricity Authority', 'service', null, '1150', 0],
        ['WorldLink Internet', 'service', null, '015970000', 0],
    ];

    /**
     * The books go to the first office, made here when there is none, so a
     * fresh install has somewhere to open.
     */
    public function run()
    {
        $office = Office::orderBy('id')->first() ?? Office::create(['name' => cms('meta_title') ?: 'Demo School']);

        Office::within($office, fn () => $this->fill());
    }

    protected function fill()
    {
        mt_srand(2026);

        $this->settings();
        $items = $this->catalogue();
        [$customers, $payees] = $this->parties();

        if (Invoice::exists()) {
            $this->command?->warn('Accounts already has invoices — categories, items and parties were topped up, invoices left alone.');

            return;
        }

        DB::transaction(function () use ($items, $customers, $payees) {
            $this->incomeInvoices($items['income'], $customers);
            $this->expenseInvoices($items['expense'], $payees);
        });

        $this->command?->info('Accounts demo data seeded: '.Invoice::count().' invoices, '.Payment::count().' payments.');
    }

    protected function settings()
    {
        $settings = InvoiceSetting::current();

        $settings->update([
            'business_name' => $settings->business_name ?: 'Shree Demo Secondary School',
            'address' => $settings->address ?: 'Kathmandu, Nepal',
            'phone' => $settings->phone ?: '01-4000000',
            'tax_number' => $settings->tax_number ?: '600000000',
            'customer_label' => 'Student',
            'customer_label_plural' => 'Students',
            'supplier_label' => 'Payee',
            'supplier_label_plural' => 'Payees',
            'terms' => $settings->terms ?: "Fees once paid are not refundable.\nPlease pay by the due date.",
            'footer_note' => $settings->footer_note ?: 'Thank you!',
            'default_due_days' => $settings->default_due_days ?: 15,
        ]);

        InvoiceSetting::forget();
    }

    /** @return array{income: \Illuminate\Support\Collection, expense: \Illuminate\Support\Collection} */
    protected function catalogue()
    {
        $made = ['income' => collect(), 'expense' => collect()];

        foreach (['income' => self::INCOME, 'expense' => self::EXPENSE] as $type => $categories) {
            foreach ($categories as $name => $items) {
                $category = AccountCategory::firstOrCreate(['type' => $type, 'name' => $name], ['status' => 1]);

                foreach ($items as [$item, $rate, $unit]) {
                    $made[$type]->push(AccountItem::firstOrCreate(
                        ['account_category_id' => $category->id, 'name' => $item],
                        ['rate' => $rate, 'unit' => $unit, 'status' => 1]
                    ));
                }
            }
        }

        return $made;
    }

    protected function parties()
    {
        $customers = collect(self::CUSTOMERS)->map(fn ($c) => Party::firstOrCreate(
            ['type' => 'customer', 'name' => $c[0]],
            ['code' => $c[1], 'phone' => $c[2], 'opening_balance' => $c[3], 'address' => 'Kathmandu', 'status' => 1]
        ));

        $payees = collect(self::PAYEES)->map(fn ($p) => Party::firstOrCreate(
            ['type' => 'supplier', 'name' => $p[0]],
            ['role' => $p[1], 'code' => $p[2], 'phone' => $p[3], 'opening_balance' => $p[4], 'status' => 1]
        ));

        return [$customers, $payees];
    }

    /** Monthly fees for every student, plus odd sales; a few walk-ins. */
    protected function incomeInvoices($items, $customers)
    {
        $tuition = $items->firstWhere('name', 'Monthly tuition fee');
        $bus = $items->firstWhere('name', 'School bus fee');
        $students = $customers->filter(fn ($c) => str_starts_with((string) $c->code, 'STU-'));

        foreach (range(3, 0) as $monthsAgo) {
            $date = today()->subMonthsNoOverflow($monthsAgo)->startOfMonth()->addDays(mt_rand(0, 4));
            if ($date->isFuture()) {
                $date = today();
            }

            foreach ($students as $i => $student) {
                $lines = [[$tuition, 1, $tuition->rate]];
                if ($i % 3 === 0) {
                    $lines[] = [$bus, 1, $bus->rate];
                }
                if ($monthsAgo === 3 && $i % 4 === 1) {
                    $lines[] = [$items->firstWhere('name', 'Uniform set'), 1, 2200];
                }

                // Older months are mostly settled; the latest is mostly open.
                $pay = $monthsAgo >= 2 ? [1, 1, 1, 0.5][mt_rand(0, 3)] : [1, 0.5, 0, 0][mt_rand(0, 3)];

                $this->invoice('income', $student, $date, $lines, $pay, discount: $i === 2 ? 500 : 0);
            }
        }

        // Walk-in counter sales and the odd hall booking.
        foreach (range(1, 8) as $n) {
            $item = $items->whereIn('name', ['Books and stationery', 'Uniform set', 'Consultation', 'Hall rent'])->random();
            $this->invoice('income', $n % 4 === 0 ? $customers->last() : null, today()->subDays(mt_rand(0, 110)), [[$item, mt_rand(1, 3), $item->rate]], 1);
        }
    }

    /** Salaries and rent every month, bills, and stock purchases on credit. */
    protected function expenseInvoices($items, $payees)
    {
        $by = fn ($name) => $items->firstWhere('name', $name);
        $payee = fn ($name) => $payees->firstWhere('name', $name);

        foreach (range(3, 0) as $monthsAgo) {
            $month = today()->subMonthsNoOverflow($monthsAgo);
            $end = $monthsAgo === 0 ? today() : $month->copy()->endOfMonth();
            $start = $month->copy()->startOfMonth();

            $this->invoice('expense', $payee('Ramesh Bhandari'), $end, [[$by('Teacher salary'), 1, 30000]], $monthsAgo === 0 ? 0 : 1, method: 'bank');
            $this->invoice('expense', $payee('Gita Poudel'), $end, [[$by('Staff salary'), 1, 18000]], $monthsAgo === 0 ? 0 : 1, method: 'bank');
            $this->invoice('expense', $payee('Hari Prasad Joshi'), $start->copy()->addDays(2), [[$by('Building rent'), 1, 45000]], 1, method: 'cheque');
            $this->invoice('expense', $payee('Nepal Electricity Authority'), $start->copy()->addDays(10), [[$by('Electricity bill'), 1, mt_rand(38, 55) * 100]], $monthsAgo === 0 ? 0 : 1);
            $this->invoice('expense', $payee('WorldLink Internet'), $start->copy()->addDays(5), [[$by('Internet'), 1, 1500]], 1, method: 'online');
        }

        // Stock bought on credit, settled slowly.
        $this->invoice('expense', $payee('Everest Stationers'), today()->subDays(95), [[$by('Stationery stock'), 120, 250]], 1, tax: 13);
        $this->invoice('expense', $payee('Everest Stationers'), today()->subDays(40), [[$by('Stationery stock'), 80, 260]], 0.4, tax: 13);
        $this->invoice('expense', $payee('Nepal Uniform House'), today()->subDays(70), [[$by('Uniform stock'), 30, 1400]], 0.5, tax: 13);

        // Petty expenses with nobody to chase.
        $this->invoice('expense', null, today()->subDays(20), [[$by('Plumbing repair'), 1, 3000], [$by('Water bill'), 1, 900]], 1);
        $this->invoice('expense', null, today()->subDays(6), [[$by('Computer repair'), 1, 2500]], 1);
    }

    /**
     * One invoice with its lines, and — for the share of it given by $pay
     * (1 paid, 0.5 half, 0 nothing) — a payment a few days after its date.
     */
    protected function invoice($type, ?Party $party, $date, array $lines, $pay, $discount = 0, $tax = 0, $method = 'cash')
    {
        $settings = InvoiceSetting::current();
        [$sequence, $number] = Invoice::nextNumber($type);

        $rows = collect($lines)->map(fn ($l) => [
            'account_item_id' => $l[0]->id,
            'account_category_id' => $l[0]->account_category_id,
            'description' => $l[0]->name,
            'quantity' => $l[1],
            'rate' => $l[2],
            'amount' => round($l[1] * $l[2], 2),
        ]);

        $subtotal = $rows->sum('amount');
        $taxAmount = round(($subtotal - $discount) * $tax / 100, 2);
        $total = round($subtotal - $discount + $taxAmount, 2);

        $invoice = Invoice::create([
            'type' => $type,
            'sequence' => $sequence,
            'number' => $number,
            'party_id' => $party?->id,
            'date' => $date,
            'due_date' => $party && $settings->default_due_days ? $date->copy()->addDays($settings->default_due_days) : null,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax_percent' => $tax,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'created_by' => User::where('role', 1)->value('id'),
        ]);
        $invoice->lines()->createMany($rows->all());

        $amount = round($total * $pay, 2);
        if ($amount > 0) {
            $paidOn = $date->copy()->addDays(mt_rand(0, 6));
            $invoice->payments()->create([
                'type' => $type,
                'party_id' => $party?->id,
                'date' => $paidOn->isFuture() ? today() : $paidOn,
                'amount' => $amount,
                'method' => $method,
            ]);
        }
        // Each line's share of the total, and what the payment paid of it.
        $invoice->refreshPaid();

        return $invoice;
    }
}
