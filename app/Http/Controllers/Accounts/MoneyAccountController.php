<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\MoneyAccount;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The office's own cash boxes, bank accounts and wallets. Each keeps its own
 * balance (see MoneyAccount); bills, collections and transfers name the one
 * the money went through. Added and edited here (settings) or straight from
 * Cash & bank ("+ नयाँ नगद / बैंक खाता", "विवरण"), which posts as JSON. One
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
        $this->guard();
        $account = MoneyAccount::create($this->validated($request));

        return $this->done($request, $account, __(':name added', ['name' => $account->label]));
    }

    public function update(Request $request, MoneyAccount $account)
    {
        $this->guard();
        // The details change; the kind stays (old entries were posted as it).
        $account->update(collect($this->validated($request, $account))->except($request->expectsJson() ? ['kind', 'status'] : [])->all());

        return $this->done($request, $account, __(':name saved', ['name' => $account->label]));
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

    /** Settings, or Cash & bank for whoever may record there. */
    protected function guard()
    {
        $user = Auth::user();
        abort_unless($user->can('settings:edit') || $user->can('cash:create'), 403);
    }

    protected function done(Request $request, MoneyAccount $account, $message)
    {
        if ($request->expectsJson()) {
            $ledger = $account->ensureLedger();

            return response()->json(['message' => $message, 'account' => [
                'id' => $account->id, 'ledger' => $ledger->id, 'label' => $account->label, 'kind' => $account->kind, 'complete' => $account->complete,
            ]]);
        }

        return back()->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function validated(Request $request, ?MoneyAccount $current = null)
    {
        $kind = $current && $request->expectsJson() ? $current->kind : $request->input('kind');
        $request->merge(['kind' => $kind]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(MoneyAccount::KINDS))],
            'name' => 'required|string|max:100',
            // A bank account is only offered with its bank and at least four digits of its number.
            'bank_name' => 'nullable|required_if:kind,bank|string|max:100',
            'holder' => [$request->expectsJson() ? 'required_if:kind,bank' : 'nullable', 'nullable', 'string', 'max:100'],
            'account_number' => ['nullable', 'required_if:kind,bank', 'string', 'max:50', 'regex:/^(?:\D*\d){4,}/'],
            'bank_account_type' => ['nullable', Rule::in(array_keys(MoneyAccount::BANK_TYPES))],
            'responsible' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:500',
            'status' => 'nullable|boolean',
        ], [
            'account_number.regex' => __('Give at least four digits of the account number.'),
            'holder.required_if' => __('Complete the bank name, account holder and account number.'),
        ]);

        // No two accounts by one name, nor the same bank account twice.
        $others = MoneyAccount::when($current, fn ($q) => $q->whereKeyNot($current->id))->get();
        $norm = fn ($v) => mb_strtolower(preg_replace('/\s+/', '', (string) $v));
        if ($others->contains(fn ($a) => $norm($a->name) === $norm($data['name']))) {
            throw ValidationException::withMessages(['name' => __('An account with this name already exists. Select it or use a distinct name.')]);
        }
        if ($data['kind'] === 'bank' && $others->contains(fn ($a) => $a->kind === 'bank' && $norm($a->bank_name) === $norm($data['bank_name']) && $norm($a->account_number) === $norm($data['account_number']))) {
            throw ValidationException::withMessages(['account_number' => __('This bank account is already registered. Select it from the shared list.')]);
        }
        if ($data['kind'] !== 'bank') {
            $data = array_merge($data, ['bank_account_type' => null]);
        }
        // The settings form sends its tick box; from Cash & bank a new account is on, an edited one keeps its state.
        $data['status'] = $request->expectsJson() && ! $request->has('status') ? ($current?->status ?? true) : $request->boolean('status');

        return $data;
    }
}
