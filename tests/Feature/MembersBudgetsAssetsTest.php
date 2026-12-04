<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Member;
use App\Models\MemberCard;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use App\Support\Accounts\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Members & ID cards, the annual budget and assets & supplies (Nepal Connect design). */
class MembersBudgetsAssetsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        Storage::fake('public');

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Community Forest', 'status' => 1, 'modules' => ['income', 'expense', 'payees', 'minutes', 'members', 'budgets', 'assets', 'plans', 'agreements', 'registers']]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    public function test_the_three_pages_open_in_the_design_and_show_in_the_menu(): void
    {
        $this->get(route('accounts.members.index'))->assertOk()->assertSee('id="memForm"', false)->assertSee('admin/css/members.css', false);
        $this->get(route('accounts.budgets.index'))->assertOk()->assertSee('id="saveForm"', false)->assertSee('nc-planning-subtabs', false);
        $this->get(route('accounts.assets.index'))->assertOk()->assertSee('id="entryForm"', false);
        $this->get(route('accounts.plans.index'))->assertOk()->assertSee(route('accounts.budgets.index'), false);
        $this->get(route('dashboard'))->assertOk()
            ->assertSee(route('accounts.members.index'), false)->assertSee(route('accounts.budgets.index'), false)->assertSee(route('accounts.assets.index'), false);
    }

    public function test_the_pages_need_their_module(): void
    {
        $this->office->update(['modules' => ['income', 'expense']]);
        $this->get(route('accounts.members.index'))->assertNotFound();
        $this->get(route('accounts.budgets.index'))->assertNotFound();
        $this->get(route('accounts.assets.index'))->assertNotFound();
    }

    // ------------------------------------------------------------------ members

    public function test_members_register_with_a_photo_and_unique_number(): void
    {
        $png = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('p.png', 30, 40)->get());
        $today = today()->toDateString();
        $decision = \App\Models\Minute::create(['number' => 'M7', 'date' => today(), 'title' => 'Admit members']);
        // A new registration is dated today.
        $this->post(route('accounts.members.store'), ['name' => 'Sita Thapa', 'membership_no' => 'M-001', 'joined_on' => '2026-07-17', 'status' => 'active'])
            ->assertSessionHasErrors('joined_on');
        $this->post(route('accounts.members.store'), [
            'name' => 'Sita Thapa', 'membership_no' => 'M-001', 'joined_on' => $today, 'phone' => '9811111111',
            'valid_until' => today()->addYear()->toDateString(), 'status' => 'active', 'photo' => $png, 'extra' => ['custom_ward' => '5'],
            'minute_id' => $decision->id, 'ref_note' => 'Letter 4',
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounts.members.index'));
        $this->assertSame([$decision->id, 'Letter 4'], [Member::first()->minute_id, Member::first()->ref_note]);

        $member = Member::first();
        $this->assertSame('M-001', $member->membership_no);
        $this->assertSame(['custom_ward' => '5'], $member->extra);
        Storage::disk('public')->assertExists($member->photo);

        // The number is the office's own: no two members share it.
        $this->post(route('accounts.members.store'), ['name' => 'Ram', 'membership_no' => 'M-001', 'joined_on' => $today, 'status' => 'active'])
            ->assertSessionHasErrors('membership_no');
        // A photo that is not a picture is refused.
        $this->post(route('accounts.members.store'), ['name' => 'Ram', 'membership_no' => 'M-002', 'joined_on' => $today, 'status' => 'active', 'photo' => 'data:image/png;base64,aGVsbG8='])
            ->assertSessionHasErrors('photo');

        $this->put(route('accounts.members.update', $member), ['name' => 'Sita Thapa', 'membership_no' => 'M-001', 'joined_on' => '2026-07-17', 'status' => 'inactive', 'remove_photo' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('inactive', $member->fresh()->status);
        $this->assertNull($member->fresh()->photo);
        $this->get(route('accounts.members.index'))->assertSee('Sita Thapa');
    }

    public function test_the_id_card_design_is_kept_per_office(): void
    {
        $this->post(route('accounts.members.card'), [
            'settings' => json_encode(['organization' => 'Hariyali CFUG', 'photoY' => 25, 'shape' => 'round', 'bogus' => 'x',
                'fields' => [['key' => 'membershipNo', 'label' => 'नं.'], ['key' => 'custom_ward', 'label' => 'वडा'], ['key' => '../evil', 'label' => 'x']]]),
            'signature' => UploadedFile::fake()->image('sign.png', 120, 40),
        ])->assertSessionHasNoErrors();

        $card = MemberCard::current();
        $design = $card->design();
        $this->assertSame('Hariyali CFUG', $design['organization']);
        $this->assertEquals(25, $design['photoY']);
        $this->assertArrayNotHasKey('bogus', $card->settings);
        $this->assertSame(['membershipNo', 'custom_ward'], array_column($design['fields'], 'key'));
        Storage::disk('public')->assertExists($card->signature);
    }

    // ------------------------------------------------------------------ budgets

    protected function budget(array $over = [])
    {
        return array_replace([
            'fiscal_year' => '2083/84', 'title' => 'वार्षिक बजेट', 'opening' => 10000,
            'incomes' => [['name' => 'Timber sales', 'amount' => 90000]],
            'sectors' => [['name' => 'Conservation', 'amount' => 60000], ['name' => 'Community', 'amount' => 40000]],
            'programs' => [['name' => 'Plantation', 'amount' => 50000, 'sector' => 0], ['name' => 'Trail repair', 'amount' => 40000, 'sector' => 1]],
        ], $over);
    }

    public function test_a_budget_fits_its_income_and_is_locked_once_approved(): void
    {
        // Sectors may not take more than the income; programs not more than their sector.
        $this->post(route('accounts.budgets.store'), $this->budget(['sectors' => [['name' => 'Conservation', 'amount' => 150000]]]))->assertSessionHasErrors('budget');
        $this->post(route('accounts.budgets.store'), $this->budget(['programs' => [['name' => 'Plantation', 'amount' => 70000, 'sector' => 0]]]))->assertSessionHasErrors('budget');
        // Unfinished, it can still be kept as a draft.
        $this->post(route('accounts.budgets.store'), $this->budget(['fiscal_year' => '', 'draft' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('incomplete', Budget::first()->status);

        $this->post(route('accounts.budgets.store'), $this->budget())->assertSessionHasNoErrors();
        $budget = Budget::where('fiscal_year', '2083/84')->first();
        $this->assertSame('draft', $budget->status);
        $this->assertEquals(100000, $budget->available);
        // One budget a fiscal year.
        $this->post(route('accounts.budgets.store'), $this->budget())->assertSessionHasErrors('budget');

        // Approval needs the decision and the signed copy.
        $this->post(route('accounts.budgets.approve', $budget), ['decision_no' => '12', 'decision_date' => '2026-07-20'])->assertSessionHasErrors('signed');
        $this->post(route('accounts.budgets.approve', $budget), ['decision_no' => '12', 'decision_date' => '2026-07-20', 'signed' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $budget->refresh();
        $this->assertSame('approved', $budget->status);
        Storage::disk('public')->assertExists($budget->signed_file);

        $this->post(route('accounts.budgets.store'), $this->budget(['id' => $budget->id, 'title' => 'Changed']))->assertSessionHasErrors('budget');
        $this->delete(route('accounts.budgets.destroy', $budget));
        $this->assertNotNull($budget->fresh());
        $this->get(route('accounts.budgets.print', $budget))->assertOk()->assertSee('Plantation');

        // Its programs can be picked on the work plan.
        $this->assertArrayHasKey($budget->id.':0', Budget::programOptions());
        $this->post(route('accounts.office-records.store', 'plans'), ['title' => 'Plant 500 saplings', 'start_date' => '2026-08-01', 'budget_program' => $budget->id.':0'])->assertSessionHasNoErrors();
        $this->post(route('accounts.office-records.store', 'plans'), ['title' => 'Bad', 'start_date' => '2026-08-01', 'budget_program' => '999:9'])->assertSessionHasErrors('budget_program');
    }

    // ------------------------------------------------------------------ assets

    protected function balance(Ledger $ledger, $key)
    {
        return $ledger->balances()[$ledger->id($key)]['closing'];
    }

    public function test_a_fixed_asset_is_bought_paid_depreciated_and_sold_through_the_books(): void
    {
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Computer House', 'status' => 1]);
        $this->post(route('accounts.assets.store'), ['name' => 'Laptop', 'date' => '2026-08-01', 'kind' => 'asset', 'cost' => 80000, 'quantity' => 1, 'unit' => 'pcs'])
            ->assertSessionHasNoErrors();
        $asset = Asset::first();
        $this->assertSame('AST-0001', $asset->code);
        $act = fn ($action, $data) => $this->post(route('accounts.assets.act', [$asset, $action]), $data);

        // Registered only: nothing in the books, nothing to depreciate.
        $act('depreciate', ['period' => '2026-08', 'amount' => 1000, 'date' => '2026-08-31', 'description' => 'Aug'])->assertSessionHasErrors('action');

        $act('acquire', ['basis' => 'purchase', 'party_id' => $supplier->id, 'date' => '2026-08-01', 'description' => 'Bought for office'])->assertSessionHasNoErrors();
        $invoice = Invoice::ofType('expense')->where('kind', 'asset')->first();
        $this->assertEquals(80000, $invoice->total);
        $this->assertSame('in-use', $asset->fresh()->status);
        $act('acquire', ['basis' => 'purchase', 'date' => '2026-08-01', 'description' => 'Twice'])->assertSessionHasErrors('action');

        $ledger = new Ledger;
        $this->assertEquals(80000, $this->balance($ledger, 'fixed_assets'));
        $this->assertEquals(-80000, $this->balance($ledger, 'payable'));
        // Bought, not spent: no expense.
        $this->assertEquals(0, $this->balance($ledger, 'expense'));

        $act('pay', ['amount' => 90000, 'method' => 'cash', 'date' => '2026-08-02', 'description' => 'Paid'])->assertSessionHasErrors('action');
        $act('pay', ['amount' => 80000, 'method' => 'bank', 'date' => '2026-08-02', 'description' => 'Paid'])->assertSessionHasNoErrors();
        $this->assertEquals(80000, $invoice->fresh()->paid);

        $act('depreciate', ['period' => '2026-08', 'amount' => 2000, 'date' => '2026-08-31', 'description' => 'Aug'])->assertSessionHasNoErrors();
        $act('depreciate', ['period' => '2026-08', 'amount' => 2000, 'date' => '2026-08-31', 'description' => 'Again'])->assertSessionHasErrors('action');
        $act('depreciate', ['period' => '2026-09', 'amount' => 999999, 'date' => '2026-09-30', 'description' => 'Too much'])->assertSessionHasErrors('action');
        $this->assertEquals(78000, Asset::first()->load('events')->bookValue());

        // Sold for 75,000: book value 78,000, so a loss of 3,000.
        $act('dispose', ['amount' => 75000, 'method' => 'cash', 'date' => '2026-10-01', 'description' => 'Sold'])->assertSessionHasNoErrors();
        $this->assertSame('disposed', $asset->fresh()->status);
        $ledger = new Ledger;
        $this->assertEquals(0, $this->balance($ledger, 'fixed_assets'));
        $this->assertEquals(0, $this->balance($ledger, 'depreciation_acc'));
        $this->assertEquals(3000, $this->balance($ledger, 'disposal'));
        $this->assertEquals(-5000, $this->balance($ledger, 'cash') + $this->balance($ledger, 'bank'));

        // Depreciation can't be taken back while it is sold; the sale can.
        $events = Asset::first()->load('events')->events;
        $act('reverse', ['event_id' => $events->firstWhere('action', 'depreciate')->id, 'date' => '2026-10-02', 'description' => 'Wrong'])->assertSessionHasErrors('action');
        $act('reverse', ['event_id' => $events->firstWhere('action', 'dispose')->id, 'date' => '2026-10-02', 'description' => 'Sale cancelled'])->assertSessionHasNoErrors();
        $this->assertSame('in-use', $asset->fresh()->status);
        $this->assertEquals(80000, $this->balance(new Ledger, 'fixed_assets'));

        // With postings standing, it can't be deleted.
        $this->delete(route('accounts.assets.destroy', $asset));
        $this->assertNotNull($asset->fresh());
        $this->get(route('accounts.assets.index'))->assertOk()->assertSee('Laptop');
    }

    public function test_supplies_are_brought_in_as_opening_and_issued_for_use(): void
    {
        $this->post(route('accounts.assets.store'), ['name' => 'A4 paper', 'date' => '2026-08-01', 'kind' => 'supply', 'cost' => 5000, 'quantity' => 10, 'unit' => 'ream'])->assertSessionHasNoErrors();
        $asset = Asset::first();
        $act = fn ($action, $data) => $this->post(route('accounts.assets.act', [$asset, $action]), $data);

        $act('acquire', ['basis' => 'opening', 'date' => '2026-08-01', 'description' => 'In the store already'])->assertSessionHasNoErrors();
        $act('issue', ['quantity' => 4, 'date' => '2026-08-05', 'description' => 'To the office'])->assertSessionHasNoErrors();
        $act('issue', ['quantity' => 7, 'date' => '2026-08-06', 'description' => 'Too many'])->assertSessionHasErrors('action');
        $act('depreciate', ['period' => '2026-08', 'amount' => 10, 'date' => '2026-08-31', 'description' => 'No'])->assertSessionHasErrors('action');

        $ledger = new Ledger;
        $this->assertEquals(3000, $this->balance($ledger, 'supplies'));
        $this->assertEquals(2000, $this->balance($ledger, 'supplies_used'));
        $this->assertEquals(-5000, $this->balance($ledger, 'opening'));

        // Cancelling the opening needs the issue cancelled first.
        $events = $asset->load('events')->events;
        $act('reverse', ['event_id' => $events->firstWhere('action', 'acquire')->id, 'date' => '2026-08-07', 'description' => 'Wrong'])->assertSessionHasErrors('action');
        $act('reverse', ['event_id' => $events->firstWhere('action', 'issue')->id, 'date' => '2026-08-07', 'description' => 'Wrong'])->assertSessionHasNoErrors();
        $act('reverse', ['event_id' => $events->firstWhere('action', 'acquire')->id, 'date' => '2026-08-07', 'description' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->balance(new Ledger, 'supplies'));
        $this->assertSame('active', $asset->fresh()->status);

        $this->delete(route('accounts.assets.destroy', $asset))->assertRedirect();
        $this->assertNull(Asset::find($asset->id));
    }

    public function test_the_old_register_keeps_irregularities_once_assets_have_their_page(): void
    {
        $this->get(route('accounts.registers.index'))->assertOk()->assertSee(route('accounts.assets.index'), false);
        $this->post(route('accounts.registers.store'), ['kind' => 'asset', 'date' => '2026-08-01', 'title' => 'Chair', 'amount' => 100])->assertSessionHasErrors('kind');
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'date' => '2026-08-01', 'title' => 'Unreceipted', 'amount' => 100])->assertSessionHasNoErrors();
    }
}
