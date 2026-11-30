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
    }
}
