<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The business and bill settings are set by the super admin on the client form; the office only sees them. */
class ClientBillSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_super_admin_sets_the_bill_settings_and_the_office_cannot_change_them(): void
    {
        $this->seed(PermissionSeeder::class);
        InvoiceSetting::forget();
        $root = User::create(['name' => 'Root', 'email' => 'root@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);

        $this->actingAs($root)->get(route('offices.create'))->assertOk()->assertSee('id="bill-settings"', false)->assertSee('name="income_prefix"', false);
        $this->post(route('offices.store'), [
            'name' => 'Ram Store', 'address' => 'Birtamod', 'phone' => '023-111', 'status' => 1, 'modules' => array_keys(Office::MODULES),
            'owner_name' => 'Ram', 'tax_number' => '600123', 'currency' => 'Rs.', 'default_tax_percent' => 13,
            'bill_title' => 'Tax Invoice', 'income_prefix' => 'RS-', 'expense_prefix' => 'RB-', 'number_padding' => 5, 'show_signature' => 0,
            'admin_name' => 'Ram admin', 'admin_email' => 'ram@example.com', 'admin_phone' => '9811111111', 'admin_password' => 'secret123',
        ])->assertSessionHasNoErrors();

        $office = Office::where('name', 'Ram Store')->firstOrFail();
        $settings = Office::within($office, fn () => InvoiceSetting::current());
        $this->assertSame(['Ram Store', 'Birtamod', '600123', 'RS-', 5, 13.0, false, 'Tax Invoice'],
            [$settings->business_name, $settings->address, $settings->tax_number, $settings->income_prefix, (int) $settings->number_padding, $settings->default_tax_percent, $settings->show_signature, $settings->bill_title]);

        // Edited later from the same form.
        $this->get(route('offices.edit', $office))->assertOk()->assertSee('value="RS-"', false);
        $this->put(route('offices.update', $office), ['name' => 'Ram Store', 'status' => 1, 'modules' => array_keys(Office::MODULES), 'currency' => 'Rs.', 'number_padding' => 4, 'income_prefix' => 'S-'])->assertSessionHasNoErrors();
        InvoiceSetting::forget();
        $this->assertSame('S-', Office::within($office, fn () => InvoiceSetting::current())->income_prefix);

        // The office admin sees them, locked, and cannot save them.
        $admin = $office->users()->firstOrFail();
        $this->flushSession();
        $this->actingAs($admin)->get(route('accounts.settings.edit'))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('accounts.settings.edit').'"', false)->assertSee(route('accounts.taxes.index'));
        $this->put(route('accounts.settings.update'), ['tab' => 'invoice', 'number_padding' => 3, 'income_prefix' => 'X-'])->assertForbidden();

        // So is the members' ID card design.
        $this->get(route('accounts.members.index'))->assertOk()->assertDontSee('id="superAdmin"', false);
        $this->post(route('accounts.members.card'), ['settings' => '{}'])->assertForbidden();
    }
}
