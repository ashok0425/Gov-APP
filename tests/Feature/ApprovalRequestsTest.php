<?php

namespace Tests\Feature;

use App\Models\Advance;
use App\Models\ApprovalRequest;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\Party;
use App\Models\User;
use App\Support\Accounts\Approvals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * स्वीकृति अनुरोध (the reference's NCAccess) on advances, the worked example
 * of the shared approval requests; and drafts for any module.
 */
class ApprovalRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $clerk;

    protected User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        Storage::fake('public');

        $this->office = Office::create(['name' => 'Ward Office', 'status' => 1, 'modules' => ['income', 'expense', 'advances', 'members', 'assets']]);
        $this->clerk = $this->login('Clerk', 'clerk@example.com', ['advances:view', 'advances:create', 'advances:edit', 'members:view', 'members:create']);
        $this->officer = $this->login('Officer', 'officer@example.com', ['advances:view', 'advances:edit', 'advances:approve']);
    }

    protected function login($name, $email, array $permissions): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'phone' => '98'.random_int(10000000, 99999999), 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $user->forceFill(['office_id' => $this->office->id])->save();
        $user->givePermissionTo($permissions);

        return $user;
    }

    protected function as(User $user)
    {
        $this->flushSession();

        return $this->actingAs($user)->withSession(['office_id' => $this->office->id]);
    }

    protected function party(): int
    {
        $this->as($this->clerk);

        return Party::withoutGlobalScopes()->where('name', 'Hari')->value('id')
            ?? Party::forceCreate(['office_id' => $this->office->id, 'type' => 'customer', 'name' => 'Hari', 'status' => 1])->id;
    }

    protected function advance(): Advance
    {
        $party = $this->party();
        $this->as($this->clerk)->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => today()->toDateString(), 'name' => 'Field trip', 'amount' => 5000, 'party_id' => $party])->assertSessionHasNoErrors();

        return Advance::firstOrFail();
    }

    public function test_review_rules_follow_the_reference(): void
    {
        $this->assertFalse(Approvals::needsReview('advances', 'create'));
        $this->assertFalse(Approvals::needsReview('labour', 'attendance'));
        $this->assertFalse(Approvals::needsReview('advances', 'evidence'));
        $this->assertTrue(Approvals::needsReview('assets', 'evidence'));
        $this->assertTrue(Approvals::needsReview('advances', 'settle'));
        $this->assertFalse(Approvals::needsReview('members', 'update'));
        $this->assertTrue(Approvals::needsReview('members', 'update', posted: true));
    }

    public function test_settling_is_a_request_that_runs_only_when_another_person_approves_it(): void
    {
        $advance = $this->advance();

        // The clerk asks: nothing happens yet, request APR-00001 is filed.
        $this->as($this->clerk)->post(route('accounts.advances.settle', $advance), ['settle_note' => 'Bills in'])->assertSessionHasNoErrors();
        $this->assertNull($advance->fresh()->settled_on);
        $request = ApprovalRequest::firstOrFail();
        $this->assertSame(['APR-00001', 'advances', 'settle', 'pending', 'Field trip'], [$request->number, $request->module, $request->action, $request->status, $request->record_label]);

        // Asked again: refused as already pending.
        $this->post(route('accounts.advances.settle', $advance), ['settle_note' => 'Bills in'])->assertSessionHasErrors('approval');
        $this->assertSame(1, ApprovalRequest::count());

        // The clerk sees the request but cannot decide it.
        $this->get(route('accounts.advances.index'))->assertOk()->assertSee('स्वीकृति अनुरोध')->assertSee('APR-00001')->assertDontSee('स्वीकृत गर्नुहोस्');
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'ok'])->assertForbidden();

        // The officer decides: a note is required; approving replays the settle.
        $this->as($this->officer)->get(route('accounts.advances.index'))->assertSee('स्वीकृत गर्नुहोस्')->assertSee('अस्वीकार गर्नुहोस्')->assertSee('निर्णय टिप्पणी');
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => ''])->assertSessionHasErrors('note');
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'Bills checked'])->assertSessionHasNoErrors();
        $this->assertNotNull($advance->fresh()->settled_on);
        $this->assertSame('Bills in', $advance->fresh()->settle_note);
        $this->assertSame(['approved', 'Bills checked', $this->officer->id], [$request->fresh()->status, $request->fresh()->note, $request->fresh()->decided_by]);

        // Decided once only.
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'reject', 'note' => 'x'])->assertSessionHasErrors('approval');
    }

    public function test_an_edit_of_a_posted_advance_waits_and_stale_requests_are_refused(): void
    {
        $advance = $this->advance();
        $edit = ['name' => 'Field trip (Dolakha)', 'date' => today()->toDateString(), 'reason' => 'Place added'];
        $bill = fn ($ref) => ['date' => today()->toDateString(), 'reference' => $ref, 'files' => [UploadedFile::fake()->create($ref.'.pdf', 50, 'application/pdf')]];

        // Not posted yet: the edit runs at once.
        $this->as($this->clerk)->put(route('accounts.advances.update', $advance), $edit)->assertSessionHasNoErrors();
        $this->assertSame('Field trip (Dolakha)', $advance->fresh()->name);
        $this->assertSame(0, ApprovalRequest::count());

        // Posted (a bill handed in): the edit becomes a request.
        $this->post(route('accounts.advances.evidence', $advance), $bill('Bill 1'))->assertSessionHasNoErrors();
        $this->put(route('accounts.advances.update', $advance), ['name' => 'Renamed'] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('Field trip (Dolakha)', $advance->fresh()->name);
        $request = ApprovalRequest::firstOrFail();
        $this->assertSame('update', $request->action);

        // The record changes before the decision: approval refused, rejection still possible.
        $this->post(route('accounts.advances.evidence', $advance), $bill('Bill 2'))->assertSessionHasNoErrors();
        $this->as($this->officer)->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'ok'])->assertSessionHasErrors('approval');
        $this->assertSame('Field trip (Dolakha)', $advance->fresh()->name);
        $this->post(route('accounts.approval-requests.decide', $request), ['decision' => 'reject', 'note' => 'Send a fresh request'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_one_who_may_approve_posts_directly_but_never_decides_their_own_request(): void
    {
        $advance = $this->advance();
        $this->as($this->officer)->post(route('accounts.advances.settle', $advance), ['settle_note' => 'Done'])->assertSessionHasNoErrors();
        $this->assertNotNull($advance->fresh()->settled_on);
        $this->assertSame(0, ApprovalRequest::count());

        // A request filed by someone who was later given the approval: not theirs to decide.
        $party = $this->party();
        $this->as($this->clerk)->post(route('accounts.advances.store'), ['kind' => 'given', 'date' => today()->toDateString(), 'name' => 'Second', 'amount' => 100, 'party_id' => $party]);
        $other = Advance::withoutGlobalScopes()->where('name', 'Second')->firstOrFail();
        $this->post(route('accounts.advances.settle', $other))->assertSessionHasNoErrors();
        $this->clerk->givePermissionTo('advances:approve');
        $this->as($this->clerk)->post(route('accounts.approval-requests.decide', ApprovalRequest::withoutGlobalScopes()->firstOrFail()), ['decision' => 'approve', 'note' => 'mine'])->assertSessionHasErrors('approval');
        $this->assertNull($other->fresh()->settled_on);
    }

    public function test_drafts_are_kept_for_any_module_and_shown_by_the_shared_fold(): void
    {
        $this->as($this->clerk)->post(route('accounts.office-drafts.store'), ['draft_module' => 'advances', 'name' => 'Half-filled advance', 'kind' => 'given', '_action' => 'create'])
            ->assertRedirect(route('accounts.advances.index'));
        $draft = OfficeDraft::firstOrFail();
        $this->assertSame(['advances', 'Half-filled advance', 'create'], [$draft->module, $draft->data['name'], $draft->data['_action']]);

        // A module the user may not add to, or that is not a part of the books, keeps none.
        $this->post(route('accounts.office-drafts.store'), ['draft_module' => 'assets', 'name' => 'x'])->assertForbidden();
        $this->post(route('accounts.office-drafts.store'), ['draft_module' => 'nonsense', 'name' => 'x'])->assertNotFound();

        $html = view('accounts.partials.drafts', ['module' => 'advances'])->render();
        $this->assertStringContainsString('Half-filled advance', $html);
        $this->assertStringContainsString('नाम / विषय खोज्नुहोस्', $html);
        $this->assertStringContainsString('＋ नयाँ फाराम', $html);
        $this->assertStringContainsString('मस्यौदामा राख्नुहोस्', view('accounts.partials.draft-button', ['module' => 'advances'])->render());

        $this->delete(route('accounts.office-drafts.destroy', $draft))->assertRedirect(route('accounts.advances.index'));
        $this->assertSame(0, OfficeDraft::count());
    }

    public function test_the_shared_partials_render(): void
    {
        $this->as($this->clerk);
        $preview = view('accounts.partials.print-preview')->render();
        $this->assertStringContainsString('A4 · 210 × 297 mm', $preview);
        $this->assertStringContainsString('पाना अटाउने', $preview);
        $period = view('accounts.partials.archive-period', ['id' => 'x'])->render();
        $this->assertStringContainsString('id="xPeriod"', $period);
        $this->assertStringContainsString('id="xCustomPeriod"', $period);
        $this->get(route('accounts.advances.index'))->assertOk()->assertSee('nc-shared.js', false)->assertSee('स्वीकृति अनुरोध');
    }
}
