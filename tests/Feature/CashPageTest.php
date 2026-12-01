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

        // The bank statement says 600: reconciled.
        $this->post(route('accounts.cash.reconcile'), ['account' => $bank->id, 'statement_date' => today()->toDateString(), 'statement_balance' => 600])->assertSessionHasNoErrors();
        $this->assertSame(0.0, BankReconciliation::firstOrFail()->difference);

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
            ->assertExactJson(['opening' => 0, 'received' => 1000, 'paid' => 300, 'book' => 700]);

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
}
