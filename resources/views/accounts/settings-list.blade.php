@extends('layout.master')
{{-- Tax rates ($kind = taxes) or receiving bank / wallet accounts ($kind = accounts): a list with add and edit. --}}
@php
    $taxes = $kind === 'taxes';
    $route = $taxes ? 'accounts.taxes' : 'accounts.money-accounts';
    $old = fn ($modal, $field, $value = null) => old('_modal') === $modal ? old($field) : $value;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $title }}</h1>
            <div class="lg-sub">{{ $sub }}</div>
        </div>
        <div class="lg-actions">
            @if (Auth::user()->isSuperAdmin())<a href="{{ route('accounts.settings.edit') }}" class="btn btn-outline-secondary">{{ __('Organization setup') }}</a>@endif
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addRowModal"><i class="fas fa-plus"></i> {{ $taxes ? __('Add tax rate') : __('Add account') }}</button>
        </div>
    </div>

    <div class="lg-card">
        <div class="lg-wrap">
            <table class="lg-table">
                <thead>
                    <tr>
                        @if ($taxes)
                            <th>{{ __('Name') }}</th><th class="num">{{ __('Rate') }}</th><th>{{ __('For') }}</th><th>{{ __('Valid') }}</th>
                        @else
                            <th>{{ __('Kind') }}</th><th>{{ __('Bank') }}</th><th>{{ __('Account name') }}</th><th>{{ __('Account number') }}</th>
                        @endif
                        <th>{{ __('Status') }}</th><th></th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @if ($taxes)
                            <td>{{ $row->name }}</td>
                            <td class="num">{{ $row->rate + 0 }}%</td>
                            <td>{{ __(\App\Models\TaxRate::APPLIES[$row->applies_to] ?? $row->applies_to) }}</td>
                            <td>{{ $row->valid_from ? bs_date($row->valid_from) : '…' }} – {{ $row->valid_to ? bs_date($row->valid_to) : '…' }}</td>
                        @else
                            <td>{{ __(\App\Models\MoneyAccount::KINDS[$row->kind] ?? $row->kind) }}</td>
                            <td>{{ $row->bank_name ?: '—' }}</td>
                            <td>{{ $row->name }}</td>
                            <td>{{ $row->account_number ?: '—' }}</td>
                        @endif
                        <td>{!! $row->status ? '<span class="badge badge-success">'.e(__('Active')).'</span>' : '<span class="badge badge-secondary">'.e(__('Off')).'</span>' !!}</td>
                        <td class="text-right" style="white-space:nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editRow{{ $row->id }}" title="{{ __('Edit') }}"><i class="fas fa-edit"></i></button>
                            <form method="POST" action="{{ route($route.'.destroy', $row) }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete :name?', ['name' => $row->label])) }})">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('Nothing added yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="lg-notice">
        {{ $taxes
            ? __('The POS offers the rates that are active, for sales, and in force today. A bill keeps the percentage it was made with.')
            : __('Bank, wallet and cheque payments at the POS name the account they were received into. A bank account needs its bank and at least four digits of the number.') }}
    </div>
</div>

@foreach ([null, ...$rows] as $row)
    @php $modal = $row ? 'editRow'.$row->id : 'addRowModal'; @endphp
    <x-acc-modal :id="$modal" :title="$row ? __('Edit :name', ['name' => $row->label]) : ($taxes ? __('Add tax rate') : __('Add account'))"
                 :action="$row ? route($route.'.update', $row) : route($route.'.store')" :method="$row ? 'PUT' : 'POST'">
        @if ($taxes)
            <div class="mb-2"><label class="form-label">{{ __('Name') }}</label>
                <input type="text" name="name" class="form-control" required maxlength="60" placeholder="VAT" value="{{ $old($modal, 'name', $row?->name) }}"></div>
            <div class="mb-2"><label class="form-label">{{ __('Rate') }} (%)</label>
                <input type="number" name="rate" step="0.01" min="0" max="100" class="form-control" required value="{{ $old($modal, 'rate', $row ? $row->rate + 0 : null) }}"></div>
            <div class="mb-2"><label class="form-label">{{ __('For') }}</label>
                <select name="applies_to" class="form-control" data-no-search>
                    @foreach (\App\Models\TaxRate::APPLIES as $value => $label)
                        <option value="{{ $value }}" @selected($old($modal, 'applies_to', $row?->applies_to ?? 'both') === $value)>{{ __($label) }}</option>
                    @endforeach
                </select></div>
            <div class="row">
                <div class="col-6 mb-2"><label class="form-label">{{ __('Valid from') }}</label>
                    <input type="date" name="valid_from" class="form-control" value="{{ $old($modal, 'valid_from', $row?->valid_from?->toDateString()) }}"></div>
                <div class="col-6 mb-2"><label class="form-label">{{ __('Valid to') }}</label>
                    <input type="date" name="valid_to" class="form-control" value="{{ $old($modal, 'valid_to', $row?->valid_to?->toDateString()) }}"></div>
            </div>
        @else
            <div class="mb-2"><label class="form-label">{{ __('Kind') }}</label>
                <select name="kind" class="form-control" data-no-search>
                    @foreach (\App\Models\MoneyAccount::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected($old($modal, 'kind', $row?->kind ?? 'bank') === $value)>{{ __($label) }}</option>
                    @endforeach
                </select></div>
            <div class="mb-2"><label class="form-label">{{ __('Bank') }}</label>
                <input type="text" name="bank_name" class="form-control" maxlength="100" placeholder="Nabil Bank / eSewa" value="{{ $old($modal, 'bank_name', $row?->bank_name) }}"></div>
            <div class="mb-2"><label class="form-label">{{ __('Account name') }}</label>
                <input type="text" name="name" class="form-control" required maxlength="100" value="{{ $old($modal, 'name', $row?->name) }}"></div>
            <div class="mb-2"><label class="form-label">{{ __('Account number') }}</label>
                <input type="text" name="account_number" class="form-control" maxlength="50" value="{{ $old($modal, 'account_number', $row?->account_number) }}"></div>
            {{-- As in Cash & bank: who holds the bank account, and its type. --}}
            <div class="mb-2"><label class="form-label">{{ __('Account holder') }}</label>
                <input type="text" name="holder" class="form-control" maxlength="100" value="{{ $old($modal, 'holder', $row?->holder) }}"></div>
            <div class="mb-2"><label class="form-label">{{ __('Bank account type') }}</label>
                <select name="bank_account_type" class="form-control" data-no-search>
                    <option value="">—</option>
                    @foreach (\App\Models\MoneyAccount::BANK_TYPES as $value => [$ne, $en])
                        <option value="{{ $value }}" @selected($old($modal, 'bank_account_type', $row?->bank_account_type) === $value)>{{ app()->getLocale() === 'ne' ? $ne : $en }}</option>
                    @endforeach
                </select></div>
        @endif
        <label class="mb-0"><input type="hidden" name="status" value="0"><input type="checkbox" name="status" value="1" @checked($old($modal, 'status', $row ? $row->status : true))> {{ __('Active') }}</label>
    </x-acc-modal>
@endforeach
@endsection
