<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The approved budget's revisions (संशोधन / रकमान्तर), the work plan built on
 * it, and what the assets page gained: the fund, the decision / agreement
 * links, AST-0001 codes and words in the page's language.
 */
class BudgetPlansAssetsTest extends TestCase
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
        $this->office = Office::create(['name' => 'Community Forest', 'status' => 1, 'modules' => ['income', 'expense', 'payees', 'minutes', 'budgets', 'plans', 'assets', 'agreements', 'funds']]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
        app()->setLocale('en');
    }

    /** 2083/84: 100,000 available; Conservation 60,000 (Plantation 50,000), Community 40,000 (Trail repair 40,000). */
    protected function approvedBudget(): Budget
    {
        return Budget::create([
            'fiscal_year' => '2083/84', 'title' => 'Annual budget', 'opening' => 10000, 'status' => 'approved',
            'incomes' => [['name' => 'Timber sales', 'amount' => 90000]],
            'sectors' => [['name' => 'Conservation', 'amount' => 60000], ['name' => 'Community', 'amount' => 40000]],
            'programs' => [['name' => 'Plantation', 'amount' => 50000, 'sector' => 0], ['name' => 'Trail repair', 'amount' => 40000, 'sector' => 1]],
            'decision_no' => '3', 'decision_date' => '2026-07-17',
        ]);
    }

    protected function decision($date = '2026-08-01', $status = 'approved'): Minute
    {
        return Minute::create(['number' => 'D-'.$date, 'date' => $date, 'title' => 'Budget meeting', 'status' => $status, 'signed' => true]);
    }

    public function test_an_approved_budget_is_revised_only_by_a_signed_decision_and_keeps_its_history(): void
    {
        $budget = $this->approvedBudget();
        $minute = $this->decision();
        $revise = fn (array $data) => $this->post(route('accounts.budgets.revise', $budget), $data + [
            'kind' => 'transfer', 'source_program' => 0, 'target_program' => 1, 'amount' => 10000, 'date' => '2026-08-05', 'minute_id' => $minute->id, 'reason' => 'Trail washed out',
        ]);

        // A decision is required, and an approved one; the reason too; not dated before the decision.
        $revise(['minute_id' => ''])->assertSessionHasErrors('minute_id');
        $revise(['minute_id' => $this->decision('2026-08-01', 'draft')->id])->assertSessionHasErrors('minute_id');
        $revise(['reason' => ''])->assertSessionHasErrors('reason');
        $revise(['date' => '2026-07-30'])->assertSessionHasErrors('revision');
        $revise(['source_program' => 1])->assertSessionHasErrors('revision');

        // Transfer: Plantation → Trail repair, the sectors move with them, the total stays.
        $revise([])->assertSessionHasNoErrors();
        $budget->refresh();
        $this->assertEquals([40000, 50000], array_column($budget->programs, 'amount'));
        $this->assertEquals([50000, 50000], array_column($budget->sectors, 'amount'));
        $this->assertEquals(100000, $budget->allocated);
        $revision = $budget->revisions->first();
        $this->assertSame('transfer', $revision->kind);
        $this->assertEquals(50000, $revision->before['programs'][0]['amount']);

        // Not dated before the last revision.
        $revise(['date' => '2026-08-04'])->assertSessionHasErrors('revision');

        // An increase past the money available needs the extra funding source, which becomes an income.
        $revise(['kind' => 'increase', 'source_program' => null, 'target_program' => 0, 'amount' => 5000])->assertSessionHasErrors('revision');
        $revise(['kind' => 'increase', 'source_program' => null, 'target_program' => 0, 'amount' => 5000, 'funding_source' => 'Municipal grant'])->assertSessionHasNoErrors();
        $budget->refresh();
        $this->assertEquals(45000, $budget->programs[0]['amount']);
        $this->assertEquals(105000, $budget->available);
        $this->assertSame('Municipal grant', last($budget->incomes)['name']);

        // A program may not fall below what it has spent.
        $bill = Invoice::record('expense', ['date' => '2026-08-06'], [['Saplings', 1, 30000]]);
        $bill->update(['pos' => ['budget' => ['budget_id' => $budget->id, 'program' => 0, 'label' => 'Plantation']]]);
        $revise(['kind' => 'decrease', 'source_program' => null, 'target_program' => 0, 'amount' => 20000])->assertSessionHasErrors('revision');
        $revise(['kind' => 'decrease', 'source_program' => null, 'target_program' => 0, 'amount' => 15000])->assertSessionHasNoErrors();
        $this->assertEquals(30000, $budget->fresh()->programs[0]['amount']);

        // Nor below what a signed agreement on it still commits.
        OfficeRecord::create(['module' => 'agreements', 'title' => 'Nursery contract', 'date' => '2026-08-01', 'amount' => 35000, 'status' => 'active',
            'data' => ['budget_program' => $budget->id.':1', 'files' => [['name' => 'a.pdf', 'path' => 'x/a.pdf']]]]);
        $revise(['kind' => 'decrease', 'source_program' => null, 'target_program' => 1, 'amount' => 20000])->assertSessionHasErrors('revision');

        // A budget not yet approved is changed on its form, not revised; the page shows the card and the history.
        $draft = Budget::create(['fiscal_year' => '2084/85', 'title' => 'Next', 'status' => 'draft', 'incomes' => [], 'sectors' => [], 'programs' => []]);
        $this->post(route('accounts.budgets.revise', $draft), ['kind' => 'increase', 'target_program' => 0, 'amount' => 1, 'date' => '2026-08-10', 'minute_id' => $minute->id, 'reason' => 'x'])
            ->assertSessionHasErrors('revision');
        $this->get(route('accounts.budgets.index'))->assertOk()->assertSee('id="revForm"', false)->assertSee('Trail washed out');
    }

    public function test_the_budget_keeps_the_decision_and_agreement_behind_it_and_speaks_the_page_language(): void
    {
        $minute = $this->decision();
        $budget = [
            'fiscal_year' => '2083/84', 'title' => 'Annual', 'opening' => 0,
            'incomes' => [['name' => 'Timber', 'amount' => 1000]], 'sectors' => [['name' => 'Conservation', 'amount' => 2000]], 'programs' => [],
        ];
        $this->post(route('accounts.budgets.store'), $budget)->assertSessionHasErrors(['budget' => 'The budget was not saved: The sector budgets come to more than the income available. If it is not finished, keep it as a draft.']);
        app()->setLocale('ne');
        $this->post(route('accounts.budgets.store'), $budget)->assertSessionHasErrors(['budget' => 'बजेट सेभ भएन: क्षेत्रगत बाँडफाँट उपलब्ध अनुमानित स्रोतभन्दा बढी भयो। अधुरो भए मस्यौदामा राख्नुहोस्।']);
        app()->setLocale('en');

        $this->post(route('accounts.budgets.store'), ['sectors' => [['name' => 'Conservation', 'amount' => 1000]], 'ref_minute_id' => $minute->id, 'ref_note' => 'Item 4 of the decision'] + $budget)
            ->assertSessionHasNoErrors();
        $saved = Budget::first();
        $this->assertSame([$minute->id, 'Item 4 of the decision'], [$saved->ref_minute_id, $saved->ref_note]);
        $this->post(route('accounts.budgets.store'), ['id' => $saved->id, 'ref_agreement_id' => 999] + $budget)->assertSessionHasErrors('ref_agreement_id');
    }

    public function test_the_work_plan_is_built_on_the_approved_budget_one_plan_a_program(): void
    {
        $budget = $this->approvedBudget();
        Budget::create(['fiscal_year' => '2084/85', 'title' => 'Not yet', 'status' => 'draft', 'incomes' => [], 'sectors' => [], 'programs' => [['name' => 'Hidden program', 'amount' => 1, 'sector' => 0]]]);
        OfficeRecord::create(['module' => 'plans', 'title' => 'Old fire-line task', 'date' => '2026-07-01', 'status' => 'draft']);
        $bill = Invoice::record('expense', ['date' => '2026-08-06'], [['Saplings', 1, 12000]]);
        $bill->update(['pos' => ['budget' => ['budget_id' => $budget->id, 'program' => 0, 'label' => 'Plantation']]]);

        // Only approved budgets, their programs with the spending tagged to them, and the earlier records kept readable.
        $this->get(route('accounts.plans.index'))->assertOk()->assertSee('id="planForm"', false)->assertSee('nc-planning-subtabs', false)
            ->assertSee('Plantation')->assertDontSee('Hidden program')->assertSee('Old fire-line task')->assertSee('"spent":12000', false);

        $plan = ['estimate' => 55000, 'location' => 'Block 3', 'responsible' => 'Forest committee', 'start' => '2026-08-01', 'end' => '2026-12-30', 'progress' => 'ongoing', 'percent' => 40, 'target' => '5,000 saplings'];
        // A cost estimate that differs from the approved amount needs its reason.
        $this->post(route('accounts.plans.store', [$budget, 0]), $plan)->assertSessionHasErrors('reason');
        $this->post(route('accounts.plans.store', [$budget, 0]), ['percent' => 140, 'reason' => 'x'] + $plan)->assertSessionHasErrors('percent');
        $this->post(route('accounts.plans.store', [$budget, 0]), ['end' => '2026-07-01', 'reason' => 'x'] + $plan)->assertSessionHasErrors('end');
        $this->post(route('accounts.plans.store', [$budget, 0]), ['reason' => 'Fencing added'] + $plan)->assertSessionHasNoErrors()
            ->assertRedirect(route('accounts.plans.index', ['budget' => $budget->id, 'program' => 0]));
        $this->post(route('accounts.plans.store', [$budget, 1]), ['estimate' => 40000, 'progress' => 'not-started'])->assertSessionHasNoErrors();

        $plans = $budget->fresh()->plans;
        $this->assertSame(['Block 3', 'ongoing', 'Fencing added'], [$plans[0]['location'], $plans[0]['progress'], $plans[0]['reason']]);
        $this->assertEquals(55000, $plans[0]['estimate']);
        $this->assertCount(2, $plans);
        // The approved budget itself is not changed by the plan.
        $this->assertEquals(50000, $budget->fresh()->programs[0]['amount']);

        // No program, or a budget not approved: nothing to plan.
        $this->post(route('accounts.plans.store', [$budget, 9]), $plan)->assertSessionHasErrors('plan');
        $this->post(route('accounts.plans.store', [Budget::where('status', 'draft')->first(), 0]), $plan)->assertSessionHasErrors('plan');
    }

    public function test_assets_take_a_fund_and_links_and_are_coded_ast(): void
    {
        InvoiceSetting::current()->update(['funds' => [['name' => 'Forest development', 'percent' => 25]]]);
        $minute = $this->decision();
        $this->post(route('accounts.assets.store'), ['name' => 'Laptop', 'date' => '2026-08-01', 'kind' => 'asset', 'cost' => 80000, 'quantity' => 1, 'unit' => 'pcs',
            'ref_minute_id' => $minute->id, 'ref_note' => 'Bought as decided'])->assertSessionHasNoErrors();
        $asset = Asset::first();
        $this->assertSame(['AST-0001', $minute->id, 'Bought as decided'], [$asset->code, $asset->ref_minute_id, $asset->ref_note]);
        $act = fn ($action, $data) => $this->post(route('accounts.assets.act', [$asset, $action]), $data);

        $act('acquire', ['basis' => 'opening', 'date' => '2026-08-01', 'description' => 'Owned', 'fund' => 'No such fund'])->assertSessionHasErrors('fund');
        $act('acquire', ['basis' => 'opening', 'date' => '2026-08-01', 'description' => 'Owned', 'fund' => 'Forest development'])->assertSessionHasNoErrors()
            ->assertSessionHas('message', 'AST-0001 brought into the books');
        $act('depreciate', ['period' => '2026-08', 'amount' => 1000, 'date' => '2026-08-31', 'description' => 'Aug', 'fund' => 'Forest development'])->assertSessionHasNoErrors();
        $this->assertSame(['Forest development', 'Forest development'], $asset->events()->pluck('fund')->all());

        // The page's language decides the words.
        app()->setLocale('ne');
        $act('depreciate', ['period' => '2026-08', 'amount' => 1000, 'date' => '2026-08-31', 'description' => 'Again'])
            ->assertSessionHasErrors(['action' => '2026-08 को मूल्यह्रास पहिले नै चढेको छ।']);
        $this->get(route('accounts.assets.index'))->assertOk()->assertSee('Forest development')->assertSee('id="linkFold"', false);
    }

    public function test_asset_postings_by_staff_wait_for_approval_and_drafts_are_kept(): void
    {
        $user = fn ($name, array $perms) => tap(User::create(['name' => $name, 'email' => $name.'@example.com', 'phone' => '98'.random_int(10000000, 99999999), 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]),
            function ($u) use ($perms) { $u->forceFill(['office_id' => $this->office->id])->save(); $u->givePermissionTo($perms); });
        $clerk = $user('clerk', ['assets:view', 'assets:create', 'assets:edit']);
        $officer = $user('officer', ['assets:view', 'assets:edit', 'assets:approve']);
        $as = function ($u) { $this->flushSession(); return $this->actingAs($u)->withSession(['office_id' => $this->office->id]); };

        // A registration runs at once; the posting becomes APR-… and nothing is in the books yet.
        $as($clerk)->post(route('accounts.assets.store'), ['name' => 'Chair', 'date' => '2026-08-01', 'kind' => 'asset', 'cost' => 5000, 'quantity' => 1, 'unit' => 'pcs'])->assertSessionHasNoErrors();
        $asset = Asset::first();
        $as($clerk)->post(route('accounts.assets.act', [$asset, 'acquire']), ['basis' => 'opening', 'date' => '2026-08-01', 'description' => 'Owned'])
            ->assertSessionHasNoErrors()->assertSessionHas('alert-type', 'info');
        $this->assertSame(0, $asset->events()->count());
        $request = \App\Models\ApprovalRequest::first();
        $this->assertSame(['assets', 'acquire', 'pending'], [$request->module, $request->action, $request->status]);
        // What would be refused is refused at once, not filed.
        $as($clerk)->post(route('accounts.assets.act', [$asset, 'depreciate']), ['period' => '2026-08', 'amount' => 10, 'date' => '2026-08-31', 'description' => 'x'])->assertSessionHasErrors('action');
        $this->assertSame(1, \App\Models\ApprovalRequest::count());

        // Approved by the officer, it posts.
        $as($officer)->post(route('accounts.approval-requests.decide', $request), ['decision' => 'approve', 'note' => 'OK'])->assertSessionHasNoErrors();
        $this->assertSame('in-use', $asset->fresh()->status);
        $this->assertSame(1, $asset->events()->count());
        // The officer posts directly.
        $as($officer)->post(route('accounts.assets.act', [$asset, 'depreciate']), ['period' => '2026-08', 'amount' => 100, 'date' => '2026-08-31', 'description' => 'Aug'])->assertSessionHasNoErrors();
        $this->assertSame(2, $asset->events()->count());

        // A draft keeps the action and record, and goes when the registration is saved.
        $as($clerk)->post(route('accounts.office-drafts.store'), ['draft_module' => 'assets', '_action' => 'create', 'name' => 'Table'])->assertSessionHasNoErrors();
        $draft = \App\Models\OfficeDraft::where('module', 'assets')->first();
        $this->assertSame('Table', $draft->data['name']);
        $as($clerk)->get(route('accounts.assets.index'))->assertOk()->assertSee('id="draftFold"', false)->assertSee('approvalRequests', false);
        $as($clerk)->post(route('accounts.assets.store'), ['name' => 'Table', 'date' => '2026-08-01', 'kind' => 'asset', 'cost' => 1, 'quantity' => 1, 'unit' => 'pcs', 'draft_id' => $draft->id])->assertSessionHasNoErrors();
        $this->assertNull($draft->fresh());
    }
}
