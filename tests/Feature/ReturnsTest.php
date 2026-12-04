<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\ProductReturn;
use App\Models\StockProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Purchase & sales returns as the Nepal Connect reference has them: the
 * "checked" tick before issuing, the decision / agreement link with its
 * note, drafts that move nothing, and issued bills only as the source.
 */
class ReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Kirana Pasal']);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
    }

    /** A product bought from a supplier: [product, the purchase bill]. */
    protected function bought($qty = 10)
    {
        $this->post(route('accounts.products.store'), [
            'name' => 'Rice', 'sku' => 'RICE-1', 'category' => 'Groceries', 'unit' => 'kg', 'cost' => 50, 'price' => 60, 'opening' => 0, 'min_stock' => 0,
        ])->assertSessionHasNoErrors();
        $product = StockProduct::where('name', 'Rice')->firstOrFail();
        $buy = AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'expense'))->firstOrFail();
        $supplier = Party::create(['type' => 'supplier', 'name' => 'G3 Supplier', 'status' => 1]);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'expense', 'kind' => 'purchase', 'date' => today()->toDateString(), 'party_id' => $supplier->id,
            'lines' => [['account_item_id' => $buy->id, 'description' => '', 'quantity' => $qty, 'rate' => 50]],
        ])->assertSessionHasNoErrors();

        return [$product, Invoice::where('kind', 'purchase')->latest('id')->firstOrFail()];
    }

    protected function payload(Invoice $bill, array $extra = [])
    {
        return $extra + [
            'type' => 'purchase', 'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'lines' => [$bill->lines()->first()->id => 2],
            'reason' => 'Damaged bags', 'handling' => 'balance', 'condition' => 'saleable', 'checked' => 1,
        ];
    }

    public function test_a_return_is_issued_only_after_the_check_is_ticked(): void
    {
        [$product, $bill] = $this->bought();

        $this->post(route('accounts.returns.store'), $this->payload($bill, ['checked' => null]))->assertSessionHasErrors('checked');
        $this->assertSame(0, ProductReturn::count());
        $this->assertSame(10.0, $product->fresh()->quantity);

        $this->post(route('accounts.returns.store'), $this->payload($bill))->assertSessionHasNoErrors();
        $this->assertSame('PRN-0001', ProductReturn::value('number'));
        $this->assertSame(8.0, $product->fresh()->quantity);
    }

    public function test_a_return_keeps_its_decision_agreement_and_reference_note(): void
    {
        [, $bill] = $this->bought();
        [$minute, $agreement] = Office::within($this->office, fn () => [
            Minute::create(['number' => '5', 'date' => today(), 'title' => 'Return damaged rice', 'summary' => 'Send back the torn bags']),
            OfficeRecord::create(['module' => 'agreements', 'date' => today(), 'title' => 'Supply agreement', 'reference' => 'AG-12', 'party' => 'G3 Supplier']),
        ]);

        // Not another office's or a non-agreement record.
        $letter = Office::within($this->office, fn () => OfficeRecord::create(['module' => 'letters', 'date' => today(), 'title' => 'A letter']));
        $this->post(route('accounts.returns.store'), $this->payload($bill, ['agreement_id' => $letter->id]))->assertSessionHasErrors('agreement_id');

        $this->post(route('accounts.returns.store'), $this->payload($bill, [
            'minute_id' => $minute->id, 'agreement_id' => $agreement->id, 'reference_note' => 'Clause 3 of AG-12',
        ]))->assertSessionHasNoErrors();

        $return = ProductReturn::firstOrFail();
        $this->assertSame([$minute->id, $agreement->id, 'Clause 3 of AG-12'], [$return->minute_id, $return->agreement_id, $return->reference_note]);
        $this->get(route('accounts.returns.index'))->assertOk()
            ->assertSee('Return damaged rice')->assertSee('AG-12')->assertSee('Supply agreement')->assertSee('Clause 3 of AG-12');
    }

    public function test_a_return_draft_moves_nothing_and_goes_when_the_return_is_issued(): void
    {
        [$product, $bill] = $this->bought();
        $line = $bill->lines()->first();

        $this->post(route('accounts.office-drafts.store'), [
            'draft_module' => 'returns', 'type' => 'purchase', 'invoice_id' => $bill->id, 'date' => today()->toDateString(),
            'lines' => [$line->id => 3], 'lines_json' => json_encode([$line->id => '3']), 'reason' => 'Wet bags',
        ])->assertRedirect(route('accounts.returns.index'));

        $draft = OfficeDraft::firstOrFail();
        $this->assertSame('returns', $draft->module);
        $this->assertSame('Wet bags', $draft->data['reason']);
        $this->assertSame(0, ProductReturn::count());
        $this->assertSame(10.0, $product->fresh()->quantity);
        $this->get(route('accounts.returns.index'))->assertOk()->assertSee('Wet bags');

        $this->post(route('accounts.returns.store'), $this->payload($bill, ['lines' => [$line->id => 3], 'reason' => 'Wet bags', 'draft_id' => $draft->id]))->assertSessionHasNoErrors();
        $this->assertSame(0, OfficeDraft::count());
        $this->assertSame(7.0, $product->fresh()->quantity);
    }

    public function test_only_an_issued_bill_can_be_returned_against(): void
    {
        [$product, $bill] = $this->bought();
        // Saved but not issued yet ("जारी गर्न बाँकी"): not a source bill.
        \Illuminate\Support\Facades\DB::table('invoices')->where('id', $bill->id)->update(['stage' => Invoice::SAVED]);

        $this->post(route('accounts.returns.store'), $this->payload($bill))->assertSessionHasErrors('invoice_id');
        $this->assertSame(0, ProductReturn::count());
        $this->get(route('accounts.returns.index'))->assertOk()->assertDontSee('"id":'.$bill->id.',"number"', false);
    }

    public function test_the_page_offers_bill_lines_with_item_code_and_previous_returns(): void
    {
        [, $bill] = $this->bought();
        $this->post(route('accounts.returns.store'), $this->payload($bill))->assertSessionHasNoErrors();

        $this->get(route('accounts.returns.index'))->assertOk()
            ->assertSee('"code":"RICE-1"', false)->assertSee('"returns":1', false)->assertSee('"left":8', false);
    }
}
