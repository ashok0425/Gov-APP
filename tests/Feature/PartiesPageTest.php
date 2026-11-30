<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\PartyCorrection;
use App\Models\User;
use App\Support\Accounts\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Customer and supplier management in the Nepal Connect design. */
class PartiesPageTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Shop']);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function add(array $data = [])
    {
        return $this->post(route('accounts.parties.store'), $data + ['type' => 'customer', 'from' => 'list', 'name' => 'Sita Thapa', 'phone' => '9811111111', 'status' => 1]);
    }

    public function test_customers_get_an_id_and_an_opening_balance_once(): void
    {
        $this->get(route('accounts.parties.index', ['type' => 'customer']))->assertOk()->assertSee('id="editor"', false)->assertSee('Customer management');

        $this->add(['opening_balance' => 500, 'opening_direction' => 'due', 'opening_date' => '2026-07-17'])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounts.parties.index', ['type' => 'customer']));
        $sita = Party::firstOrFail();
        $this->assertSame('CUS-0001', $sita->code);
        $this->assertSame(500.0, $sita->opening_balance);
        $this->assertSame(500.0, $sita->balance);

        // An advance is a negative opening balance; the opening date is required with it.
        $this->add(['name' => 'Ram', 'phone' => '9822222222', 'opening_balance' => 300, 'opening_direction' => 'advance'])->assertSessionHasErrors('opening_date');
        $this->add(['name' => 'Ram', 'phone' => '9822222222', 'opening_balance' => 300, 'opening_direction' => 'advance', 'opening_date' => '2026-07-17'])->assertSessionHasNoErrors();
        $this->assertSame(-300.0, Party::where('name', 'Ram')->first()->opening_balance);

        // The same name and phone is the same customer; an ID is never shared.
        $this->add()->assertSessionHasErrors('name');
        $this->add(['name' => 'Gita', 'phone' => '', 'code' => 'cus-0001'])->assertSessionHasErrors('code');

        // Editing keeps the ID and the opening balance; a customer in use can't be deleted.
        $this->put(route('accounts.parties.update', $sita), ['type' => 'customer', 'from' => 'list', 'name' => 'Sita Thapa', 'phone' => '9811111111', 'code' => 'X', 'opening_balance' => 9999, 'address' => 'Dhulikhel', 'status' => 1])
            ->assertSessionHasNoErrors();
        $sita->refresh();
        $this->assertSame(['CUS-0001', 500.0, 'Dhulikhel'], [$sita->code, $sita->opening_balance, $sita->address]);
        $this->delete(route('accounts.parties.destroy', $sita));
        $this->assertNotNull($sita->fresh());

        // A spelling correction of a customer in use needs its reason.
        $this->put(route('accounts.parties.update', $sita), ['type' => 'customer', 'from' => 'list', 'name' => 'Sita Thapaa', 'phone' => '9811111111', 'status' => 1])->assertSessionHasErrors('correction_reason');
        $this->put(route('accounts.parties.update', $sita), ['type' => 'customer', 'from' => 'list', 'name' => 'Seeta Thapa', 'phone' => '9811111111', 'status' => 1, 'correction_reason' => 'Spelling'])->assertSessionHasNoErrors();
        $this->assertSame('Seeta Thapa', $sita->fresh()->name);
        $this->get(route('accounts.parties.index', ['type' => 'customer']))->assertSee('Seeta Thapa')->assertSee('Sita Thapa');
    }

    public function test_staff_corrections_to_a_supplier_in_use_wait_for_approval(): void
    {
        foreach (Permissions::names() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->add(['type' => 'supplier', 'name' => 'ABC Suppliers', 'phone' => '9833333333'])->assertSessionHasNoErrors();
        $abc = Party::firstOrFail();
        $this->assertSame('SUP-0001', $abc->code);
        Office::within($this->office, fn () => Invoice::record('expense', ['party_id' => $abc->id, 'kind' => 'purchase'], [['Rice', 1, 100]]));

        $clerk = new User;
        $clerk->forceFill(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111112', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1, 'office_id' => $this->office->id])->save();
        $clerk->givePermissionTo(['payees:view', 'payees:edit', 'expense:view']);
        $this->flushSession();
        $this->actingAs($clerk);

        $change = ['type' => 'supplier', 'from' => 'list', 'name' => 'ABC Suppliers', 'phone' => '9833333333', 'address' => 'Banepa', 'status' => 1];
        $this->put(route('accounts.parties.update', $abc), $change)->assertSessionHasErrors('request_reason');
        $this->put(route('accounts.parties.update', $abc), $change + ['request_reason' => 'Moved shop'])->assertSessionHasNoErrors();
        $this->assertNull($abc->fresh()->address);
        $correction = PartyCorrection::withoutGlobalScopes()->firstOrFail();
        $this->post(route('accounts.parties.corrections.approve', $correction))->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
        $this->post(route('accounts.parties.corrections.approve', $correction), ['note' => 'OK'])->assertRedirect();
        $this->assertSame('Banepa', $abc->fresh()->address);
        $this->assertSame('approved', $correction->fresh()->status);
        $this->get(route('accounts.parties.index', ['type' => 'supplier']))->assertOk()->assertSee('Moved shop');
    }
}
