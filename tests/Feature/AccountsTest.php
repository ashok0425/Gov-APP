<?php

namespace Tests\Feature;

use App\Models\AccountCategory;
use App\Models\AccountItem;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();

        // Role 1 is let through everything by the Gate::before.
        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'phone' => '9800000000',
            'password' => bcrypt('secret'),
            'role' => 1,
            'status' => 1,
        ]);

        // The books belong to an office; the super admin works in this one.
        $this->office = Office::create(['name' => 'Test School']);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function invoice(array $overrides = [])
    {
        $category = AccountCategory::create(['type' => 'income', 'name' => 'Tuition']);
        $item = AccountItem::create(['account_category_id' => $category->id, 'name' => 'Grade 5 fee', 'rate' => 1500]);
        $party = Party::create(['type' => 'customer', 'name' => 'Sita', 'opening_balance' => 200]);

        $this->actingAs($this->admin)->post(route('accounts.invoices.store'), $overrides + [
            'type' => 'income',
            'party_id' => $party->id,
            'date' => today()->toDateString(),
            'discount' => 100,
            'tax_percent' => 10,
            'lines' => [
                ['account_item_id' => $item->id, 'description' => '', 'quantity' => 2, 'rate' => 1500],
                ['account_item_id' => '', 'description' => '', 'quantity' => 1, 'rate' => 0],
            ],
            'paid_now' => 1000,
            'payment_method' => 'cash',
        ])->assertRedirect();

        return [Invoice::firstOrFail(), $party, $category];
    }

    public function test_an_invoice_works_out_its_totals_and_takes_the_first_payment(): void
    {
        [$invoice, $party] = $this->invoice();

        // 3000 − 100 discount, + 10% tax on 2900.
        $this->assertSame(3000.0, $invoice->subtotal);
        $this->assertSame(3190.0, $invoice->total);
        $this->assertSame(1000.0, $invoice->paid);
        $this->assertSame('partial', $invoice->status);
        $this->assertSame('INV-0001', $invoice->number);
        // The blank second row is dropped; the item names the first.
        $this->assertSame(['Grade 5 fee'], $invoice->lines->pluck('description')->all());
        // Opening 200 + 3190 billed − 1000 received.
        $this->assertSame(2390.0, $party->fresh()->balance);
    }

    public function test_a_payment_from_the_party_page_settles_oldest_invoices_first(): void
    {
        [$invoice, $party] = $this->invoice();

        $this->post(route('accounts.payments.store'), [
            'party_id' => $party->id,
            'date' => today()->toDateString(),
            'amount' => 2500,
            'method' => 'bank',
        ])->assertSessionHasNoErrors();

        // 2190 clears the invoice; the 310 left over sits against the party.
        $this->assertSame(3190.0, $invoice->fresh()->paid);
        $this->assertSame(-110.0, $party->fresh()->balance);
    }

    public function test_a_bill_can_be_paid_in_instalments_and_shows_its_history(): void
    {
        [$invoice] = $this->invoice();

        foreach ([['2026-10-01', 1000, 'bank', 'TXN-1'], ['2026-10-05', 1190, 'cash', null]] as [$date, $amount, $method, $ref]) {
            $this->post(route('accounts.payments.store'), [
                'invoice_id' => $invoice->id, 'date' => $date, 'amount' => $amount, 'method' => $method, 'reference' => $ref,
            ])->assertSessionHasNoErrors();
        }

        // Still one invoice: three payments against it, nothing left to pay.
        $this->assertSame(1, Invoice::count());
        $invoice->refresh();
        $this->assertSame(3, $invoice->payments()->count());
        $this->assertSame(0.0, $invoice->due);
        $this->assertSame('paid', $invoice->status);

        $this->get(route('accounts.invoices.show', $invoice))->assertOk()
            ->assertSee('Payment history')->assertSee('TXN-1')->assertSee('Fully paid.');
        $this->get(route('accounts.invoices.print', $invoice))->assertOk()->assertSee('TXN-1');
    }

    public function test_item_options_never_share_the_rate_box_attribute(): void
    {
        // The line script finds the Rate box by [data-rate]; an <option>
        // carrying the same attribute sits earlier in the row and was picked
        // up instead, so typed rates were ignored and totals stuck.
        $this->invoice();

        $html = $this->get(route('accounts.invoices.create', ['type' => 'income']))->assertOk()->getContent();
        $this->assertStringContainsString('data-price="1500"', $html);
        $this->assertDoesNotMatchRegularExpression('/<option[^>]*data-rate/', $html);
    }

    public function test_an_item_can_be_added_from_the_invoice_form(): void
    {
        $category = AccountCategory::create(['type' => 'expense', 'name' => 'Salaries']);
        $this->actingAs($this->admin);

        // Into an existing category.
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'account_category_id' => $category->id, 'name' => 'Driver salary', 'rate' => 15000, 'unit' => 'month',
        ])->assertCreated()->assertJson(['label' => 'Driver salary (month)', 'rate' => 15000, 'category' => ['id' => $category->id]]);

        // Into a category typed on the spot.
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'new_category' => 'Fuel', 'name' => 'Diesel',
        ])->assertCreated()->assertJsonPath('category.name', 'Fuel');
        $this->assertSame('expense', AccountCategory::where('name', 'Fuel')->value('type'));

        // A category from the other side of the books is refused.
        $income = AccountCategory::create(['type' => 'income', 'name' => 'Fees']);
        $this->postJson(route('accounts.items.quick'), [
            'type' => 'expense', 'account_category_id' => $income->id, 'name' => 'Wrong side',
        ])->assertStatus(422);

        // The purchase form offers the button and the box (expenses are typed in).
        $this->get(route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']))->assertOk()
            ->assertSee('newItemModal', false)->assertSee('Driver salary');
    }

    public function test_the_items_page_has_income_and_expense_tabs(): void
    {
        // An office that keeps products manages its goods there instead.
        $this->actingAs($this->admin)->get(route('accounts.items.index', ['type' => 'expense']))
            ->assertRedirect(route('accounts.products.index'));
        $this->get(route('accounts.items.create', ['type' => 'income']))->assertRedirect(route('accounts.products.index'));

        $this->office->update(['modules' => collect(\App\Models\Office::MODULES)->keys()->reject(fn ($key) => $key === 'inventory')->values()->all()]);

        $this->get(route('accounts.items.index', ['type' => 'expense']))->assertOk()
            ->assertSee('nav-tabs', false)->assertSee('Sales Items')->assertSee('Purchase Items');
    }

    public function test_the_list_offers_pay_only_on_bills_still_due(): void
    {
        [$invoice] = $this->invoice();

        $this->get(route('accounts.invoices.index', ['type' => 'income', 'period' => 'all']))
            ->assertSee('data-invoice="'.$invoice->id.'"', false);

        $this->post(route('accounts.payments.store'), [
            'invoice_id' => $invoice->id, 'date' => today()->toDateString(), 'amount' => $invoice->due, 'method' => 'cash',
        ]);

        $this->get(route('accounts.invoices.index', ['type' => 'income', 'period' => 'all']))
            ->assertDontSee('data-invoice="'.$invoice->id.'"', false);
    }

    public function test_a_payment_cannot_exceed_what_is_due_on_the_invoice(): void
    {
        [$invoice] = $this->invoice();

        $this->post(route('accounts.payments.store'), [
            'invoice_id' => $invoice->id,
            'date' => today()->toDateString(),
            'amount' => 5000,
            'method' => 'cash',
        ])->assertSessionHasErrors('amount');
    }

    public function test_every_screen_opens(): void
    {
        [$invoice, $party, $category] = $this->invoice();

        $this->actingAs($this->admin);

        foreach ([
            route('dashboard'),
            route('dashboard', ['period' => 'all']),
            route('accounts.categories.index', ['type' => 'income']),
            route('accounts.categories.create', ['type' => 'expense']),
            route('accounts.categories.edit', $category),
            route('accounts.items.edit', $category->items->first()),
            route('accounts.parties.index', ['type' => 'customer', 'due' => 'due']),
            route('accounts.parties.create', ['type' => 'supplier']),
            route('accounts.parties.index', ['type' => 'supplier', 'role' => 'employee']),
            route('accounts.parties.show', $party),
            route('accounts.parties.edit', $party),
            route('accounts.invoices.index', ['type' => 'income', 'status' => 'partial', 'q' => 'Sita']),
            route('accounts.invoices.create', ['type' => 'expense']),
            route('accounts.invoices.show', $invoice),
            route('accounts.invoices.edit', $invoice),
            route('accounts.invoices.print', $invoice),
            route('accounts.reports.index', ['period' => 'this_year', 'group' => 'weekly']),
            route('accounts.reports.index', ['from' => today()->subDays(3)->toDateString(), 'to' => today()->toDateString()]),
            route('accounts.settings.edit'),
            route('accounts.settings.edit', ['tab' => 'invoice']),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_exports_are_excel_workbooks(): void
    {
        $this->invoice();

        foreach ([
            route('accounts.invoices.export', ['type' => 'income']),
            route('accounts.parties.export', ['type' => 'customer']),
            route('accounts.reports.export', ['period' => 'this_month', 'group' => 'daily']),
        ] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($response->getFile()->getPathname()) === true);
            $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
        }
    }

    public function test_an_edit_cannot_drop_the_total_below_what_was_paid(): void
    {
        [$invoice] = $this->invoice();

        $this->put(route('accounts.invoices.update', $invoice), [
            'date' => today()->toDateString(),
            'lines' => [['description' => 'Smaller', 'quantity' => 1, 'rate' => 500]],
        ])->assertSessionHasErrors('lines');
    }

    public function test_an_invoice_keeps_named_pictures(): void
    {
        Storage::fake('public');

        [$invoice] = $this->invoice([
            'new_attachments' => [
                ['file' => UploadedFile::fake()->image('bill.jpg'), 'name' => 'Bill'],
                ['file' => UploadedFile::fake()->image('scan-0042.png'), 'name' => ''],
                // A row nobody picked a file for is skipped.
                ['name' => 'Nothing'],
            ],
        ]);

        $this->assertSame(['Bill', 'scan-0042'], $invoice->attachments->pluck('name')->all());
        $invoice->attachments->each(fn ($a) => Storage::disk('public')->assertExists($a->path));
        $this->get(route('accounts.invoices.show', $invoice))->assertOk()->assertSee('scan-0042');
        $this->get(route('accounts.invoices.edit', $invoice))->assertOk()->assertSee('Bill');

        [$bill, $scan] = $invoice->attachments;

        $this->put(route('accounts.invoices.update', $invoice), [
            'date' => today()->toDateString(),
            'lines' => [['description' => 'Fee', 'quantity' => 1, 'rate' => 5000]],
            'attachments' => [$scan->id => ['name' => 'Receipt']],
            'remove_attachments' => [$bill->id],
            'new_attachments' => [['file' => UploadedFile::fake()->image('cheque.jpg'), 'name' => 'Cheque']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Receipt', 'Cheque'], $invoice->attachments()->pluck('name')->all());
        // Removed from the bill, kept on disk: deletes are soft.
        $this->assertSoftDeleted($bill);
        Storage::disk('public')->assertExists($bill->path);

        $this->put(route('accounts.invoices.update', $invoice), [
            'date' => today()->toDateString(),
            'lines' => [['description' => 'Fee', 'quantity' => 1, 'rate' => 5000]],
            'new_attachments' => [['file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')]],
        ])->assertSessionHasErrors('new_attachments.0.file');

        $paths = $invoice->attachments()->pluck('path');
        $this->delete(route('accounts.invoices.destroy', $invoice));
        $this->assertSoftDeleted($invoice);
        $paths->each(fn ($path) => Storage::disk('public')->assertExists($path));
    }

    public function test_the_preview_shows_the_form_without_saving_it(): void
    {
        $this->actingAs($this->admin)->post(route('accounts.invoices.preview'), [
            'type' => 'expense',
            'date' => today()->toDateString(),
            'lines' => [['description' => 'March salary', 'quantity' => 1, 'rate' => 25000]],
        ])->assertOk()->assertSee('March salary')->assertSee('25,000.00')->assertSee('BILL-0001');

        $this->assertSame(0, Invoice::count());
    }

    public function test_the_settings_preview_uses_the_unsaved_form(): void
    {
        $this->actingAs($this->admin)->put(route('accounts.settings.preview'), [
            'business_name' => 'Shree Vidya School',
            'currency' => 'NPR',
            'income_prefix' => 'FEE-',
            'number_padding' => 3,
            'customer_label' => 'Student',
            'customer_label_plural' => 'Students',
            'supplier_label' => 'Payee',
            'supplier_label_plural' => 'Payees',
            'footer_note' => 'Thank you',
        ])->assertOk()
            ->assertSee('Shree Vidya School')
            ->assertSee('FEE-001')
            ->assertSee('Sample Customer')
            ->assertSee('(NPR)', false);

        // Nothing was saved.
        InvoiceSetting::forget();
        $this->assertNotSame('Shree Vidya School', InvoiceSetting::current()->business_name);
    }

    public function test_a_payee_keeps_its_role(): void
    {
        $this->actingAs($this->admin)->post(route('accounts.parties.store'), [
            'type' => 'supplier',
            'role' => 'landlord',
            'name' => 'Ram',
            'status' => 1,
        ])->assertRedirect();

        $this->assertSame('landlord', Party::firstOrFail()->role);
        $this->get(route('accounts.parties.index', ['type' => 'supplier', 'role' => 'landlord']))->assertSee('Ram');
        $this->get(route('accounts.parties.index', ['type' => 'supplier', 'role' => 'service']))->assertDontSee('Ram');

        // Staff are not payees: they are paid from the staff screen.
        $this->post(route('accounts.parties.store'), ['type' => 'supplier', 'role' => 'employee', 'name' => 'Hari', 'status' => 1])
            ->assertSessionHasErrors('role');
    }

    public function test_parties_are_always_customers_and_suppliers(): void
    {
        // The names are fixed: no setting changes them.
        $this->actingAs($this->admin)->put(route('accounts.settings.update'), [
            'tab' => 'business',
            'currency' => 'Rs.',
            'customer_label' => 'Student',
        ])->assertSessionHasNoErrors();

        $this->get(route('accounts.parties.index', ['type' => 'customer']))->assertSee('<span>Customers</span>', false)->assertDontSee('Students');
        $this->get(route('accounts.parties.index', ['type' => 'supplier']))->assertSee('<span>Suppliers</span>', false);
        $this->get(route('accounts.settings.edit'))->assertDontSee('name="customer_label"', false);

        // The invoice tab saves its own fields and leaves the business ones alone.
        $this->put(route('accounts.settings.update'), [
            'tab' => 'invoice',
            'income_prefix' => 'FEE-',
            'number_padding' => 3,
        ])->assertSessionHasNoErrors();

        InvoiceSetting::forget();
        $this->assertSame('FEE-', InvoiceSetting::current()->income_prefix);
    }

    public function test_the_demo_seeder_fills_the_books_once_and_every_screen_still_opens(): void
    {
        $this->seed(\Database\Seeders\AccountsSeeder::class);
        $counts = [Invoice::count(), \App\Models\Payment::count(), Party::count(), AccountItem::count()];
        $this->assertGreaterThan(40, $counts[0]);

        // A second run tops up nothing and doubles nothing.
        $this->seed(\Database\Seeders\AccountsSeeder::class);
        $this->assertSame($counts, [Invoice::count(), \App\Models\Payment::count(), Party::count(), AccountItem::count()]);

        // Every invoice's paid figure matches its payments.
        Invoice::with('payments')->get()->each(fn ($invoice) => $this->assertEqualsWithDelta($invoice->payments->sum('amount'), $invoice->paid, 0.001));

        InvoiceSetting::forget();
        $this->actingAs($this->admin);
        foreach ([
            route('dashboard', ['period' => 'this_year']),
            route('accounts.invoices.index', ['type' => 'income', 'period' => 'all']),
            route('accounts.invoices.index', ['type' => 'expense', 'status' => 'overdue', 'period' => 'all']),
            route('accounts.parties.index', ['type' => 'supplier', 'role' => 'employee']),
            route('accounts.parties.show', Party::where('name', 'Sita Thapa')->first()),
            route('accounts.reports.index', ['period' => 'all']),
            route('accounts.reports.export', ['period' => 'this_year', 'group' => 'monthly']),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_language_menu_switches_the_admin(): void
    {
        $this->actingAs($this->admin)
            ->from(route('dashboard'))
            ->get(route('locale.switch', 'ne'))
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertSee('बिक्री');
    }
}
