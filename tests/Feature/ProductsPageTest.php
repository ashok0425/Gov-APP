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

        // A clerk cannot price below cost; the owner can.
        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $office->id])->save();
        $clerk->givePermissionTo(['stock:view', 'stock:create']);
        $this->flushSession();
        $this->actingAs($clerk);
        $this->post(route('accounts.products.store'), ['name' => 'Candle', 'unit' => 'pcs', 'category' => 'Home', 'cost' => 20, 'price' => 15, 'sellable_sent' => 1, 'sellable' => 1])->assertSessionHasErrors('price');
    }
}
