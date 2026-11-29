<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\MoneyAccount;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The office's own bank accounts and wallets that money is received into.
 * The counter asks which one a bank, wallet or cheque payment went to. One
 * that payments name is switched off rather than deleted.
 */
class MoneyAccountController extends Controller
{
    use GuardsAccounts;

    public function index()
    {
        $this->allow('edit', 'settings');

        $used = Payment::whereNotNull('money_account_id')->distinct()->pluck('money_account_id')->all();

        return view('accounts.settings-list', [
            'kind' => 'accounts',
            'title' => __('Receiving accounts'),
            'sub' => __('Your bank accounts and wallets that payments are received into'),
            'rows' => MoneyAccount::orderBy('kind')->orderBy('name')->get()->each(fn ($a) => $a->used = in_array($a->id, $used, true)),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('edit', 'settings');
        $account = MoneyAccount::create($this->validated($request));

        return back()->with(['alert-type' => 'success', 'message' => __(':name added', ['name' => $account->label])]);
    }

    public function update(Request $request, MoneyAccount $account)
    {
        $this->allow('edit', 'settings');
        $account->update($this->validated($request));

        return back()->with(['alert-type' => 'success', 'message' => __(':name saved', ['name' => $account->label])]);
    }

    public function destroy(MoneyAccount $account)
    {
        $this->allow('edit', 'settings');

        if (Payment::where('money_account_id', $account->id)->exists()) {
            $account->update(['status' => false]);

            return back()->with(['alert-type' => 'warning', 'message' => __(':name has payments, so it was switched off instead.', ['name' => $account->label])]);
        }
        $account->delete();

        return back()->with(['alert-type' => 'success', 'message' => __(':name deleted', ['name' => $account->label])]);
    }

    protected function validated(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(MoneyAccount::KINDS))],
            'name' => 'required|string|max:255',
            // A bank account is only offered with its bank and at least four digits of its number.
            'bank_name' => 'nullable|required_if:kind,bank|string|max:255',
            'account_number' => ['nullable', 'required_if:kind,bank', 'string', 'max:40', 'regex:/^(?:\D*\d){4,}/'],
            'status' => 'nullable|boolean',
        ], [
            'account_number.regex' => __('Give at least four digits of the account number.'),
        ]);
        $data['status'] = $request->boolean('status');

        return $data;
    }
}
