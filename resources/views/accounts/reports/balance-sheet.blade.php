@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Balance sheet') }}</h1>
            <div class="lg-sub">{{ __('As of :date', ['date' => bs_date($asOf)]) }}</div>
        </div>
        <div class="lg-actions">
            <form method="GET" class="d-flex" style="gap:6px">
                <x-bs-date name="date" :value="$asOf" small />
                <button class="btn btn-sm btn-outline-primary">{{ __('Show') }}</button>
            </form>
            <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary btn-sm">{{ __('Reports') }}</a>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print / PDF') }}</button>
        </div>
    </div>
    <div class="lg-grid lg-two">
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Assets') }}</h3>
            <table class="lg-table">
                <tbody>
                @forelse ($sheet['assets'] as $row)
                    <tr><td>{{ $row['account']->code }} — {{ __($row['account']->name) }}</td><td class="num">{{ money($row['amount'], false) }}</td></tr>
                @empty
                    <tr><td colspan="2" class="text-muted">{{ __('None') }}</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr><td>{{ __('Total assets') }}</td><td class="num">{{ money($sheet['total_assets'], false) }}</td></tr></tfoot>
            </table>
        </div>
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Liabilities & capital') }}</h3>
            <table class="lg-table">
                <tbody>
                <tr><th colspan="2" class="bg-light">{{ __('Liabilities') }}</th></tr>
                @forelse ($sheet['liabilities'] as $row)
                    <tr><td>{{ $row['account']->code }} — {{ __($row['account']->name) }}</td><td class="num">{{ money($row['amount'], false) }}</td></tr>
                @empty
                    <tr><td colspan="2" class="text-muted">{{ __('None') }}</td></tr>
                @endforelse
                <tr><th colspan="2" class="bg-light">{{ __('Capital / equity') }}</th></tr>
                @foreach ($sheet['equity'] as $row)
                    <tr><td>{{ $row['account']->code }} — {{ __($row['account']->name) }}</td><td class="num">{{ money($row['amount'], false) }}</td></tr>
                @endforeach
                <tr><td>{{ $sheet['profit'] >= 0 ? __('Profit to date') : __('Loss to date') }}</td><td class="num {{ $sheet['profit'] < 0 ? 'lg-neg' : '' }}">{{ money($sheet['profit'], false) }}</td></tr>
                </tbody>
                <tfoot><tr><td>{{ __('Total liabilities & capital') }}</td><td class="num">{{ money($sheet['total_claims'], false) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
    @if (abs($sheet['total_assets'] - $sheet['total_claims']) > 0.01)
        <div class="alert alert-warning">{{ __('The two sides differ by :amount.', ['amount' => money($sheet['total_assets'] - $sheet['total_claims'])]) }}</div>
    @endif
</div>
@endsection
