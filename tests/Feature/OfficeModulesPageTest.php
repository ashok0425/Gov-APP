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
        $this->assertSame([['name' => 'Ram', 'post' => 'Chair']], $minute->attendees);
        $this->assertSame('Clear 2 km of fire line', $minute->summary);

        $this->post(route('accounts.minutes.evidence', $minute), ['files' => [UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')], 'signed' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($minute->fresh()->signed);
        $this->post(route('accounts.minutes.approve', $minute))->assertRedirect();
        $this->put(route('accounts.minutes.update', $minute), ['number' => '12', 'date' => $date, 'title' => 'Changed']);
        $this->assertSame('Monthly committee', $minute->fresh()->title);
        $this->get(route('accounts.minutes.print', $minute))->assertOk()->assertSee('Clear 2 km of fire line')->assertSee('Chair');
        $this->get(route('accounts.minutes.index'))->assertOk()->assertSee('id="meetForm"', false);
    }

    public function test_an_advance_is_settled_bit_by_bit_by_the_bills_handed_in(): void
    {
        $date = today()->toDateString();
        $this->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => $date, 'name' => 'Hari — tools', 'amount' => 10000, 'due_date' => $date])->assertSessionHasNoErrors();
        $advance = Advance::firstOrFail();

        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 6000, 'reference' => 'Bill 44'])->assertSessionHasNoErrors();
        $this->assertSame(4000.0, $advance->fresh()->load('settlements')->unsettled());
        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 5000])->assertSessionHasErrors('amount');
        $this->post(route('accounts.advances.evidence', $advance), ['date' => $date, 'amount' => 4000])->assertSessionHasNoErrors();
        $this->assertNotNull($advance->fresh()->settled_on);
        $this->get(route('accounts.advances.index'))->assertOk()->assertSee('Bill 44');
    }

    public function test_an_audit_raises_findings_and_recoveries_collected_to_resolution(): void
    {
        $date = today()->toDateString();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'audit', 'date' => $date, 'title' => 'Annual audit 2082/83'])->assertSessionHasErrors(['fiscal_year', 'auditor', 'findings']);
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'audit', 'date' => $date, 'title' => 'Annual audit 2082/83',
            'fiscal_year' => '2082/83', 'audit_type' => 'external', 'auditor' => 'OAG', 'findings' => 'Unreceipted expenses'])->assertSessionHasNoErrors();
        $audit = RegisterEntry::firstOrFail();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'finding', 'parent_id' => $audit->id, 'date' => $date, 'title' => 'Tea bills', 'amount' => 4500, 'responsible' => 'Treasurer'])->assertSessionHasNoErrors();
        $finding = RegisterEntry::where('record_type', 'finding')->firstOrFail();
        $this->post(route('accounts.registers.store'), ['kind' => 'irregularity', 'full' => 1, 'record_type' => 'recovery', 'parent_id' => $finding->id, 'date' => $date, 'title' => 'Recover tea bills', 'amount' => 4500])->assertSessionHasNoErrors();
        $recovery = RegisterEntry::where('record_type', 'recovery')->firstOrFail();

        $this->post(route('accounts.registers.events', $finding), ['action' => 'evidence', 'date' => $date, 'description' => 'Bills found'])->assertSessionHasNoErrors();
        $this->assertSame('evidence', $finding->fresh()->status);
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'collection', 'date' => $date, 'amount' => 2000])->assertSessionHasNoErrors();
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'collection', 'date' => $date, 'amount' => 3000])->assertSessionHasErrors('amount');
        $this->post(route('accounts.registers.events', $recovery), ['action' => 'collection', 'date' => $date, 'amount' => 2500])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $recovery->fresh()->status);
        $this->assertNotNull($recovery->fresh()->cleared_on);
        $this->get(route('accounts.registers.index'))->assertOk()->assertSee('Recover tea bills');
    }
}
