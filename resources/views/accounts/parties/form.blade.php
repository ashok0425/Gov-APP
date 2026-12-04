@extends('layout.master')
@php $label = \App\Models\Party::label($party->type); @endphp
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">{{ $party->exists ? __('Edit :name', ['name' => $label]) : __('Add :name', ['name' => $label]) }}</h5>
        <a href="{{ $party->exists ? route('accounts.parties.show', $party) : route('accounts.parties.index', ['type' => $party->type]) }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ $party->exists ? route('accounts.parties.update', $party) : route('accounts.parties.store') }}">
            @csrf
            @if ($party->exists)
                @method('PUT')
                <input type="hidden" name="redirect_to" value="{{ request('back') }}">
            @endif
            <input type="hidden" name="type" value="{{ $party->type }}">

            <div class="row">
                @if ($party->type === 'supplier')
                    <div class="mb-3 col-md-3">
                        <label class="form-label">{{ __('Role') }}</label>
                        <select name="role" class="form-control">
                            @foreach (\App\Models\Party::ROLES as $key => $text)
                                <option value="{{ $key }}" @selected(old('role', $party->role ?? 'supplier') === $key)>{{ __($text) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="mb-3 {{ $party->type === 'supplier' ? 'col-md-5' : 'col-md-8' }}">
                    <label class="form-label">{{ __('Full name') }}</label>
                    <input type="text" name="name" class="form-control" required value="{{ old('name', $party->name) }}">
                </div>
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ $party->type === 'customer' ? __('Code / Roll / ID no.') : __('Code / Employee ID') }}</label>
                    <input type="text" name="code" class="form-control" value="{{ old('code', $party->code) }}">
                </div>
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Phone') }}</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $party->phone) }}">
                </div>
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Email') }}</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $party->email) }}">
                </div>
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('PAN / VAT') }}</label>
                    <input type="text" name="tax_number" class="form-control" value="{{ old('tax_number', $party->tax_number) }}">
                </div>
                <div class="mb-3 col-md-8">
                    <label class="form-label">{{ __('Address') }}</label>
                    <input type="text" name="address" class="form-control" value="{{ old('address', $party->address) }}">
                </div>
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Opening balance') }}</label>
                    <input type="number" step="0.01" name="opening_balance" class="form-control" value="{{ old('opening_balance', $party->opening_balance ?? 0) }}">
                    <small class="text-muted">
                        {{ $party->type === 'customer' ? __('Already owed by them before these books began. Negative for an advance.') : __('Already owed to them before these books began. Negative for an advance.') }}
                    </small>
                </div>
                @if ($party->type === 'customer')
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Credit limit') }}</label>
                    <input type="number" step="0.01" min="0" name="credit_limit" class="form-control" value="{{ old('credit_limit', $party->credit_limit) }}">
                    <small class="text-muted">{{ __('Most they may owe. Empty for no limit.') }}</small>
                </div>
                @endif
                <div class="mb-3 col-md-9">
                    <label class="form-label">{{ __('Note') }}</label>
                    <textarea name="note" class="form-control" rows="2">{{ old('note', $party->note) }}</textarea>
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="1" @selected(old('status', $party->status ?? true) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $party->status ?? true) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
                @if ($party->exists && $party->inUse())
                    {{-- Already on bills: a change needs its reason (kept in the change history; staff's waits for approval). --}}
                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Reason for change') }} *</label>
                        <input type="text" name="request_reason" maxlength="255" class="form-control" value="{{ old('request_reason') }}">
                        @error('request_reason')<small class="text-danger">{{ $message }}</small>@enderror
                        @error('correction_reason')<small class="text-danger">{{ $message }}</small>@enderror
                    </div>
                @endif
            </div>

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </form>
    </div>
</div>
@endsection
