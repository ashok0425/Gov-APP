<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\LedgerAccount;
use App\Models\Office;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Accounts\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vouchers in the Nepal Connect design: balanced lines per type, drafts, reversal by reason. */
class VouchersPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_vouchers_balance_suit_their_type_and_are_reversed_not_deleted(): void
    {
        InvoiceSetting::forget();
        LedgerAccount::forgetMade();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);

        $this->get(route('accounts.vouchers.index'))->assertOk()->assertSee('id="entryForm"', false);
        $cash = LedgerAccount::where('system', 'cash')->first();
        $income = LedgerAccount::where('system', 'other_income')->first();
        $expense = LedgerAccount::where('system', 'expense')->first();
        $date = today()->toDateString();

        // A receipt must bring money in; lines must balance.
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'lines' => [['account' => $expense->id, 'debit' => 100], ['account' => $income->id, 'credit' => 100]]])->assertSessionHasErrors('amount');
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'lines' => [['account' => $cash->id, 'debit' => 100], ['account' => $income->id, 'credit' => 90]]])->assertSessionHasErrors('amount');

        // Kept as a draft (unfinished is fine), then saved from it.
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'draft' => 1, 'lines' => [['account' => $cash->id, 'debit' => 500]]])->assertSessionHasNoErrors();
        $draft = Voucher::firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->post(route('accounts.vouchers.store'), ['type' => 'receipt', 'date' => $date, 'voucher_id' => $draft->id, 'narration' => 'Commission',
            'lines' => [['account' => $cash->id, 'debit' => 500], ['account' => $income->id, 'credit' => 500]]])->assertSessionHasNoErrors();
        $this->assertSame([1, 'posted'], [Voucher::count(), $draft->fresh()->status]);
        $balance = fn () => (new Ledger)->balances()[$cash->id]['closing'];
        $this->assertSame(500.0, $balance());

        // A posted voucher is not deleted; it is reversed with a reason.
        $this->delete(route('accounts.vouchers.destroy', $draft));
        $this->assertNotNull($draft->fresh());
        $this->post(route('accounts.vouchers.reverse', $draft), ['reason' => 'Booked twice'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $draft->fresh()->status);
        $this->assertSame(0.0, $balance());
        $this->get(route('accounts.vouchers.index'))->assertSee('Booked twice');
    }
}
