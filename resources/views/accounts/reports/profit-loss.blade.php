@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Profit & loss') }}</h1>
            <div class="lg-sub">{{ $period->label() }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary">{{ __('Reports') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print / PDF') }}</button>
        </div>
    </div>
    <div class="lg-stats">
        <div class="lg-card"><div class="lg-stat-label">{{ __('Net sales') }}</div><div class="lg-stat-value">{{ money($pl['net_sales']) }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Cost of goods sold') }}</div><div class="lg-stat-value">{{ money($pl['cogs']) }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Gross profit') }}</div><div class="lg-stat-value {{ $pl['gross'] < 0 ? 'lg-neg' : 'lg-pos' }}">{{ money($pl['gross']) }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ $pl['net'] >= 0 ? __('Net profit') : __('Net loss') }}</div><div class="lg-stat-value {{ $pl['net'] < 0 ? 'lg-neg' : 'lg-pos' }}">{{ money($pl['net']) }}</div></div>
    </div>
    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <table class="lg-table">
            <thead><tr><th>{{ __('Particulars') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Explanation') }}</th></tr></thead>
            <tbody>
                <tr><td>{{ __('Total sales') }}</td><td class="num">{{ money($pl['sales'], false) }}</td><td class="text-muted">{{ __('All sales bills') }}</td></tr>
                <tr><td>{{ __('Sales returns') }}</td><td class="num">− {{ money($pl['returns'], false) }}</td><td class="text-muted">{{ __('Goods customers brought back') }}</td></tr>
                <tr><td><b>{{ __('Net sales') }}</b></td><td class="num"><b>{{ money($pl['net_sales'], false) }}</b></td><td></td></tr>
                <tr><td>{{ __('Cost of goods sold') }}</td><td class="num">− {{ money($pl['cogs'], false) }}</td><td class="text-muted">{{ __('What the goods sold cost, at average purchase cost') }}</td></tr>
                <tr><td><b>{{ __('Gross profit') }}</b></td><td class="num {{ $pl['gross'] < 0 ? 'lg-neg' : 'lg-pos' }}"><b>{{ money($pl['gross'], false) }}</b></td><td class="text-muted">{{ __('Net sales − cost of goods sold') }}</td></tr>
                @foreach ($pl['other_income'] as $row)
                    <tr><td class="pl-4">+ {{ __($row['account']->name) }}</td><td class="num">{{ money($row['amount'], false) }}</td><td></td></tr>
                @endforeach
                @foreach ($pl['expenses'] as $row)
                    <tr><td class="pl-4">− {{ __($row['account']->name) }}</td><td class="num">{{ money($row['amount'], false) }}</td><td></td></tr>
                @endforeach
                <tr><td>{{ __('Running costs') }}</td><td class="num">− {{ money($pl['expenses']->sum('amount'), false) }}</td><td class="text-muted">{{ __('Rent, electricity, salary and the like') }}</td></tr>
            </tbody>
            <tfoot><tr><td>{{ $pl['net'] >= 0 ? __('Net profit') : __('Net loss') }}</td><td class="num {{ $pl['net'] < 0 ? 'lg-neg' : 'lg-pos' }}">{{ money($pl['net'], false) }}</td><td class="text-muted">{{ __('Gross profit + other income − running costs') }}</td></tr></tfoot>
        </table>
    </div>
</div>
@endsection
