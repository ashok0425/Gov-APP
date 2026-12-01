<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OfficeSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected User $root;

    protected \App\Models\BusinessType $type;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        $this->seed(PermissionSeeder::class);
        Carbon::setTestNow('2026-11-02');
        $this->type = \App\Models\BusinessType::create(['name' => 'Ward office', 'status' => 1]);

        $this->root = User::create([
            'name' => 'Root', 'email' => 'root@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
    }

    protected function newOffice(array $extra = [])
    {
        $this->actingAs($this->root)->post(route('offices.store'), $extra + [
            'business_type_id' => $this->type->id,
            'name' => 'Ward 1', 'status' => 1, 'modules' => array_keys(Office::MODULES),
            'admin_name' => 'Ward admin', 'admin_email' => 'ward@example.com',
            'admin_phone' => '9811111111', 'admin_password' => 'secret123',
        ])->assertSessionHasNoErrors();

        return Office::where('name', 'Ward 1')->firstOrFail();
    }

    public function test_a_first_subscription_can_be_given_with_the_office()
    {
        $office = $this->newOffice(['sub_plan' => 'Yearly', 'sub_months' => 12, 'sub_amount' => 5000]);

        $this->assertSame('2027-11-01', $office->expires_on->toDateString());
        $this->assertSame(1, $office->subscriptions()->count());
    }

    public function test_the_super_admin_adds_and_removes_subscriptions_and_the_expiry_follows()
    {
        $office = $this->newOffice();
        $this->assertNull($office->expires_on);

        $this->post(route('offices.subscriptions.store', $office), [
            'plan' => 'Quarter', 'starts_on' => '2026-11-02', 'months' => 3, 'amount' => 1500,
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-01', $office->fresh()->expires_on->toDateString());

        $this->post(route('offices.subscriptions.store', $office), [
            'starts_on' => '2027-02-02', 'months' => '', 'expires_on' => '2027-12-31',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', $office->fresh()->expires_on->toDateString());

        $latest = $office->subscriptions()->first();
        $this->delete(route('offices.subscriptions.destroy', [$office, $latest]));
        $this->assertSame('2027-02-01', $office->fresh()->expires_on->toDateString());

        $this->get(route('offices.index', ['type' => $this->type->id]))->assertOk()->assertSee(bs_date('2027-02-01'));
        $this->get(route('offices.edit', $office))->assertOk()->assertSee('Quarter');
    }

    public function test_an_expiry_before_the_start_is_refused()
    {
        $office = $this->newOffice();

        $this->post(route('offices.subscriptions.store', $office), [
            'starts_on' => '2026-11-02', 'months' => '', 'expires_on' => '2026-10-01',
        ])->assertSessionHasErrors('expires_on');
        $this->assertNull($office->fresh()->expires_on);
    }

    public function test_only_the_super_admin_manages_subscriptions()
    {
        $office = $this->newOffice();
        $admin = $office->users()->firstOrFail();
        $this->flushSession();

        $this->actingAs($admin)->post(route('offices.subscriptions.store', $office), [
            'starts_on' => '2026-11-02', 'months' => 12,
        ])->assertForbidden();
    }

    public function test_the_office_sees_its_expiry_in_the_header()
    {
        $office = $this->newOffice(['sub_months' => 1]);
        $admin = $office->users()->firstOrFail();
        $this->flushSession();

        $this->actingAs($admin)->get(route('accounts.advances.index'))
            ->assertOk()->assertSee('Subscription expires on '.bs_date($office->expires_on));
    }

    public function test_the_super_admin_dashboard_shows_the_whole_service()
    {
        $this->newOffice(['sub_months' => 12, 'sub_amount' => 5000]);
        Office::create(['name' => 'Closed shop', 'status' => 0]);

        $this->actingAs($this->root)->get(route('dashboard'))->assertOk()
            // The Nepal Connect platform dashboard: its figures come from the records.
            ->assertSee('class="ncdash"', false)->assertDontSee('NEPAL CONNECT')
            ->assertSee('"incomeTotal":5000', false)->assertSee('Closed shop');

        $this->get(route('offices.index', ['state' => 'inactive']))->assertOk()
            ->assertSee('Closed shop')->assertDontSee('Ward 1');
    }

    public function test_a_subscription_can_be_edited_and_the_list_has_its_popup()
    {
        $office = $this->newOffice(['sub_months' => 1]);
        $subscription = $office->subscriptions()->first();

        $this->from(route('offices.index', ['type' => $this->type->id]))->put(route('offices.subscriptions.update', [$office, $subscription]), [
            'plan' => 'Half year', 'starts_on' => '2026-11-02', 'months' => 6, 'amount' => 2500,
        ])->assertRedirect(route('offices.index', ['type' => $this->type->id]))->assertSessionHasNoErrors();

        $this->assertSame('2027-05-01', $office->fresh()->expires_on->toDateString());
        $this->assertSame('Half year', $subscription->fresh()->plan);

        $this->get(route('offices.index', ['type' => $this->type->id]))->assertOk()
            ->assertSee('subModal-'.$office->id)->assertSee('Half year');
    }

    public function test_an_expired_office_is_locked_out_but_the_super_admin_is_not()
    {
        $office = $this->newOffice();
        $office->subscriptions()->create(['starts_on' => '2025-11-02', 'expires_on' => '2026-11-01', 'amount' => 0]);
        $this->assertSame('expired', $office->fresh()->subscriptionState());
        $admin = $office->users()->firstOrFail();

        $this->flushSession();
        $this->actingAs($admin);
        $this->get(route('dashboard'))->assertStatus(402)->assertSee('Subscription expired');
        $this->get(route('accounts.advances.index'))->assertStatus(402);
        $this->get(route('logout'))->assertRedirect();

        // Renewed: back in.
        $this->flushSession();
        $this->actingAs($this->root)->post(route('offices.subscriptions.store', $office), ['starts_on' => '2026-11-02', 'months' => 12]);
        $this->flushSession();
        $this->actingAs($admin->fresh())->get(route('accounts.advances.index'))->assertOk();

        $this->flushSession();
        $this->actingAs($this->root)->get(route('offices.index', ['type' => $this->type->id]))->assertOk();
    }

    public function test_the_package_shows_on_the_dashboard_and_profile()
    {
        $office = $this->newOffice(['sub_plan' => 'Gold yearly', 'sub_months' => 12]);
        $admin = $office->users()->firstOrFail();
        $this->flushSession();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Active package')->assertSee('Gold yearly')->assertSee(bs_date($office->expires_on));

        $this->get(route('profile'))->assertOk()
            ->assertSee('Gold yearly')->assertSee('Package history')->assertSee('Business admin')->assertSee($admin->email);
    }

    public function test_saving_the_profile_keeps_the_photo()
    {
        $this->root->forceFill(['profile_photo_path' => 'uploads/me.png'])->save();

        $this->actingAs($this->root)->post(route('profile.update'), [
            'name' => 'Root Two', 'email' => 'root@example.com', 'phone' => '9800000001',
        ])->assertSessionHasNoErrors();

        $fresh = $this->root->fresh();
        $this->assertSame('uploads/me.png', $fresh->profile_photo_path);
        $this->assertSame('Root Two', $fresh->name);
        $this->assertSame('9800000001', (string) $fresh->phone);
        $this->get(route('profile'))->assertOk()->assertSee('Super admin');
    }
}
