<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\Payment;
use App\Models\PaymentDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Receivables and payables in the Nepal Connect design: collect, keep as draft, reverse. */
class ReceivablesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_collection_is_numbered_kept_as_draft_posted_and_reversed_with_a_reason(): void
    {
        InvoiceSetting::forget();
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        $sita = Party::create(['type' => 'customer', 'name' => 'Sita', 'status' => 1]);
        $bill = Office::within($office, fn () => Invoice::record('income', ['party_id' => $sita->id, 'date' => today()->subDay()], [['Rice', 1, 1000]]));

        $this->get(route('accounts.receivables.index'))->assertOk()->assertSee('id="entryForm"', false)->assertSee($bill->number);
        $this->get(route('accounts.receivables.index', ['side' => 'payable']))->assertOk();

        // Kept as a draft: nothing moves.
        $this->post(route('accounts.receivables.store'), ['side' => 'receivable', 'draft' => 1, 'invoice_id' => $bill->id, 'amount' => 400])->assertSessionHasNoErrors();
        $draft = PaymentDraft::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(0.0, $bill->fresh()->paid);

        // Not more than is due; then posted from the draft with its document.
        $post = ['side' => 'receivable', 'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'method' => 'cash', 'draft_id' => $draft->id];
        $this->post(route('accounts.receivables.store'), $post + ['amount' => 1500])->assertSessionHasErrors('amount');
        $this->post(route('accounts.receivables.store'), $post + ['amount' => 400, 'attachment' => UploadedFile::fake()->create('slip.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $payment = Payment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('RCV-00001', $payment->number);
        $this->assertSame(400.0, $bill->fresh()->paid);
        $this->assertSame(0, PaymentDraft::withoutGlobalScopes()->count());
        Storage::disk('public')->assertExists($payment->attachment);

        // Reversed with a reason: owed again, and kept on record as reversed.
        $this->post(route('accounts.receivables.reverse', $payment), [])->assertSessionHasErrors('reason');
        $this->post(route('accounts.receivables.reverse', $payment), ['reason' => 'Wrong bill'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $bill->fresh()->paid);
        $this->assertSame('Wrong bill', Payment::withTrashed()->withoutGlobalScopes()->first()->reversal_reason);
        $this->get(route('accounts.receivables.index'))->assertSee('Wrong bill');

        // The next one carries on the numbering.
        $this->post(route('accounts.receivables.store'), ['side' => 'receivable', 'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'method' => 'cash', 'amount' => 1000])->assertSessionHasNoErrors();
        $this->assertSame('RCV-00002', Payment::withoutGlobalScopes()->latest('id')->first()->number);
        $this->assertSame(1000.0, $bill->fresh()->paid);

        // A draft cancelled with a reason stays as 'रद्द गरिएको' and cannot be posted.
        $this->post(route('accounts.receivables.store'), ['side' => 'receivable', 'draft' => 1, 'invoice_id' => $bill->id, 'amount' => 50])->assertSessionHasNoErrors();
        $draft = PaymentDraft::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->delete(route('accounts.receivables.drafts.destroy', $draft))->assertSessionHasErrors('reason');
        $this->delete(route('accounts.receivables.drafts.destroy', $draft), ['reason' => 'Typed twice'])->assertSessionHasNoErrors();
        $this->assertNotNull($draft->fresh()->cancelled_at);
        $this->get(route('accounts.receivables.index'))->assertSee('"status":"cancelled"', false)->assertSee('Typed twice');
        $this->post(route('accounts.receivables.store'), ['side' => 'receivable', 'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'method' => 'cash', 'amount' => 1, 'draft_id' => $draft->id])->assertSessionHasErrors('draft_id');
    }

    public function test_posting_is_on_the_day_into_a_complete_account_with_its_decision_receipt_and_history(): void
    {
        InvoiceSetting::forget();
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        $hari = Party::create(['type' => 'supplier', 'name' => 'Hari Suppliers', 'status' => 1]);
        $bill = Office::within($office, fn () => Invoice::record('expense', ['party_id' => $hari->id, 'date' => today()->subDays(3)], [['Paper', 1, 12000]]));
        $half = \App\Models\MoneyAccount::create(['kind' => 'bank', 'name' => 'Old', 'bank_name' => 'NIC', 'account_number' => '55554444', 'status' => true]);
        $bank = \App\Models\MoneyAccount::create(['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil', 'holder' => 'Shop', 'account_number' => '0123456789', 'status' => true]);
        $pay = ['side' => 'payable', 'invoice_id' => $bill->id, 'amount' => 5000];

        // Only today posts; an earlier date may wait as a draft.
        $this->post(route('accounts.receivables.store'), $pay + ['date' => today()->subDay()->toDateString(), 'method' => 'cash'])->assertSessionHasErrors('date');
        $this->post(route('accounts.receivables.store'), $pay + ['date' => today()->subDay()->toDateString(), 'draft' => 1, 'attachment' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $draft = PaymentDraft::withoutGlobalScopes()->firstOrFail();
        // The kept document can be taken off.
        $this->post(route('accounts.receivables.store'), $pay + ['draft' => 1, 'draft_id' => $draft->id, 'remove_attachment' => 1])->assertSessionHasNoErrors();
        $this->assertNull($draft->fresh()->attachment);

        // A bank payment needs a bank account with its holder, and its transaction number.
        $today = $pay + ['date' => today()->toDateString(), 'method' => 'bank'];
        $this->post(route('accounts.receivables.store'), $today + ['money_account_id' => $half->id, 'reference' => 'T1'])->assertSessionHasErrors('money_account_id');
        $this->post(route('accounts.receivables.store'), $today + ['money_account_id' => $bank->id])->assertSessionHasErrors('reference');
        $this->post(route('accounts.receivables.store'), $today + ['money_account_id' => $bank->id, 'reference' => 'TXN-5821', 'reference_note' => 'As agreed', 'draft_id' => $draft->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounts.receivables.index', ['side' => 'payable', 'saved' => Payment::withoutGlobalScopes()->first()->id]));
        $payment = Payment::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(['PAY-00001', $bank->id, 'As agreed'], [$payment->number, $payment->money_account_id, $payment->reference_note]);

        // The page: today paid, the bill partly paid, the receipt's figures and the change history.
        $page = $this->get(route('accounts.receivables.index', ['side' => 'payable', 'saved' => $payment->id]))->assertOk();
        $record = collect($page->viewData('records'))->firstWhere('id', $payment->id);
        $this->assertSame([12000.0, 0.0, 'Nabil · 0123456789 · Shop'], [$record['billTotal'], $record['earlier'], $record['accountDetails']]);
        $this->assertSame('created', $record['history'][0]['action']);
        $page->assertSee('id="savedBox"', false)->assertSee('id="historyFold"', false)->assertSee('id="owedCard"', false);
        $this->assertSame(7000.0, $bill->fresh()->due);
    }
}
