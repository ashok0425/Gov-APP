<?php

namespace Tests\Feature;

use App\Models\Advance;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use App\Models\RegisterEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Meetings & minutes, advances & deposits, and the audit register in the Nepal Connect design. */
class OfficeModulesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        Storage::fake('public');
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Forest Group', 'status' => 1, 'modules' => ['income', 'expense', 'minutes', 'advances', 'registers', 'assets']]);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
    }

    public function test_a_meeting_keeps_attendance_and_decisions_and_locks_once_approved(): void
    {
        $date = today()->toDateString();
        $this->post(route('accounts.minutes.store'), ['full' => 1, 'number' => '12', 'date' => $date, 'title' => 'Monthly committee'])->assertSessionHasErrors('opening');
        $this->post(route('accounts.minutes.store'), ['full' => 1, 'number' => '12', 'date' => $date, 'title' => 'Monthly committee', 'opening' => 'Chaired by Ram',
            'attendees' => [['name' => 'Ram', 'post' => 'Chair'], ['name' => '', 'post' => '']],
            'agenda' => [['proposal' => 'Fire line', 'decision' => 'Clear 2 km of fire line'], ['proposal' => '', 'decision' => '']]])->assertSessionHasNoErrors();
        $minute = Minute::firstOrFail();
        $this->assertSame([['name' => 'Ram', 'post' => 'Chair', 'address' => '', 'contact' => '']], $minute->attendees);
        $this->assertSame('Clear 2 km of fire line', $minute->summary);

        $this->post(route('accounts.minutes.evidence', $minute), ['files' => [UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')], 'signed' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($minute->fresh()->signed);
        $this->post(route('accounts.minutes.approve', $minute))->assertRedirect();
        $this->put(route('accounts.minutes.update', $minute), ['number' => '12', 'date' => $date, 'title' => 'Changed']);
        $this->assertSame('Monthly committee', $minute->fresh()->title);
        $this->get(route('accounts.minutes.print', $minute))->assertOk()->assertSee('Clear 2 km of fire line')->assertSee('Chair');
        $this->get(route('accounts.minutes.index'))->assertOk()->assertSee('id="recForm"', false);
    }

    public function test_an_advance_keeps_bills_handed_in_as_a_record(): void
    {
        $date = today()->toDateString();
        $party = \App\Models\Party::create(['type' => 'supplier', 'name' => 'Hari', 'status' => 1]);
        $this->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => $date, 'name' => 'Hari — tools', 'party_id' => $party->id, 'amount' => 10000, 'due_date' => $date])->assertSessionHasNoErrors();
        $advance = Advance::firstOrFail();

        // Bills handed in settle nothing by themselves: the money moves with linked vouchers (AdvancesAuditWritingTest).
        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 6000, 'reference' => 'Bill 44', 'files' => [UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $advance->fresh()->unsettled());
        $this->assertNull($advance->fresh()->settled_on);
        $this->get(route('accounts.advances.index'))->assertOk()->assertSee('Bill 44');
    }

    public function test_an_audit_raises_findings_and_recoveries(): void
    {
        $date = today()->toDateString();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'audit', 'date' => $date, 'title' => 'Annual audit 2082/83'])->assertSessionHasErrors(['fiscal_year', 'auditor', 'findings']);
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'audit', 'date' => $date, 'title' => 'Annual audit 2082/83',
            'fiscal_year' => '2082/83', 'audit_type' => 'external', 'auditor' => 'OAG', 'report_date' => $date, 'findings' => 'Unreceipted expenses'])->assertSessionHasNoErrors();
        $audit = RegisterEntry::firstOrFail();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'finding', 'parent_id' => $audit->id, 'date' => $date, 'title' => 'Tea bills', 'amount' => 4500, 'responsible' => 'Treasurer', 'note' => 'No receipts'])->assertSessionHasNoErrors();
        $finding = RegisterEntry::where('record_type', 'finding')->firstOrFail();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'recovery', 'parent_id' => $finding->id, 'date' => $date, 'title' => 'Recover tea bills', 'amount' => 4500,
            'responsible' => 'Treasurer', 'decision_reference' => 'D-1', 'decision_date' => $date, 'note' => 'Decided'])->assertSessionHasNoErrors();

        $this->post(route('accounts.registers.events', $finding), ['action' => 'evidence', 'date' => $date, 'description' => 'Bills found', 'files' => [UploadedFile::fake()->create('bills.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('evidence', $finding->fresh()->status);
        $this->post(route('accounts.registers.events', $finding), ['action' => 'resolution', 'date' => $date, 'description' => 'Accepted'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $finding->fresh()->status);
        $this->assertNotNull($finding->fresh()->cleared_on);
        $this->get(route('accounts.registers.index'))->assertOk()->assertSee('Recover tea bills');
    }
}
