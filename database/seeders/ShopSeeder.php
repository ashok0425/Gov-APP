<?php

namespace Database\Seeders;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\Party;
use App\Models\ProductReturn;
use App\Models\StockProduct;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A grocery shop's sample books, in the office of one login: product
 * categories and products with stock; purchases from suppliers with their
 * bill numbers, batches and expiry dates; cash, QR and credit sales; a sales
 * return; a stock adjustment; and vouchers (capital, a bank deposit, a bank
 * charge). Run it once per office — a second run changes nothing.
 *
 *   php artisan db:seed --class=ShopSeeder --force
 *   SEED_EMAIL=someone@example.com php artisan db:seed --class=ShopSeeder --force
 */
class ShopSeeder extends Seeder
{
    public const EMAIL = 'ashokmehta12@gmail.com';

    /** The product that says this office is already seeded. */
    protected const MARKER = 'GR-RICE25';

    /** name, sku, category, unit, cost, price, minimum stock */
    protected const PRODUCTS = [
        ['Rice 25 kg', 'GR-RICE25', 'Groceries', 'bag', 1650, 1800, 5],
        ['Lentils (dal) 1 kg', 'GR-DAL1', 'Groceries', 'packet', 145, 170, 10],
        ['Sugar 1 kg', 'GR-SUG1', 'Groceries', 'packet', 95, 110, 20],
        ['Cooking oil 1 L', 'GR-OIL1', 'Groceries', 'bottle', 210, 240, 10],
        ['Instant noodles', 'SN-NOOD', 'Snacks', 'packet', 18, 22, 30],
        ['Biscuits', 'SN-BISC', 'Snacks', 'packet', 25, 30, 15],
        ['Cold drink 1 L', 'BV-COLA1', 'Beverages', 'bottle', 95, 120, 8],
        ['Tea leaves 500 g', 'BV-TEA500', 'Beverages', 'packet', 260, 300, 5],
        ['Bath soap', 'HH-SOAP', 'Household', 'pcs', 38, 45, 10],
        ['Washing powder 1 kg', 'HH-WASH1', 'Household', 'packet', 140, 165, 6],
    ];

    protected array $buy = [];

    protected array $sell = [];

    public function run()
    {
        $email = env('SEED_EMAIL', self::EMAIL);
        $user = User::where('email', $email)->first();
        $office = $user?->office_id ? Office::find($user->office_id) : null;

        if (! $office) {
            $this->command?->error("No office login with the email {$email}. Nothing seeded.");

            return;
        }

        Auth::setUser($user);

        Office::within($office, function () use ($office) {
            if (StockProduct::where('sku', self::MARKER)->exists()) {
                $this->command?->warn("{$office->name} already has the shop sample data. Nothing seeded.");

                return;
            }

            DB::transaction(fn () => $this->fill());

            $missing = collect(['pos', 'inventory', 'returns', 'vouchers', 'cash_bank', 'ledger'])->reject(fn ($m) => $office->hasModule($m));
            $this->command?->info("Shop sample data seeded for {$office->name}: ".StockProduct::count().' products, '.Invoice::count().' bills.');
            if ($missing->isNotEmpty()) {
                $this->command?->warn('Switch these modules on for the office to see everything: '.$missing->implode(', '));
            }
        });
    }

    protected function fill()
    {
        $this->products();

        $abc = $this->party('supplier', 'ABC Suppliers', ['phone' => '9801000001', 'tax_number' => '601234567']);
        $link = $this->party('supplier', 'Nepal Trade Link', ['phone' => '9801000002']);
        $ram = $this->party('customer', 'Ram Bahadur', ['phone' => '9802000001', 'credit_limit' => 10000]);
        $sita = $this->party('customer', 'Sita Devi', ['phone' => '9802000002', 'credit_limit' => 5000]);
        $this->party('customer', 'Hari Prasad', ['phone' => '9802000003']);

        // Stock comes in: two purchase bills, with batches and expiry dates.
        $this->bill('expense', 'purchase', $abc, 20, [
            ['GR-RICE25', 20], ['GR-DAL1', 40], ['GR-SUG1', 30],
            ['GR-OIL1', 24, 'OIL-2408', 25], ['SN-NOOD', 150, 'NDL-11', 12], ['SN-BISC', 60, 'BSC-07', 45],
        ], paid: 30000, method: 'bank', billNo: 'ABC-1182');
        $this->bill('expense', 'purchase', $link, 12, [
            ['BV-COLA1', 36, 'CD-0912', 8], ['BV-TEA500', 12, 'TEA-55', 200], ['HH-SOAP', 48], ['HH-WASH1', 18],
        ], paid: 0, billNo: 'NTL-0457', dueDays: 15);

        // Sales: walk-in cash, QR, and credit to regular customers.
        $this->bill('income', null, null, 10, [['GR-RICE25', 2], ['GR-OIL1', 3], ['SN-NOOD', 20]], paid: 'full', method: 'cash', note: 'POS sale');
        $this->bill('income', null, null, 7, [['BV-COLA1', 6], ['SN-BISC', 10]], paid: 'full', method: 'online', note: 'POS sale');
        $this->bill('income', null, $ram, 6, [['GR-RICE25', 1], ['GR-DAL1', 5], ['GR-SUG1', 10]], paid: 1000, method: 'cash', dueDays: 15);
        $sitaBill = $this->bill('income', null, $sita, 4, [['GR-OIL1', 4], ['HH-SOAP', 6], ['HH-WASH1', 2]], paid: 0, dueDays: 10);
        $this->bill('income', null, null, 2, [['BV-TEA500', 2], ['SN-NOOD', 30], ['GR-SUG1', 5]], paid: 'full', method: 'cash', note: 'POS sale');
        $this->bill('income', null, null, 0, [['BV-COLA1', 4], ['SN-BISC', 6], ['GR-DAL1', 3]], paid: 'full', method: 'cash', note: 'POS sale');

        // Sita brings back a bottle of oil: back on the shelf, off her balance.
        $oil = $this->sell['GR-OIL1'];
        $return = ProductReturn::create([
            'type' => 'sales', 'number' => ProductReturn::nextNumber('sales'), 'invoice_id' => $sitaBill->id,
            'party_id' => $sita->id, 'account_item_id' => $oil->id, 'date' => today()->subDays(3),
            'description' => $oil->name, 'quantity' => 1, 'rate' => $oil->rate, 'amount' => $oil->rate,
            'refunded' => 0, 'restock' => true, 'reason' => 'Seal broken', 'created_by' => Auth::id(),
        ]);
        $return->syncStock();

        // Two packets of sugar torn in the store.
        $sugar = StockProduct::where('sku', 'GR-SUG1')->first();
        $sugar->moves()->create(['date' => today()->subDays(1), 'quantity' => -2, 'note' => 'Damaged — torn packets', 'created_by' => Auth::id()]);
        $sugar->refreshQuantity();

        // Vouchers: the owner's capital into the bank, a cash deposit, a bank charge.
        LedgerAccount::ensureSystem();
        $cash = LedgerAccount::systemAccount('cash');
        $bank = LedgerAccount::systemAccount('bank');
        $this->voucher('receipt', 25, 'Owner capital put in the bank', [[$bank->id, 100000, 0], [LedgerAccount::systemAccount('capital')->id, 0, 100000]]);
        $this->voucher('contra', 5, 'Cash deposited in the bank', [[$bank->id, 5000, 0], [$cash->id, 0, 5000]]);
        $this->voucher('payment', 3, 'Bank service charge', [[LedgerAccount::systemAccount('expense')->id, 150, 0], [$bank->id, 0, 150]]);
    }

