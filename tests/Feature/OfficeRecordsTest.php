<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The office registers of the Nepal Connect design: letters, documents & agreements, work plan, document writing. */
class OfficeRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $this->office = Office::create(['name' => 'Ward Office', 'status' => 1, 'modules' => ['income', 'expense', 'minutes', 'letters', 'agreements', 'plans', 'writing']]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    public function test_the_four_pages_open_in_the_design(): void
    {
        foreach (['letters', 'agreements'] as $module) {
            $this->get(route("accounts.{$module}.index"))->assertOk()->assertSee('id="recForm"', false)->assertSee('admin/css/bills.css', false);
        }
        // Document writing has its own writer page.
        $this->get(route('accounts.writing.index'))->assertOk()->assertSee('id="docForm"', false)->assertSee('admin/css/bills.css', false);
        // The work plan is built on the approved budget (PlanController); earlier plan records stay readable there.
        $this->get(route('accounts.plans.index'))->assertOk()->assertSee('id="planForm"', false);
        // Meetings, letters and agreements: one menu entry, कार्यालय अभिलेख, whose tabs link to each other.
        $this->get(route('dashboard'))->assertOk()->assertSee(route('accounts.minutes.index'), false)->assertSee('Office Records');
        $this->get(route('accounts.letters.index'))->assertSee(route('accounts.minutes.index'), false)->assertSee(route('accounts.agreements.index'), false);
    }

    public function test_letters_are_numbered_apart_for_incoming_and_outgoing(): void
    {
        $date = today()->toDateString();
        foreach ([['incoming', 'Budget circular'], ['incoming', 'Training notice'], ['outgoing', 'Reply to ministry']] as [$kind, $title]) {
            $this->post(route('accounts.office-records.store', 'letters'), ['kind' => $kind, 'date' => $date, 'title' => $title, 'party' => 'Ministry'])
                ->assertSessionHasNoErrors()->assertRedirect(route('accounts.letters.index'));
        }
        $letters = OfficeRecord::ofModule('letters')->orderBy('id')->get();
        $this->assertSame([1, 2, 1], $letters->pluck('sequence')->all());
        $this->assertStringEndsWith('-2', $letters[1]->number);
        $this->assertSame('active', $letters[0]->status);

        // A subject is required; status moves along.
        $this->post(route('accounts.office-records.store', 'letters'), ['kind' => 'incoming', 'date' => $date])->assertSessionHasErrors('title');
        $this->post(route('accounts.office-records.status', $letters[0]), ['status' => 'resolved'])->assertRedirect();
        $this->assertSame('resolved', $letters[0]->fresh()->status);
        $this->get(route('accounts.letters.index'))->assertSee('Reply to ministry');
    }

    public function test_agreements_keep_files_and_change(): void
    {
        Storage::fake('public');
        $this->post(route('accounts.office-records.store', 'agreements'), [
            'title' => 'Road maintenance contract', 'reference' => 'AG-12', 'date' => today()->toDateString(),
            'party' => 'ABC Builders', 'start_date' => today()->toDateString(), 'end_date' => today()->addMonths(3)->toDateString(),
            'amount' => 450000, 'body' => 'Clause 3: materials', 'files' => [UploadedFile::fake()->create('contract.pdf', 100, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $agreement = OfficeRecord::ofModule('agreements')->firstOrFail();
        $this->assertSame([450000.0, 'ABC Builders', 1], [$agreement->amount, $agreement->party, count($agreement->data['files'])]);
        Storage::disk('public')->assertExists($agreement->data['files'][0]['path']);

        // An end before the start is refused; an edit keeps the file unless removed.
        $this->put(route('accounts.office-records.update', $agreement), ['title' => 'x', 'date' => today()->toDateString(), 'start_date' => today()->toDateString(), 'end_date' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('end_date');
        // An edit says why; the reason stays with the record.
        $this->put(route('accounts.office-records.update', $agreement), ['title' => 'Road maintenance contract (revised)', 'date' => today()->toDateString(), 'amount' => 500000])->assertSessionHasErrors('reason');
        $this->put(route('accounts.office-records.update', $agreement), ['title' => 'Road maintenance contract (revised)', 'date' => today()->toDateString(), 'amount' => 500000, 'reason' => 'Rates revised'])->assertSessionHasNoErrors();
        $this->assertSame([500000.0, 1, 'Rates revised'], [$agreement->fresh()->amount, count($agreement->fresh()->data['files']), $agreement->fresh()->data['events'][0]['reason']]);

        $this->delete(route('accounts.office-records.destroy', $agreement))->assertRedirect();
        $this->assertSoftDeleted($agreement);
    }

    public function test_work_plan_and_a_letter_written_and_printed(): void
    {
        $this->post(route('accounts.office-records.store', 'plans'), ['title' => 'Repair the ward hall', 'responsible' => 'Engineer', 'start_date' => today()->toDateString(), 'progress' => 40, 'amount' => 80000])
            ->assertSessionHasNoErrors();
        $plan = OfficeRecord::ofModule('plans')->firstOrFail();
        $this->assertSame([40, 'draft', today()->toDateString()], [$plan->progress, $plan->status, $plan->date->toDateString()]);
        $this->post(route('accounts.office-records.store', 'plans'), ['title' => 'x', 'start_date' => today()->toDateString(), 'progress' => 140])->assertSessionHasErrors('progress');

        $this->post(route('accounts.office-records.store', 'writing'), [
            'show_letterhead' => '1', 'subject' => 'Request for budget release', 'party' => 'Municipal Executive',
            'body' => 'With respect, we request the release of the approved budget.', 'responsible' => 'Ram Thapa', 'signatory_post' => 'Ward Chair', 'letter_number' => 'Letter No.: 12',
        ])->assertSessionHasNoErrors();
        $letter = OfficeRecord::ofModule('writing')->firstOrFail();
        $this->assertSame('Ward Chair', $letter->data['signatory_post']);
        $this->get(route('accounts.office-records.print', $letter))->assertOk()
            ->assertSee('Request for budget release')->assertSee('Ram Thapa')->assertSee('Ward Chair')->assertSee('Letter No.: 12');
    }

    public function test_switched_off_or_without_permission_it_is_closed(): void
    {
        $this->office->update(['modules' => ['income', 'expense']]);
        $this->get(route('accounts.letters.index'))->assertNotFound();

        $this->office->update(['modules' => ['income', 'expense', 'letters']]);
        $staff = User::create(['name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $staff->forceFill(['office_id' => $this->office->id])->save();
        $staff->givePermissionTo(['letters:view']);
        $this->flushSession();
        $this->actingAs($staff)->get(route('accounts.letters.index'))->assertOk();
        $this->post(route('accounts.office-records.store', 'letters'), ['kind' => 'incoming', 'date' => today()->toDateString(), 'title' => 'x'])->assertForbidden();
    }
}
