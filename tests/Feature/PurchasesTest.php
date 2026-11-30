<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Money out is an expense or a purchase: two lists, two forms, one side of
 * the books. Parties and items can be added from the form without leaving it.
 */
class PurchasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $office = Office::create(['name' => 'Forest Group']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
    }

    protected function entry($kind, $description, $amount)
    {
        return $this->post(route('accounts.invoices.store'), [
            'type' => 'expense',
            'kind' => $kind,
            'date' => today()->toDateString(),
            'lines' => [['description' => $description, 'quantity' => 1, 'rate' => $amount]],
        ])->assertSessionHasNoErrors();
    }

    public function test_expenses_and_purchases_are_kept_apart(): void
    {
        $this->entry('expense', 'Electricity', 500);
        $this->entry('purchase', 'Seedlings', 1200);

        $this->assertSame(['expense', 'purchase'], Invoice::orderBy('id')->pluck('kind')->all());

        $this->get(route('accounts.invoices.index', ['type' => 'expense', 'kind' => 'purchase']))
            ->assertOk()->assertSee('Purchases')->assertSee('1,200.00')->assertDontSee('500.00');
        $this->get(route('accounts.invoices.index', ['type' => 'expense', 'kind' => 'expense']))
            ->assertOk()->assertSee('500.00')->assertDontSee('1,200.00');

        // Without a kind, both — as money out, the books see them together.
        $this->get(route('accounts.invoices.index', ['type' => 'expense']))
            ->assertOk()->assertSee('500.00')->assertSee('1,200.00');
    }

    public function test_money_out_made_elsewhere_is_an_expense_and_income_has_no_kind(): void
    {
        $bill = Invoice::record('expense', [], [['Wages', 1, 800]]);
        $sale = Invoice::record('income', [], [['Timber', 1, 900]]);

        $this->assertSame('expense', $bill->fresh()->kind);
        $this->assertNull($sale->fresh()->kind);
    }

    public function test_the_forms_are_simple_and_add_parties_in_a_popup(): void
    {
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']))
            ->assertOk()
            ->assertSee('New Purchase')
            ->assertSee('name="kind" value="purchase"', false)
            ->assertSee('id="moreOptions"', false)
            ->assertSee('data-party-modal="supplier"', false)
            ->assertSee('id="partyModal"', false)
            ->assertSee('Also sell this item');

        // An expense line is just an amount.
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense']))
            ->assertOk()->assertSee('New Expense')->assertSee('acc-lines-amount', false);
    }

    public function test_a_party_added_from_the_popup_comes_back_as_json(): void
    {
        $this->postJson(route('accounts.parties.store'), ['type' => 'supplier', 'name' => 'Sita Traders', 'phone' => '9811111111', 'status' => '1'])
            ->assertCreated()
            ->assertJson(['name' => 'Sita Traders', 'type' => 'supplier', 'label' => 'Sita Traders (SUP-0001) - 9811111111']);

        $this->assertTrue(Party::where('name', 'Sita Traders')->firstOrFail()->status);

        $this->postJson(route('accounts.parties.store'), ['type' => 'supplier', 'name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_a_purchase_item_can_also_be_sold(): void
    {
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'new_category' => 'Seedlings', 'name' => 'Sal sapling',
            'rate' => 20, 'unit' => 'pcs', 'also_sell' => '1', 'sell_rate' => 35,
        ])->assertCreated()->assertJson(['sold' => true]);

        $sold = AccountItem::whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail();
        $this->assertSame(['Sal sapling', 35.0, 'pcs', 'Seedlings'], [$sold->name, $sold->rate, $sold->unit, $sold->category->name]);

        // It is offered on the income form.
        $this->get(route('accounts.invoices.create', ['type' => 'income']))->assertOk()->assertSee('Sal sapling');

        // Unticked, nothing is added under Income.
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'account_category_id' => AccountCategory::where('type', 'expense')->value('id'), 'name' => 'Fertiliser',
        ])->assertCreated()->assertJson(['sold' => false]);
        $this->assertSame(1, AccountItem::whereHas('category', fn ($q) => $q->where('type', 'income'))->count());
    }
}
