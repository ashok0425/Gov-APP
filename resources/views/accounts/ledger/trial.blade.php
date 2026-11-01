@extends('layout.master')
@php
    $dr = fn ($n) => $n > 0.004 ? money($n, false) : '';
    $cr = fn ($n) => $n < -0.004 ? money(-$n, false) : '';
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Trial balance') }}</h1>
            <div class="lg-sub">{{ $period->label() }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.ledger.index') }}" class="btn btn-outline-secondary">{{ __('Chart of accounts') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print / PDF') }}</button>
        </div>
    </div>
    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead>
                    <tr><th rowspan="2">{{ __('Account') }}</th><th colspan="2" class="text-center">{{ __('Opening') }}</th><th colspan="2" class="text-center">{{ __('This period') }}</th><th colspan="2" class="text-center">{{ __('Closing') }}</th></tr>
                    <tr><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th></tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td><a href="{{ route('accounts.ledger.show', $row['account']) }}">{{ $row['account']->code }} — {{ __($row['account']->name) }}</a></td>
                        <td class="num">{{ $dr($row['opening']) }}</td><td class="num">{{ $cr($row['opening']) }}</td>
                        <td class="num">{{ $row['debit'] > 0 ? money($row['debit'], false) : '' }}</td><td class="num">{{ $row['credit'] > 0 ? money($row['credit'], false) : '' }}</td>
                        <td class="num">{{ $dr($row['closing']) }}</td><td class="num">{{ $cr($row['closing']) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>{{ __('Total') }}</td>
                        <td class="num">{{ money($rows->sum(fn ($r) => max(0, $r['opening'])), false) }}</td>
                        <td class="num">{{ money($rows->sum(fn ($r) => max(0, -$r['opening'])), false) }}</td>
                        <td class="num">{{ money($rows->sum('debit'), false) }}</td>
                        <td class="num">{{ money($rows->sum('credit'), false) }}</td>
                        <td class="num">{{ money($rows->sum(fn ($r) => max(0, $r['closing'])), false) }}</td>
                        <td class="num">{{ money($rows->sum(fn ($r) => max(0, -$r['closing'])), false) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
