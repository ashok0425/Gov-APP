<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\PosHold;
use App\Models\StockProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The POS counter as the reference page has it: decision and agreement
 * links (kept by held orders too), the sales records under the counter,
 * the photo banner the super admin sets, item codes and related tabs.
 */
class PosCounterTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $root;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $this->root = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Kirana Pasal']);
        $this->actingAs($this->root)->withSession(['office_id' => $this->office->id]);
    }

    /** The sales item of a stocked product. */
    protected function sellable($name = 'Rice 5kg', $cost = 500, $price = 600, $opening = 20)
    {
        $this->post(route('accounts.products.store'), [
            'name' => $name, 'sku' => 'RIC-1', 'category' => 'Groceries', 'unit' => 'bag',
            'cost' => $cost, 'price' => $price, 'opening' => $opening, 'min_stock' => 1,
        ])->assertSessionHasNoErrors();
        $product = StockProduct::where('name', $name)->firstOrFail();

        return AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail();
    }

    public function test_a_sale_and_a_held_order_keep_the_linked_decision_agreement_and_note(): void
    {
        $sell = $this->sellable();
        $minute = Minute::create(['number' => 'MIN-7', 'date' => today(), 'title' => 'Sell old stock']);
        $agreement = OfficeRecord::create(['module' => 'agreements', 'title' => 'Supply deal', 'reference' => 'AG-12', 'date' => today(), 'party' => 'Hari Traders']);
        $letter = OfficeRecord::create(['module' => 'letters', 'title' => 'A letter', 'date' => today(), 'kind' => 'incoming', 'party' => 'Ward']);
        $elsewhere = Office::within(Office::create(['name' => 'Other']), fn () => OfficeRecord::create(['module' => 'agreements', 'title' => 'Not ours', 'date' => today()]));

        // The picker lists this office's agreements, with the hint of the reference page.
        $this->get(route('accounts.pos.index'))->assertOk()
            ->assertSee('id="refAgreementPicker"', false)->assertSee('"title":"Supply deal"', false)
            ->assertDontSee('Not ours')->assertSee('id="refHint"', false);

        // Only an agreement of this office can be linked.
        $line = ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cash', 'tendered' => 600];
        $this->postJson(route('accounts.pos.store'), $line + ['agreement_id' => $letter->id])->assertJsonValidationErrors('agreement_id');
        $this->postJson(route('accounts.pos.store'), $line + ['agreement_id' => $elsewhere->id])->assertJsonValidationErrors('agreement_id');

        $this->postJson(route('accounts.pos.store'), $line + ['minute_id' => $minute->id, 'agreement_id' => $agreement->id, 'reference_note' => 'Clause 3'])
            ->assertOk()->assertJsonPath('bill.agreement', 'AG-12 · Supply deal')->assertJsonPath('bill.referenceNote', 'Clause 3')
            ->assertJsonPath('bill.decision', 'MIN-7 Sell old stock')->assertJsonPath('bill.items.0.code', 'RIC-1');
        $sale = Invoice::where('source', 'pos')->firstOrFail();
        $this->assertSame([$minute->id, $agreement->id], [$sale->minute_id, $sale->pos['agreement_id']]);

        // A held order keeps them and gives them back.
        $this->postJson(route('accounts.pos.holds.store'), ['cart' => [['item' => $sell->id, 'qty' => 2]], 'agreement_id' => $letter->id])
            ->assertJsonValidationErrors('agreement_id');
        $hold = $this->postJson(route('accounts.pos.holds.store'), [
            'cart' => [['item' => $sell->id, 'qty' => 2]], 'minute_id' => $minute->id, 'agreement_id' => $agreement->id, 'reference_note' => 'Hold for Hari',
        ])->assertCreated()->assertJsonPath('hold.agreement_id', $agreement->id)->json('hold');
        $this->assertSame([$minute->id, $agreement->id, 'Hold for Hari'], [$hold['minute_id'], $hold['agreement_id'], $hold['reference_note']]);
        $this->assertSame('Hold for Hari', PosHold::firstOrFail()->reference_note);
        $this->get(route('accounts.pos.index'))->assertOk()->assertSee('"reference_note":"Hold for Hari"', false);
    }

    public function test_the_counter_page_has_the_sales_records_banner_codes_and_related_tabs(): void
    {
        $sell = $this->sellable();
        $service = AccountItem::create(['account_category_id' => $sell->account_category_id, 'name' => 'Delivery', 'rate' => 50, 'status' => 1]);
        $this->postJson(route('accounts.pos.store'), ['lines' => [['item' => $sell->id, 'qty' => 1]], 'method' => 'cash', 'tendered' => 600])->assertOk();

        $page = $this->get(route('accounts.pos.index'))->assertOk();
        // Both archives fold open under the counter; the sales one already holds the bill.
        $page->assertSee('data-fold="heldPanel"', false)->assertSee('data-fold="recentPanel"', false)
            ->assertSee('"number":"'.Invoice::firstOrFail()->number.'"', false)
            // Barcode wording and chip.
            ->assertSee('बारकोड + Enter', false)->assertSee('सामान खोज्नुहोस् वा बारकोड स्क्यान गर्नुहोस्', false)
            // A product without a stock link shows no "#id" code.
            ->assertSee('"id":'.$service->id.',"name":"Delivery","code":""', false)
            // No photos yet: the maroon design.
            ->assertSee('pos-photo-banner is-fallback', false)->assertDontSee('id="ncPosPhotoSlider"', false)
            // Related tabs to the parts the office uses.
            ->assertSee('id="posRelated"', false)->assertSee(route('accounts.bills.sales'), false)
            ->assertSee(route('accounts.products.index'), false)->assertSee(route('accounts.stock.index'), false)
            ->assertSee(route('accounts.parties.index', ['type' => 'customer']), false);

        // The deep link to the records still works.
        $this->get(route('accounts.pos.sales'))->assertOk()->assertSee('id="recentPanel"', false)->assertDontSee('id="posBanner"', false);
    }

    public function test_only_the_super_admin_sets_the_banner_photos_on_the_client_form(): void
    {
        Storage::fake('public');
        $form = ['name' => 'Kirana Pasal', 'status' => 1, 'modules' => array_keys(Office::MODULES)];

        $this->get(route('offices.edit', $this->office))->assertOk()->assertSee('name="pos_banners[0]"', false)->assertSee('name="pos_banners[2]"', false);

        // Not an image: refused.
        $this->put(route('offices.update', $this->office), $form + ['pos_banners' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('pos_banners.0');

        $this->put(route('offices.update', $this->office), $form + ['pos_banners' => [
            UploadedFile::fake()->image('one.jpg', 900, 400), 1 => UploadedFile::fake()->image('two.jpg', 900, 400),
        ]])->assertSessionHasNoErrors();
        $banners = $this->office->fresh()->pos_banners;
        $this->assertCount(2, $banners);
        Storage::disk('public')->assertExists($banners);

        $this->get(route('accounts.pos.index'))->assertOk()->assertSee('id="ncPosPhotoSlider"', false)
            ->assertSee('id="ncPosPhotoDots"', false)->assertDontSee('is-fallback', false);

        // Removing one leaves the other; the file goes too.
        $this->put(route('offices.update', $this->office), $form + ['remove_pos_banners' => [0]])->assertSessionHasNoErrors();
        $this->assertSame([$banners[1]], $this->office->fresh()->pos_banners);
        Storage::disk('public')->assertMissing($banners[0]);

        // The office's own login cannot reach the client form.
        $staff = User::create(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('secret'), 'role' => 2, 'status' => 1]);
        $staff->office_id = $this->office->id;
        $staff->is_office_admin = true;
        $staff->save();
        $this->flushSession();
        $this->actingAs($staff)->put(route('offices.update', $this->office), $form + ['remove_pos_banners' => [0]])->assertForbidden();
        $this->assertSame([$banners[1]], $this->office->fresh()->pos_banners);
    }
}
