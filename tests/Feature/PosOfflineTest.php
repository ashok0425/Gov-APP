<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\Payment;
use App\Models\StockProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The POS counter offline: a sale made with no internet waits in the
 * browser and is sent later under the counter's own id for it. It is booked
 * once however often it is sent, keeps the day it was made and the prices
 * the counter showed then; an online sale still sells at today's prices.
 */
class PosOfflineTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $root = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Kirana Pasal']);
        $this->actingAs($root)->withSession(['office_id' => $this->office->id]);
    }

    protected function sellable($price = 600, $opening = 20)
    {
        $this->post(route('accounts.products.store'), [
            'name' => 'Rice 5kg', 'sku' => 'RIC-1', 'category' => 'Groceries', 'unit' => 'bag',
            'cost' => 500, 'price' => $price, 'opening' => $opening, 'min_stock' => 1,
        ])->assertSessionHasNoErrors();
        $product = StockProduct::where('name', 'Rice 5kg')->firstOrFail();

        return AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail();
    }

    public function test_the_same_sale_sent_twice_is_booked_once(): void
    {
        $sell = $this->sellable();
        $sale = ['client_ref' => 'abc-123', 'lines' => [['item' => $sell->id, 'qty' => 2]], 'method' => 'cash', 'tendered' => 1200];

        $first = $this->postJson(route('accounts.pos.store'), $sale)->assertOk()->assertJsonPath('bill.ref', 'abc-123');
        $again = $this->postJson(route('accounts.pos.store'), $sale)->assertOk();

        $this->assertSame($first->json('bill.id'), $again->json('bill.id'));
        $this->assertSame(1, Invoice::where('source', 'pos')->count());
        $this->assertSame(1, Payment::count());
        $this->assertEquals(18, StockProduct::first()->fresh()->quantity);
    }

    public function test_an_offline_sale_keeps_its_day_and_the_price_shown_then(): void
    {
        $sell = $this->sellable(600);
        $sell->update(['rate' => 650]);
        $day = today()->subDays(2)->toDateString();

        $this->postJson(route('accounts.pos.store'), [
            'client_ref' => 'off-1', 'offline' => true, 'sold_on' => $day,
            'lines' => [['item' => $sell->id, 'qty' => 1, 'rate' => 600]], 'method' => 'cash', 'tendered' => 600,
        ])->assertOk()->assertJsonPath('bill.total', 600)->assertJsonPath('bill.date', $day)->assertJsonPath('bill.offline', true);

        $invoice = Invoice::where('client_ref', 'off-1')->firstOrFail();
        $this->assertSame($day, $invoice->date->toDateString());
        $this->assertSame($day, $invoice->payments->first()->date->toDateString());
        $this->assertStringContainsString('offline', $invoice->note);

        // Online, the rate sent is ignored: today's price.
        $this->postJson(route('accounts.pos.store'), [
            'client_ref' => 'on-1', 'lines' => [['item' => $sell->id, 'qty' => 1, 'rate' => 1]], 'method' => 'cash', 'tendered' => 650,
        ])->assertOk()->assertJsonPath('bill.total', 650)->assertJsonPath('bill.date', today()->toDateString());
    }

    public function test_an_offline_sale_is_still_checked(): void
    {
        $sell = $this->sellable(600, 3);
        $line = fn ($qty, $rate = 600) => [['item' => $sell->id, 'qty' => $qty, 'rate' => $rate]];

        // Too old, in the future, below cost, more than in stock: refused, nothing booked.
        $this->postJson(route('accounts.pos.store'), ['client_ref' => 'a', 'offline' => true, 'sold_on' => today()->subDays(40)->toDateString(), 'lines' => $line(1), 'method' => 'cash', 'tendered' => 600])
            ->assertJsonValidationErrors('sold_on');
        $this->postJson(route('accounts.pos.store'), ['client_ref' => 'b', 'offline' => true, 'sold_on' => today()->addDay()->toDateString(), 'lines' => $line(1), 'method' => 'cash', 'tendered' => 600])
            ->assertJsonValidationErrors('sold_on');
        $this->postJson(route('accounts.pos.store'), ['client_ref' => 'c', 'offline' => true, 'lines' => $line(1, 100), 'method' => 'cash', 'tendered' => 100])
            ->assertJsonValidationErrors('lines');
        $this->postJson(route('accounts.pos.store'), ['client_ref' => 'd', 'offline' => true, 'lines' => $line(5), 'method' => 'cash', 'tendered' => 3000])
            ->assertStatus(422);
        $this->postJson(route('accounts.pos.store'), ['client_ref' => 'bad ref!', 'lines' => $line(1), 'method' => 'cash', 'tendered' => 600])
            ->assertJsonValidationErrors('client_ref');

        $this->assertSame(0, Invoice::where('source', 'pos')->count());
    }

    public function test_the_counter_page_knows_its_office_and_login_for_the_offline_queue(): void
    {
        $this->get(route('accounts.pos.index'))->assertOk()
            ->assertSee('id="posOffline"', false)
            ->assertSee('office: '.$this->office->id, false)
            ->assertSee("navigator.serviceWorker.register('/sw.js')", false);
    }
}
