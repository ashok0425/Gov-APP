@extends('layout.master')
@php
    $drcr = fn ($n) => abs($n) < 0.005 ? '—' : money(abs($n), false).' '.($n > 0 ? __('Dr') : __('Cr'));
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Ledger & accounts') }}</h1>
            <div class="lg-sub">{{ __('Chart of accounts and general ledger') }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.ledger.trial') }}" class="btn btn-outline-primary">{{ __('Trial balance') }}</a>
            @can('ledger:create')
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#accountModal"><i class="fas fa-plus"></i> {{ __('Add account') }}</button>
            @endcan
        </div>
    </div>

    <div class="lg-card">
        <h3 class="lg-title">{{ __('Chart of accounts') }}</h3>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Account code') }}</th><th>{{ __('Account name') }}</th><th>{{ __('Account type') }}</th><th>{{ __('Normal balance') }}</th><th class="num">{{ __('Balance today') }}</th><th></th></tr></thead>
                @foreach (\App\Models\LedgerAccount::TYPES as $type => $typeLabel)
                    @continue(! isset($groups[$type]))
                    <tbody>
                        <tr><th colspan="6" class="bg-light">{{ __($typeLabel) }}</th></tr>
                        @foreach ($groups[$type] as $account)
                            <tr class="{{ $account->status ? '' : 'text-muted' }}">
                                <td>{{ $account->code }}</td>
                                <td><a href="{{ route('accounts.ledger.show', $account) }}">{{ __($account->name) }}</a>
                                    @if ($account->system)<span class="lg-pill grey">{{ __('System') }}</span>@endif
                                    @if (! $account->status)<span class="lg-pill red">{{ __('Off') }}</span>@endif
                                </td>
                                <td>{{ $account->type_label }}</td>
                                <td>{{ $account->debit_normal ? __('Debit') : __('Credit') }}</td>
                                <td class="num">{{ $drcr($balances[$account->id]['closing'] ?? 0) }}</td>
                                <td class="text-right" style="white-space:nowrap">
                                    @can('ledger:edit')
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editAccount{{ $account->id }}"><i class="fas fa-edit"></i></button>
                                    @endcan
                                    @if (! $account->system)
                                        @can('ledger:delete')
                                            <a href="{{ route('accounts.ledger.destroy', $account) }}" class="btn btn-sm btn-outline-danger delete_btn"><i class="fas fa-trash"></i></a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    </div>
    <div class="lg-notice">{{ __('Double entry: every posted entry has equal debits and credits. Sales, purchases, payments, returns and stock adjustments post to the system accounts by themselves; vouchers post to any other account.') }}</div>
</div>

@can('ledger:create')
<x-acc-modal id="accountModal" :title="__('Add account')" :action="route('accounts.ledger.store')">
    @include('accounts.ledger.fields', ['account' => new \App\Models\LedgerAccount(['type' => 'expense']), 'prefix' => 'accountModal'])
</x-acc-modal>
@endcan
@can('ledger:edit')
    @foreach ($groups->flatten() as $account)
        <x-acc-modal :id="'editAccount'.$account->id" :title="__('Edit :name', ['name' => __($account->name)])" :action="route('accounts.ledger.update', $account)" method="PUT">
            @include('accounts.ledger.fields', ['account' => $account, 'prefix' => 'editAccount'.$account->id])
        </x-acc-modal>
    @endforeach
@endcan
@endsection
