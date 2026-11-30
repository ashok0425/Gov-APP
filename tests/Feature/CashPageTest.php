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
}
