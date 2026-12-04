<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficesTest extends TestCase
{
    use RefreshDatabase;

    protected User $root;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();
        $this->seed(PermissionSeeder::class);

        $this->root = User::create([
            'name' => 'Root', 'email' => 'root@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
    }

    /** An office made the way the super admin makes one, with its admin login. */
    protected function office($name, array $modules = null)
    {
        $this->signIn($this->root)->post(route('offices.store'), [
            'name' => $name,
            'status' => 1,
            'modules' => $modules ?? array_keys(Office::MODULES),
            'admin_name' => "$name admin",
            'admin_email' => str($name)->slug().'@example.com',
            'admin_phone' => (string) random_int(9810000000, 9819999999),
            'admin_password' => 'secret123',
        ])->assertSessionHasNoErrors();

        $office = Office::where('name', $name)->firstOrFail();

        return [$office, $office->users()->firstOrFail()];
    }

    /**
     * Signs in as $user afresh. Jetstream's session check logs out a login
     * swapped in mid-session, which only a test ever does.
     */
    protected function signIn(User $user)
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    protected function bill(User $as, array $lines, $type = 'expense')
    {
        $this->signIn($as)->post(route('accounts.invoices.store'), [
            'type' => $type,
            'date' => today()->toDateString(),
            'lines' => $lines,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_parts_switched_on_later_reach_the_office_admin_but_not_its_staff(): void
    {
        // Made with only income and expenses.
        [$office, $admin] = $this->office('Ward Office', ['income', 'expense']);
        $this->signIn($admin)->get(route('accounts.minutes.index'))->assertNotFound();

        $this->signIn($this->root)->post(route('offices.users.store', $office), [
            'name' => 'Clerk', 'email' => 'clerk@ward.example', 'phone' => '9812345678', 'password' => 'secret123',
            'permissions' => ['income:view'],
        ]);
        $clerk = User::where('email', 'clerk@ward.example')->firstOrFail();

        // The super admin switches on the minute book and advances.
        $this->signIn($this->root)->put(route('offices.update', $office), [
            'name' => 'Ward Office', 'status' => 1, 'modules' => ['income', 'expense', 'minutes', 'advances'],
        ])->assertSessionHasNoErrors();

        $admin = $admin->fresh();
        $this->assertTrue($admin->can('minutes:edit') && $admin->can('advances:delete'));
        $this->signIn($admin)->get(route('accounts.minutes.index'))->assertOk();
        $this->signIn($admin)->get(route('accounts.advances.index'))->assertOk();
        $menu = $this->signIn($admin)->get('/dashboard')->getContent();
        $this->assertStringContainsString(route('accounts.minutes.index'), $menu);
        $this->assertStringContainsString(route('accounts.advances.index'), $menu);

        // Staff get it only when the super admin ticks it.
        $this->assertFalse($clerk->fresh()->can('minutes:view'));
    }

    public function test_each_office_sees_only_its_own_books(): void
    {
        [$forest, $ranger] = $this->office('Forest Group');
        [$school, $clerk] = $this->office('School');

        $bill = $this->bill($ranger, [['description' => 'Fence wire', 'quantity' => 2, 'rate' => 500]]);
        $this->assertSame($forest->id, $bill->office_id);
        $this->assertSame($forest->id, $bill->lines()->first()->office_id);

        // Numbers run per office: the school's first bill is BILL-0001 too.
        $this->assertSame('BILL-0001', $this->bill($clerk, [['description' => 'Chalk', 'quantity' => 1, 'rate' => 50]])->number);

        $this->signIn($clerk)->get(route('accounts.invoices.show', $bill))->assertNotFound();
        $this->get(route('accounts.invoices.index', ['type' => 'expense']))->assertOk()->assertDontSee('Fence wire');

        // Nor can it name another office's party on its own bill.
        $party = (new Party)->forceFill(['office_id' => $forest->id, 'type' => 'supplier', 'name' => 'Wire shop']);
        $party->save();
        $this->post(route('accounts.invoices.store'), [
            'type' => 'expense', 'date' => today()->toDateString(), 'party_id' => $party->id,
            'lines' => [['description' => 'X', 'quantity' => 1, 'rate' => 1]],
        ])->assertSessionHasErrors('party_id');
    }

    public function test_only_the_super_admin_manages_an_office_s_logins(): void
    {
        [$forest, $ranger] = $this->office('Forest Group');

        // The office admin: no logins page, no Employee screen, no menu entry.
        $this->signIn($ranger)->get(route('offices.users', $forest))->assertForbidden();
        $this->post(route('offices.users.store', $forest), [
            'name' => 'Clerk', 'email' => 'fclerk@example.com', 'phone' => '9825555555', 'password' => 'secret123',
        ])->assertForbidden();
        $this->get(route('access.index'))->assertForbidden();
        $this->post(route('access.store'), [
            'name' => 'Helper', 'email' => 'helper@example.com', 'phone' => '9822222222', 'password' => 'secret', 'status' => 1,
        ])->assertForbidden();
        $this->assertFalse($ranger->fresh()->can('user:create'));
        $this->assertSame(0, User::whereIn('email', ['fclerk@example.com', 'helper@example.com'])->count());
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('access.index'), false);

        // The super admin does it from the office.
        $this->signIn($this->root)->post(route('offices.users.store', $forest), [
            'name' => 'Clerk', 'email' => 'fclerk@example.com', 'phone' => '9825555555', 'password' => 'secret123',
            'permissions' => ['labour:view', 'labour:create'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($forest->id, User::where('email', 'fclerk@example.com')->value('office_id'));
    }

    public function test_after_logging_out_another_login_can_sign_in(): void
    {
        [, $ranger] = $this->office('Forest Group');
        $this->flushSession();
        auth()->logout();

        $this->post('/login', ['email' => 'root@example.com', 'password' => 'secret'])->assertRedirect(route('dashboard'));
        $this->get(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => $ranger->email, 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($ranger);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_an_office_s_logins_are_managed_from_the_office(): void
    {
        [$forest, $ranger] = $this->office('Forest Group');
        [$school] = $this->office('School');

        $this->signIn($this->root)->get(route('offices.users', $forest))->assertOk()->assertSee($ranger->email);

        $this->post(route('offices.users.store', $forest), [
            'name' => 'Accountant', 'email' => 'acc@example.com', 'phone' => '9823333333', 'password' => 'secret123',
            'permissions' => ['accounts:view', 'post:create', 'cms:edit', 'do:anything'],
        ])->assertSessionHasNoErrors();

        $accountant = User::where('email', 'acc@example.com')->firstOrFail();
        $this->assertSame($forest->id, $accountant->office_id);
        // The office's rows and, at the bottom, its website parts; never the site settings.
        $this->assertEqualsCanonicalizing(['accounts:view', 'post:create'], $accountant->getPermissionNames()->all());

        // Switched off, with one more permission and a new password.
        $this->put(route('offices.users.update', [$forest, $accountant]), [
            'name' => 'Accountant', 'email' => 'acc@example.com', 'phone' => '9823333333',
            'password' => 'newpass123', 'permissions' => ['accounts:view', 'income:edit'],
        ])->assertSessionHasNoErrors();
        $accountant->refresh();
        $this->assertFalse((bool) $accountant->status);
        $this->assertEqualsCanonicalizing(['accounts:view', 'income:edit'], $accountant->getPermissionNames()->all());
        $this->assertTrue(\Hash::check('newpass123', $accountant->password));

        // A login is reached only through its own office.
        $this->put(route('offices.users.update', [$school, $accountant]), ['name' => 'X'])->assertNotFound();
        $this->delete(route('offices.users.destroy', [$school, $accountant]))->assertNotFound();

        // The general staff page is for website staff only.
        $this->get(route('access.index'))->assertOk()->assertDontSee('acc@example.com');
        $this->get(route('access.edit', $accountant->id))->assertNotFound();

        $this->delete(route('offices.users.destroy', [$forest, $accountant]))->assertSessionHasNoErrors();
        $this->assertNull(User::find($accountant->id));
    }

    public function test_each_part_of_the_books_has_its_own_permissions(): void
    {
        [$forest] = $this->office('Forest Group');

        // A labour clerk: attendance and paying wages, nothing else.
        $this->signIn($this->root)->post(route('offices.users.store', $forest), [
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9824444444', 'password' => 'secret123',
            'permissions' => ['labour:view', 'labour:create'],
        ])->assertSessionHasNoErrors();
        $clerk = User::where('email', 'clerk@example.com')->firstOrFail();

        // No minute book, no day-wise work: monthly staff only.
        $this->signIn($clerk);
        // The staff page opens, with no attendance to mark.
        $this->get(route('accounts.labour.index'))->assertOk()->assertDontSee('id="attendanceForm"', false);
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'pay_type' => 'daily', 'rate' => 800])->assertSessionHasErrors('pay_type');
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Gita', 'pay_type' => 'monthly', 'rate' => 20000])->assertSessionHasNoErrors();
        $this->get(route('accounts.invoices.index', ['type' => 'income']))->assertForbidden();
        $this->get(route('accounts.stock.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Business dashboard');
        $this->get(route('accounts.settings.edit'))->assertForbidden();

        // The menu offers what they may open, and only that.
        // (Staff, attendance and payroll are one page; daily wage is not offered.)
        $this->get(route('accounts.labour.index'))->assertOk()
            ->assertSee('dayWork: false', false)
            ->assertDontSee(route('accounts.invoices.index', ['type' => 'income']), false)
            ->assertDontSee(route('accounts.stock.index'), false);

        // With the minute book, day work is taken on under a decision.
        $this->signIn($this->root)->put(route('offices.users.update', [$forest, $clerk]), [
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9824444444', 'status' => 1,
            'permissions' => ['labour:view', 'labour:create', 'minutes:view', 'minutes:create'],
        ])->assertSessionHasNoErrors();
        $this->signIn($clerk->fresh());
        $this->get(route('accounts.labour.index'))->assertOk();
        $this->post(route('accounts.minutes.store'), ['number' => '5', 'date' => today()->toDateString(), 'title' => 'Hire weeders']);
        $decision = \App\Models\Minute::withoutGlobalScope('office')->firstOrFail();
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'pay_type' => 'daily', 'rate' => 800])->assertSessionHasErrors('minute_id');
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Ram', 'pay_type' => 'daily', 'minute_id' => $decision->id, 'rate' => 800])->assertSessionHasNoErrors();
        $this->get(route('accounts.labour.index'))->assertOk()->assertSee('dayWork: true', false)->assertSee('"pay_type":"daily"', false)->assertSee('Hire weeders');

        // Income seen but not added: no new-income button, and posting is refused.
        $this->signIn($this->root)->put(route('offices.users.update', [$forest, $clerk]), [
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9824444444', 'status' => 1,
            'permissions' => ['income:view'],
        ])->assertSessionHasNoErrors();
        $this->signIn($clerk->fresh());
        $this->get(route('accounts.invoices.index', ['type' => 'income']))->assertOk()
            ->assertDontSee(route('accounts.invoices.create', ['type' => 'income']), false);
        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(),
            'lines' => [['description' => 'X', 'quantity' => 1, 'rate' => 1]],
        ])->assertForbidden();
    }

    public function test_the_grid_offers_only_the_parts_an_office_uses(): void
    {
        [$ward] = $this->office('Ward Office', ['income', 'expense']);

        $this->signIn($this->root)->get(route('offices.users', $ward))->assertOk()
            ->assertSee('value="income:create"', false)
            ->assertDontSee('value="labour:view"', false)
            ->assertDontSee('value="post:create"', false); // website posts are a module of their own, off here

        // Ticked anyway, a part the office does not use is not given.
        $this->post(route('offices.users.store', $ward), [
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'phone' => '9824444444', 'password' => 'secret123',
            'permissions' => ['income:view', 'labour:view'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['income:view'], User::where('email', 'clerk@example.com')->first()->getPermissionNames()->all());
    }

    public function test_a_super_admin_opens_an_office_before_its_books(): void
    {
        [$forest] = $this->office('Forest Group');

        $this->signIn($this->root)->get(route('dashboard'))->assertOk()->assertSee('class="ncdash"', false);

        $this->post(route('offices.open', $forest))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
        // No list of everything: the plain address goes to the business types.
        $this->get(route('offices.index'))->assertRedirect(route('business-types.index'));
        $this->get(route('offices.index', ['q' => 'Forest']))->assertOk()->assertSee('Forest Group');
    }

    public function test_switched_off_modules_are_gone(): void
    {
        // A small office: income and expenses, nothing else.
        [, $clerk] = $this->office('Ward Office', ['income', 'expense']);

        $this->signIn($clerk);
        $this->get(route('accounts.categories.index', ['type' => 'expense']))->assertNotFound();
        $this->get(route('accounts.parties.index', ['type' => 'supplier']))->assertNotFound();
        $this->get(route('accounts.reports.index'))->assertNotFound();

        // The form has no item box and no payee; lines are typed.
        $this->get(route('accounts.invoices.create', ['type' => 'expense']))->assertOk()
            ->assertDontSee('[account_item_id]', false)
            ->assertDontSee('name="party_id"', false)
            ->assertSee('acc-lines-plain', false);

        $bill = $this->bill($clerk, [['description' => 'Tea for meeting', 'quantity' => 1, 'rate' => 300]]);
        $this->assertNull($bill->lines()->first()->account_category_id);

        // Expenses only: income is not there at all.
        [, $keeper] = $this->office('Store', ['expense']);
        $this->signIn($keeper)->get(route('accounts.invoices.index', ['type' => 'income']))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('accounts.invoices.create', ['type' => 'income']), false);
    }

    public function test_a_bill_can_be_paid_item_by_item(): void
    {
        [, $ranger] = $this->office('Forest Group');

        $bill = $this->bill($ranger, [
            ['description' => 'Seedlings', 'quantity' => 100, 'rate' => 20],
            ['description' => 'Labour', 'quantity' => 5, 'rate' => 800],
            ['description' => 'Transport', 'quantity' => 1, 'rate' => 1000],
        ]);
        [$seedlings, $labour, $transport] = $bill->lines->all();
        $this->assertSame(7000.0, $bill->total);

        // Labour in full and half the transport: the payment is what they add to.
        $this->post(route('accounts.payments.store'), [
            'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'amount' => 1, 'method' => 'cash',
            'lines' => [$labour->id => 4000, $transport->id => 500],
        ])->assertSessionHasNoErrors();

        $this->assertSame(4500.0, $bill->fresh()->paid);
        $this->assertSame([0.0, 4000.0, 500.0], $bill->lines()->pluck('paid')->map(fn ($v) => (float) $v)->all());

        // More than an item still owes is turned away.
        $this->post(route('accounts.payments.store'), [
            'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'amount' => 1, 'method' => 'cash',
            'lines' => [$labour->id => 1],
        ])->assertSessionHasErrors('lines');

        // Any amount, no items picked: it settles the items in order.
        $this->post(route('accounts.payments.store'), [
            'invoice_id' => $bill->id, 'date' => today()->toDateString(), 'amount' => 2200, 'method' => 'cash',
        ])->assertSessionHasNoErrors();
        $this->assertSame([2000.0, 4000.0, 700.0], $bill->lines()->pluck('paid')->map(fn ($v) => (float) $v)->all());

        // Editing the bill keeps each payment on the item it paid.
        $this->put(route('accounts.invoices.update', $bill), [
            'date' => today()->toDateString(),
            'lines' => [
                ['id' => $seedlings->id, 'description' => 'Seedlings', 'quantity' => 120, 'rate' => 20],
                ['id' => $labour->id, 'description' => 'Labour', 'quantity' => 5, 'rate' => 800],
                ['id' => $transport->id, 'description' => 'Transport', 'quantity' => 1, 'rate' => 1000],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame([$seedlings->id, $labour->id, $transport->id], $bill->lines()->pluck('id')->all());
        $this->assertSame([2000.0, 4000.0, 700.0], $bill->lines()->pluck('paid')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(2400.0 - 2000.0 + 300.0, round($bill->fresh()->due, 2));

        $this->get(route('accounts.invoices.show', $bill))->assertOk()->assertSee(__('Pay by item'));
    }

    public function test_discount_and_tax_are_shared_over_the_items(): void
    {
        [, $ranger] = $this->office('Forest Group');

        $this->signIn($ranger)->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => today()->toDateString(), 'discount' => 100, 'tax_percent' => 13,
            'lines' => [
                ['description' => 'Timber', 'quantity' => 1, 'rate' => 700],
                ['description' => 'Firewood', 'quantity' => 1, 'rate' => 300],
            ],
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();
        // (1000 − 100) × 1.13 = 1017, shared 70/30.
        $this->assertSame(1017.0, $invoice->total);
        $this->assertSame([711.9, 305.1], $invoice->lines()->pluck('payable')->map(fn ($v) => (float) $v)->all());
    }
}
