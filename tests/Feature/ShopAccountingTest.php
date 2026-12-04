<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\Party;
use App\Models\ProductReturn;
use App\Models\StockProduct;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Period;
use App\Support\Accounts\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A shop's books: products, POS, purchases with bill number, photo, batch
 * and expiry, returns, vouchers, the ledger and its reports, cash & bank,
 * receivables, modules and the audit trail.
 */
class ShopAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Kirana Pasal']);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
    }

    /** A system ledger account of the shop. */
    protected function account($key)
    {
        return Office::within($this->office, fn () => LedgerAccount::systemAccount($key));
    }

    /** A product with its purchase and sales items, and some stock. */
    protected function product($name = 'Sugar 1kg', $cost = 95, $price = 110, $opening = 0)
    {
        $this->post(route('accounts.products.store'), [
            'name' => $name, 'sku' => strtoupper(substr($name, 0, 3)).'-1', 'category' => 'Groceries', 'unit' => 'packet',
            'cost' => $cost, 'price' => $price, 'opening' => $opening, 'min_stock' => 5,
        ])->assertSessionHasNoErrors();

        $product = StockProduct::where('name', $name)->firstOrFail();

        return [
            $product,
            AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'expense'))->firstOrFail(),
            AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail(),
        ];
    }

    protected function purchase($item, $qty, $extra = [], $lineExtra = [])
    {
        $this->post(route('accounts.invoices.store'), [
            'type' => 'expense', 'kind' => 'purchase', 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $item->id, 'description' => '', 'quantity' => $qty, 'rate' => $item->rate] + $lineExtra],
        ] + $extra)->assertSessionHasNoErrors();

        return Invoice::where('kind', 'purchase')->latest('id')->firstOrFail();
    }

    public function test_every_new_screen_opens_and_the_sidebar_has_the_reference_groups(): void
    {
        [$product, $buy] = $this->product();
        $this->purchase($buy, 10);

        foreach ([
            route('dashboard'), route('accounts.pos.index'), route('accounts.products.index'), route('accounts.stock.index'),
            route('accounts.returns.index'), route('accounts.vouchers.index'), route('accounts.ledger.index'),
            route('accounts.ledger.trial'), route('accounts.cash.index'), route('accounts.receivables.index', ['side' => 'receivable']),
            route('accounts.receivables.index', ['side' => 'payable']), route('accounts.reports.hub'),
            route('accounts.reports.profit-loss'), route('accounts.reports.balance-sheet'), route('accounts.reports.cash-flow'),
            route('accounts.reports.stock'), route('accounts.reports.expiry'),
            route('accounts.audit.index'), route('accounts.invoices.index', ['type' => 'income', 'kind' => 'other']),
            route('accounts.invoices.create', ['type' => 'income', 'kind' => 'other']),
            route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']),
            route('accounts.ledger.show', $this->account('cash')),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // The groups of the Nepal Connect menu.
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Business dashboard')->assertSee('Business Operations')->assertSee('Daily Transactions')->assertSee('System')
            ->assertSee('<span>Purchases</span>', false)->assertSee('nc-copyright-footer', false);

        // The old accounts address leads to the one dashboard.
        $this->get(route('accounts.dashboard'))->assertRedirect(route('dashboard'));
    }

    public function test_a_purchase_keeps_bill_number_photo_batch_and_expiry(): void
    {
        Storage::fake('public');
        [$product, $buy] = $this->product();

        $bill = $this->purchase($buy, 12, [
            'bill_number' => 'SUP-778',
            'bill_photo' => UploadedFile::fake()->image('bill.jpg'),
        ], ['batch' => 'B-01', 'expiry_date' => today()->addDays(10)->toDateString()]);

        $this->assertSame('SUP-778', $bill->bill_number);
        $this->assertCount(1, $bill->attachments);
        $this->assertStringStartsWith('Bill photo', $bill->attachments->first()->name);
        $line = $bill->lines()->first();
        $this->assertSame('B-01', $line->batch);
        $this->assertSame(today()->addDays(10)->toDateString(), $line->expiry_date->toDateString());
        $this->assertSame(12.0, $product->fresh()->quantity);

        // On hand and expiring soon.
        $this->assertCount(1, Office::within($this->office, fn () => Stock::expiring(30)));
        $this->get(route('accounts.reports.expiry'))->assertOk()->assertSee('B-01');
        $this->get(route('accounts.invoices.show', $bill))->assertOk()->assertSee('SUP-778');

        // The purchase form asks for them.
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']))->assertOk()
            ->assertSee('name="bill_number"', false)->assertSee('name="bill_photo"', false)
            ->assertSee('[batch]', false)->assertSee('[expiry_date]', false);
    }

    public function test_pos_sells_from_stock_and_respects_credit(): void
    {
        [$product, $buy, $sell] = $this->product('Oil 1L', 210, 240, 10);

        // Cash sale with a discount: change back, the bill shows as made at the counter.
        $this->postJson(route('accounts.pos.store'), [
            'lines' => [['item' => $sell->id, 'qty' => 3]], 'discount' => 20, 'method' => 'cash', 'tendered' => 1000,
        ])->assertOk()->assertJsonPath('bill.total', 700)->assertJsonPath('bill.received', 700)->assertJsonPath('bill.change', 300);

        $sale = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame([700.0, 700.0, 'pos'], [$sale->total, $sale->paid, $sale->source]);
        $this->assertSame('cash', $sale->payments()->first()->method);
        $this->assertSame(7.0, $product->fresh()->quantity);

        // Never more than the shelf holds.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 8]], 'method' => 'cash', 'tendered' => 5000])
            ->assertJsonValidationErrors('lines');

        // Credit needs a customer, within the limit.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]]])
            ->assertJsonValidationErrors('party_id');
        $ram = Party::create(['type' => 'customer', 'name' => 'Ram', 'credit_limit' => 300, 'status' => 1]);
        $this->postJson(route('accounts.pos.store'), ['party_id' => $ram->id, 'lines' => [['item' => $sell->id, 'qty' => 2]]])
            ->assertJsonValidationErrors('party_id');
        $this->postJson(route('accounts.pos.store'), ['party_id' => $ram->id, 'lines' => [['item' => $sell->id, 'qty' => 2]], 'method' => 'cash', 'tendered' => 200])
            ->assertOk();
        $this->assertSame(280.0, $ram->fresh()->balance);

        // It shows on the receivables list.
        $this->get(route('accounts.receivables.index', ['side' => 'receivable']))->assertOk()->assertSee('Ram');
    }

    public function test_pos_counter_takes_wallet_bank_and_cheque_and_holds_carts(): void
    {
        [$product, $buy, $sell] = $this->product('Rice 5kg', 500, 600, 20);
        $ram = Party::create(['type' => 'customer', 'name' => 'Ram', 'status' => 1]);

        // The counter page: reference font, labels and the data it needs.
        $this->get(route('accounts.pos.index'))->assertOk()
            ->assertSee('admin/css/pos.css', false)->assertSee('id="productGrid"', false)
            ->assertSee('Rice 5kg')->assertSee('POS मस्यौदा अभिलेख', false)
            // Held orders and the sales records both fold open under the counter, as on the reference page.
            ->assertSee('id="heldPanel"', false)->assertSee('id="recentPanel"', false)
            ->assertSee('data-fold="recentPanel"', false)
            ->assertSee('बारकोड + Enter', false);
        $this->assertFileExists(public_path('admin/fonts/NotoSansDevanagari-Regular.ttf'));

        // The office's own receiving accounts: a bank one needs its bank and four digits.
        $this->post(route('accounts.money-accounts.store'), ['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil Bank', 'account_number' => '12', 'status' => 1])
            ->assertSessionHasErrors('account_number');
        $this->post(route('accounts.money-accounts.store'), ['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil Bank', 'account_number' => '0101 2345 6789', 'status' => 1])
            ->assertSessionHasNoErrors();
        $this->post(route('accounts.money-accounts.store'), ['kind' => 'wallet', 'name' => 'eSewa', 'status' => 1])->assertSessionHasNoErrors();
        $bank = \App\Models\MoneyAccount::where('kind', 'bank')->first();
        $wallet = \App\Models\MoneyAccount::where('kind', 'wallet')->first();
        $this->get(route('accounts.money-accounts.index'))->assertOk()->assertSee('Nabil Bank');
        $this->get(route('accounts.pos.index'))->assertOk()->assertSee(json_encode('Nabil Bank · Main · …6789'), false);

        // A wallet payment names its wallet and books as online; more than the total is refused off cash.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'wallet', 'tendered' => 700, 'account_id' => $wallet->id])
            ->assertJsonValidationErrors('tendered');
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'wallet', 'tendered' => 600])
            ->assertJsonValidationErrors('account_id');
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'wallet', 'tendered' => 600, 'account_id' => $bank->id])
            ->assertJsonValidationErrors('account_id');
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'wallet', 'tendered' => 600, 'account_id' => $wallet->id])
            ->assertOk()->assertJsonPath('bill.method', 'wallet')->assertJsonPath('bill.account', 'eSewa');
        $payment = Invoice::latest('id')->first()->payments()->first();
        $this->assertSame(['online', $wallet->id], [$payment->method, $payment->money_account_id]);

        // Tax rates: a list, each for sales and/or purchases and between dates; the counter offers those in force.
        $this->post(route('accounts.taxes.store'), ['name' => 'VAT', 'rate' => 13, 'applies_to' => 'sales', 'status' => 1])->assertSessionHasNoErrors();
        $this->post(route('accounts.taxes.store'), ['name' => 'Old VAT', 'rate' => 10, 'applies_to' => 'both', 'valid_to' => today()->subDay()->toDateString(), 'status' => 1])->assertSessionHasNoErrors();
        $vat = \App\Models\TaxRate::where('name', 'VAT')->first();
        $old = \App\Models\TaxRate::where('name', 'Old VAT')->first();
        $this->get(route('accounts.taxes.index'))->assertOk()->assertSee('Old VAT');
        $this->get(route('accounts.pos.index'))->assertOk()->assertSee('"name":"VAT","rate":13', false)->assertDontSee('"name":"Old VAT"', false);
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'tax_rate_id' => $old->id, 'method' => 'cash', 'tendered' => 700])
            ->assertJsonValidationErrors('tax_rate_id');

        // Bank, with VAT when picked.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'tax_rate_id' => $vat->id, 'method' => 'bank', 'tendered' => 678, 'reference' => 'TXN-1', 'account_id' => $bank->id])
            ->assertOk()->assertJsonPath('bill.total', 678)->assertJsonPath('bill.taxName', 'VAT 13%');

        // A cheque needs a customer and its number, and is not counted as received.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cheque', 'tendered' => 600])
            ->assertJsonValidationErrors('reference');
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cheque', 'tendered' => 600, 'reference' => 'CHQ-9', 'account_id' => $bank->id])
            ->assertJsonValidationErrors('party_id');
        $this->postJson(route('accounts.pos.store'), ['party_id' => $ram->id, 'lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cheque', 'tendered' => 600, 'reference' => 'CHQ-9', 'account_id' => $bank->id,
            'reference_note' => 'Agreement no. 12, clause 3'])
            ->assertOk()->assertJsonPath('bill.referenceNote', 'Agreement no. 12, clause 3')->assertJsonPath('bill.received', 0)->assertJsonPath('bill.cheque', 600);
        $cheque = Invoice::latest('id')->first();
        $this->assertSame([0.0, 600.0], [$cheque->paid, $cheque->due]);
        $this->assertStringContainsString('CHQ-9', $cheque->note);
        $this->assertSame(600.0, $ram->fresh()->balance);
        $this->assertSame(17.0, $product->fresh()->quantity);

        // Below cost: neither the price nor a discount may go under it.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'discount' => 150, 'method' => 'cash', 'tendered' => 450])
            ->assertJsonValidationErrors('discount');
        $sell->update(['rate' => 450]);
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cash', 'tendered' => 450])
            ->assertJsonValidationErrors('lines');

        // A held order moves no stock and goes when opened.
        $hold = $this->postJson(route('accounts.pos.holds.store'), ['party_id' => $ram->id, 'cart' => [['item' => $sell->id, 'qty' => 2]], 'discount' => 10, 'tax_rate_id' => $vat->id])
            ->assertCreated()->json('hold');
        $this->assertSame(17.0, $product->fresh()->quantity);
        $this->get(route('accounts.pos.index'))->assertOk()->assertSee('"party_id":'.$ram->id, false)->assertSee('"tax_rate_id":'.$vat->id, false);
        $this->deleteJson(route('accounts.pos.holds.destroy', $hold['id']))->assertOk();
        $this->assertSame(0, \App\Models\PosHold::count());

        // The sales records page lists the counter's bills, with no counter on it.
        $this->get(route('accounts.pos.sales'))->assertOk()
            ->assertSee('id="recentPanel"', false)->assertDontSee('id="heldPanel"', false)
            ->assertSee('"reference":"CHQ-9"', false)->assertSee('href="'.route('accounts.pos.index').'"', false);
    }

    public function test_pos_sells_soonest_expiry_first_never_expired_and_in_thousandths(): void
    {
        [$product, $buy, $sell] = $this->product('Milk 1L', 80, 100);
        $this->purchase($buy, 5, [], ['batch' => 'OLD', 'expiry_date' => today()->subDay()->toDateString()]);
        $this->purchase($buy, 4, [], ['batch' => 'LATE', 'expiry_date' => today()->addDays(20)->toDateString()]);
        $this->purchase($buy, 3, [], ['batch' => 'SOON', 'expiry_date' => today()->addDays(5)->toDateString()]);
        $this->assertSame(12.0, $product->fresh()->quantity);

        // The expired batch is held back: 7 can be sold, not 12.
        $this->get(route('accounts.pos.index'))->assertOk()->assertSee('"stock":7,"expired":5', false);
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 8]], 'method' => 'cash', 'tendered' => 800])
            ->assertJsonValidationErrors('lines');

        // Soonest expiry first, one bill line per batch.
        $bill = $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 4.5]], 'method' => 'cash', 'tendered' => 450])
            ->assertOk()->json('bill');
        $this->assertSame([['SOON', 3], ['LATE', 1.5]], collect($bill['items'])->map(fn ($i) => [$i['batch'], $i['qty']])->all());
        $this->assertSame(7.5, $product->fresh()->quantity);

        // What is left on hand follows the batches sold: LATE 2.5 and the expired OLD 5.
        $left = Office::within($this->office, fn () => Stock::batches()[$product->id])->mapWithKeys(fn ($b) => [$b['batch'] => $b['quantity']])->all();
        $this->assertEquals(['LATE' => 2.5, 'OLD' => 5], $left);

        // Thousandths of a unit.
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 0.125]], 'method' => 'cash', 'tendered' => 100])->assertOk();
        $this->assertSame(7.375, $product->fresh()->quantity);
    }

    public function test_returns_move_stock_and_balances(): void
    {
        [$product, $buy, $sell] = $this->product('Soap', 38, 45);
        $supplier = Party::create(['type' => 'supplier', 'name' => 'ABC Suppliers', 'status' => 1]);
        $customer = Party::create(['type' => 'customer', 'name' => 'Sita', 'status' => 1]);
        $purchase = $this->purchase($buy, 20, ['party_id' => $supplier->id]);

        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(), 'party_id' => $customer->id,
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 45]],
        ])->assertSessionHasNoErrors();
        $sale = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame(16.0, $product->fresh()->quantity);

        $saleLine = $sale->lines()->first();
        $buyLine = $purchase->lines()->first();

        // Sales return: two back on the shelf, nothing paid back — off her balance.
        $this->post(route('accounts.returns.store'), [
            'type' => 'sales', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'lines' => [$saleLine->id => 2],
            'reason' => 'Torn', 'checked' => 1, 'handling' => 'balance', 'condition' => 'saleable',
        ])->assertSessionHasNoErrors();
        $this->assertSame(18.0, $product->fresh()->quantity);
        $this->assertSame(90.0, $customer->fresh()->balance);

        // Not more than is still returnable on the bill.
        $this->post(route('accounts.returns.store'), [
            'type' => 'sales', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'lines' => [$saleLine->id => 3],
            'reason' => 'More', 'checked' => 1, 'handling' => 'balance', 'condition' => 'saleable',
        ])->assertSessionHasErrors('lines');
        // Damaged goods come off the bill but not back on the shelf.
        $this->post(route('accounts.returns.store'), [
            'type' => 'sales', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'lines' => [$saleLine->id => 1],
            'reason' => 'Broken', 'checked' => 1, 'handling' => 'balance', 'condition' => 'damaged',
        ])->assertSessionHasNoErrors();
        $this->assertSame(18.0, $product->fresh()->quantity);
        $this->assertSame(45.0, $customer->fresh()->balance);

        // A refund needs the money to have changed hands, and a cheque its number.
        $refund = ['type' => 'purchase', 'invoice_id' => $purchase->id, 'date' => today()->toDateString(), 'lines' => [$buyLine->id => 5],
            'reason' => 'Expired', 'checked' => 1, 'handling' => 'refund', 'condition' => 'saleable', 'refund_amount' => 100, 'refund_method' => 'cheque', 'refund_date' => today()->toDateString()];
        $this->post(route('accounts.returns.store'), $refund)->assertSessionHasErrors('refund_amount');
        $this->post(route('accounts.returns.store'), $refund + ['refund_reference' => 'CHQ-77'])->assertSessionHasErrors('refund_amount');

        // Purchase return: five go back to the supplier, 100 of it paid back now.
        $this->post(route('accounts.returns.store'), $refund + ['refund_reference' => 'CHQ-77', 'refund_confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame(13.0, $product->fresh()->quantity);
        $this->assertSame(760.0 - 190.0 + 100.0, $supplier->fresh()->balance);
        $this->assertSame(1, ProductReturn::where('type', 'purchase')->distinct()->count('number'));

        // Deleting a return puts it all back.
        $this->delete(route('accounts.returns.destroy', ProductReturn::where('type', 'purchase')->first()));
        $this->assertSame(18.0, $product->fresh()->quantity);
        $this->get(route('accounts.returns.index'))->assertOk()->assertSee('SRN-0001')->assertSee('SRN-0002');
    }

    public function test_a_return_is_refunded_later_and_a_return_without_its_bill_is_a_request(): void
    {
        [$product, $buy, $sell] = $this->product('Soap', 38, 45);
        $customer = Party::create(['type' => 'customer', 'name' => 'Sita', 'status' => 1]);
        $this->purchase($buy, 20);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(), 'party_id' => $customer->id,
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 45]],
            'paid_now' => 180, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
        $sale = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame(0.0, $customer->fresh()->balance);

        // Two come back, to be paid back — nothing paid yet, so the shop owes her 90.
        $this->post(route('accounts.returns.store'), [
            'type' => 'sales', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'lines' => [$sale->lines()->first()->id => 2],
            'reason' => 'Torn', 'checked' => 1, 'handling' => 'refund', 'condition' => 'saleable',
        ])->assertSessionHasNoErrors();
        $this->assertSame(-90.0, $customer->fresh()->balance);
        $number = ProductReturn::where('type', 'sales')->value('number');

        // Paid back later, in part: it must be confirmed, and never more than is left.
        $refund = ['amount' => 50, 'method' => 'cash', 'date' => today()->toDateString()];
        $this->post(route('accounts.returns.refund', ['sales', $number]), $refund)->assertSessionHasErrors('confirmed');
        $this->post(route('accounts.returns.refund', ['sales', $number]), $refund + ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame(-40.0, $customer->fresh()->balance);
        $this->post(route('accounts.returns.refund', ['sales', $number]), ['amount' => 41] + $refund + ['confirmed' => 1])->assertSessionHasErrors('amount');
        $this->post(route('accounts.returns.refund', ['sales', $number]), ['amount' => 40, 'method' => 'cheque'] + $refund + ['confirmed' => 1])->assertSessionHasErrors('amount');
        $this->post(route('accounts.returns.refund', ['sales', $number]), ['amount' => 40] + $refund + ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $customer->fresh()->balance);
        $this->assertSame(90.0, (float) \App\Models\ReturnRefund::sum('amount'));
        $this->get(route('accounts.returns.index', ['side' => 'sales']))->assertOk()->assertSee('"left":0', false);

        // The bill cannot be found: a request, which moves no stock and no money, and the owner decides it.
        $stock = $product->fresh()->quantity;
        $this->post(route('accounts.returns.requests.store'), ['type' => 'sales', 'date' => today()->toDateString(), 'items' => [['name' => 'Soap', 'qty' => 1, 'rate' => 45]]])
            ->assertSessionHasErrors('reason');
        $this->post(route('accounts.returns.requests.store'), [
            'type' => 'sales', 'party_name' => 'Walk-in', 'date' => today()->toDateString(),
            'items' => [['name' => 'Soap', 'qty' => 1, 'unit' => 'pcs', 'rate' => 45]], 'reason' => 'Lost the bill', 'evidence' => 'Shop stamp on pack',
        ])->assertSessionHasNoErrors();
        $request = \App\Models\ReturnRequest::firstOrFail();
        $this->assertSame(['RR-0001', 'pending', 45.0], [$request->number, $request->status, $request->total]);
        $this->assertSame($stock, $product->fresh()->quantity);
        $this->post(route('accounts.returns.requests.decide', $request), ['status' => 'rejected'])->assertSessionHasErrors('note');
        $this->post(route('accounts.returns.requests.decide', $request), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($stock, $product->fresh()->quantity);
        $this->get(route('accounts.returns.index', ['side' => 'sales']))->assertOk()->assertSee('RR-0001');
    }

    public function test_a_return_takes_back_its_share_of_the_bills_discount_and_tax(): void
    {
        [$product, $buy, $sell] = $this->product('Oil', 200, 250);
        $this->purchase($buy, 10);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(), 'discount' => 50, 'tax_percent' => 13,
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 250]],
        ])->assertSessionHasNoErrors();
        $sale = Invoice::where('type', 'income')->firstOrFail();

        $this->post(route('accounts.returns.store'), [
            'type' => 'sales', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'lines' => [$sale->lines()->first()->id => 2],
            'reason' => 'Leaking', 'checked' => 1, 'handling' => 'balance', 'condition' => 'saleable',
        ])->assertSessionHasNoErrors();

        // Half the goods: half the discount and half the tax.
        $return = ProductReturn::firstOrFail();
        $this->assertEqualsWithDelta($sale->discount / 2, $return->discount_amount, 0.01);
        $this->assertEqualsWithDelta($sale->tax_amount / 2, $return->tax_amount, 0.01);
        $this->assertEqualsWithDelta($sale->total / 2, $return->amount, 0.01);
        // A walk-in sale is paid back in full.
        $this->assertEqualsWithDelta($return->amount, $return->refunded, 0.001);

        $ledger = Office::within($this->office, fn () => new Ledger);
        $tax = $ledger->balances()[$ledger->id('tax')]['closing'];
        $this->assertEqualsWithDelta(-$sale->tax_amount / 2, $tax, 0.02);
    }

    public function test_the_ledger_balances_and_reports_add_up(): void
    {
        [$product, $buy, $sell] = $this->product('Rice 25kg', 1650, 1800);
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Trade Link', 'status' => 1]);
        $this->purchase($buy, 10, ['party_id' => $supplier->id, 'paid_now' => 10000, 'payment_method' => 'bank']);

        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 1800]], 'paid_now' => 7200, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        // An expense typed in, and other income.
        $this->post(route('accounts.invoices.store'), [
            'type' => 'expense', 'kind' => 'expense', 'date' => today()->toDateString(),
            'lines' => [['description' => 'Rent', 'quantity' => 1, 'rate' => 800]], 'paid_now' => 800,
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'kind' => 'other', 'date' => today()->toDateString(),
            'lines' => [['description' => 'Commission', 'quantity' => 1, 'rate' => 300]], 'paid_now' => 300,
        ])->assertSessionHasNoErrors();
        $this->assertSame('other', Invoice::where('note', null)->where('total', 300)->first()->kind);

        // Owner puts 50,000 in the bank; 5,000 cash goes to the bank.
        $capital = $this->account('capital');
        $bank = $this->account('bank');
        $cash = $this->account('cash');
        $this->post(route('accounts.vouchers.store'), [
            'type' => 'receipt', 'date' => today()->toDateString(), 'money_account' => $bank->id, 'party_id' => $supplier->id,
            'other_account' => $capital->id, 'amount' => 50000, 'narration' => 'Capital',
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.cash.transfer'), [
            'from' => $cash->id, 'to' => $bank->id, 'amount' => 5000, 'date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        // A journal must balance, and may not touch what the bills keep.
        $this->post(route('accounts.vouchers.store'), [
            'type' => 'journal', 'date' => today()->toDateString(), 'narration' => 'Adjust',
            'lines' => [['account' => $capital->id, 'debit' => 100], ['account' => $this->account('expense')->id, 'credit' => 90]],
        ])->assertSessionHasErrors('amount');
        $this->post(route('accounts.vouchers.store'), [
            'type' => 'journal', 'date' => today()->toDateString(), 'narration' => 'Adjust',
            'lines' => [['account' => $this->account('receivable')->id, 'debit' => 100], ['account' => $capital->id, 'credit' => 100]],
        ])->assertSessionHasErrors('amount');

        $ledger = Office::within($this->office, fn () => new Ledger);
        $trial = Office::within($this->office, fn () => $ledger->balances());
        $this->assertEqualsWithDelta($trial->sum('debit'), $trial->sum('credit'), 0.01);

        $pl = Office::within($this->office, fn () => $ledger->profitLoss(Period::make('all')));
        $this->assertSame(7200.0, $pl['net_sales']);
        $this->assertSame(6600.0, $pl['cogs']);
        $this->assertSame(600.0, $pl['gross']);
        $this->assertSame(600.0 + 300 - 800, $pl['net']);

        $sheet = Office::within($this->office, fn () => $ledger->balanceSheet(today()->endOfDay()));
        $this->assertEqualsWithDelta($sheet['total_assets'], $sheet['total_claims'], 0.01);

        $balances = Office::within($this->office, fn () => $ledger->balances());
        $this->assertSame(7200.0 + 300 - 800 - 5000, $balances[$cash->id]['closing']);
        $this->assertSame(-10000.0 + 50000 + 5000, $balances[$bank->id]['closing']);
        $this->assertSame(6.0 * 1650, $balances[$this->account('inventory')->id]['closing']);

        $this->get(route('accounts.reports.profit-loss', ['period' => 'all']))->assertOk()->assertSee('Gross profit');
        $this->get(route('accounts.reports.balance-sheet'))->assertOk()->assertDontSee('The two sides differ');
        $this->get(route('accounts.cash.index'))->assertOk()->assertSee('"number":"VCHT-00001"', false);
        $this->get(route('accounts.vouchers.index', ['period' => 'all']))->assertOk()->assertSee('VCHR-00001')->assertSee('VCHT-00001');
        $this->assertSame(2, Voucher::count());
    }

    public function test_stock_adjustments_and_the_audit_trail(): void
    {
        [$product] = $this->product('Biscuit', 25, 30, 20);

        // Counted 17 on the shelf: always a request first; the super admin, the office's only
        // approver, reviews it with a decision note and then it applies.
        $this->post(route('accounts.stock.adjust'), [
            'product_id' => $product->id, 'kind' => 'count', 'location' => 'saleable', 'actual' => 17, 'reason' => 'Damaged',
            'note' => 'Wet', 'date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(20.0, $product->fresh()->quantity);
        $first = \App\Models\StockAdjustment::where('number', 'ADJ-0001')->firstOrFail();
        $this->post(route('accounts.stock.adjustments.approve', $first))->assertSessionHasErrors('note');
        $this->post(route('accounts.stock.adjustments.approve', $first), ['note' => 'Counted again'])->assertSessionHasNoErrors();
        $this->assertSame(17.0, $product->fresh()->quantity);
        $this->get(route('accounts.stock.index'))->assertOk()->assertSee('ADJ-0001');
        // The three wet packets kept apart as damaged stock.
        $this->post(route('accounts.stock.adjust'), [
            'product_id' => $product->id, 'kind' => 'count', 'location' => 'damaged', 'actual' => 3, 'reason' => 'Wet packets', 'date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.stock.adjustments.approve', \App\Models\StockAdjustment::where('status', 'pending')->firstOrFail()), ['note' => 'Seen'])->assertSessionHasNoErrors();
        $this->assertSame([17.0, 3.0], [$product->fresh()->quantity, $product->fresh()->damaged]);
        // Nothing to change, nothing asked.
        $this->post(route('accounts.stock.adjust'), [
            'product_id' => $product->id, 'kind' => 'count', 'location' => 'saleable', 'actual' => 17, 'reason' => 'Same', 'date' => today()->toDateString(),
        ])->assertSessionHasErrors('actual');

        // Renaming (a spelling correction: it holds stock) shows in the trail with what changed.
        $this->put(route('accounts.products.update', $product), [
            'name' => 'Biscuit pack', 'unit' => 'packet', 'cost' => 25, 'price' => 32, 'category' => 'Groceries', 'name_reason' => 'Full name',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('subject_type', 'StockProduct')->where('action', 'updated')->exists());
        $this->assertTrue(AuditLog::where('subject_type', 'StockMove')->where('action', 'created')->exists());
        $this->get(route('accounts.audit.index'))->assertOk()->assertSee('Biscuit pack');
        $this->assertSame(32.0, AccountItem::whereHas('category', fn ($q) => $q->where('type', 'income'))->first()->rate);
    }

    public function test_modules_are_split_into_common_and_optional_and_switch_screens_off(): void
    {
        $this->get(route('offices.edit', $this->office))->assertOk()
            ->assertSee('Common modules')->assertSee('Optional modules')->assertSee('value="pos"', false);

        $this->office->update(['modules' => ['income', 'expense', 'reports']]);
        foreach (['accounts.pos.index', 'accounts.products.index', 'accounts.returns.index', 'accounts.vouchers.index',
            'accounts.ledger.index', 'accounts.cash.index', 'accounts.audit.index'] as $name) {
            $this->get(route($name))->assertNotFound();
        }
        $this->get(route('accounts.invoices.index', ['type' => 'income', 'kind' => 'other']))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('POS / Sales bill');
    }

    public function test_office_logins_use_the_website_only_where_its_module_is_on(): void
    {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'post:view', 'guard_name' => 'web']);
        $writer = User::create([
            'name' => 'Writer', 'email' => 'writer@example.com', 'phone' => '9811111111',
            'password' => bcrypt('secret'), 'role' => 2, 'status' => 1,
        ]);
        $writer->forceFill(['office_id' => $this->office->id])->save();
        $writer->givePermissionTo('post:view');

        $this->office->update(['modules' => ['income', 'expense']]);
        $this->assertFalse($writer->fresh()->can('post:view'));

        // Nothing to open: no empty headings either.
        $this->actingAs($writer->fresh())->get(route('dashboard'))->assertOk()
            ->assertDontSee('aria-controls="ncTabs-daily"', false)
            ->assertDontSee('aria-controls="ncTabs-acct_settings"', false)
            ->assertDontSee('All Posts');

        $this->office->update(['modules' => ['income', 'expense', 'posts']]);
        $this->assertTrue($writer->fresh()->can('post:view'));
        $this->actingAs($writer->fresh())->get(route('dashboard'))->assertOk()
            ->assertSee('aria-controls="ncTabs-website"', false)->assertSee('All Posts');
    }

    public function test_deletes_are_soft_and_drop_out_of_the_books(): void
    {
        [$product, $buy, $sell] = $this->product('Salt', 20, 25, 10);
        $customer = Party::create(['type' => 'customer', 'name' => 'Hari', 'status' => 1]);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(), 'party_id' => $customer->id,
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 25]], 'paid_now' => 40,
        ])->assertSessionHasNoErrors();
        $sale = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame(60.0, $customer->fresh()->balance);
        $this->assertSame(6.0, $product->fresh()->quantity);

        $this->delete(route('accounts.invoices.destroy', $sale));

        // Gone from the books, kept in the database.
        $this->assertSoftDeleted($sale);
        $this->assertSoftDeleted('payments', ['invoice_id' => $sale->id]);
        $this->assertSame(0.0, $customer->fresh()->balance);
        $this->assertSame(10.0, $product->fresh()->quantity);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1, Invoice::withTrashed()->count());

        // Its number is not handed out again.
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 1, 'rate' => 25]],
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($sale->number, Invoice::where('type', 'income')->latest('id')->first()->number);

        $this->delete(route('accounts.parties.destroy', $customer));
        $this->assertSoftDeleted($customer);
    }

    public function test_the_super_admin_takes_and_downloads_a_backup(): void
    {
        foreach (\App\Support\DatabaseBackup::all() as $old) {
            @unlink(\App\Support\DatabaseBackup::folder().'/'.$old['name']);
        }
        [$product] = $this->product('Tea', 100, 120);

        $this->get(route('backups.index'))->assertOk()->assertSee('No backups yet');
        $this->post(route('backups.store'))->assertSessionHasNoErrors();

        $backups = \App\Support\DatabaseBackup::all();
        $this->assertCount(1, $backups);
        $sql = gzdecode(file_get_contents(\App\Support\DatabaseBackup::folder().'/'.$backups[0]['name']));
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString("'Tea'", $sql);

        $this->get(route('backups.download', $backups[0]['name']))->assertOk();
        $this->get(route('backups.download', '../.env'))->assertNotFound();
        $this->delete(route('backups.destroy', $backups[0]['name']));
        $this->assertCount(0, \App\Support\DatabaseBackup::all());
    }

    public function test_backups_are_not_for_an_office_login(): void
    {
        $clerk = User::create(['name' => 'Clerk', 'email' => 'clerk2@example.com', 'phone' => '9822222222', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $this->actingAs($clerk)->get(route('backups.index'))->assertForbidden();
        $this->post(route('backups.store'))->assertForbidden();
    }

    public function test_the_office_admin_is_flagged_edited_from_the_office_and_can_do_everything_on(): void
    {
        $this->office->update(['modules' => ['income', 'expense', 'reports']]);

        // No admin yet: the office screen adds one.
        $this->get(route('offices.edit', $this->office))->assertOk()->assertSee('This business has no admin login yet');

        // A mistake comes back to the form, with the message.
        $this->from(route('offices.edit', $this->office))->put(route('offices.admin', $this->office), ['admin_name' => 'X'])
            ->assertRedirect(route('offices.edit', $this->office))->assertSessionHasErrors('admin_email');
        $this->get(route('offices.edit', $this->office))->assertOk()->assertSee('The admin email field is required.', false);
        $this->put(route('offices.admin', $this->office), [
            'admin_name' => 'Shop Owner', 'admin_email' => 'owner@example.com', 'admin_phone' => '9800011111', 'admin_password' => 'secret12',
        ])->assertSessionHasNoErrors();
        $owner = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($owner->is_office_admin);
        $this->assertSame($this->office->id, $owner->office_id);

        // Everything the office has, nothing it hasn't — and a module switched on later comes at once.
        $this->assertTrue($owner->fresh()->can('income:delete'));
        $this->assertFalse($owner->fresh()->can('user:create')); // logins are the super admin's
        $this->assertFalse($owner->fresh()->can('pos:create'));
        $this->office->update(['modules' => ['income', 'expense', 'reports', 'pos', 'posts']]);
        $this->assertTrue($owner->fresh()->can('pos:create'));
        $this->assertFalse($owner->fresh()->can('post:create')); // the website is never an office admin's
        $this->assertFalse($owner->fresh()->can('cms:edit'));

        // Edited from the office screen: details and password.
        $this->get(route('offices.edit', $this->office))->assertOk()->assertSee('owner@example.com');
        $this->put(route('offices.admin', $this->office), [
            'admin_id' => $owner->id, 'admin_name' => 'Shop Owner Ji', 'admin_email' => 'owner@example.com',
            'admin_phone' => '9800011111', 'admin_password' => 'newpass12', 'admin_status' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Shop Owner Ji', $owner->fresh()->name);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('newpass12', $owner->fresh()->password));

        // The logins page marks it, and the flag can be taken away there.
        $this->get(route('offices.users', $this->office))->assertOk()->assertSee('Business admin');
        $this->put(route('offices.users.update', [$this->office, $owner]), [
            'name' => 'Shop Owner Ji', 'email' => 'owner@example.com', 'phone' => '9800011111', 'status' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($owner->fresh()->is_office_admin);
        $this->assertFalse($owner->fresh()->can('pos:create'));
    }

    public function test_product_categories_are_listed_added_and_picked(): void
    {
        $this->post(route('accounts.products.categories.store'), ['category_name' => 'Beverages', '_modal' => 'addCategoryModal'])->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\AccountCategory::where('name', 'Beverages')->count()); // bought and sold

        $this->post(route('accounts.products.store'), ['name' => 'Cola 1L', 'unit' => 'bottle', 'category' => 'Beverages', 'cost' => 95, 'price' => 120])->assertSessionHasNoErrors();
        $this->get(route('accounts.products.index'))->assertOk()->assertSee('"category":"Beverages"', false);
        // A sales category for fees is not a product category; the old categories screen is the page's tab.
        \App\Models\AccountCategory::create(['type' => 'income', 'name' => 'Tuition Fees', 'status' => 1]);
        $this->get(route('accounts.products.categories'))->assertRedirect(route('accounts.products.index', ['tab' => 'categories']));
        $this->get(route('accounts.products.index', ['tab' => 'categories']))->assertOk()->assertSee('"name":"Beverages"', false)->assertDontSee('Tuition Fees');
        // A category can be switched off.
        $this->put(route('accounts.products.categories.update'), ['old_name' => 'Beverages', 'category_name' => 'Beverages', 'active_sent' => 1])->assertSessionHasNoErrors();
        $this->assertFalse((bool) \App\Models\AccountCategory::where('name', 'Beverages')->first()->status);

        // Renamed on both sides; an empty one can go, one in use cannot.
        $this->put(route('accounts.products.categories.update'), ['old_name' => 'Beverages', 'category_name' => 'Cold drinks'])->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\AccountCategory::where('name', 'Cold drinks')->count());
        $this->post(route('accounts.products.categories.store'), ['category_name' => 'Empty shelf']);
        $this->delete(route('accounts.products.categories.destroy'), ['name' => 'Empty shelf']);
        $this->assertSame(0, \App\Models\AccountCategory::where('name', 'Empty shelf')->count());

        // A new name typed on the product form becomes a category.
        $this->post(route('accounts.products.store'), ['name' => 'Juice', 'unit' => 'bottle', 'category' => 'Drinks', 'price' => 80])->assertSessionHasNoErrors();
        $this->get(route('accounts.products.index'))->assertOk()->assertSee('"name":"Juice"', false)->assertSee('"category":"Drinks"', false);
    }

    public function test_each_office_keeps_its_own_units(): void
    {
        // The usual list to start with, picked from a dropdown on the product form.
        $this->get(route('accounts.units.index'))->assertRedirect(route('accounts.products.index', ['tab' => 'units']));
        $this->get(route('accounts.products.index', ['tab' => 'units']))->assertOk()->assertSee('"name":'.json_encode('प्याकेट'), false)->assertSee(json_encode('केजी'), false);

        $this->post(route('accounts.units.store'), ['unit_name' => 'Tray'])->assertSessionHasNoErrors();
        $this->post(route('accounts.units.store'), ['unit_name' => 'Tray'])->assertSessionHasErrors('unit_name');
        $this->post(route('accounts.products.store'), ['name' => 'Eggs', 'unit' => 'Tray', 'price' => 400])->assertSessionHasNoErrors();

        // Renamed on the products using it; in use, it stays.
        $tray = \App\Models\Unit::where('name', 'Tray')->firstOrFail();
        $this->put(route('accounts.units.update', $tray), ['unit_name' => 'Crate'])->assertSessionHasNoErrors();
        $this->assertSame('Crate', StockProduct::where('name', 'Eggs')->value('unit'));
        $this->assertSame('Crate', AccountItem::where('name', 'Eggs')->value('unit'));
        $this->delete(route('accounts.units.destroy', $tray));
        $this->assertNotSoftDeleted($tray->fresh());

        $this->delete(route('accounts.units.destroy', \App\Models\Unit::where('name', 'बोरा')->firstOrFail()));
        $this->assertSame(0, \App\Models\Unit::where('name', 'बोरा')->count());

        // Another office has its own list.
        $other = Office::create(['name' => 'Other shop']);
        $this->withSession(['office_id' => $other->id])->get(route('accounts.products.index', ['tab' => 'units']))->assertOk()
            ->assertDontSee('Crate')->assertSee(json_encode('बोरा'), false);
    }

    public function test_the_shop_seeder_fills_one_office_once(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => \Database\Seeders\ShopSeeder::EMAIL, 'phone' => '9800099999', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $owner->forceFill(['office_id' => $this->office->id, 'is_office_admin' => true])->save();

        $this->seed(\Database\Seeders\ShopSeeder::class);
        $this->seed(\Database\Seeders\ShopSeeder::class); // nothing twice

        Office::within($this->office, function () {
            $this->assertSame(10, StockProduct::count());
            $this->assertSame(8, Invoice::count());
            $this->assertSame(4, \App\Models\AccountCategory::where('type', 'income')->where('for_products', true)->count());
            $this->assertSame(18.0, StockProduct::where('sku', 'GR-OIL1')->first()->quantity);   // 24 in, 7 sold, 1 back
            $this->assertSame(13.0, StockProduct::where('sku', 'GR-SUG1')->first()->quantity);   // 30 in, 15 sold, 2 damaged
            $this->assertCount(3, Stock::expiring(30)); // oil, noodles, cold drink
            $ledger = new Ledger;
            $trial = $ledger->balances();
            $this->assertEqualsWithDelta($trial->sum('debit'), $trial->sum('credit'), 0.01);
            $sheet = $ledger->balanceSheet(today()->endOfDay());
            $this->assertEqualsWithDelta($sheet['total_assets'], $sheet['total_claims'], 0.01);
        });
    }
}
