<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeDraft;
use App\Models\OfficeRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * कार्यालय अभिलेख (Office Records) as in the reference: meetings, letters
 * and agreements as three tabs of one page, with actions, drafts and prints.
 */
class OfficeRecordsHubTest extends TestCase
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
        $this->office = Office::create(['name' => 'Ward Office', 'status' => 1, 'modules' => ['income', 'expense', 'minutes', 'letters', 'agreements', 'advances']]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    public function test_one_page_three_tabs_with_figures_drafts_and_records(): void
    {
        foreach (['minutes', 'letters', 'agreements'] as $tab) {
            $this->get(route("accounts.{$tab}.index"))->assertOk()
                ->assertSee('कार्यालय अभिलेख')
                ->assertSee('बैठक / निर्णय पुस्तिका')->assertSee('पत्र दर्ता / चलानी')->assertSee('सम्झौता / कागजात')
                ->assertSee('id="newFold"', false)->assertSee('id="draftFold"', false)->assertSee('id="archive"', false);
        }
        $this->get(route('accounts.minutes.index'))->assertSee('सम्बन्धित बक्यौता');
        $this->get(route('accounts.agreements.index'))->assertSee('जम्मा सम्झौता')->assertSee('अपलोड / अभिलेख');

        // A tab switched off is neither shown nor opened.
        $this->office->update(['modules' => ['income', 'expense', 'letters']]);
        $this->get(route('accounts.letters.index'))->assertOk()->assertDontSee(route('accounts.minutes.index'), false);
        $this->get(route('accounts.minutes.index'))->assertNotFound();
    }

    public function test_a_meeting_is_numbered_prepared_then_registered_with_its_signed_copy_then_approved(): void
    {
        $meeting = ['full' => 1, 'title' => 'Monthly committee', 'date' => today()->toDateString(), 'opening' => 'Met at the ward hall',
            'attendees' => [['name' => 'Ram', 'post' => 'Chair', 'address' => 'Ward 4', 'contact' => '9800000001']],
            'agenda' => [['proposal' => 'Budget', 'decision' => 'Budget passed']]];
        $this->post(route('accounts.minutes.store'), $meeting)->assertSessionHasNoErrors()->assertSessionHas('saved');
        $this->post(route('accounts.minutes.store'), ['agenda' => [['proposal' => 'x', 'decision' => '']]] + $meeting)->assertSessionHasErrors('agenda');
        $minute = Minute::firstOrFail();
        $this->assertSame(['MIN-0001', 'draft', 'Ward 4'], [$minute->number, $minute->status, $minute->attendees[0]['address']]);

        // Not approved before the signed copy is attached.
        $this->post(route('accounts.minutes.approve', $minute))->assertRedirect();
        $this->assertSame('draft', $minute->fresh()->status);
        $this->post(route('accounts.minutes.evidence', $minute), ['date' => today()->toDateString(), 'files' => [UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['recorded', true], [$minute->fresh()->status, $minute->fresh()->signed]);
        $this->post(route('accounts.minutes.approve', $minute))->assertRedirect();
        $this->assertSame('approved', $minute->fresh()->status);
        $this->get(route('accounts.minutes.print', $minute))->assertOk()->assertSee('9800000001')->assertSee('Budget passed');

        // Saved with the signed copy in the form, it is registered at once, and numbered next.
        $this->post(route('accounts.minutes.store'), $meeting + ['files' => [UploadedFile::fake()->image('sheet.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame(['MIN-0002', 'recorded'], [Minute::latest('id')->first()->number, Minute::latest('id')->first()->status]);
    }

    public function test_a_letter_needs_its_sender_links_a_decision_and_is_completed_or_cancelled_with_a_reason(): void
    {
        $minute = Minute::create(['number' => 'MIN-0001', 'date' => today(), 'title' => 'Grant decision']);
        $letter = ['title' => 'Grant request', 'date' => today()->toDateString(), 'kind' => 'incoming'];
        $this->post(route('accounts.office-records.store', 'letters'), $letter)->assertSessionHasErrors('party');
        $this->post(route('accounts.office-records.store', 'letters'), $letter + ['party' => 'Rural Municipality', 'minute_id' => $minute->id, 'ref_note' => 'Clause 3'])
            ->assertSessionHasNoErrors()->assertSessionHas('saved');
        $record = OfficeRecord::ofModule('letters')->firstOrFail();
        $this->assertSame([$minute->id, 'Clause 3'], [$record->data['minute_id'], $record->data['ref_note']]);

        $this->post(route('accounts.office-records.act', [$record, 'resolve']), ['date' => today()->toDateString()])->assertSessionHasErrors('reason');
        $this->post(route('accounts.office-records.act', [$record, 'resolve']), ['date' => today()->toDateString(), 'reason' => 'Reply sent'])->assertSessionHasNoErrors();
        $this->assertSame(['resolved', 'resolve', 'Reply sent'], [$record->fresh()->status, $record->fresh()->data['events'][0]['action'], $record->fresh()->data['events'][0]['reason']]);

        // Done is done: no more actions or edits.
        $this->post(route('accounts.office-records.act', [$record, 'cancel']), ['date' => today()->toDateString(), 'reason' => 'x'])->assertRedirect();
        $this->assertSame('resolved', $record->fresh()->status);
        $this->get(route('accounts.office-records.print', $record))->assertOk()->assertSee('Reply sent')->assertSee('Grant decision');
        $this->post(route('accounts.office-records.act', [$record, 'nonsense']), ['date' => today()->toDateString()])->assertNotFound();
    }

    public function test_an_agreement_needs_its_signed_copy_and_is_reviewed_then_closed(): void
    {
        $agreement = ['title' => 'Hall rent', 'date' => today()->toDateString(), 'party' => 'Hari Shrestha', 'amount' => 12000];
        $this->post(route('accounts.office-records.store', 'agreements'), $agreement)->assertSessionHasErrors('files');
        $this->post(route('accounts.office-records.store', 'agreements'), $agreement + ['files' => [UploadedFile::fake()->create('rent.pdf', 50, 'application/pdf')]])->assertSessionHasNoErrors();
        $record = OfficeRecord::ofModule('agreements')->firstOrFail();

        $this->post(route('accounts.office-records.act', [$record, 'review']), ['date' => today()->toDateString(), 'reason' => 'Checked by the chair'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $record->fresh()->status);
        $this->post(route('accounts.office-records.act', [$record, 'close']), ['date' => today()->toDateString(), 'reason' => 'Term over'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $record->fresh()->status);
        $this->get(route('accounts.agreements.index'))->assertSee('Hall rent');
    }

    public function test_an_agreement_is_prepared_on_the_page_and_prints_as_the_agreement(): void
    {
        $this->get(route('accounts.agreements.index'))->assertOk()->assertSee('id="modeNav"', false)->assertSee('id="liveFold"', false)
            ->assertSee('प्रथम पक्षको नाम')->assertSee('सुपर एडमिन — लेटरहेड सेटिङ');

        $base = ['document_mode' => 'compose', 'title' => 'Road repair agreement', 'date' => today()->toDateString(), 'reference' => 'AG-7', 'amount' => 50000];
        // Written here: no copy needed, but the parties, period, purpose and terms are.
        $this->post(route('accounts.office-records.store', 'agreements'), $base)
            ->assertSessionHasErrors(['first_party_name', 'second_party_name', 'terms', 'start_date', 'end_date', 'body'])->assertSessionDoesntHaveErrors('files');
        $this->post(route('accounts.office-records.store', 'agreements'), $base + [
            'show_letterhead' => 1, 'first_party_name' => 'Ward Office', 'second_party_name' => 'Sharma Builders', 'second_party_representative' => 'Ram Sharma',
            'start_date' => today()->toDateString(), 'end_date' => today()->addMonth()->toDateString(), 'body' => 'Repair of the ward road.',
            'terms' => "Work done in 30 days
Quality checked by the engineer", 'payment_terms' => 'On completion', 'witness_one' => 'Sita',
        ])->assertSessionHasNoErrors();
        $record = OfficeRecord::ofModule('agreements')->firstOrFail();
        $this->assertTrue($record->isComposed());
        $this->assertSame(['Ward Office', 'Sharma Builders'], [$record->party, $record->second_party]);

        $html = $this->get(route('accounts.office-records.print', $record))->assertOk()->getContent();
        foreach (['Road repair agreement', 'Sharma Builders', 'Ram Sharma', 'Quality checked by the engineer', 'On completion', 'Sita', 'AG-7'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->get(route('accounts.agreements.index'))->assertSee('Road repair agreement');
    }

    public function test_the_super_admin_sets_the_letterhead_on_the_page(): void
    {
        $this->post(route('accounts.letterhead.update'), ['organization' => 'Ward No. 5 Office', 'address' => 'Lalitpur', 'phone' => '01-5555555', 'email' => 'ward5@example.com', 'footer' => 'Serving since 2050',
            'header_image' => UploadedFile::fake()->image('head.png', 600, 120)])->assertSessionHasNoErrors();
        InvoiceSetting::forget();
        $settings = InvoiceSetting::current();
        $this->assertSame(['Ward No. 5 Office', 'Lalitpur', 'ward5@example.com'], [$settings->business_name, $settings->address, $settings->email]);
        $office = $this->office->fresh();
        $this->assertSame('Serving since 2050', $office->letterhead_footer);
        Storage::disk('public')->assertExists($office->letterhead_image);

        // Others neither see nor use it.
        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.com', 'phone' => '9800000001', 'password' => bcrypt('secret'), 'role' => 2, 'status' => 1]);
        $this->actingAs($staff)->post(route('accounts.letterhead.update'), ['organization' => 'X']);
        InvoiceSetting::forget();
        $this->assertSame('Ward No. 5 Office', InvoiceSetting::withoutGlobalScopes()->where('office_id', $this->office->id)->value('business_name'));
    }

    public function test_drafts_are_kept_by_and_for_their_writer(): void
    {
        $this->post(route('accounts.office-drafts.store'), ['draft_module' => 'letters', 'date' => today()->toDateString()])->assertSessionHasErrors('draft');
        $this->post(route('accounts.office-drafts.store'), ['draft_module' => 'letters', 'title' => 'Half-written reply', 'date' => today()->toDateString()])
            ->assertRedirect(route('accounts.letters.index'));
        $draft = OfficeDraft::firstOrFail();
        $this->assertSame(['letters', 'Half-written reply'], [$draft->module, $draft->data['title']]);
        $this->get(route('accounts.letters.index'))->assertSee('Half-written reply');

        // Saving the record for real takes the draft away.
        $this->post(route('accounts.office-records.store', 'letters'), ['title' => 'Reply', 'date' => today()->toDateString(), 'kind' => 'outgoing', 'party' => 'Ministry', 'draft_id' => $draft->id])->assertSessionHasNoErrors();
        $this->assertSame(0, OfficeDraft::count());

        // Someone else's draft is not theirs to see or delete.
        $this->post(route('accounts.office-drafts.store'), ['draft_module' => 'minutes', 'title' => 'Secret meeting']);
        $other = User::create(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $other->forceFill(['office_id' => $this->office->id])->save();
        $other->givePermissionTo(['minutes:view', 'minutes:create']);
        $this->flushSession();
        $this->actingAs($other)->get(route('accounts.minutes.index'))->assertOk()->assertDontSee('Secret meeting');
        $this->delete(route('accounts.office-drafts.destroy', OfficeDraft::firstOrFail()))->assertForbidden();
    }
}
