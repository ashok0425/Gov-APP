<?php

namespace Database\Seeders;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\Minute;
use App\Models\Office;
use App\Models\Party;
use App\Models\StaffLeave;
use App\Models\StockProduct;
use App\Models\User;
use App\Models\Worker;
use App\Support\Bs;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A little of everything in ONE office's books, to try every screen with:
 * sales and purchase items, customers and suppliers, sales (paid, part-paid,
 * unpaid), expenses, purchases, decisions, and staff — monthly and daily,
 * with attendance, salary paid and still due, and leave. The goods are kept
 * in stock, so the purchases and sales move it.
 *
 * The office is the one the login below belongs to (SEED_EMAIL in .env to
 * pick another). Nothing else is touched. Safe to run twice: it stops if
 * the office already has its sample customer. Everything goes in one
 * transaction, so a failure leaves the books as they were.
 *
 *     php artisan db:seed --class=UserBooksSeeder --force
 */
class UserBooksSeeder extends Seeder
{
    public const EMAIL = 'ashokmehta1234y+1@gmail.com';

    /** Already seeded when the office has this customer. */
    protected const MARKER = 'Sita Traders';

    public function run()
    {
        $email = env('SEED_EMAIL', self::EMAIL);
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->command?->error("No login with the email {$email}. Nothing seeded.");

            return;
        }

        $office = $user->office_id ? Office::find($user->office_id) : null;
        if (! $office) {
            $this->command?->error("{$email} doesn't belong to an office. Nothing seeded.");

            return;
        }

        // Entries are made "by" this login, in its office's books.
        Auth::setUser($user);

