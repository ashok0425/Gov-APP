<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\StockProduct;
use App\Models\User;
use App\Support\Accounts\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Items / categories / units in the Nepal Connect design. */
class ProductsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_get_a_sku_unique_names_and_no_selling_below_cost_without_approval(): void
    {
        InvoiceSetting::forget();
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);

        $this->get(route('accounts.products.index'))->assertOk()->assertSee('id="productEditor"', false);
        $this->post(route('accounts.products.store'), ['name' => 'Soap', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 40, 'price' => 50, 'opening' => 12, 'sellable_sent' => 1, 'sellable' => 1, 'active_sent' => 1, 'active' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounts.products.index', ['tab' => 'products']));
        $soap = StockProduct::firstOrFail();
        $this->assertSame(['ITM-0001', 12.0], [$soap->sku, $soap->quantity]);
        $this->post(route('accounts.products.store'), ['name' => 'soap', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 40])->assertSessionHasErrors('name');

        // Not for sale: its sales item is switched off, the purchase item stays.
        $this->put(route('accounts.products.update', $soap), ['name' => 'Soap', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 40, 'price' => 50, 'sellable_sent' => 1, 'active_sent' => 1, 'active' => 1, 'opening' => 999])
            ->assertSessionHasNoErrors();
        $this->assertSame(12.0, $soap->fresh()->quantity);
        $this->assertSame([0, 1], AccountItem::where('stock_product_id', $soap->id)->with('category')->get()->sortBy(fn ($i) => $i->category->type === 'income' ? 0 : 1)->pluck('status')->map(fn ($s) => (int) $s)->values()->all());

        // A clerk's item priced below cost is kept but waits for the owner before it is sold (सामान स्वीकृति).
        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $office->id])->save();
        $clerk->givePermissionTo(['stock:view', 'stock:create']);
        $this->flushSession();
        $this->actingAs($clerk);
        $this->post(route('accounts.products.store'), ['name' => 'Candle', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 20, 'price' => 15, 'sellable_sent' => 1, 'sellable' => 1])->assertSessionHasNoErrors();
        $candle = StockProduct::where('name', 'Candle')->firstOrFail();
        $this->assertFalse((bool) $candle->sellable);
        $sale = fn () => AccountItem::where('stock_product_id', $candle->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->first();
        $this->assertSame([0, 15.0], [(int) $sale()->status, (float) $sale()->rate]);
        $request = \App\Models\ApprovalRequest::where('module', 'stock')->firstOrFail();
        $this->assertSame(['pending', 'sell'], [$request->status, $request->action]);
        // From the bill's "नयाँ सामान" dialog the answer says it is pending.
        $this->postJson(route('accounts.products.store'), ['name' => 'Torch', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 300, 'price' => 250, 'sellable_sent' => 1, 'sellable' => 1])
            ->assertCreated()->assertJsonStructure(['pending', 'message']);
        // A purchase moving its stock does not stand in the way; the owner approves and it is on sale.
        $candle->update(['quantity' => 5]);
        $this->get(route('accounts.products.index'))->assertOk()->assertSee('Candle');
        $this->flushSession();
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'Clearance sale'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $candle->fresh()->sellable);
        $this->assertSame([1, 15.0], [(int) $sale()->status, (float) $sale()->rate]);
    }
}
