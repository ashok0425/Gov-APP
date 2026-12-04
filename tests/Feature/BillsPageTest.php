<?php

namespace Tests\Feature;

use App\Models\AccountItem;
use App\Models\BillCorrection;
use App\Models\BillDraft;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\OfficeRecord;
use App\Models\Office;
use App\Models\Party;
use App\Models\StockProduct;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Sales and Purchases pages (Nepal Connect design), and the owner's approval of corrections. */
class BillsPageTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);
        $this->office = Office::create(['name' => 'Kirana Pasal', 'status' => 1]);
        $this->actingAs($this->admin)->withSession(['office_id' => $this->office->id]);
    }

    /** Signs in as $user afresh (a new session, as a real second login would have). */
    protected function as(User $user)
    {
        $this->flushSession();

        return $this->actingAs($user)->withSession(['office_id' => $this->office->id]);
    }

    /** [product, purchase item, sales item] */
    protected function product($name = 'Milk 1L', $cost = 80, $price = 100)
    {
        $this->post(route('accounts.products.store'), [
            'name' => $name, 'sku' => 'SKU-'.substr(md5($name), 0, 4), 'category' => 'Groceries', 'unit' => 'packet',
            'cost' => $cost, 'price' => $price, 'opening' => 0, 'min_stock' => 0,
        ])->assertSessionHasNoErrors();
        $product = StockProduct::where('name', $name)->firstOrFail();

        return [
            $product,
            AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'expense'))->firstOrFail(),
            AccountItem::where('stock_product_id', $product->id)->whereHas('category', fn ($q) => $q->where('type', 'income'))->firstOrFail(),
        ];
    }

    public function test_both_pages_open_with_the_design(): void
    {
        $this->get(route('accounts.bills.sales'))->assertOk()
            ->assertSee('admin/css/bills.css', false)->assertSee('id="billForm"', false)->assertSee('id="corrFold"', false);
        $this->get(route('accounts.bills.purchases'))->assertOk()->assertSee('name="bill_photo"', false);
        $this->get(route('dashboard'))->assertOk()->assertSee(route('accounts.bills.sales'), false);
    }

    public function test_a_purchase_brings_in_batches_and_a_sale_takes_the_soonest_expiry_first(): void
    {
        [$product, $buy, $sell] = $this->product();
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Dairy Co', 'status' => 1]);

        // Purchase: two batches, paid by cash.
        $this->post(route('accounts.bills.store', 'purchases'), [
            'type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'bill_number' => 'DC-55',
            'lines' => [
                ['account_item_id' => $buy->id, 'quantity' => 5, 'rate' => 80, 'batch' => 'LATE', 'expiry_date' => today()->addDays(30)->toDateString()],
                ['account_item_id' => $buy->id, 'quantity' => 3, 'rate' => 80, 'batch' => 'SOON', 'expiry_date' => today()->addDays(3)->toDateString()],
            ],
            'paid_now' => 640, 'method' => 'cash', 'issue' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounts.bills.purchases'));
        $purchase = Invoice::where('kind', 'purchase')->firstOrFail();
        $this->assertSame(['DC-55', 640.0, 640.0], [$purchase->bill_number, $purchase->total, $purchase->paid]);
        $this->assertSame(8.0, $product->fresh()->quantity);

        // Sale: 10% off, VAT 13% from the tax list, paid by wallet into a named account.
        $vat = TaxRate::create(['name' => 'VAT', 'rate' => 13, 'applies_to' => 'sales', 'status' => true]);
        $wallet = MoneyAccount::create(['kind' => 'wallet', 'name' => 'eSewa', 'status' => true]);
        $this->post(route('accounts.bills.store', 'sales'), [
            'type' => 'income', 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 4, 'rate' => 100]],
            'discount' => 10, 'discount_type' => 'percent', 'tax_rate_id' => $vat->id,
            'paid_now' => 406.8, 'method' => 'wallet', 'money_account_id' => $wallet->id, 'reference_note' => 'Order by phone', 'issue' => 1,
        ])->assertSessionHasNoErrors();

        $sale = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame([400.0, 40.0, 13.0, 406.8, 406.8], [$sale->subtotal, $sale->discount, $sale->tax_percent, $sale->total, $sale->paid]);
        $this->assertSame([['SOON', 3.0], ['LATE', 1.0]], $sale->lines->map(fn ($l) => [$l->batch, $l->quantity])->all());
        $this->assertSame(['online', $wallet->id], [$sale->payments->first()->method, $sale->payments->first()->money_account_id]);
        $this->assertSame('Order by phone', $sale->pos['reference_note']);
        $this->assertSame(4.0, $product->fresh()->quantity);

        // More than is saleable, or a wallet payment with no account: refused.
        $this->post(route('accounts.bills.store', 'sales'), ['type' => 'income', 'date' => today()->toDateString(), 'lines' => [['account_item_id' => $sell->id, 'quantity' => 9, 'rate' => 100]], 'paid_now' => 900, 'method' => 'cash'])
            ->assertSessionHasErrors('lines');
        $this->post(route('accounts.bills.store', 'sales'), ['type' => 'income', 'date' => today()->toDateString(), 'lines' => [['account_item_id' => $sell->id, 'quantity' => 1, 'rate' => 100]], 'paid_now' => 100, 'method' => 'wallet'])
            ->assertSessionHasErrors('money_account_id');

        // A cheque is noted, not counted as received.
        $ram = Party::create(['type' => 'customer', 'name' => 'Ram', 'status' => 1]);
        $bank = MoneyAccount::create(['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil', 'holder' => 'Shop', 'account_number' => '00123456', 'status' => true]);
        $this->post(route('accounts.bills.store', 'sales'), ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 1, 'rate' => 100]], 'paid_now' => 100, 'method' => 'cheque', 'money_account_id' => $bank->id, 'payment_reference' => 'CHQ-1', 'issue' => 1])
            ->assertSessionHasNoErrors();
        $cheque = Invoice::where('type', 'income')->latest('id')->first();
        $this->assertSame([0.0, 100.0, 'CHQ-1'], [$cheque->paid, $cheque->due, $cheque->pos['reference']]);

        // It clears: the money is booked into the bank account, on the day it cleared.
        $this->post(route('accounts.bills.cheque', $cheque), ['state' => 'cleared', 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $cheque->refresh();
        $paid = $cheque->payments()->latest('id')->first();
        $this->assertSame([100.0, 0.0, 0.0, 'cleared'], [$cheque->paid, $cheque->due, (float) $cheque->pos['cheque'], $cheque->pos['cheque_status']]);
        $this->assertSame(['cheque', $bank->id, 'CHQ-1'], [$paid->method, $paid->money_account_id, $paid->reference]);
        // Settled once only.
        $this->post(route('accounts.bills.cheque', $cheque), ['state' => 'cleared'])->assertSessionHasErrors('cheque');

        // One that comes back leaves the amount due and books nothing.
        $this->post(route('accounts.bills.store', 'sales'), ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $sell->id, 'quantity' => 1, 'rate' => 100]], 'paid_now' => 100, 'method' => 'cheque', 'money_account_id' => $bank->id, 'payment_reference' => 'CHQ-2', 'issue' => 1])
            ->assertSessionHasNoErrors();
        $bounced = Invoice::where('type', 'income')->latest('id')->first();
        $this->post(route('accounts.bills.cheque', $bounced), ['state' => 'returned'])->assertSessionHasNoErrors();
        $bounced->refresh();
        $this->assertSame([0.0, 100.0, 'returned', 0], [$bounced->paid, $bounced->due, $bounced->pos['cheque_status'], $bounced->payments()->count()]);

        $this->get(route('accounts.bills.sales'))->assertOk()->assertSee('"batch":"SOON"', false);
    }

    public function test_staff_ask_for_a_correction_and_the_owner_decides(): void
    {
        [$product, $buy, $sell] = $this->product('Rice', 50, 70);
        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'date' => today()->toDateString(), 'lines' => [['account_item_id' => $buy->id, 'quantity' => 10, 'rate' => 50]], 'paid_now' => 500, 'method' => 'cash', 'issue' => 1]);
        $ram = Party::create(['type' => 'customer', 'name' => 'Ram', 'status' => 1]);
        $this->post(route('accounts.bills.store', 'sales'), ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(), 'lines' => [['account_item_id' => $sell->id, 'quantity' => 2, 'rate' => 70]], 'paid_now' => 0, 'issue' => 1])
            ->assertSessionHasNoErrors();
        $sale = Invoice::where('type', 'income')->firstOrFail();
        $line = $sale->lines->first();

        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.com', 'phone' => '9811111111', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $staff->forceFill(['office_id' => $this->office->id])->save();
        $staff->givePermissionTo(['income:view', 'income:create', 'income:edit']);

        // Staff can no longer change an issued bill directly.
        $this->as($staff)->get(route('accounts.invoices.edit', $sale))->assertForbidden();

        // A reason is required; the request waits for the owner.
        $form = ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(), 'lines' => [['id' => $line->id, 'account_item_id' => $sell->id, 'quantity' => 3, 'rate' => 70]]];
        $this->post(route('accounts.bills.correct', $sale), $form)->assertSessionHasErrors('reason');
        $this->post(route('accounts.bills.correct', $sale), $form + ['reason' => 'Three were sold, not two'])->assertSessionHasNoErrors();
        $correction = BillCorrection::firstOrFail();
        $this->assertSame(['pending', 140.0], [$correction->status, $sale->fresh()->total]);
        $this->post(route('accounts.bill-corrections.approve', $correction))->assertForbidden();
        $this->post(route('accounts.bills.correct', $sale), $form + ['reason' => 'Again'])->assertSessionHasErrors('reason');

        // The owner approves: the bill and the stock change, the history keeps both.
        $this->as($this->admin)->post(route('accounts.bill-corrections.approve', $correction), ['note' => 'OK'])->assertRedirect(route('accounts.bills.sales'));
        $this->assertSame(['approved', 'OK'], [$correction->fresh()->status, $correction->fresh()->decision_note]);
        $this->assertSame(210.0, $sale->fresh()->total);
        $this->assertSame(7.0, $product->fresh()->quantity);
        $this->assertSame(140.0, (float) $correction->fresh()->before['total']);

        // A rejected one changes nothing.
        $this->as($staff)->post(route('accounts.bills.correct', $sale), ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(), 'reason' => 'Typo',
            'lines' => [['id' => $line->id, 'account_item_id' => $sell->id, 'quantity' => 1, 'rate' => 70]]]);
        $second = BillCorrection::latest('id')->first();
        $this->as($this->admin)->post(route('accounts.bill-corrections.reject', $second), ['note' => 'No'])->assertRedirect();
        $this->assertSame(['rejected', 210.0], [$second->fresh()->status, $sale->fresh()->total]);

        // The owner's own correction is made at once.
        $this->post(route('accounts.bills.correct', $sale), ['type' => 'income', 'party_id' => $ram->id, 'date' => today()->toDateString(), 'reason' => 'Price',
            'lines' => [['id' => $line->id, 'account_item_id' => $sell->id, 'quantity' => 3, 'rate' => 75]]])->assertSessionHasNoErrors();
        $this->assertSame(225.0, $sale->fresh()->total);
        $this->get(route('accounts.bills.sales'))->assertOk()->assertSee('Three were sold, not two');
    }

    public function test_the_staff_page_keeps_address_and_description(): void
    {
        $this->office->update(['modules' => array_merge($this->office->modules ?? [], ['labour'])]);
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Sita Thapa', 'pay_type' => 'monthly', 'rate' => 25000, 'work' => 'Accountant',
            'address' => 'Ward 4, Gulariya', 'note' => 'Keeps the cash book',
        ])->assertSessionHasNoErrors();

        $worker = \App\Models\Worker::where('name', 'Sita Thapa')->firstOrFail();
        $this->assertSame(['Ward 4, Gulariya', 'Keeps the cash book'], [$worker->address, $worker->note]);
        $this->get(route('accounts.labour.index'))->assertOk()
            ->assertSee('admin/css/bills.css', false)->assertSee('id="staffForm"', false)->assertSee('Ward 4, Gulariya');
    }

    public function test_income_and_expenses_take_one_amount_with_its_tax_as_in_the_reference(): void
    {
        $rentHead = \App\Models\AccountCategory::create(['type' => 'income', 'name' => 'Rent', 'status' => 1]);
        $rent = AccountItem::create(['account_category_id' => $rentHead->id, 'name' => 'Shop rent', 'rate' => 0, 'status' => 1]);
        $powerHead = \App\Models\AccountCategory::create(['type' => 'expense', 'name' => 'Utilities', 'status' => 1]);
        $power = AccountItem::create(['account_category_id' => $powerHead->id, 'name' => 'Electricity', 'rate' => 0, 'status' => 1]);
        $tenant = Party::create(['type' => 'customer', 'name' => 'Tenant Co', 'status' => 1]);
        $this->get(route('accounts.bills.income'))->assertOk()->assertSee('name="simple"', false)->assertSee('id="sTaxMode"', false);

        $base = ['type' => 'income', 'simple' => 1, 'date' => today()->toDateString(), 'party_id' => $tenant->id, 'source' => $rent->id, 'amount' => 10000];

        // The payer deducted 10% advance tax: 9,000 in cash settles the rest; the 1,000 is advance tax.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'withheld', 'tax_rate' => 10, 'withholding_type' => 'advance', 'withholding_reference' => 'eTDS-1',
            'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasNoErrors();
        $a = Invoice::latest('id')->first();
        $this->assertSame([10000.0, 10000.0, 0.0], [$a->total, $a->paid, $a->due]);
        $this->assertSame([9000.0, 1000.0], [(float) $a->payments()->where('method', 'cash')->sum('amount'), (float) $a->payments()->where('method', 'tds')->sum('amount')]);
        $this->assertSame(['withheld', 'eTDS-1', 'Shop rent'], [$a->pos['tax_mode'], $a->pos['withholding_reference'], $a->lines->first()->description]);

        // Tax collected on top: on the bill; part received.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'collected', 'tax_rate' => 13, 'receipt_state' => 'partial', 'received' => 5000, 'method' => 'cash'])->assertSessionHasNoErrors();
        $b = Invoice::latest('id')->first();
        $this->assertSame([11300.0, 1300.0, 5000.0, 6300.0], [$b->total, $b->tax_amount, $b->paid, $b->due]);
        // A part payment is less than what is owed.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'none', 'receipt_state' => 'partial', 'received' => 10000, 'method' => 'cash'])->assertSessionHasErrors('received');

        // Tax we pay ourselves: income unchanged, tax expense and tax payable; nothing received yet.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'self', 'tax_rate' => 5, 'receipt_state' => 'due'])->assertSessionHasNoErrors();
        $c = Invoice::latest('id')->first();
        $this->assertSame([10000.0, 0.0, 500.0], [$c->total, $c->paid, (float) $c->pos['self_tax']]);

        // An expense where we deducted 1.5%: owed to the tax office.
        $nea = Party::create(['type' => 'supplier', 'name' => 'NEA', 'status' => 1]);
        $this->post(route('accounts.bills.store', 'expenses'), ['type' => 'expense', 'simple' => 1, 'date' => today()->toDateString(), 'party_id' => $nea->id, 'source' => $power->id, 'amount' => 2000,
            'tax_mode' => 'withheld', 'tax_rate' => 1.5, 'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasNoErrors();
        $d = Invoice::latest('id')->first();
        $this->assertSame([2000.0, 2000.0, 30.0], [$d->total, $d->paid, (float) $d->payments()->where('method', 'tds')->sum('amount')]);
        // An income heading on the expenses page is refused.
        $this->post(route('accounts.bills.store', 'expenses'), ['type' => 'expense', 'simple' => 1, 'date' => today()->toDateString(), 'party_id' => $nea->id, 'source' => $rent->id, 'amount' => 10,
            'tax_mode' => 'none', 'receipt_state' => 'due'])->assertSessionHasErrors('source');

        // The books: cash is only what moved; the tax sits where it belongs.
        $ledger = new \App\Support\Accounts\Ledger;
        $closing = fn ($key) => (float) ($ledger->balances()->get($ledger->id($key))['closing'] ?? 0);
        $this->assertSame(9000.0 + 5000.0 - 1970.0, $closing('cash'));
        $this->assertSame(1000.0, $closing('advance_tax'));
        $this->assertSame(500.0, $closing('income_tax'));
        $this->assertSame(-30.0, $closing('tds_payable'));
        $this->assertSame(-(1300.0 + 500.0), $closing('tax'));
        $this->assertSame(-30000.0, $closing('other_income'));

        // A correction follows the new amount: the tax deducted is worked out again.
        $this->post(route('accounts.bills.correct', $a), array_merge($base, ['tax_mode' => 'withheld', 'tax_rate' => 10, 'withholding_type' => 'advance', 'receipt_state' => 'received',
            'amount' => 12000, 'reason' => 'Rent was 12,000']))->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame([12000.0, 1200.0, 10200.0], [$a->total, (float) $a->payments()->where('method', 'tds')->sum('amount'), $a->paid]);

        // काटिएको कर (रु.) typed from the certificate, with no rate: 750 withheld, 9,250 received.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'withheld', 'withheld_amount' => 750, 'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasNoErrors();
        $typed = Invoice::latest('id')->first();
        $this->assertSame([9250.0, 750.0], [(float) $typed->payments()->where('method', 'cash')->sum('amount'), (float) $typed->payments()->where('method', 'tds')->sum('amount')]);
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'withheld', 'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasErrors('tax_rate');
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'withheld', 'withheld_amount' => 10000, 'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasErrors('withheld_amount');

        // Tax added on top and some withheld by the payer, both on one entry: 11,300 billed, 500 withheld, 10,800 received.
        $this->post(route('accounts.bills.store', 'income'), $base + ['tax_mode' => 'collected', 'tax_rate' => 13, 'withheld_amount' => 500, 'receipt_state' => 'received', 'method' => 'cash'])->assertSessionHasNoErrors();
        $both = Invoice::latest('id')->first();
        $this->assertSame([11300.0, 1300.0, 11300.0, 0.0], [$both->total, $both->tax_amount, $both->paid, $both->due]);
        $this->assertSame([10800.0, 500.0], [(float) $both->payments()->where('method', 'cash')->sum('amount'), (float) $both->payments()->where('method', 'tds')->sum('amount')]);

        // ＋ नयाँ कर बनाउनुहोस् from the form: kept in the office's tax list and offered at once.
        $this->get(route('accounts.bills.income'))->assertSee('id="sNewTax"', false);
        $made = $this->postJson(route('accounts.taxes.store'), ['name' => 'House rent tax', 'rate' => 10, 'applies_to' => 'both', 'status' => 1])->assertCreated()->json();
        $this->assertSame(['House rent tax', 10.0], [$made['name'], (float) $made['rate']]);
        $this->get(route('accounts.bills.income'))->assertSee('House rent tax');
    }

    public function test_income_keeps_drafts_links_a_budget_programme_and_shows_the_references_figures(): void
    {
        $head = \App\Models\AccountCategory::create(['type' => 'income', 'name' => 'Rent', 'status' => 1]);
        $rent = AccountItem::create(['account_category_id' => $head->id, 'name' => 'Shop rent', 'rate' => 0, 'status' => 1]);

        // 1. Kept for later: nothing in the books, counted as a draft; an empty form is not kept.
        $this->post(route('accounts.bills.drafts.store', 'income'), ['simple' => 1, 'type' => 'income'])->assertSessionHasErrors('draft');
        $this->post(route('accounts.bills.drafts.store', 'income'), ['simple' => 1, 'type' => 'income', 'source' => $rent->id, 'amount' => 4000, 'date' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect(route('accounts.bills.income'));
        $draft = \App\Models\BillDraft::firstOrFail();
        $this->assertSame(['draft', '4000', 0], [$draft->status, (string) $draft->data['amount'], Invoice::count()]);
        // Saved again: the same draft, updated.
        $this->post(route('accounts.bills.drafts.store', 'income'), ['simple' => 1, 'type' => 'income', 'draft_id' => $draft->id, 'source' => $rent->id, 'amount' => 4500])->assertSessionHasNoErrors();
        $this->assertSame([1, '4500'], [\App\Models\BillDraft::count(), (string) $draft->fresh()->data['amount']]);
        $this->get(route('accounts.bills.income'))->assertOk()->assertSee('id="draftFold"', false)->assertSee('"status":"draft"', false);

        // 2. Completed: it becomes the entry and the draft is done with.
        $budget = \App\Models\Budget::create(['fiscal_year' => '2083/84', 'title' => 'Annual', 'opening' => 0, 'status' => 'approved',
            'incomes' => [['name' => 'Rent', 'amount' => 50000]], 'sectors' => [['name' => 'Office', 'amount' => 50000]], 'programs' => [['name' => 'Repairs', 'amount' => 20000, 'sector' => 0]]]);
        $tenant = Party::create(['type' => 'customer', 'name' => 'Tenant', 'status' => 1]);
        $entry = ['type' => 'income', 'simple' => 1, 'date' => today()->toDateString(), 'party_id' => $tenant->id, 'source' => $rent->id, 'amount' => 4500, 'tax_mode' => 'collected', 'tax_rate' => 13, 'receipt_state' => 'due'];
        $this->post(route('accounts.bills.store', 'income'), $entry + ['draft_id' => $draft->id, 'budget_program' => $budget->id.':0'])->assertSessionHasNoErrors();
        $income = Invoice::latest('id')->first();
        $this->assertSame(['completed', $income->id], [$draft->fresh()->status, $draft->fresh()->invoice_id]);

        // 4. The programme link is kept, and only a programme of an approved budget is taken.
        $this->assertSame([$budget->id, 0, '2083/84 / Office / Repairs'], [$income->pos['budget']['budget_id'], $income->pos['budget']['program'], $income->pos['budget']['label']]);
        $this->post(route('accounts.bills.store', 'income'), $entry + ['budget_program' => $budget->id.':5'])->assertSessionHasErrors('budget_program');
        $draftBudget = \App\Models\Budget::create(['fiscal_year' => '2084/85', 'title' => 'Next', 'opening' => 0, 'status' => 'draft', 'programs' => [['name' => 'X', 'amount' => 1, 'sector' => 0]]]);
        $this->post(route('accounts.bills.store', 'income'), $entry + ['budget_program' => $draftBudget->id.':0'])->assertSessionHasErrors('budget_program');
        // 5. The budget page shows what the programme came to.
        $this->get(route('accounts.budgets.index'))->assertOk()->assertSee('"actuals":{"0":{"income":4500', false);

        // 6. The figures: the amount before tax and the number of entries; drafts open.
        $page = $this->get(route('accounts.bills.income'))->assertOk();
        $page->assertSee('"net":4500', false);

        // 3. Cancelled with a reason, kept for history.
        $this->post(route('accounts.bills.drafts.store', 'income'), ['simple' => 1, 'type' => 'income', 'note' => 'Commission — figure to confirm'])->assertSessionHasNoErrors();
        $second = \App\Models\BillDraft::latest('id')->first();
        $this->post(route('accounts.bill-drafts.cancel', $second))->assertSessionHasErrors('reason');
        $this->post(route('accounts.bill-drafts.cancel', $second), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'Entered twice'], [$second->fresh()->status, $second->fresh()->cancel_reason]);
        $this->post(route('accounts.bill-drafts.cancel', $second), ['reason' => 'Again'])->assertNotFound();
    }

    public function test_income_and_expenses_take_typed_lines_and_corrections_need_approval(): void
    {
        $this->get(route('accounts.bills.income'))->assertOk()->assertSee('id="billForm"', false)->assertSee('side: "income"', false);
        $this->get(route('accounts.bills.expenses'))->assertOk()->assertSee('id="proofFile"', false);

        // Rent received: a typed line, paid in cash.
        $this->post(route('accounts.bills.store', 'income'), [
            'type' => 'income', 'date' => today()->toDateString(),
            'lines' => [['description' => 'Shop rent, Mangsir', 'quantity' => 1, 'rate' => 15000]],
            'paid_now' => 15000, 'method' => 'cash',
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounts.bills.income'));
        $income = Invoice::where('type', 'income')->firstOrFail();
        $this->assertSame(['other', 15000.0, 15000.0, 'Shop rent, Mangsir'], [$income->kind, $income->total, $income->paid, $income->lines->first()->description]);

        // Electricity bill: a typed line, paid from the bank, with the bill's photo.
        \Illuminate\Support\Facades\Storage::fake('public');
        $bank = MoneyAccount::create(['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil', 'holder' => 'Shop', 'account_number' => '00123456', 'status' => true]);
        $this->post(route('accounts.bills.store', 'expenses'), [
            'type' => 'expense', 'date' => today()->toDateString(), 'bill_number' => 'NEA-77',
            'lines' => [['description' => 'Electricity', 'quantity' => 1, 'rate' => 2300]],
            'paid_now' => 2300, 'method' => 'bank', 'money_account_id' => $bank->id,
            'bill_photo' => \Illuminate\Http\UploadedFile::fake()->image('nea.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounts.bills.expenses'));
        $expense = Invoice::where('type', 'expense')->firstOrFail();
        $this->assertSame(['expense', 2300.0, 'NEA-77', 1], [$expense->kind, $expense->paid, $expense->bill_number, $expense->attachments()->count()]);
        $this->assertSame($bank->id, $expense->payments()->first()->money_account_id);

        // Both are corrected through the owner, like sales and purchases.
        $staff = User::create(['name' => 'Staff', 'email' => 'staff2@example.com', 'phone' => '9822222222', 'password' => bcrypt('x'), 'role' => 2, 'status' => 1]);
        $staff->forceFill(['office_id' => $this->office->id])->save();
        $staff->givePermissionTo(['income:view', 'income:edit', 'expense:view', 'expense:edit']);
        $this->as($staff)->get(route('accounts.invoices.edit', $income))->assertForbidden();
        $this->as($staff)->get(route('accounts.invoices.edit', $expense))->assertForbidden();
        $this->post(route('accounts.bills.correct', $expense), ['type' => 'expense', 'date' => today()->toDateString(), 'reason' => 'Bill was 2,500',
            'lines' => [['id' => $expense->lines->first()->id, 'description' => 'Electricity', 'quantity' => 1, 'rate' => 2500]]])
            ->assertRedirect(route('accounts.bills.expenses'));
        $this->assertSame(['pending', 2300.0], [BillCorrection::latest('id')->first()->status, $expense->fresh()->total]);
        $this->as($this->admin)->post(route('accounts.bill-corrections.approve', BillCorrection::latest('id')->first()))->assertRedirect(route('accounts.bills.expenses'));
        $this->assertSame(2500.0, $expense->fresh()->total);
    }
    public function test_vat_13_is_offered_even_without_the_offices_own_tax_rates(): void
    {
        [, $buy] = $this->product('Sugar', 100, 150);
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Wholesaler', 'status' => 1]);
        $this->get(route('accounts.bills.purchases'))->assertOk()->assertSee('id="vatPick"', false);

        // कर सेटिङ / VAT १३%: 13% on the amount after discount.
        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'vat' => '13',
            'discount' => 100, 'lines' => [['account_item_id' => $buy->id, 'quantity' => 10, 'rate' => 100]], 'paid_now' => 0])->assertSessionHasNoErrors();
        $bill = Invoice::withSaved()->latest('id')->firstOrFail();
        $this->assertEquals([900.0, 13.0, 117.0, 1017.0], [$bill->subtotal - $bill->discount, (float) $bill->tax_percent, (float) $bill->tax_amount, (float) $bill->total]);

        // No tax (0%).
        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'vat' => '0',
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 1, 'rate' => 100]], 'paid_now' => 0])->assertSessionHasNoErrors();
        $this->assertEquals(100.0, (float) Invoice::withSaved()->latest('id')->first()->total);
    }

    public function test_the_bill_signature_lines_are_chosen_once_on_the_page(): void
    {
        [, $buy] = $this->product('Sugar', 100, 150);
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Wholesaler', 'status' => 1]);
        $this->get(route('accounts.bills.purchases'))->assertOk()->assertSee('id="signChecks"', false);

        // Only "prepared" and the money line: an unpaid bill prints "prepared" alone, a paid one both.
        $this->postJson(route('accounts.bills.signatures', 'purchases'), ['lines' => ['prepared', 'fundsPaid', 'nonsense']])->assertStatus(422);
        $this->postJson(route('accounts.bills.signatures', 'purchases'), ['lines' => ['prepared', 'fundsPaid']])->assertOk()->assertJson(['lines' => ['prepared', 'fundsPaid']]);
        InvoiceSetting::forget();
        $settings = InvoiceSetting::current();
        $this->assertSame(['Prepared by'], $settings->signLabels('purchases', false, false));
        $this->assertSame(['तयार गर्ने', 'रकम बुझ्ने'], $settings->signLabels('purchases', true, true));
        // Sales keep all five until chosen.
        $this->assertCount(5, $settings->signLabels('sales', true, true));

        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'issue' => 1,
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 1, 'rate' => 100]], 'paid_now' => 0])->assertSessionHasNoErrors();
        $bill = Invoice::withSaved()->latest('id')->firstOrFail();
        $html = $this->get(route('accounts.invoices.show', $bill))->assertOk()->getContent();
        $this->assertStringContainsString('Prepared by', $html);
        $this->assertStringNotContainsString('Goods received by', $html);
    }

    public function test_a_sale_is_saved_first_and_counts_nowhere_until_it_is_issued(): void
    {
        [$product, $buy, $sell] = $this->product('Sugar', 60, 90);
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Wholesaler', 'status' => 1]);
        $ram = Party::create(['type' => 'customer', 'name' => 'Ram', 'status' => 1]);

        // A purchase saved: no stock, no money, numbered in its own series; the page lists it.
        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 10, 'rate' => 60]], 'paid_now' => 0])->assertSessionHasNoErrors();
        $purchase = Invoice::withSaved()->firstOrFail();
        $this->assertSame(['PUR-0001', 'saved', 0.0, 0], [$purchase->number, $purchase->stage, $product->fresh()->quantity, Invoice::count()]);
        $this->get(route('accounts.bills.purchases'))->assertOk()->assertSee('"stage":"saved"', false);
        $this->get(route('accounts.receivables.index', ['side' => 'payable']))->assertOk()->assertDontSee('PUR-0001');

        // A second one saved can be deleted while it is a draft (not issued).
        $this->post(route('accounts.bills.store', 'purchases'), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 1, 'rate' => 60]], 'paid_now' => 0])->assertSessionHasNoErrors();
        $spare = Invoice::withSaved()->latest('id')->firstOrFail();
        $this->post(route('accounts.bills.discard', $spare))->assertSessionHasNoErrors()->assertRedirect(route('accounts.bills.purchases'));
        $this->assertSoftDeleted($spare);

        // Corrected freely while not issued; a correction request is refused.
        $this->post(route('accounts.bills.update', $purchase), ['type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(),
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 12, 'rate' => 60]], 'paid_now' => 200, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame([720.0, 0.0], [$purchase->fresh()->total, $purchase->fresh()->paid]);
        $this->post(route('accounts.bills.correct', $purchase), ['type' => 'expense', 'date' => today()->toDateString(), 'reason' => 'x',
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 1, 'rate' => 60]]])->assertSessionHasErrors('reason');

        // Issued: the stock comes in and the money paid is booked; issued once only.
        $this->post(route('accounts.bills.issue', $purchase))->assertSessionHasNoErrors();
        $purchase->refresh();
        $this->assertSame(['issued', 12.0, 200.0, 520.0], [$purchase->stage, $product->fresh()->quantity, $purchase->paid, $purchase->due]);
        $this->post(route('accounts.bills.issue', $purchase))->assertSessionHasErrors('issue');
        $this->post(route('accounts.bills.discard', $purchase))->assertSessionHasErrors('issue');

        // The rest paid from the bill, into a named account for a bank payment.
        $bank = MoneyAccount::create(['kind' => 'bank', 'name' => 'Main', 'bank_name' => 'Nabil', 'holder' => 'Shop', 'account_number' => '00123456', 'status' => true]);
        $this->post(route('accounts.bills.pay', $purchase), ['amount' => 600, 'date' => today()->toDateString(), 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('accounts.bills.pay', $purchase), ['amount' => 520, 'date' => today()->toDateString(), 'method' => 'bank'])->assertSessionHasErrors('money_account_id');
        $this->post(route('accounts.bills.pay', $purchase), ['amount' => 520, 'date' => today()->toDateString(), 'method' => 'bank', 'money_account_id' => $bank->id, 'reference' => 'TX-9'])->assertSessionHasNoErrors();
        $this->assertSame([720.0, 0.0], [$purchase->fresh()->paid, $purchase->fresh()->due]);

        // Paid out in cash from a named cash account: not more than that account holds.
        $till = MoneyAccount::create(['kind' => 'cash', 'name' => 'Till', 'status' => true]);
        $owed = Invoice::record('expense', ['kind' => 'purchase'], [['Sacks', 1, 300]]);
        $this->post(route('accounts.bills.pay', $owed), ['amount' => 300, 'date' => today()->toDateString(), 'method' => 'cash', 'money_account_id' => $till->id])
            ->assertSessionHasErrors('money_account_id');
        $this->post(route('accounts.bills.pay', $owed), ['amount' => 300, 'date' => today()->toDateString(), 'method' => 'cash', 'money_account_id' => $bank->id])
            ->assertSessionHasErrors('money_account_id');

        // A sale: the amount received must be written; credit needs a customer.
        $line = ['type' => 'income', 'date' => today()->toDateString(), 'lines' => [['account_item_id' => $sell->id, 'quantity' => 2, 'rate' => 90]]];
        $this->post(route('accounts.bills.store', 'sales'), $line)->assertSessionHasErrors('paid_now');
        $this->post(route('accounts.bills.store', 'sales'), $line + ['paid_now' => 0])->assertSessionHasErrors('party_id');

        // Two taxes, the second compound: 180 + 13% (23.40) + 1% of 203.40 (2.03).
        $vat = TaxRate::create(['name' => 'VAT', 'rate' => 13, 'applies_to' => 'both', 'status' => true]);
        $fee = TaxRate::create(['name' => 'Fee', 'rate' => 1, 'applies_to' => 'sales', 'status' => true]);
        $this->post(route('accounts.bills.store', 'sales'), $line + ['party_id' => $ram->id, 'paid_now' => 0,
            'taxes' => [['id' => $vat->id, 'basis' => 'net'], ['id' => $fee->id, 'basis' => 'compound']]])->assertSessionHasNoErrors();
        $sale = Invoice::withSaved()->where('type', 'income')->firstOrFail();
        $this->assertSame(['SAL-0001', 25.43, 205.43, 12.0], [$sale->number, $sale->tax_amount, $sale->total, $product->fresh()->quantity]);
        $this->assertSame(0.0, (float) Invoice::ofType('income')->sum('total'));
        $this->post(route('accounts.bills.issue', $sale))->assertSessionHasNoErrors();
        $this->assertSame([10.0, 205.43], [$product->fresh()->quantity, (float) Invoice::ofType('income')->sum('total')]);
        // The bill page no longer offers a direct edit.
        $this->get(route('accounts.invoices.show', $sale))->assertOk()->assertDontSee(route('accounts.invoices.edit', $sale), false);
    }

    public function test_numbering_follows_the_super_admins_prefix_and_income_prints_as_a_receipt(): void
    {
        $head = \App\Models\AccountCategory::create(['type' => 'income', 'name' => 'Rent', 'status' => 1]);
        $rent = AccountItem::create(['account_category_id' => $head->id, 'name' => 'Shop rent', 'rate' => 0, 'status' => 1]);
        $tenant = Party::create(['type' => 'customer', 'name' => 'Tenant', 'status' => 1]);
        $entry = ['type' => 'income', 'simple' => 1, 'date' => today()->toDateString(), 'party_id' => $tenant->id, 'source' => $rent->id, 'amount' => 1000, 'tax_mode' => 'none', 'receipt_state' => 'due'];

        $this->post(route('accounts.bills.store', 'income'), $entry)->assertSessionHasNoErrors();
        $income = Invoice::latest('id')->first();
        $this->assertSame('INC-0001', $income->number);
        // Payer required on income; the reference's own headings are offered and made on first use.
        $this->post(route('accounts.bills.store', 'income'), array_diff_key($entry, ['party_id' => 1]))->assertSessionHasErrors('party_id');
        $this->post(route('accounts.bills.store', 'income'), ['source' => 'fixed:stock_gain'] + $entry)->assertSessionHasNoErrors();
        $this->assertSame('स्टक मिलान लाभ', Invoice::latest('id')->first()->lines->first()->description);

        $this->get(route('accounts.invoices.print', ['invoice' => $income, 'sign' => 'prepared,received']))->assertOk()
            ->assertSee('INC-0001')->assertSee('Tenant')->assertDontSee('INVOICE');

        // A prefix set by the super admin is kept.
        InvoiceSetting::current()->update(['income_prefix' => 'KP-']);
        InvoiceSetting::forget();
        $this->post(route('accounts.bills.store', 'income'), $entry)->assertSessionHasNoErrors();
        $this->assertSame('KP-0001', Invoice::latest('id')->first()->number);
    }

    /** An agreement offered as a bill's reference shows its own text (office_records keeps it in "body"; there is no "summary" column). */
    public function test_the_bill_pages_offer_agreements_with_their_text(): void
    {
        OfficeRecord::create(['office_id' => $this->office->id, 'module' => 'agreements', 'date' => now()->toDateString(),
            'title' => 'Shop rent', 'reference' => 'AGR-7', 'body' => 'Rent of the ground floor shop for two years.', 'status' => 'registered']);

        foreach (['sales', 'purchases', 'income', 'expenses'] as $side) {
            $this->get(route('accounts.bills.'.$side))->assertOk()->assertSee('Rent of the ground floor shop for two years.');
        }
    }

    /** Sales and purchases keep an unfinished bill as a draft ("मस्यौदा राख्नुहोस्"), as the reference does; it books nothing until it is completed. */
    public function test_a_sale_or_purchase_can_be_kept_as_a_draft_and_completed_later(): void
    {
        [$product, $buy, $sell] = $this->product();
        $supplier = Party::create(['type' => 'supplier', 'name' => 'Dairy Co', 'status' => 1]);

        $this->get(route('accounts.bills.sales'))->assertOk()->assertSee('id="saveDraft"', false)->assertSee('id="draftFold"', false);
        $this->get(route('accounts.bills.purchases'))->assertOk()->assertSee('id="saveDraft"', false);

        // Nothing filled in: refused. The empty row the form always has is not something.
        $this->post(route('accounts.bills.drafts.store', 'purchases'), ['type' => 'expense', 'lines' => [['account_item_id' => '', 'quantity' => 1, 'rate' => '']]])
            ->assertSessionHasErrors('draft');

        $this->post(route('accounts.bills.drafts.store', 'purchases'), [
            'type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'bill_number' => 'DC-9',
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 5, 'rate' => 80], ['account_item_id' => '', 'quantity' => 1, 'rate' => '']],
        ])->assertSessionHasNoErrors();
        $draft = BillDraft::where('side', 'purchases')->firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertCount(1, $draft->data['lines']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0.0, (float) $product->fresh()->quantity);
        $this->get(route('accounts.bills.purchases'))->assertSee('DC-9');

        // Completed: the bill is made and the draft is done with.
        $this->post(route('accounts.bills.store', 'purchases'), [
            'type' => 'expense', 'party_id' => $supplier->id, 'date' => today()->toDateString(), 'bill_number' => 'DC-9', 'draft_id' => $draft->id,
            'lines' => [['account_item_id' => $buy->id, 'quantity' => 5, 'rate' => 80]], 'paid_now' => 400, 'method' => 'cash', 'issue' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('completed', $draft->fresh()->status);
        $this->assertSame(5.0, (float) $product->fresh()->quantity);

        // A sale draft too.
        $this->post(route('accounts.bills.drafts.store', 'sales'), ['type' => 'income', 'lines' => [['account_item_id' => $sell->id, 'quantity' => 2, 'rate' => 100]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, BillDraft::where('side', 'sales')->where('status', 'draft')->count());
    }
}
