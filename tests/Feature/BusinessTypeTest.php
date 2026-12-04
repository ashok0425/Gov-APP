<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessTypeTest extends TestCase
{
    use RefreshDatabase;

    protected User $root;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        $this->seed(PermissionSeeder::class);
        $this->root = User::create([
            'name' => 'Root', 'email' => 'root@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->actingAs($this->root);
    }

    public function test_a_type_is_made_with_its_modules_and_businesses_start_with_them()
    {
        $this->post(route('business-types.store'), [
            'name' => 'Shop', 'icon' => 'fas fa-store', 'status' => 1,
            'modules' => ['income', 'expense', 'pos', 'inventory'],
        ])->assertRedirect(route('business-types.index'));
        $shop = BusinessType::firstWhere('name', 'Shop');
        $this->assertSame(['income', 'expense', 'pos', 'inventory'], $shop->modules);

        // The add form under the type has its modules ticked and the type picked.
        $form = $this->get(route('offices.create', ['type' => $shop->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="pos" id="module-pos" checked/', $form);
        $this->assertDoesNotMatchRegularExpression('/value="minutes" id="module-minutes" checked/', $form);
        $this->assertMatchesRegularExpression('/<option value="'.$shop->id.'"[^>]*selected/', $form);

        $this->post(route('offices.store'), [
            'business_type_id' => $shop->id, 'name' => 'Ram Kirana', 'status' => 1,
            'modules' => ['income', 'expense', 'pos', 'inventory'],
            'admin_name' => 'Ram', 'admin_email' => 'ram@example.com', 'admin_phone' => '9811111111', 'admin_password' => 'secret123',
        ])->assertRedirect(route('offices.index', ['type' => $shop->id]));

        $this->assertSame($shop->id, Office::firstWhere('name', 'Ram Kirana')->business_type_id);
    }

    public function test_each_type_opens_its_businesses_and_the_sidebar_adds_a_client()
    {
        $shop = BusinessType::create(['name' => 'Shop', 'status' => 1]);
        $gov = BusinessType::create(['name' => 'Government', 'status' => 1]);
        Office::create(['name' => 'Ram Kirana', 'status' => 1, 'business_type_id' => $shop->id]);
        Office::create(['name' => 'Ward 4', 'status' => 1, 'business_type_id' => $gov->id]);

        $page = $this->get(route('offices.index', ['type' => $shop->id]))->assertOk()
            ->assertSee('Ram Kirana')->assertDontSee('Ward 4')
            ->assertSee('Add Shop')->assertSee(route('offices.create', ['type' => $shop->id]), false);

        // The sidebar: managing the types and adding a client; the types themselves are not listed there.
        $page->assertSee('ncTabs-acct_settings', false)->assertSee('Add client')
            ->assertSee(route('business-types.index'), false)
            ->assertDontSee(route('offices.index', ['type' => $gov->id]), false);
    }

    public function test_changing_a_type_can_apply_its_modules_to_its_businesses()
    {
        $shop = BusinessType::create(['name' => 'Shop', 'status' => 1, 'modules' => ['income']]);
        $office = Office::create(['name' => 'Ram Kirana', 'status' => 1, 'business_type_id' => $shop->id, 'modules' => ['income']]);

        $this->put(route('business-types.update', $shop), ['name' => 'Shop', 'status' => 1, 'modules' => ['income', 'pos']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['income'], $office->fresh()->modules);

        $this->put(route('business-types.update', $shop), ['name' => 'Shop', 'status' => 1, 'modules' => ['income', 'pos'], 'apply' => 1]);
        $this->assertSame(['income', 'pos'], $office->fresh()->modules);
    }

    public function test_the_migration_puts_untyped_businesses_under_government()
    {
        $migration = require database_path('migrations/2026_11_06_110000_put_existing_businesses_under_government.php');

        // No government type yet: one is made, with the modules they use.
        $ward = Office::create(['name' => 'Ward 1', 'status' => 1, 'modules' => ['income', 'minutes']]);
        $forest = Office::create(['name' => 'Forest office', 'status' => 1, 'modules' => ['expense']]);
        $migration->up();
        $gov = BusinessType::firstWhere('name', 'Government');
        $this->assertSame($gov->id, $ward->fresh()->business_type_id);
        $this->assertSame($gov->id, $forest->fresh()->business_type_id);
        $this->assertEqualsCanonicalizing(['income', 'minutes', 'expense'], $gov->modules);
        $this->assertSame(['income', 'minutes'], $ward->fresh()->modules);

        // One made by hand, however spelt, is used instead of a second.
        $gov->delete();
        $typo = BusinessType::create(['name' => 'Goverment', 'status' => 1]);
        $late = Office::create(['name' => 'Ward 2', 'status' => 1]);
        $migration->up();
        $this->assertSame($typo->id, $late->fresh()->business_type_id);
        $this->assertSame(1, BusinessType::count());
    }

    public function test_a_type_with_businesses_cannot_be_deleted_and_only_the_super_admin_manages_types()
    {
        $shop = BusinessType::create(['name' => 'Shop', 'status' => 1]);
        Office::create(['name' => 'Ram Kirana', 'status' => 1, 'business_type_id' => $shop->id]);

        $this->delete(route('business-types.destroy', $shop));
        $this->assertNotNull($shop->fresh());

        $this->get(route('business-types.index'))->assertOk()->assertSee('Shop');

        $staff = User::create(['name' => 'S', 'email' => 's@example.com', 'phone' => '9822222222', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $this->flushSession();
        $this->actingAs($staff)->get(route('business-types.index'))->assertForbidden();
    }
}
