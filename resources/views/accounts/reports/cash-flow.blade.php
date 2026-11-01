@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Cash flow') }}</h1>
            <div class="lg-sub">{{ __('Cash, bank and QR') }} · {{ $period->label() }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary">{{ __('Reports') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print / PDF') }}</button>
        </div>
    </div>
    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <table class="lg-table">
            <tbody>
                <tr><td><b>{{ __('Opening balance') }}</b></td><td class="num"><b>{{ money($flow['opening'], false) }}</b></td></tr>
                <tr><th colspan="2" class="bg-light">{{ __('Money in') }}</th></tr>
                @forelse ($flow['in'] as $group => $amount)
                    <tr><td class="pl-4">{{ __($group) }}</td><td class="num lg-pos">+ {{ money($amount, false) }}</td></tr>
                @empty
                    <tr><td class="pl-4 text-muted" colspan="2">{{ __('None') }}</td></tr>
                @endforelse
                <tr><td>{{ __('Total in') }}</td><td class="num">{{ money($flow['total_in'], false) }}</td></tr>
                <tr><th colspan="2" class="bg-light">{{ __('Money out') }}</th></tr>
                @forelse ($flow['out'] as $group => $amount)
                    <tr><td class="pl-4">{{ __($group) }}</td><td class="num lg-neg">− {{ money($amount, false) }}</td></tr>
                @empty
                    <tr><td class="pl-4 text-muted" colspan="2">{{ __('None') }}</td></tr>
                @endforelse
                <tr><td>{{ __('Total out') }}</td><td class="num">{{ money($flow['total_out'], false) }}</td></tr>
            </tbody>
            <tfoot><tr><td>{{ __('Closing balance') }}</td><td class="num">{{ money($flow['closing'], false) }}</td></tr></tfoot>
        </table>
    </div>
</div>
@endsection
