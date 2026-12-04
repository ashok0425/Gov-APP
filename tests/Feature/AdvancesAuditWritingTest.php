<?php

namespace Tests\Feature;

use App\Models\Advance;
use App\Models\ApprovalRequest;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Party;
use App\Models\RegisterEntry;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Advances & deposits, the audit register and document writing as the
 * Nepal Connect reference keeps them: evidence is a record only and money
 * moves with linked vouchers; a decided recovery is booked as a receivable;
 * a written document prints only what was written.
 */
class AdvancesAuditWritingTest extends TestCase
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
        $this->office = Office::create(['name' => 'Forest Group', 'status' => 1, 'modules' => ['income', 'expense', 'vouchers', 'receivables', 'advances', 'registers', 'assets', 'writing']]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function pdf($name = 'bill.pdf')
    {
        return UploadedFile::fake()->create($name, 50, 'application/pdf');
    }

    public function test_evidence_is_a_record_and_the_balance_follows_linked_vouchers(): void
    {
        $date = today()->toDateString();
        $hari = Party::create(['type' => 'supplier', 'name' => 'Hari Thapa', 'status' => 1]);

        // The party is required; the due date not before the registration.
        $this->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => $date, 'name' => 'Tools', 'amount' => 10000])->assertSessionHasErrors('party_id');
        $this->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => $date, 'name' => 'Tools', 'party_id' => $hari->id, 'amount' => 10000, 'due_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('due_date');
        $this->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => $date, 'name' => 'Tools', 'party_id' => $hari->id, 'amount' => 10000])->assertSessionHasNoErrors();
        $advance = Advance::firstOrFail();
        $this->assertSame('awaiting-money', $advance->report()['status']);

        // Evidence needs an image / PDF, is not dated before the registration, and moves nothing.
        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 6000])->assertSessionHasErrors('files');
        $this->post(route('accounts.advances.evidence', $advance), ['date' => today()->subDay()->toDateString(), 'files' => [$this->pdf()]])->assertSessionHasErrors('date');
        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 6000, 'reference' => 'Bill 44', 'files' => [$this->pdf()]])->assertSessionHasNoErrors();
        $report = $advance->fresh()->report();
        $this->assertSame([0.0, 0.0, 'awaiting-money'], [$report['original'], $report['balance'], $report['status']]);
        $this->assertNull($advance->fresh()->settled_on);
        $bill = $advance->settlements()->firstOrFail();

        $bank = LedgerAccount::systemAccount('bank')->id;
        $expense = LedgerAccount::systemAccount('expense')->id;
        $post = fn ($action, $amount, $extra = []) => $this->post(route('accounts.advances.post', $advance), $extra + [
            'action' => $action, 'date' => $date, 'amount' => $amount, 'reference' => 'R-1', 'description' => 'Paid', 'account' => $bank,
        ]);

        // Paid out: not more than registered; then a payment voucher linked to it.
        $post('advance-post', 12000)->assertSessionHasErrors('amount');
        $post('advance-post', 10000, ['reference' => ''])->assertSessionHasErrors('reference');
        $post('advance-post', 10000)->assertSessionHasNoErrors();
        $voucher = Voucher::where('advance_id', $advance->id)->firstOrFail();
        $this->assertSame(['payment', 'advance-post', $hari->id], [$voucher->type, $voucher->advance_action, $voucher->party_id]);
        $this->assertSame([10000.0, 10000.0, 'active'], [$advance->fresh()->report()['original'], $advance->fresh()->report()['balance'], $advance->fresh()->report()['status']]);

        // Settled from the bill: an expense account, not more than the bill or the balance.
        $post('expense-settlement', 6000, ['account' => $bank, 'evidence_id' => $bill->id])->assertSessionHasErrors('account');
        $post('expense-settlement', 6000, ['account' => $expense])->assertSessionHasErrors('evidence_id');
        $post('expense-settlement', 7000, ['account' => $expense, 'evidence_id' => $bill->id])->assertSessionHasErrors('amount');
        $post('expense-settlement', 6000, ['account' => $expense, 'evidence_id' => $bill->id])->assertSessionHasNoErrors();
        $this->assertSame(4000.0, $advance->fresh()->unsettled());

        // The balance refunded: not more than the balance; then fully settled.
        $post('refund', 5000)->assertSessionHasErrors('amount');
        $post('refund', 4000)->assertSessionHasNoErrors();
        $report = $advance->fresh()->report();
        $this->assertSame([10000.0, 6000.0, 4000.0, 0.0, 'resolved'], [$report['original'], $report['settled'], $report['refunded'], $report['balance'], $report['status']]);
        $this->assertNotNull($advance->fresh()->settled_on);
        $this->assertSame(['payment', 'journal', 'receipt'], Voucher::where('advance_id', $advance->id)->orderBy('id')->pluck('type')->all());

        // Reversing a linked voucher takes it out of the figures.
        Voucher::where('advance_action', 'refund')->firstOrFail()->load('entries')->reverse('Wrong bank');
        $this->assertSame(4000.0, $advance->fresh()->report()['balance']);

        // Edits need the reason, keep the history; a record with money linked is not deleted.
        $this->put(route('accounts.advances.update', $advance), ['name' => 'Tools & seeds', 'date' => $date])->assertSessionHasErrors('reason');
        $this->put(route('accounts.advances.update', $advance), ['name' => 'Tools & seeds', 'date' => $date, 'reason' => 'Name corrected'])->assertSessionHasNoErrors();
        $this->assertSame('Name corrected', $advance->fresh()->history[0]['reason']);
        $this->delete(route('accounts.advances.destroy', $advance));
        $this->assertNotSoftDeleted($advance);

        $this->get(route('accounts.advances.index'))->assertOk()->assertSee('Bill 44')->assertSee('Tools \u0026 seeds', false)->assertSee('ADV-0001');
    }

    public function test_a_posting_by_someone_who_may_not_approve_waits_for_approval(): void
    {
        $date = today()->toDateString();
        $party = Party::create(['type' => 'customer', 'name' => 'KC Builders', 'status' => 1]);
        $advance = Advance::create(['kind' => 'deposit-held', 'date' => $date, 'name' => 'Tender deposit', 'party_id' => $party->id, 'amount' => 25000]);
        $clerk = User::create(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $clerk->forceFill(['office_id' => $this->office->id])->save();
        $clerk->givePermissionTo(['advances:view', 'advances:edit']);
        $bank = LedgerAccount::systemAccount('bank')->id;

        $this->actingAs($clerk)->post(route('accounts.advances.post', $advance), ['action' => 'advance-post', 'date' => $date, 'amount' => 25000, 'account' => $bank, 'reference' => 'RC-9', 'description' => 'Deposit received'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Voucher::count());
        $request = ApprovalRequest::firstOrFail();

        // An office user allowed to approve advances decides it.
        $officer = User::create(['name' => 'Officer', 'email' => 'officer@example.com', 'phone' => '9822222222', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $officer->forceFill(['office_id' => $this->office->id])->save();
        $officer->givePermissionTo(['advances:view', 'advances:edit', 'advances:approve']);
        $this->flushSession();
        $this->actingAs($officer)->withSession(['office_id' => $this->office->id])
            ->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'Checked'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
        $voucher = Voucher::firstOrFail();
        $this->assertSame(['receipt', 25000.0], [$voucher->type, $voucher->amount]);
        $this->assertSame(25000.0, $advance->fresh()->report()['balance']);
    }

    public function test_audit_findings_and_recoveries_booked_as_receivables(): void
    {
        $date = today()->toDateString();
        $base = ['kind' => 'irregularity', 'full' => 1, 'date' => $date];
        // An audit: fiscal year, type, auditor, report date (not after registration) and findings.
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'audit', 'title' => 'Annual audit'])->assertSessionHasErrors(['fiscal_year', 'audit_type', 'auditor', 'report_date', 'findings']);
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'audit', 'title' => 'Annual audit', 'fiscal_year' => '2082/83', 'audit_type' => 'external', 'auditor' => 'OAG',
            'report_date' => today()->addDay()->toDateString(), 'findings' => 'Unreceipted expenses'])->assertSessionHasErrors('report_date');
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'audit', 'title' => 'Annual audit', 'fiscal_year' => '2082/83', 'audit_type' => 'external', 'auditor' => 'OAG',
            'report_date' => $date, 'findings' => 'Unreceipted expenses'])->assertSessionHasNoErrors();
        $audit = RegisterEntry::firstOrFail();

        // A finding: its description required, the amount optional, a reference kept.
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'finding', 'parent_id' => $audit->id, 'title' => 'Tea bills'])->assertSessionHasErrors('note');
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'finding', 'parent_id' => $audit->id, 'title' => 'Tea bills', 'note' => 'No receipts', 'reference' => 'L-12', 'responsible' => 'Treasurer'])->assertSessionHasNoErrors();
        $finding = RegisterEntry::where('record_type', 'finding')->firstOrFail();
        $this->assertSame('L-12', $finding->reference);

        // A recovery: responsible, decision number and date, amount and description.
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'recovery', 'parent_id' => $finding->id, 'title' => 'Recover tea bills', 'amount' => 4500])
            ->assertSessionHasErrors(['responsible', 'decision_reference', 'decision_date', 'note']);
        $this->post(route('accounts.registers.store'), $base + ['record_type' => 'recovery', 'parent_id' => $finding->id, 'title' => 'Recover tea bills', 'amount' => 4500,
            'responsible' => 'Ram Treasurer', 'person_code' => 'P-7', 'decision_reference' => 'D-3', 'decision_date' => $date, 'note' => 'Board decision'])->assertSessionHasNoErrors();
        $recovery = RegisterEntry::where('record_type', 'recovery')->firstOrFail();

        // Evidence needs a file; an audit is not resolved; a recovery not while money is owed.
        $this->post(route('accounts.registers.events', $finding), ['action' => 'evidence', 'date' => $date])->assertSessionHasErrors('files');
        $this->post(route('accounts.registers.events', $finding), ['action' => 'evidence', 'date' => $date, 'files' => [$this->pdf('reply.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('evidence', $finding->fresh()->shownStatus());
        $this->post(route('accounts.registers.events', $audit), ['action' => 'resolution', 'date' => $date, 'description' => 'Done'])->assertSessionHasErrors('action');
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'resolution', 'date' => $date, 'description' => 'Done'])->assertSessionHasErrors('action');
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'collection', 'date' => $date, 'amount' => 100])->assertSessionHasErrors('action');

        // Booked once, in full, as a receivable to the responsible person; collected = the invoice paid.
        // The counterpart may be picked (the reference's credit account) — not cash / bank or receivable / payable.
        [$cashId, $expenseId] = Office::within($this->office, fn () => [(new \App\Support\Accounts\Ledger)->id('cash'), (new \App\Support\Accounts\Ledger)->id('expense')]);
        $this->post(route('accounts.registers.assess', $recovery), ['date' => $date, 'reference' => 'D-3', 'description' => 'Tea bills', 'account_id' => $cashId])->assertSessionHasErrors('account_id');
        $this->post(route('accounts.registers.assess', $recovery), ['date' => $date, 'reference' => 'D-3', 'description' => 'Tea bills', 'account_id' => $expenseId])->assertSessionHasNoErrors();
        $invoice = Invoice::findOrFail($recovery->fresh()->invoice_id);
        $this->assertSame([4500.0, 'Ram Treasurer', 'other', $expenseId], [$invoice->total, $invoice->party->name, $invoice->kind, $invoice->pos['credit_account']]);
        $credited = Office::within($this->office, fn () => (new \App\Support\Accounts\Ledger)->balances()->get($expenseId)['credit']);
        $this->assertSame(4500.0, round($credited, 2));
        $this->post(route('accounts.registers.assess', $recovery), ['date' => $date, 'reference' => 'D-3', 'description' => 'Again'])->assertSessionHasErrors('action');
        $this->assertSame('recoverable', $recovery->fresh()->shownStatus());

        // The decision is locked once linked; edits need a reason.
        $edit = ['title' => 'Recover tea bills', 'amount' => 4500, 'responsible' => 'Ram Treasurer', 'person_code' => 'P-7', 'decision_reference' => 'D-3', 'decision_date' => $date, 'note' => 'Board decision', 'parent_id' => $finding->id];
        $this->put(route('accounts.registers.update', $recovery), $edit)->assertSessionHasErrors('reason');
        $this->put(route('accounts.registers.update', $recovery), ['amount' => 9000, 'reason' => 'x'] + $edit)->assertSessionHasErrors('amount');
        $this->put(route('accounts.registers.update', $recovery), ['note' => 'Board decision 3', 'reason' => 'Typo'] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('Typo', $recovery->fresh()->history[0]['reason']);

        $invoice->payments()->create(['type' => 'income', 'party_id' => $invoice->party_id, 'date' => $date, 'amount' => 4500, 'method' => 'cash', 'created_by' => $this->admin->id]);
        $invoice->refreshPaid();
        $this->assertSame('recovered', $recovery->fresh()->shownStatus());
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'resolution', 'date' => $date, 'description' => 'Recovered in full'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $recovery->fresh()->status);

        $this->get(route('accounts.registers.index'))->assertOk()->assertSee('Recover tea bills')->assertSee('AUD-0003');
    }

    public function test_a_document_prints_only_what_was_written(): void
    {
        $this->office->forceFill(['letterhead_footer' => 'Ward 4, Bardiya — 084-000000'])->save();
        $this->post(route('accounts.office-records.store', 'writing'), ['show_letterhead' => '1', 'subject' => 'विषय: सहयोग सम्बन्धमा।', 'body' => 'यहाँ व्यहोरा।', 'party' => 'श्री प्रमुखज्यू,', 'responsible' => 'राम', 'letter_number' => 'पत्र संख्या: २०८३/८४'])
            ->assertSessionHasNoErrors();
        $doc = OfficeRecord::ofModule('writing')->firstOrFail();
        $this->assertSame(['विषय: सहयोग सम्बन्धमा।', true, null], [$doc->title, $doc->data['show_letterhead'], $doc->number]);
        $this->get(route('accounts.office-records.print', $doc))->assertOk()
            ->assertSee('यहाँ व्यहोरा।')->assertSee('पत्र संख्या: २०८३/८४')->assertSee('Ward 4, Bardiya')->assertDontSee('doc-metadata"><div></div>', false)->assertDontSee('बोधार्थ');

        // Without the letterhead: no header, no footer.
        $this->post(route('accounts.office-records.store', 'writing'), ['show_letterhead' => '0', 'body' => "पहिलो लाइन\nदोस्रो"])->assertSessionHasNoErrors();
        $plain = OfficeRecord::ofModule('writing')->latest('id')->firstOrFail();
        $this->assertSame('पहिलो लाइन', $plain->title);
        $this->get(route('accounts.office-records.print', $plain))->assertOk()->assertDontSee('Ward 4, Bardiya')->assertDontSee('<div class="writer-letterhead">', false);

        // Opened and edited with an optional note.
        $this->put(route('accounts.office-records.update', $plain), ['show_letterhead' => '0', 'subject' => 'Notice', 'body' => 'Changed'])->assertSessionHasNoErrors();
        $this->assertSame(['Notice', 'Changed'], [$plain->fresh()->title, $plain->fresh()->body]);

        $this->get(route('accounts.writing.index'))->assertOk()->assertSee('id="docForm"', false)->assertSee('लेटरहेड राख्ने');
    }
}
