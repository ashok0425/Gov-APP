<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use App\Models\Party;
use App\Models\StockMove;
use App\Models\StockProduct;
use App\Models\User;
use App\Models\Worker;
use App\Support\Accounts\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Stock follows purchases and sales; every part of the books has view, add,
 * edit and delete; the minute book can be edited; sales and purchase items
 * have a menu entry each.
 */
class StockAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function bill($type, $kind, $item, $quantity, $extra = [])
    {
        return $this->post(route('accounts.invoices.store'), [
            'type' => $type, 'kind' => $kind, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $item->id, 'description' => '', 'quantity' => $quantity, 'rate' => $item->rate]],
        ] + $extra)->assertSessionHasNoErrors();
    }

    public function test_purchases_bring_stock_in_and_sales_take_it_out(): void
    {
        // Bought and sold, both kept in stock, via the quick-add popup.
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'new_category' => 'Goods', 'name' => 'Rice bag', 'rate' => 1800, 'unit' => 'bag',
            'keep_stock' => '1', 'also_sell' => '1', 'sell_rate' => 2200,
        ])->assertCreated();

        $product = StockProduct::firstOrFail();
        $bought = AccountItem::whereHas('category', fn ($q) => $q->where('type', 'expense'))->firstOrFail();
        $sold = AccountItem::whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail();
        $this->assertSame([$product->id, $product->id], [$bought->stock_product_id, $sold->stock_product_id]);

        $this->bill('expense', 'purchase', $bought, 20);
        $this->assertSame(20.0, $product->fresh()->quantity);

        $this->bill('income', null, $sold, 5);
        $this->assertSame(15.0, $product->fresh()->quantity);

        // A plain expense doesn't touch stock.
        $this->bill('expense', 'expense', $bought, 3);
        $this->assertSame(15.0, $product->fresh()->quantity);

        // Editing the sale moves it again; deleting it puts the stock back.
        $sale = Invoice::ofType('income')->firstOrFail();
        $this->put(route('accounts.invoices.update', $sale), [
            'date' => today()->toDateString(),
            'lines' => [['id' => $sale->lines->first()->id, 'account_item_id' => $sold->id, 'description' => '', 'quantity' => 8, 'rate' => 2200]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(12.0, $product->fresh()->quantity);

        $this->delete(route('accounts.invoices.destroy', $sale));
        $this->assertSame(20.0, $product->fresh()->quantity);
        $this->assertSame(1, StockMove::count());

        // The inventory screen shows the count and what it is worth at cost.
        $this->get(route('accounts.stock.index'))->assertOk()
            ->assertSee('Rice bag')->assertSee('Estimated stock value');
    }

    public function test_stock_products_can_be_edited_and_adjustments_are_never_deleted(): void
    {
        $this->post(route('accounts.stock.store'), ['name' => 'Cement', 'unit' => 'bag', 'opening' => 10]);
        $product = StockProduct::firstOrFail();

        $this->put(route('accounts.stock.update', $product), ['name' => 'Cement OPC', 'unit' => 'bag'])->assertSessionHasNoErrors();
        $this->assertSame('Cement OPC', $product->fresh()->name);

        // No delete on the stock screen: a wrong count is put right with another adjustment.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('accounts.stock.moves.destroy'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('accounts.stock.destroy'));
        $this->get(route('accounts.stock.index'))->assertOk()->assertDontSee('fa-trash', false);
        $this->assertSame(10.0, $product->fresh()->quantity);
    }

    public function test_decisions_can_be_edited_and_show_as_decisions(): void
    {
        $minute = Minute::create(['number' => '2', 'date' => today(), 'title' => 'Hire staff']);

        $this->put(route('accounts.minutes.update', $minute), ['number' => '2A', 'date' => today()->toDateString(), 'title' => 'Hire shop staff'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['2A', 'Hire shop staff'], [$minute->fresh()->number, $minute->fresh()->title]);

        // Staff taken on under it show the decision as "2A · Hire shop staff", not a bare number.
        $worker = Worker::create(['name' => 'Ram', 'rate' => 800, 'status' => 1, 'minute_id' => $minute->id]);
        $this->getJson(route('accounts.labour.workers.show', $worker))->assertOk()->assertJsonPath('decision', '2A · Hire shop staff');
    }

    public function test_unpaid_member_dues_can_be_changed_or_taken_back(): void
    {
        $this->post(route('accounts.dues.store'), ['name' => 'Hari', 'amount' => 500, 'description' => 'Kartik dues']);
        $due = Invoice::firstOrFail();

        $this->get(route('accounts.dues.index'))->assertOk()->assertSee('Kartik dues');

        $this->put(route('accounts.dues.update', $due), ['amount' => 650, 'description' => 'Kartik + Mangsir'])->assertSessionHasNoErrors();
        $this->assertSame([650.0, 'Kartik + Mangsir'], [$due->fresh()->total, $due->lines()->first()->description]);

        $this->delete(route('accounts.dues.destroy', $due));
        $this->assertSame(0, Invoice::count());

        // Once something is received, the due stays.
        $this->post(route('accounts.dues.store'), ['name' => 'Hari', 'amount' => 500]);
        $this->post(route('accounts.dues.receive', Party::firstOrFail()));
        $this->delete(route('accounts.dues.destroy', Invoice::firstOrFail()))->assertStatus(422);
    }

    public function test_staff_added_by_mistake_can_be_deleted_but_not_staff_with_history(): void
    {
        $mistake = Worker::create(['name' => 'Typo', 'rate' => 1, 'status' => 1]);
        $this->delete(route('accounts.labour.workers.destroy', $mistake));
        $this->assertSoftDeleted($mistake);

        $ram = Worker::create(['name' => 'Ram', 'rate' => 800, 'status' => 1]);
        $this->post(route('accounts.labour.mark'), ['date' => today()->toDateString(), 'marks' => [$ram->id => '1']]);
        $this->delete(route('accounts.labour.workers.destroy', $ram));
        $this->assertModelExists($ram);
    }

    public function test_every_part_of_the_books_has_view_add_edit_and_delete(): void
    {
        foreach (['dues', 'items'] as $group) {
            $this->assertSame(['view', 'create', 'edit', 'delete'], Permissions::GROUPS[$group][2], $group);
        }
        // The office modules' approval requests (Support\Accounts\Approvals) are decided by "approve".
        foreach (['labour', 'advances', 'registers', 'minutes', 'letters', 'agreements'] as $group) {
            $this->assertSame(['view', 'create', 'edit', 'delete', 'approve'], Permissions::GROUPS[$group][2], $group);
        }
        // Sales and purchases also have the owner's approval of corrections, stock of adjustments.
        foreach (['income', 'expense', 'stock', 'customers', 'payees'] as $group) {
            $this->assertSame(['view', 'create', 'edit', 'delete', 'approve'], Permissions::GROUPS[$group][2], $group);
        }
    }

    public function test_a_stock_adjustment_asked_by_staff_waits_for_approval(): void
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->post(route('accounts.stock.store'), ['name' => 'Cement', 'unit' => 'bag', 'opening' => 10]);
        $cement = StockProduct::firstOrFail();
        $admin = auth()->user();

        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $this->office->id])->save();
        $clerk->givePermissionTo(['stock:view', 'stock:create']);
        $this->flushSession();
        $this->actingAs($clerk);
        $this->post(route('accounts.stock.adjust'), ['product_id' => $cement->id, 'kind' => 'count', 'location' => 'saleable', 'actual' => 8, 'reason' => 'Two bags burst', 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounts.stock.index', ['view' => 'adjustments']));
        // Asked, not done.
        $this->assertSame(10.0, $cement->fresh()->quantity);
        $adjustment = \App\Models\StockAdjustment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('pending', $adjustment->status);
        $this->post(route('accounts.stock.adjustments.approve', $adjustment))->assertForbidden();

        // The owner approves; the count stands at 8. A value correction posts the difference in worth.
        $this->flushSession();
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
        $this->post(route('accounts.stock.adjustments.approve', $adjustment), ['note' => 'Seen'])->assertRedirect();
        $this->assertSame(8.0, $cement->fresh()->quantity);
        $this->assertSame('approved', $adjustment->fresh()->status);
        $this->post(route('accounts.stock.adjust'), ['product_id' => $cement->id, 'kind' => 'value', 'location' => 'saleable', 'actual' => 50, 'reason' => 'Cost was missing', 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $value = \App\Models\StockAdjustment::withoutGlobalScopes()->where('kind', 'value')->firstOrFail();
        $this->assertEquals(400, $value->value_delta);
        $this->get(route('accounts.stock.index', ['view' => 'adjustments']))->assertOk()->assertSee('Two bags burst')->assertSee('Cost was missing');
    }

    public function test_a_staff_login_with_only_the_new_permissions_can_use_them(): void
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $this->office->id])->save();
        $clerk->givePermissionTo(['minutes:view', 'minutes:edit']);

        $minute = Office::within($this->office, fn () => Minute::create(['number' => '1', 'date' => today(), 'title' => 'A']));

        $this->actingAs($clerk);
        $this->get('/dashboard')->assertSee(route('accounts.minutes.index'), false);
        $this->put(route('accounts.minutes.update', $minute), ['number' => '1', 'date' => today()->toDateString(), 'title' => 'B'])->assertSessionHasNoErrors();
        $this->post(route('accounts.minutes.store'), ['number' => '9', 'date' => today()->toDateString(), 'title' => 'C'])->assertForbidden();
    }

    public function test_a_clerks_letter_and_minutes_actions_wait_for_approval(): void
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        [$letter, $minute] = Office::within($this->office, fn () => [
            \App\Models\OfficeRecord::create(['module' => 'letters', 'kind' => 'incoming', 'title' => 'Road letter', 'party' => 'Ward', 'date' => today(), 'status' => 'active']),
            Minute::create(['number' => 'MIN-0001', 'date' => today(), 'title' => 'Meeting', 'status' => 'recorded', 'signed' => true]),
        ]);
        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $this->office->id])->save();
        $clerk->givePermissionTo(['letters:view', 'letters:edit', 'minutes:view', 'minutes:edit']);
        $admin = auth()->user();

        $this->flushSession();
        $this->actingAs($clerk);
        $this->post(route('accounts.office-records.act', [$letter, 'resolve']), ['date' => today()->toDateString(), 'reason' => 'Replied'])->assertSessionHasNoErrors();
        $this->post(route('accounts.minutes.approve', $minute))->assertSessionHasNoErrors();
        // Asked, not done; the requests show on the page.
        $this->assertSame('active', $letter->fresh()->status);
        $this->assertSame('recorded', $minute->fresh()->status);
        $this->get(route('accounts.letters.index'))->assertOk()->assertSee('स्वीकृति अनुरोध')->assertSee('Road letter');
        $requests = \App\Models\ApprovalRequest::orderBy('id')->get();
        $this->assertSame(['letters', 'minutes'], $requests->pluck('module')->all());

        // The admin approves; the actions run.
        $this->flushSession();
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
        foreach ($requests as $r) {
            $this->post(route('accounts.approval-requests.decide', $r), ['decision' => 'approve', 'note' => 'OK'])->assertSessionHasNoErrors();
        }
        $this->assertSame('resolved', $letter->fresh()->status);
        $this->assertSame('Replied', collect($letter->fresh()->data['events'])->last()['reason']);
        $this->assertSame('approved', $minute->fresh()->status);
        // The admin's own action runs at once.
        $this->get(route('accounts.minutes.index'))->assertOk()->assertSee('स्वीकृति अनुरोध');
        foreach (['members', 'budgets', 'plans', 'writing'] as $page) {
            $this->get(route("accounts.{$page}.index"))->assertOk()->assertSee('स्वीकृति अनुरोध');
        }
    }

    public function test_expenses_are_typed_in_and_items_show_their_stock(): void
    {
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'new_category' => 'Goods', 'name' => 'Rice bag', 'rate' => 1800, 'unit' => 'bag', 'keep_stock' => '1',
        ])->assertCreated();
        $rice = AccountItem::firstOrFail();
        $this->bill('expense', 'purchase', $rice, 14);

        // An expense has no item box; a purchase picks items and sees the stock.
        $expense = $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense']))->assertOk()->getContent();
        $this->assertStringNotContainsString('<select name="lines[0][account_item_id]"', $expense);
        $this->assertDoesNotMatchRegularExpression('/\splaceholder="/', $expense);
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']))->assertOk()
            ->assertSee('<select name="lines[0][account_item_id]"', false)->assertSee('Rice bag (bag) — 14 in stock');

        // An old expense picked from an item keeps it when edited.
        $this->bill('expense', 'expense', $rice, 1);
        $old = Invoice::where('kind', 'expense')->firstOrFail();
        $this->get(route('accounts.invoices.edit', $old))->assertOk()
            ->assertSee('name="lines[0][account_item_id]" value="'.$rice->id.'"', false);

        // Without products, the items list counts the stock; Inventory has its own menu entry.
        $this->office->update(['modules' => collect(Office::MODULES)->keys()->reject(fn ($key) => $key === 'inventory')->values()->all()]);
        $list = $this->get(route('accounts.items.index', ['type' => 'expense']))->assertOk()->assertSee('In stock')->assertDontSee('Stock moves');
        $this->assertMatchesRegularExpression('/<strong class="text-success">14<\/strong>/', $list->getContent());

        // With products on, Inventory has its own menu entry.
        $this->office->update(['modules' => null]);
        $this->assertMatchesRegularExpression('/nc-navitem[^>]*href="[^"]*accounts\/stock"/', $this->get(route('accounts.products.index'))->getContent());
    }

    public function test_stock_comes_with_the_items_not_as_a_module_of_its_own(): void
    {
        $this->get(route('offices.edit', $this->office))->assertOk()
            ->assertDontSee('value="stock"', false)->assertSee('value="categories"', false);

        $this->office->update(['modules' => ['income', 'expense', 'categories']]);
        $this->assertTrue($this->office->fresh()->hasModule('stock'));
        $this->office->update(['modules' => ['income', 'expense']]);
        $this->assertFalse($this->office->fresh()->hasModule('stock'));
    }

    public function test_sales_and_purchase_items_have_their_own_menu_entries(): void
    {
        // With products on, the products screen stands in for the items screens.
        $html = $this->get(route('accounts.products.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Sales items', $html);
        $this->assertStringNotContainsString(route('accounts.items.index', ['type' => 'expense']), $html);

        // An office without products keeps them.
        $this->office->update(['modules' => collect(Office::MODULES)->keys()->reject(fn ($key) => $key === 'inventory')->values()->all()]);
        $html = $this->get(route('accounts.items.index', ['type' => 'income']))->assertOk()->getContent();

        $this->assertStringContainsString('Sales items', $html);
        $this->assertStringContainsString('Purchase items', $html);
        $this->assertStringContainsString(route('accounts.items.index', ['type' => 'expense']), $html);
    }
}
