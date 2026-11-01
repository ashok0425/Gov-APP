@php $mine = old('_modal') === $prefix; @endphp
<div class="row">
    <div class="col-4 mb-3">
        <label class="form-label">{{ __('Account code') }}</label>
        <input type="text" name="code" class="form-control" required maxlength="20" value="{{ $mine ? old('code') : $account->code }}">
    </div>
    <div class="col-8 mb-3">
        <label class="form-label">{{ __('Account name') }}</label>
        <input type="text" name="name" class="form-control" required maxlength="255" value="{{ $mine ? old('name') : $account->name }}">
    </div>
    <div class="col-6 mb-3">
        <label class="form-label">{{ __('Account type') }}</label>
        <select name="type" class="form-control" @disabled($account->system)>
            @foreach (\App\Models\LedgerAccount::TYPES as $key => $label)
                <option value="{{ $key }}" @selected(($mine ? old('type') : $account->type) === $key)>{{ __($label) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 mb-3">
        <label class="form-label">{{ __('Opening balance') }}</label>
        <input type="number" step="0.01" name="opening_balance" class="form-control" value="{{ $mine ? old('opening_balance') : ($account->opening_balance ?: '') }}">
        <small class="text-muted">{{ __('On its normal side; the other side goes to opening balance equity.') }}</small>
    </div>
    @if ($account->exists && ! $account->system)
        <div class="col-12">
            <input type="hidden" name="status" value="0">
            <label><input type="checkbox" name="status" value="1" @checked($account->status)> {{ __('In use') }}</label>
        </div>
    @endif
</div>
