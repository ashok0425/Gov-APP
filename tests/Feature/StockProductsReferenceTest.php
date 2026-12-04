<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use App\Models\StockAdjustment;
use App\Models\StockProduct;
use App\Models\User;
use App\Support\Accounts\Permissions;
use App\Support\Accounts\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Inventory and products as the Nepal Connect reference has them: stock
 * adjustments are always requests, dated today, one per product, decided
 * with a note by someone other than the one who asked, refused once the
 * stock has moved; products may be kept out of stock, opening stock and its
 * cost come only with "held before starting", the cost is read only once
 * saved, guarded names need a reason, barcodes are unique, and a product
 * holding stock is not deleted.
 */
class StockProductsReferenceTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Shop']);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function product($name, $opening = 10, $extra = [])
    {
        $this->post(route('accounts.products.store'), [
            'name' => $name, 'unit' => 'pcs', 'category' => 'Home', 'cost' => 40, 'price' => 50,
            'has_opening_sent' => 1, 'has_opening' => $opening > 0 ? 1 : null, 'opening' => $opening,
        ] + $extra)->assertSessionHasNoErrors();

        return StockProduct::where('name', $name)->firstOrFail();
    }

    protected function user($name, array $permissions)
    {
        $user = new User;
        $user->forceFill(['name' => $name, 'email' => strtolower($name).'@example.com', 'phone' => '98'.random_int(10000000, 99999999), 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $this->office->id])->save();
        $user->givePermissionTo($permissions);

        return $user;
    }

    protected function ask(StockProduct $product, $actual, $extra = [])
    {
        return $this->post(route('accounts.stock.adjust'), $extra + ['product_id' => $product->id, 'kind' => 'count', 'location' => 'saleable', 'actual' => $actual, 'reason' => 'Counted', 'date' => today()->toDateString()]);
    }

    public function test_an_adjustment_is_always_a_request_dated_today_and_one_per_product(): void
    {
        $soap = $this->product('Soap');

        $this->ask($soap, 8, ['date' => today()->subDay()->toDateString()])->assertSessionHasErrors('date');
        $minute = Minute::create(['number' => '7', 'date' => today(), 'title' => 'Write off']);
        $this->ask($soap, 8, ['minute_id' => $minute->id, 'reference_note' => 'Decision 7, point 2'])->assertSessionHasNoErrors();
        // Even an approver only asks: nothing changes yet.
        $this->assertSame(10.0, $soap->fresh()->quantity);
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(['pending', $minute->id, 'Decision 7, point 2'], [$adjustment->status, $adjustment->minute_id, $adjustment->reference_note]);
        $this->ask($soap, 7)->assertSessionHasErrors('product_id');
        $this->get(route('accounts.stock.index', ['view' => 'adjustments']))->assertOk()->assertSee('Decision 7, point 2');
    }

    public function test_nobody_decides_their_own_request_and_a_decision_needs_a_note(): void
    {
        $soap = $this->product('Soap');
        $manager = $this->user('Manager', ['stock:view', 'stock:create', 'stock:approve']);
        $clerk = $this->user('Clerk', ['stock:view', 'stock:create']);

        // The super admin asks; another approver is in the office, so not self approved.
        $this->ask($soap, 8)->assertSessionHasNoErrors();
        $request = StockAdjustment::firstOrFail();
        $this->post(route('accounts.stock.adjustments.approve', $request), ['note' => 'Mine'])->assertSessionHasErrors('approval');

        $this->flushSession();
        $this->actingAs($manager)->withSession(['office_id' => $this->office->id]);
        $this->post(route('accounts.stock.adjustments.reject', $request))->assertSessionHasErrors('note');
        $this->post(route('accounts.stock.adjustments.approve', $request), ['note' => 'Counted with the clerk'])->assertSessionHasNoErrors();
        $this->assertSame(8.0, $soap->fresh()->quantity);
        $this->assertSame(['approved', 'Counted with the clerk'], [$request->fresh()->status, $request->fresh()->review_note]);

        // The manager's own request waits for someone else.
        $this->ask($soap, 6)->assertSessionHasNoErrors();
        $own = StockAdjustment::where('status', 'pending')->firstOrFail();
        $this->post(route('accounts.stock.adjustments.approve', $own), ['note' => 'Mine'])->assertSessionHasErrors('approval');
        $this->flushSession();
        $this->actingAs($clerk)->withSession(['office_id' => $this->office->id]);
        $this->post(route('accounts.stock.adjustments.approve', $own), ['note' => 'x'])->assertForbidden();
    }

    public function test_the_super_admin_alone_may_decide_and_stale_requests_are_refused(): void
    {
        $soap = $this->product('Soap');
        $this->ask($soap, 8)->assertSessionHasNoErrors();
        $request = StockAdjustment::firstOrFail();

        // The stock moved since it was counted: count again.
        $soap->moves()->create(['date' => today(), 'quantity' => 1, 'note' => 'Found']);
        $soap->refreshQuantity();
        $this->post(route('accounts.stock.adjustments.approve', $request), ['note' => 'OK'])->assertSessionHasErrors('approval');
        $this->assertSame('pending', $request->fresh()->status);
        $this->post(route('accounts.stock.adjustments.reject', $request), ['note' => 'Recount'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $request->fresh()->status);

        // Asked afresh; nobody else may approve here, so the super admin decides.
        $this->ask($soap, 9)->assertSessionHasNoErrors();
        $this->post(route('accounts.stock.adjustments.approve', StockAdjustment::where('status', 'pending')->firstOrFail()), ['note' => 'OK'])->assertSessionHasNoErrors();
        $this->assertSame(9.0, $soap->fresh()->quantity);
    }

    public function test_opening_stock_and_cost_only_when_held_before_and_cost_is_read_only_after(): void
    {
        $towel = $this->product('Towel', 0, ['cost' => 99]);
        $this->assertSame(0.0, $towel->quantity);
        $this->assertSame(0.0, (float) AccountItem::where('stock_product_id', $towel->id)->whereHas('category', fn ($q) => $q->where('type', 'expense'))->value('rate'));

        $this->post(route('accounts.products.store'), ['name' => 'Brush', 'unit' => 'pcs', 'category' => 'Home', 'has_opening_sent' => 1, 'has_opening' => 1, 'opening' => 4])
            ->assertSessionHasErrors('cost');
        $brush = $this->product('Brush', 4);
        $this->assertSame(4.0, $brush->quantity);

        $this->put(route('accounts.products.update', $brush), ['name' => 'Brush', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 5, 'price' => 50])->assertSessionHasNoErrors();
        $this->assertSame(40.0, (float) AccountItem::where('stock_product_id', $brush->id)->whereHas('category', fn ($q) => $q->where('type', 'expense'))->value('rate'));
    }

    public function test_guarded_names_unique_barcodes_and_no_delete_while_stock_remains(): void
    {
        $soap = $this->product('Soap', 10, ['barcode' => '111']);
        $this->post(route('accounts.products.store'), ['name' => 'Candle', 'unit' => 'pcs', 'category' => 'Home', 'barcode' => '111'])->assertSessionHasErrors('barcode');

        $this->put(route('accounts.products.update', $soap), ['name' => 'Shampoo', 'unit' => 'pcs', 'category' => 'Home', 'price' => 50])->assertSessionHasErrors('name_reason');
        $this->put(route('accounts.products.update', $soap), ['name' => 'Soap bar', 'unit' => 'pcs', 'category' => 'Home', 'price' => 50, 'name_spelling_only' => 1, 'name_reason' => 'Full name'])->assertSessionHasNoErrors();
        $this->assertSame('Soap bar', $soap->fresh()->name);

        $this->delete(route('accounts.products.destroy', $soap));
        $this->assertNotSoftDeleted($soap->fresh());

        // A product never stocked or billed: its name is free and it can go.
        $mat = $this->product('Mat', 0);
        $this->put(route('accounts.products.update', $mat), ['name' => 'Door mat', 'unit' => 'pcs', 'category' => 'Home'])->assertSessionHasNoErrors();
        $this->delete(route('accounts.products.destroy', $mat));
        $this->assertSoftDeleted($mat->fresh());
    }

    public function test_a_product_not_kept_in_stock_is_sold_without_a_count(): void
    {
        $soap = $this->product('Soap', 5);
        // Not while stock remains.
        $this->put(route('accounts.products.update', $soap), ['name' => 'Soap', 'unit' => 'pcs', 'category' => 'Home', 'keep_stock_sent' => 1])->assertSessionHasErrors('keep_stock');

        $service = $this->product('Gift wrap', 0, ['keep_stock_sent' => 1, 'track_expiry' => 1]);
        $this->assertFalse($service->keep_stock);
        $this->assertFalse($service->track_expiry);
        $item = AccountItem::with('stockProduct')->where('stock_product_id', $service->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail();
        $this->assertSame([['batch' => null, 'expiry' => null, 'quantity' => 3]], Stock::allocate($item, 3));
        $this->assertSame([], Stock::saleable($service));

        // Moved by a bill anyway: still no count.
        $service->moves()->create(['date' => today(), 'quantity' => -3, 'note' => 'Sale']);
        $this->assertSame(0.0, $service->refreshQuantity()->quantity);
        $this->ask($service, 2)->assertSessionHasErrors('product_id');
        $this->get(route('accounts.stock.index'))->assertOk()->assertDontSee('Gift wrap');

        // A bill selling it moves no stock; buying it is an expense, not inventory, and selling it costs no goods.
        $sale = \App\Models\Invoice::record('income', [], [['Gift wrap', 2, 50]]);
        $sale->lines()->update(['account_item_id' => $item->id]);
        $this->assertSame(0, \App\Models\StockMove::where('invoice_id', $sale->syncStock()->id)->count());
        $ledger = new \App\Support\Accounts\Ledger;
        $this->assertFalse($ledger->tracked($service->id));
        $this->assertTrue($ledger->tracked($soap->id));
        $service->moves()->delete();

        // Kept in stock from now on: starts at zero.
        $this->put(route('accounts.products.update', $service), ['name' => 'Gift wrap', 'unit' => 'pcs', 'category' => 'Home', 'keep_stock_sent' => 1, 'keep_stock' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true, 0.0], [$service->fresh()->keep_stock, $service->fresh()->quantity]);
    }
}