    protected function products()
    {
        foreach (self::PRODUCTS as [$name, $sku, $category, $unit, $cost, $price, $min]) {
            $product = StockProduct::create(['name' => $name, 'sku' => $sku, 'unit' => $unit, 'min_stock' => $min, 'quantity' => 0]);

            foreach (['expense' => $cost, 'income' => $price] as $type => $rate) {
                $group = AccountCategory::firstOrCreate(['type' => $type, 'name' => $category], ['status' => 1, 'for_products' => true]);
                $group->for_products || $group->update(['for_products' => true]);

                $item = AccountItem::create([
                    'account_category_id' => $group->id, 'stock_product_id' => $product->id,
                    'name' => $name, 'unit' => $unit, 'rate' => $rate, 'status' => 1,
                ]);
                $type === 'expense' ? $this->buy[$sku] = $item : $this->sell[$sku] = $item;
            }
        }
    }

    protected function party($type, $name, array $extra = [])
    {
        return Party::firstOrCreate(['type' => $type, 'name' => $name], $extra + [
            'role' => $type === 'supplier' ? 'supplier' : null, 'opening_balance' => 0, 'status' => 1,
        ]);
    }

    /**
     * A bill $daysAgo days back: lines are [sku, qty, batch?, expires in days?].
     * $paid is an amount, 'full', or 0 for nothing yet.
     */
    protected function bill($type, $kind, ?Party $party, $daysAgo, array $lines, $paid = 0, $method = 'cash', $billNo = null, $dueDays = null, $note = null)
    {
        $date = today()->subDays($daysAgo);
        $items = $type === 'income' ? $this->sell : $this->buy;

        $rows = collect($lines)->map(function ($line) use ($items, $date) {
            $item = $items[$line[0]];

            return [
                'account_item_id' => $item->id,
                'account_category_id' => $item->account_category_id,
                'description' => $item->name,
                'quantity' => $line[1],
                'rate' => $item->rate,
                'amount' => round($line[1] * $item->rate, 2),
                'batch' => $line[2] ?? null,
                'expiry_date' => isset($line[3]) ? today()->addDays($line[3]) : null,
            ];
        });
        $total = round($rows->sum('amount'), 2);

        [$sequence, $number] = Invoice::nextNumber($type);
        $invoice = Invoice::create([
            'type' => $type, 'kind' => $kind, 'sequence' => $sequence, 'number' => $number, 'bill_number' => $billNo,
            'party_id' => $party?->id, 'date' => $date, 'due_date' => $dueDays ? $date->copy()->addDays($dueDays) : null,
            'subtotal' => $total, 'discount' => 0, 'tax_percent' => 0, 'tax_amount' => 0, 'total' => $total,
            'note' => $note, 'created_by' => Auth::id(),
        ]);
        $invoice->lines()->createMany($rows->all());
        $invoice->syncStock();

        $amount = $paid === 'full' ? $total : min((float) $paid, $total);
        if ($amount > 0) {
            $invoice->payments()->create([
                'type' => $type, 'party_id' => $invoice->party_id, 'date' => $date,
                'amount' => $amount, 'method' => $method, 'created_by' => Auth::id(),
            ]);
        }

        return $invoice->refreshPaid();
    }

    /** $entries: [[account id, debit, credit], ...] */
    protected function voucher($type, $daysAgo, $narration, array $entries)
    {
        $voucher = Voucher::create([
            'type' => $type, 'number' => Voucher::nextNumber($type), 'date' => today()->subDays($daysAgo),
            'narration' => $narration, 'amount' => collect($entries)->sum(1), 'created_by' => Auth::id(),
        ]);
        $voucher->entries()->createMany(collect($entries)->map(fn ($e) => [
            'ledger_account_id' => $e[0], 'debit' => $e[1], 'credit' => $e[2],
        ])->all());
    }
}
