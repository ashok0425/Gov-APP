@extends('layout.master')
@php
    $drcr = fn ($n) => abs($n) < 0.005 ? '0.00' : money(abs($n), false).' '.($n > 0 ? __('Dr') : __('Cr'));
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $account->code }} — {{ __($account->name) }}</h1>
            <div class="lg-sub">{{ $account->type_label }} · {{ __('General ledger') }} · {{ $period->label() }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.ledger.index') }}" class="btn btn-outline-secondary">{{ __('Chart of accounts') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print') }}</button>
        </div>
    </div>
    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Particulars') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th><th class="num">{{ __('Balance') }}</th></tr></thead>
                <tbody>
                    <tr class="bg-light"><td></td><td><b>{{ __('Opening balance') }}</b></td><td></td><td></td><td class="num"><b>{{ $drcr($statement['opening']) }}</b></td></tr>
                    @forelse ($statement['lines'] as $line)
                        <tr>
                            <td>{{ $line['date'] ? bs_date($line['date']) : '—' }}</td>
                            <td>@if ($line['url'])<a href="{{ $line['url'] }}">{{ $line['label'] }}</a>@else{{ $line['label'] }}@endif <small class="text-muted">· {{ __($line['group']) }}</small></td>
                            <td class="num">{{ $line['debit'] > 0 ? money($line['debit'], false) : '' }}</td>
                            <td class="num">{{ $line['credit'] > 0 ? money($line['credit'], false) : '' }}</td>
                            <td class="num">{{ $drcr($line['balance']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing posted in this period') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><td></td><td>{{ __('Closing balance') }}</td><td class="num">{{ money($statement['lines']->sum('debit'), false) }}</td><td class="num">{{ money($statement['lines']->sum('credit'), false) }}</td><td class="num">{{ $drcr($statement['closing']) }}</td></tr></tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
