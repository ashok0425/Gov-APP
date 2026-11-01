@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $voucher->type_label }} {{ $voucher->number }}</h1>
            <div class="lg-sub">{{ bs_date($voucher->date) }} · {{ __('Posted by') }} {{ $voucher->creator?->name ?? '—' }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.vouchers.index') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print') }}</button>
            @can('vouchers:delete')
                <a href="{{ route('accounts.vouchers.destroy', $voucher) }}" class="btn btn-outline-danger delete_btn">{{ __('Delete') }}</a>
            @endcan
        </div>
    </div>
    <div class="lg-card">
        <table class="lg-table">
            <thead><tr><th>{{ __('Account') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th></tr></thead>
            <tbody>
            @foreach ($voucher->entries as $entry)
                <tr>
                    <td>@if ($entry->account)<a href="{{ route('accounts.ledger.show', $entry->account) }}">{{ $entry->account->display_name }}</a>@endif</td>
                    <td class="num">{{ $entry->debit > 0 ? money($entry->debit, false) : '' }}</td>
                    <td class="num">{{ $entry->credit > 0 ? money($entry->credit, false) : '' }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td>{{ __('Total') }}</td><td class="num">{{ money($voucher->entries->sum('debit'), false) }}</td><td class="num">{{ money($voucher->entries->sum('credit'), false) }}</td></tr></tfoot>
        </table>
        @if ($voucher->narration)<p class="mt-3 mb-0"><b>{{ __('Narration') }}:</b> {{ $voucher->narration }}</p>@endif
        @if ($voucher->minute)<p class="mt-2 mb-0">@include('accounts.partials.minute-link', ['minute' => $voucher->minute])</p>@endif
    </div>
</div>
@endsection
