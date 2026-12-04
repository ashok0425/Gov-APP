<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cash & bank in the Nepal Connect design: transfers kept as drafts, posted, reversed; bank reconciliation. */
class CashPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfers_draft_post_reverse_and_the_bank_is_reconciled(): void
    {
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        // 1,000 cash taken in on a sale.
        Office::within($office, fn () => Invoice::record('income', [], [['Rice', 1, 1000]], 1000));
        $this->get(route('accounts.cash.index'))->assertOk()->assertSee('id="entryForm"', false);
        $cash = LedgerAccount::where('system', 'cash')->first();
        $bank = LedgerAccount::where('system', 'bank')->first();
        $balance = fn ($account) => (new Ledger)->balances()[$account->id]['closing'];

        // Not more than is in the cash; a draft moves nothing.
        $move = ['from' => $cash->id, 'to' => $bank->id, 'date' => today()->toDateString()];
        $this->post(route('accounts.cash.transfer'), $move + ['amount' => 5000])->assertSessionHasErrors('amount');
        $this->post(route('accounts.cash.transfer'), $move + ['amount' => 600, 'draft' => 1])->assertSessionHasNoErrors();
        $draft = Voucher::firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertSame(1000.0, $balance($cash));

        // Posted from the draft.
        $this->post(route('accounts.cash.transfer'), $move + ['amount' => 600, 'voucher_id' => $draft->id, 'reference' => 'DEP-1'])->assertSessionHasNoErrors();
        $this->assertSame([400.0, 600.0], [$balance($cash), $balance($bank)]);
        $this->assertSame(1, Voucher::count());

        // The bank statement says 600: nothing ticked leaves a difference; ticking the deposit reconciles it.
        $rec = ['account' => $bank->id, 'statement_date' => today()->toDateString(), 'statement_balance' => 600];
        $this->post(route('accounts.cash.reconcile'), $rec)->assertSessionHasErrors('statement_balance');
        $key = collect($this->get(route('accounts.cash.index'))->viewData('accounts'))->firstWhere('id', $bank->id)['lines'][0]['key'];
        $this->post(route('accounts.cash.reconcile'), $rec + ['cleared' => [$key]])->assertSessionHasNoErrors();
        $saved = BankReconciliation::firstOrFail();
        $this->assertSame([0.0, 600.0, [$key]], [$saved->difference, $saved->cleared_balance, $saved->cleared_keys]);

        // Reversed with a reason: an opposite transfer posts, the money is back in cash.
        $this->post(route('accounts.cash.reverse', $draft), [])->assertSessionHasErrors('reason');
        $this->post(route('accounts.cash.reverse', $draft), ['reason' => 'Deposited twice'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $draft->fresh()->status);
        $this->assertSame([1000.0, 0.0], [$balance($cash), $balance($bank)]);
        $this->assertSame(2, Voucher::count());
        $this->get(route('accounts.cash.index'))->assertSee('Deposited twice');
    }

    public function test_the_daily_cash_count_the_summary_and_cheques_waiting_to_clear(): void
    {
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        Office::within($office, fn () => Invoice::record('income', [], [['Rice', 1, 1000]], 1000));
        $cash = LedgerAccount::where('system', 'cash')->first() ?? (function () { $this->get(route('accounts.cash.index')); return LedgerAccount::where('system', 'cash')->first(); })();
        $bank = LedgerAccount::where('system', 'bank')->first();
        $this->post(route('accounts.cash.transfer'), ['from' => $cash->id, 'to' => $bank->id, 'date' => today()->toDateString(), 'amount' => 300])->assertSessionHasNoErrors();

        // The books for today: nothing at the start, 1,000 in, 300 out, 700 at the end.
        $this->getJson(route('accounts.cash.count-figures', ['date' => today()->toDateString()]))->assertOk()
            ->assertJson(['opening' => 0, 'received' => 1000, 'paid' => 300, 'book' => 700, 'account' => $cash->id]);

        // Counted 650: a difference needs its reason; it posts nothing.
        $this->post(route('accounts.cash.count'), ['date' => today()->toDateString(), 'counted' => 650])->assertSessionHasErrors('note');
        $this->post(route('accounts.cash.count'), ['date' => today()->toDateString(), 'counted' => 650, 'note' => 'Change given short'])->assertSessionHasNoErrors();
        $count = \App\Models\CashCount::firstOrFail();
        $this->assertSame([700.0, 650.0, -50.0], [$count->book, $count->counted, $count->difference]);
        $this->assertSame(700.0, (new Ledger)->balances()[$cash->id]['closing']);
        // Matching the books needs no reason; a future day is refused.
        $this->post(route('accounts.cash.count'), ['date' => today()->toDateString(), 'counted' => 700])->assertSessionHasNoErrors();
        $this->post(route('accounts.cash.count'), ['date' => today()->addDay()->toDateString(), 'counted' => 700])->assertSessionHasErrors('date');

        // Summary: 1,000 in from outside today, nothing out, 300 moved between our own accounts.
        $page = $this->get(route('accounts.cash.index'))->assertOk()->assertSee('id="countFold"', false)->assertSee('id="chequesFold"', false);
        $page->assertSee('"today":{"in":1000,"out":0,"moved":300}', false);

        // A cheque taken on a sale shows here until it clears.
        Office::within($office, function () {
            $bill = Invoice::record('income', [], [['Oil', 1, 500]], 0);
            $bill->pos = ['cheque' => 500, 'reference' => 'CHQ-5'];
            $bill->save();
        });
        $this->get(route('accounts.cash.index'))->assertSee('"reference":"CHQ-5"', false);
    }

    public function test_each_registered_account_keeps_its_own_balance_and_is_added_from_cash_and_bank(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
        Office::within($office, fn () => Invoice::record('income', [], [['Rice', 1, 1000]], 1000));
        $this->get(route('accounts.cash.index'))->assertOk();

        // Added inline (JSON): a bank needs its bank, holder and number; it gets its own ledger at zero.
        $this->postJson(route('accounts.money-accounts.store'), ['kind' => 'bank', 'name' => 'Nabil', 'bank_name' => 'Nabil Bank', 'account_number' => '0123456789'])
            ->assertJsonValidationErrors('holder');
        $made = $this->postJson(route('accounts.money-accounts.store'), ['kind' => 'bank', 'name' => 'Nabil', 'bank_name' => 'Nabil Bank', 'holder' => 'Shop', 'account_number' => '0123456789', 'bank_account_type' => 'current'])
            ->assertOk()->json('account');
        $this->postJson(route('accounts.money-accounts.store'), ['kind' => 'bank', 'name' => 'Nabil 2', 'bank_name' => 'Nabil Bank', 'holder' => 'Shop', 'account_number' => '0123456789'])
            ->assertJsonValidationErrors('account_number');
        $box = $this->postJson(route('accounts.money-accounts.store'), ['kind' => 'cash', 'name' => 'Counter box', 'responsible' => 'Admin'])->assertOk()->json('account');
        $nabil = LedgerAccount::findOrFail($made['ledger']);
        $this->assertSame(['1002-01', 'asset'], [$nabil->code, $nabil->type]);
        $balance = fn ($id) => (new Ledger)->balances()[$id]['closing'];
        $this->assertSame(0.0, $balance($nabil->id));

        // Details edited in place; the kind stays.
        $this->putJson(route('accounts.money-accounts.update', $made['id']), ['kind' => 'cash', 'name' => 'Nabil main', 'bank_name' => 'Nabil Bank', 'holder' => 'Shop Pvt', 'account_number' => '0123456789'])->assertOk();
        $this->assertSame(['bank', 'Shop Pvt'], [\App\Models\MoneyAccount::find($made['id'])->kind, \App\Models\MoneyAccount::find($made['id'])->holder]);

        // Cash to the named bank: the money sits in that account, not the general bank.
        $cash = LedgerAccount::where('system', 'cash')->first();
        $this->post(route('accounts.cash.transfer'), ['from' => $cash->id, 'to' => $nabil->id, 'date' => today()->toDateString(), 'amount' => 400])->assertSessionHasNoErrors();
        $this->assertSame([600.0, 400.0, 0.0], [$balance($cash->id), $balance($nabil->id), $balance(LedgerAccount::where('system', 'bank')->first()->id)]);
        // A bank may go below zero (overdraft); a cash box may not.
        $this->post(route('accounts.cash.transfer'), ['from' => $box['ledger'], 'to' => $nabil->id, 'date' => today()->toDateString(), 'amount' => 1])->assertSessionHasErrors('amount');
        $this->post(route('accounts.cash.transfer'), ['from' => $nabil->id, 'to' => $box['ledger'], 'date' => today()->toDateString(), 'amount' => 450])->assertSessionHasNoErrors();
        $this->assertSame([-50.0, 450.0], [$balance($nabil->id), $balance($box['ledger'])]);

        // A collection into the named bank posts to its ledger.
        $sale = Office::within($office, fn () => Invoice::record('income', [], [['Oil', 1, 300]]));
        $this->post(route('accounts.receivables.store'), ['side' => 'receivable', 'invoice_id' => $sale->id, 'date' => today()->toDateString(), 'amount' => 300, 'method' => 'bank', 'money_account_id' => $made['id'], 'reference' => 'TXN-1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(250.0, $balance($nabil->id));

        // The cash box is counted on its own; up to 10 documents on a transfer.
        $this->getJson(route('accounts.cash.count-figures', ['date' => today()->toDateString(), 'account' => $box['ledger']]))->assertJson(['book' => 450, 'account' => $box['ledger']]);
        $files = collect(range(1, 11))->map(fn ($i) => \Illuminate\Http\UploadedFile::fake()->create("s$i.pdf", 10, 'application/pdf'))->all();
        $this->post(route('accounts.cash.transfer'), ['draft' => 1, 'files' => $files])->assertSessionHasErrors('files');
        $this->post(route('accounts.cash.transfer'), ['draft' => 1, 'files' => array_slice($files, 0, 2)])->assertSessionHasNoErrors();
        $this->assertCount(2, Voucher::where('status', 'draft')->firstOrFail()->files);

        $this->get(route('accounts.cash.index'))->assertOk()->assertSee('Counter box')->assertSee('id="accountDialog"', false);
    }
}
