<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vouchers in the Nepal Connect design: the simple receipt / payment /
 * transfer form, journal lines that balance, the party and description
 * asked for, decisions and agreements linked, drafts cancelled, reversal by
 * reason, quick-added accounts, and the ledger pages.
 */
class VouchersPageTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
        $this->get(route('accounts.vouchers.index'))->assertOk();
    }

    protected function acc($key)
    {
        return LedgerAccount::where('system', $key)->first();
    }

    public function test_vouchers_balance_suit_their_type_and_are_reversed_not_deleted(): void
    {
        $this->get(route('accounts.vouchers.index'))->assertOk()->assertSee('id="entryForm"', false);
        $cash = $this->acc('cash');
        $income = $this->acc('other_income');
        $expense = $this->acc('expense');
        $party = Party::create(['type' => 'customer', 'name' => 'Ram', 'status' => 1]);
        $date = today()->toDateString();
        $base = ['type' => 'receipt', 'date' => $date, 'party_id' => $party->id, 'narration' => 'Commission'];

        // A receipt must bring money in; lines must balance.
        $this->post(route('accounts.vouchers.store'), $base + ['lines' => [['account' => $expense->id, 'debit' => 100], ['account' => $income->id, 'credit' => 100]]])->assertSessionHasErrors('amount');
        $this->post(route('accounts.vouchers.store'), $base + ['lines' => [['account' => $cash->id, 'debit' => 100], ['account' => $income->id, 'credit' => 90]]])->assertSessionHasErrors('amount');

        // Kept as a draft (unfinished is fine), then saved from it.
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'draft' => 1, 'lines' => [['account' => $cash->id, 'debit' => 500]]])->assertSessionHasNoErrors();
        $draft = Voucher::firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->post(route('accounts.vouchers.store'), $base + ['voucher_id' => $draft->id,
            'lines' => [['account' => $cash->id, 'debit' => 500], ['account' => $income->id, 'credit' => 500]]])->assertSessionHasNoErrors();
        $this->assertSame([1, 'posted'], [Voucher::count(), $draft->fresh()->status]);
        $balance = fn () => (new Ledger)->balances()[$cash->id]['closing'];
        $this->assertSame(500.0, $balance());

        // A posted voucher is not deleted; it is reversed with a reason.
        $this->delete(route('accounts.vouchers.destroy', $draft));
        $this->assertNotNull($draft->fresh());
        $this->post(route('accounts.vouchers.reverse', $draft), ['reason' => 'Booked twice'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $draft->fresh()->status);
        $this->assertSame(0.0, $balance());
        $this->get(route('accounts.vouchers.index'))->assertSee('Booked twice')->assertSee('उल्टो प्रविष्टि');
    }

    public function test_the_simple_form_party_description_numbers_and_links(): void
    {
        $cash = $this->acc('cash');
        $bank = $this->acc('bank');
        $capital = $this->acc('capital');
        $party = Party::create(['type' => 'customer', 'name' => 'Sita', 'status' => 1]);
        $date = today()->toDateString();

        // Receipt and payment name the party; every voucher has its description.
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'money_account' => $cash->id, 'other_account' => $capital->id, 'amount' => 900])
            ->assertSessionHasErrors(['party_id', 'narration']);
        $this->post(route('accounts.vouchers.store'), ['type' => 'contra', 'date' => $date, 'money_account' => $cash->id, 'other_account' => $bank->id, 'amount' => 900])
            ->assertSessionHasErrors('narration')->assertSessionDoesntHaveErrors('party_id');

        // An older voucher keeps its number; new ones run VCHR-00001.
        Voucher::create(['type' => 'receipt', 'number' => 'RV-001', 'status' => 'draft', 'date' => today(), 'amount' => 0]);
        $minute = Minute::create(['number' => 'MIN-1', 'date' => today(), 'title' => 'Owner adds capital']);
        $agreement = OfficeRecord::create(['module' => 'agreements', 'title' => 'Investment deed', 'reference' => 'AG-3', 'date' => today()]);
        $letter = OfficeRecord::create(['module' => 'letters', 'title' => 'A letter', 'date' => today(), 'kind' => 'incoming']);

        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'party_id' => $party->id, 'narration' => 'Capital in',
            'money_account' => $cash->id, 'other_account' => $capital->id, 'amount' => 900, 'minute_id' => $minute->id, 'agreement_id' => $letter->id])
            ->assertSessionHasErrors('agreement_id');
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'party_id' => $party->id, 'narration' => 'Capital in',
            'money_account' => $cash->id, 'other_account' => $capital->id, 'amount' => 900, 'minute_id' => $minute->id, 'agreement_id' => $agreement->id,
            // The form also sends the (blank) journal rows: they do not count.
            'reference_note' => 'Item 3 of the deed', 'lines' => [['account' => '', 'debit' => '', 'credit' => ''], ['account' => '', 'debit' => '', 'credit' => '']]])->assertSessionHasNoErrors();
        $receipt = Voucher::where('narration', 'Capital in')->firstOrFail();
        $this->assertSame(['VCHR-00001', $minute->id, $agreement->id, 'Item 3 of the deed'], [$receipt->number, $receipt->minute_id, $receipt->agreement_id, $receipt->reference_note]);
        $this->assertSame([[$cash->id, 900.0, 0.0], [$capital->id, 0.0, 900.0]], $receipt->entries->map(fn ($e) => [$e->ledger_account_id, $e->debit, $e->credit])->all());

        // Transfer: from cash (credit) into bank (debit), money accounts only.
        $this->post(route('accounts.vouchers.store'), ['type' => 'contra', 'date' => $date, 'narration' => 'To bank', 'money_account' => $cash->id, 'other_account' => $capital->id, 'amount' => 100])
            ->assertSessionHasErrors('amount');
        $this->post(route('accounts.vouchers.store'), ['type' => 'contra', 'date' => $date, 'narration' => 'To bank', 'money_account' => $cash->id, 'other_account' => $bank->id, 'amount' => 100])
            ->assertSessionHasNoErrors();
        $transfer = Voucher::where('type', 'contra')->firstOrFail();
        $this->assertSame('VCHT-00001', $transfer->number);
        $this->assertSame([[$bank->id, 100.0, 0.0], [$cash->id, 0.0, 100.0]], $transfer->entries->map(fn ($e) => [$e->ledger_account_id, $e->debit, $e->credit])->all());
        $this->assertSame('VCHR-00002', Voucher::nextNumber('receipt'));
        $this->assertSame('VCHJ-00001', Voucher::nextNumber('journal'));

        $page = $this->get(route('accounts.vouchers.index'))->assertOk();
        $page->assertSee('RV-001')->assertSee('Investment deed')->assertSee('Owner adds capital')->assertSee('परिवर्तनको इतिहास');
        $this->assertTrue(AuditLog::where('subject_type', 'Voucher')->where('subject_id', $receipt->id)->exists());
        $this->get(route('accounts.vouchers.show', $receipt))->assertOk()->assertSee('VCHR-00001')->assertSee('Item 3 of the deed')->assertSee('AG-3 · Investment deed');
    }

    public function test_a_draft_is_cancelled_not_posted_and_stays_on_the_list(): void
    {
        $cash = $this->acc('cash');
        $capital = $this->acc('capital');
        $this->post(route('accounts.vouchers.store'), ['type' => 'payment', 'draft' => 1, 'money_account' => $cash->id, 'other_account' => $capital->id, 'amount' => 250])->assertSessionHasNoErrors();
        $draft = Voucher::firstOrFail();
        $this->assertSame('VCHP-00001', $draft->number);

        $this->delete(route('accounts.vouchers.destroy', $draft))->assertSessionHasNoErrors();
        $cancelled = Voucher::withTrashed()->find($draft->id);
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull(Voucher::find($draft->id));
        $this->assertSame(0.0, (new Ledger)->balances()[$cash->id]['closing']);
        $this->get(route('accounts.vouchers.index'))->assertSee('"status":"cancelled"', false)->assertSee('VCHP-00001');
    }

    public function test_a_new_account_from_the_form_and_the_ledger_pages(): void
    {
        $this->postJson(route('accounts.ledger.store'), ['name' => 'Bank loan', 'type' => 'liability'])
            ->assertCreated()->assertJson(['name' => 'Bank loan', 'type' => 'liability', 'money' => false, 'code' => '2103']);
        $this->postJson(route('accounts.ledger.store'), ['name' => 'Staff loan', 'type' => 'asset'])->assertCreated()->assertJson(['code' => '1304']);
        $this->postJson(route('accounts.ledger.store'), ['type' => 'asset'])->assertStatus(422);
        // The full form still asks for the rest, and a code once given stays unique.
        $this->post(route('accounts.ledger.store'), ['code' => '2103', 'name' => 'Twin', 'type' => 'asset'])->assertSessionHasErrors('code');

        $loan = LedgerAccount::where('name', 'Bank loan')->firstOrFail();
        $this->withSession(['office_id' => $this->office->id, 'locale' => 'ne']);
        $this->get(route('accounts.ledger.index'))->assertOk()->assertSee('खाता सूची')->assertSee('Bank loan')->assertSee('ट्रायल ब्यालेन्स')->assertSee('सञ्चित ह्रासकट्टी');
        $this->get(route('accounts.ledger.show', $loan))->assertOk()->assertSee('खाता बही')->assertSee('क्रेडिट')->assertDontSee('उधारो');
        $this->get(route('accounts.ledger.trial'))->assertOk()->assertSee('ट्रायल ब्यालेन्स')->assertDontSee('उधारो');
        $this->withSession(['office_id' => $this->office->id, 'locale' => 'en']);
        $this->get(route('accounts.ledger.index'))->assertOk()->assertSee('Chart of accounts')->assertSee('Accumulated depreciation');
    }
}