        Office::within($office, function () use ($office) {
            if (Party::where('name', self::MARKER)->exists()) {
                $this->command?->warn("{$office->name} already has the sample data. Nothing seeded.");

                return;
            }

            DB::transaction(fn () => $this->fill());

            $this->command?->info("Sample books seeded for {$office->name}: ".Invoice::count().' entries, '.Worker::count().' staff.');
        });
    }

    protected function fill()
    {
        $items = $this->items();
        $parties = $this->parties();
        $minutes = $this->minutes();

        $this->sales($items, $parties);
        $this->purchases($items, $parties, $minutes);
        $this->expenses($items, $parties);
        $this->staff($minutes);
    }

    /** Goods bought and sold under the same name, and a service. Expenses need no items. */
    protected function items()
    {
        $catalogue = [
            ['income', 'Goods', 'Rice 25kg bag', 2200, 'bag'],
            ['income', 'Goods', 'Cooking oil 1L', 320, 'bottle'],
            ['income', 'Services', 'Home delivery', 150, null],
            ['expense', 'Goods', 'Rice 25kg bag', 1800, 'bag'],
            ['expense', 'Goods', 'Cooking oil 1L', 250, 'bottle'],
        ];

        $items = [];
        foreach ($catalogue as [$type, $category, $name, $rate, $unit]) {
            $categoryId = AccountCategory::firstOrCreate(['type' => $type, 'name' => $category], ['status' => 1])->id;
            // Goods are kept in stock: bought in, sold out of the same count.
            $stock = $category === 'Goods' ? StockProduct::firstOrCreate(['name' => $name], ['unit' => $unit, 'quantity' => 0])->id : null;
            $items[$type.':'.$name] = AccountItem::firstOrCreate(
                ['account_category_id' => $categoryId, 'name' => $name],
                ['rate' => $rate, 'unit' => $unit, 'status' => 1, 'stock_product_id' => $stock]
            );
        }

        return $items;
    }

    protected function parties()
    {
        $make = fn ($type, $name, $extra) => Party::create(['type' => $type, 'name' => $name, 'status' => 1, 'opening_balance' => 0] + $extra);

        return [
            'sita' => $make('customer', self::MARKER, ['code' => 'C-001', 'phone' => '9841000101', 'address' => 'Gulariya']),
            'hari' => $make('customer', 'Hari Bahadur Khadka', ['phone' => '9841000102', 'address' => 'Barbardiya']),
            'gita' => $make('customer', 'Gita Kirana Pasal', ['code' => 'C-003', 'phone' => '9841000103']),
            'everest' => $make('supplier', 'Everest Wholesale', ['role' => 'supplier', 'code' => 'S-001', 'phone' => '081520101', 'tax_number' => '601234567']),
            'nea' => $make('supplier', 'Nepal Electricity Authority', ['role' => 'service', 'phone' => '1150']),
            'landlord' => $make('supplier', 'Ram Prasad Adhikari', ['role' => 'landlord', 'phone' => '9858000101']),
        ];
    }

    protected function minutes()
    {
        return [
            'stock' => Minute::create(['number' => '1', 'date' => today()->subDays(30), 'title' => 'Approve monthly stock purchase', 'summary' => 'Buy rice and oil from Everest Wholesale every month.']),
            'staff' => Minute::create(['number' => '2', 'date' => today()->subDays(45), 'title' => 'Hire shop staff', 'summary' => 'One shop manager on a monthly salary, two helpers by the day.']),
        ];
    }

    /** Paid in full, part-paid, unpaid and due, and a walk-in. */
    protected function sales($items, $parties)
    {
        $rice = $items['income:Rice 25kg bag'];
        $oil = $items['income:Cooking oil 1L'];
        $delivery = $items['income:Home delivery'];

        $this->entry('income', null, $parties['sita'], today()->subDays(12), [[$rice, 5], [$delivery, 1]], 1);
        $this->entry('income', null, $parties['hari'], today()->subDays(6), [[$rice, 1], [$oil, 4]], 0.5);
        $this->entry('income', null, $parties['gita'], today()->subDays(2), [[$rice, 10], [$oil, 12]], 0, dueIn: 15);
        $this->entry('income', null, null, today()->subDay(), [[$oil, 2]], 1);
    }

    protected function purchases($items, $parties, $minutes)
    {
        $rice = $items['expense:Rice 25kg bag'];
        $oil = $items['expense:Cooking oil 1L'];

        $this->entry('expense', 'purchase', $parties['everest'], today()->subDays(20), [[$rice, 20], [$oil, 30]], 1, minute: $minutes['stock'], method: 'bank');
        $this->entry('expense', 'purchase', $parties['everest'], today()->subDays(8), [[$rice, 10], [$oil, 12]], 0.5, tax: 13, minute: $minutes['stock'], dueIn: 30);
    }

    protected function expenses($items, $parties)
    {
        // Expenses are typed in: what for, and how much.
        $this->entry('expense', 'expense', $parties['landlord'], today()->subDays(10), [['Shop rent', 1, 25000]], 1, method: 'cheque');
        $this->entry('expense', 'expense', $parties['nea'], today()->subDays(15), [['Electricity bill', 1, 3500]], 1);
        $this->entry('expense', 'expense', null, today()->subDays(3), [['Internet', 1, 1500], ['Tea and snacks for meeting', 1, 650]], 0);
    }

    /**
     * A monthly shop manager with salary paid for two months and one month
     * still due; two daily helpers, one paid for last week and owed for this
     * week, one with no payroll yet. Leave, paid and unpaid. Pay is worked out
     * by payrolls from the attendance and left owed in Payables (one paid).
     */
    protected function staff($minutes)
    {
        $thisMonth = Bs::startOfMonth(today());
        $saturday = Worker::DEFAULT_WEEKLY_OFF;

        $manager = Worker::create([
            'name' => 'Bimala Shrestha', 'phone' => '9842000101', 'work' => 'Shop manager',
            'pay_type' => 'monthly', 'rate' => 25000, 'joined_on' => Bs::addMonths($thisMonth, -3),
            'weekly_off' => $saturday, 'leave_allowance' => 2, 'leave_period' => 'month', 'status' => 1,
        ]);
        $ramesh = Worker::create([
            'name' => 'Ramesh Tamang', 'phone' => '9842000102', 'work' => 'Helper — loading',
            'pay_type' => 'daily', 'minute_id' => $minutes['staff']->id, 'rate' => 900, 'weekly_off' => $saturday, 'leave_allowance' => 12, 'leave_period' => 'year', 'status' => 1,
        ]);
        $kamal = Worker::create([
            'name' => 'Kamal Magar', 'phone' => '9842000103', 'work' => 'Helper — delivery',
            'pay_type' => 'daily', 'minute_id' => $minutes['staff']->id, 'rate' => 800, 'weekly_off' => $saturday, 'status' => 1,
        ]);

        // Unpaid leave in last month (still due, so it shows as a deduction),
        // paid leave this month.
        $lastMonth = Bs::addMonths($thisMonth, -1);
        $this->leave($manager, $this->workday($manager, $lastMonth->copy()->addDays(9)), false, 'Family function');
        $this->leave($manager, $this->workday($manager, $thisMonth->copy()->addDays(2)), true, 'Sick');

        // Last month's attendance, every day, and its payroll: approved, still owed (Payables pays it).
        for ($day = $lastMonth->copy(), $end = Bs::endOfMonth($lastMonth)->startOfDay(); $day->lte($end); $day->addDay()) {
            if (! $manager->isDayOff($day) && ! StaffLeave::where('worker_id', $manager->id)->overlapping($day, $day)->exists()) {
                $this->attend($manager, $day->copy(), 1);
            }
        }
        $this->payroll($manager, $lastMonth, Bs::endOfMonth($lastMonth), 'Salary — last month', $minutes['staff']->id);

        // Ramesh: worked days 14–8 days ago, paid 7 days ago; worked since,
        // with a day of paid leave in between.
        $workdays = fn (Worker $w, $from, $to) => collect(range($from, $to))
            ->map(fn ($ago) => today()->subDays($ago))
            ->reject(fn ($date) => $w->isDayOff($date))->values();

        $paidLeave = $this->workday($ramesh, today()->subDays(4));
        foreach ($workdays($ramesh, 14, 8) as $i => $date) {
            $this->attend($ramesh, $date, $i === 2 ? 0.5 : 1);
        }
        // Their payroll, paid in cash the same day.
        $days = $workdays($ramesh, 14, 8);
        $this->asOf(today()->subDays(7), function () use ($ramesh, $days) {
            $payroll = $this->payroll($ramesh, $days->first(), $days->last(), 'Wages — loading');
            $payroll->invoice->payments()->create(['type' => 'expense', 'party_id' => $payroll->invoice->party_id, 'date' => today(), 'amount' => $payroll->net, 'method' => 'cash']);
            $payroll->invoice->refreshPaid();
        });
        foreach ($workdays($ramesh, 6, 1) as $date) {
            if (! $date->eq($paidLeave)) {
                $this->attend($ramesh, $date, 1);
            }
        }
        $this->leave($ramesh, $paidLeave, true, 'Festival');

        // Kamal: the last few days, one a half day, no payroll yet.
        foreach ($workdays($kamal, 4, 0) as $i => $date) {
            $this->attend($kamal, $date, $i === 1 ? 0.5 : 1);
        }
    }

    /**
     * One entry and its lines — [item, quantity] at the item's rate, or
     * [description, quantity, rate] typed in — and,
     * for the share $pay of it (1 all, 0.5 half, 0 none), a payment the
     * same day.
     */
    protected function entry($type, $kind, ?Party $party, Carbon $date, array $lines, $pay, $tax = 0, ?Minute $minute = null, $method = 'cash', $dueIn = null)
    {
        [$sequence, $number] = Invoice::nextNumber($type);

        $rows = collect($lines)->map(function ($line) {
            $item = $line[0] instanceof AccountItem ? $line[0] : null;
            $rate = $item ? $item->rate : $line[2];

            return [
                'account_item_id' => $item?->id,
                'account_category_id' => $item?->account_category_id,
                'description' => $item ? $item->name : $line[0],
                'quantity' => $line[1],
                'rate' => $rate,
                'amount' => round($line[1] * $rate, 2),
            ];
        });

        $subtotal = round($rows->sum('amount'), 2);
        $taxAmount = round($subtotal * $tax / 100, 2);
        $total = round($subtotal + $taxAmount, 2);

        $invoice = Invoice::create([
            'type' => $type,
            'kind' => $kind,
            'sequence' => $sequence,
            'number' => $number,
            'party_id' => $party?->id,
            'minute_id' => $minute?->id,
            'date' => $date,
            'due_date' => $dueIn ? $date->copy()->addDays($dueIn) : null,
            'subtotal' => $subtotal,
            'discount' => 0,
            'tax_percent' => $tax,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'created_by' => Auth::id(),
        ]);
        $invoice->lines()->createMany($rows->all());

        $amount = round($total * $pay, 2);
        if ($amount > 0) {
            $invoice->payments()->create([
                'type' => $type,
                'party_id' => $party?->id,
                'date' => $date,
                'amount' => $amount,
                'method' => $method,
                'created_by' => Auth::id(),
            ]);
        }
        $invoice->refreshPaid();
        $invoice->syncStock();

        return $invoice;
    }

    protected function attend(Worker $worker, Carbon $date, $days)
    {
        Attendance::create(['worker_id' => $worker->id, 'date' => $date->toDateString(), 'status' => $days < 1 ? 'half' : 'present', 'rate' => $worker->rate, 'work' => $worker->work]);
    }

    /** A payroll for the period (as the staff page's "तलब गणना"), left owed on its salary bill. */
    protected function payroll(Worker $worker, Carbon $from, Carbon $to, $description, $minuteId = null)
    {
        return \App\Models\Payroll::post($worker, [
            'start_date' => $from->toDateString(), 'end_date' => $to->toDateString(), 'date' => today()->toDateString(),
            'description' => $description, 'minute_id' => $minuteId,
        ]);
    }

    protected function leave(Worker $worker, Carbon $date, $paid, $reason)
    {
        StaffLeave::create([
            'worker_id' => $worker->id, 'from_date' => $date, 'to_date' => $date, 'days' => 1,
            'paid' => $paid, 'reason' => $reason, 'created_by' => Auth::id(),
        ]);
    }

    /** $date, or the next day that isn't the worker's day off. */
    protected function workday(Worker $worker, Carbon $date)
    {
        $date = $date->copy()->startOfDay();
        while ($worker->isDayOff($date)) {
            $date->addDay();
        }

        return $date;
    }

    /** Runs $callback as if today were $date — a payment made back then. */
    protected function asOf(Carbon $date, callable $callback)
    {
        $now = Carbon::getTestNow();
        Carbon::setTestNow($date->copy()->setTime(11, 0));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow($now);
        }
    }
}
