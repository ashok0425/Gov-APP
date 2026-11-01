@extends('layout.master')
@php
    $names = ['cash' => __('Cash in hand'), 'bank' => __('Bank balance'), 'digital' => __('QR / digital collection')];
    $cash = $days['cash'] ?? null;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Cash & bank') }}</h1>
            <div class="lg-sub">{{ __('Cash box, bank account and day closing') }}</div>
        </div>
        @can('cash:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#transferModal"><i class="fas fa-exchange-alt"></i> {{ __('Deposit / withdraw') }}</button>
        @endcan
    </div>

    <div class="lg-stats three">
        @foreach ($money as $key => $account)
            <a href="{{ route('accounts.ledger.show', $account) }}" class="lg-card">
                <div class="lg-stat-label">{{ $names[$key] }}</div>
                <div class="lg-stat-value {{ $closing[$key] < 0 ? 'lg-neg' : '' }}">{{ money($closing[$key]) }}</div>
                <small class="text-muted">{{ $account->code }} — {{ __($account->name) }}</small>
            </a>
        @endforeach
    </div>

    <div class="lg-grid lg-two">
        <div class="lg-card">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:8px">
                <h3 class="lg-title mb-0">{{ __('Day closing') }} — {{ bs_date($day) }}</h3>
                <form method="GET" class="d-flex" style="gap:6px">
                    <x-bs-date name="date" :value="$day" small />
                    <button class="btn btn-sm btn-outline-primary">{{ __('Show') }}</button>
                </form>
            </div>
            @if ($cash)
                <p class="text-muted">{{ __('Opening cash + cash received − cash paid = expected closing cash') }}</p>
                <div class="lg-totalrow"><span>{{ __('Opening cash') }}</span><b>{{ money($cash['opening']) }}</b></div>
                <div class="lg-totalrow"><span>{{ __('Received today') }}</span><b class="lg-pos">+ {{ money($cash['lines']->sum('debit')) }}</b></div>
                <div class="lg-totalrow"><span>{{ __('Paid today') }}</span><b class="lg-neg">− {{ money($cash['lines']->sum('credit')) }}</b></div>
                <div class="lg-totalrow big"><span>{{ __('Expected closing') }}</span><b>{{ money($cash['closing']) }}</b></div>
            @endif
        </div>
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Bank & QR on the day') }}</h3>
            @foreach (['bank', 'digital'] as $key)
                @isset($days[$key])
                    <div class="lg-totalrow"><span>{{ $names[$key] }} — {{ __('opening') }}</span><b>{{ money($days[$key]['opening']) }}</b></div>
                    <div class="lg-totalrow"><span class="pl-3">{{ __('In') }} / {{ __('Out') }}</span><b><span class="lg-pos">+{{ money($days[$key]['lines']->sum('debit'), false) }}</span> / <span class="lg-neg">−{{ money($days[$key]['lines']->sum('credit'), false) }}</span></b></div>
                    <div class="lg-totalrow mb-2"><span class="pl-3">{{ __('Closing') }}</span><b>{{ money($days[$key]['closing']) }}</b></div>
                @endisset
            @endforeach
        </div>
    </div>

    <div class="lg-card">
        <h3 class="lg-title">{{ __('Money moved on the day') }}</h3>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Account') }}</th><th>{{ __('Particulars') }}</th><th class="num">{{ __('In') }}</th><th class="num">{{ __('Out') }}</th></tr></thead>
                <tbody>
                @php $any = false; @endphp
                @foreach ($days as $key => $statement)
                    @foreach ($statement['lines'] as $line)
                        @php $any = true; @endphp
                        <tr>
                            <td>{{ $names[$key] }}</td>
                            <td>@if ($line['url'])<a href="{{ $line['url'] }}">{{ $line['label'] }}</a>@else{{ $line['label'] }}@endif <small class="text-muted">· {{ __($line['group']) }}</small></td>
                            <td class="num">{{ $line['debit'] > 0 ? money($line['debit'], false) : '' }}</td>
                            <td class="num">{{ $line['credit'] > 0 ? money($line['credit'], false) : '' }}</td>
                        </tr>
                    @endforeach
                @endforeach
                @unless ($any)
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No money moved on this day') }}</td></tr>
                @endunless
                </tbody>
            </table>
        </div>
    </div>
</div>

@can('cash:create')
<x-acc-modal id="transferModal" :title="__('Cash / bank transfer')" :action="route('accounts.cash.transfer')" :submit="__('Post')">
    <div class="row">
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('From') }}</label>
            <select name="from" class="form-control">
                @foreach ($money as $key => $account)
                    <option value="{{ $account->id }}" @selected(old('from', $money['cash']->id ?? null) == $account->id)>{{ $names[$key] }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('To') }}</label>
            <select name="to" class="form-control">
                @foreach ($money as $key => $account)
                    <option value="{{ $account->id }}" @selected(old('to', $money['bank']->id ?? null) == $account->id)>{{ $names[$key] }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Amount') }}</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}">
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Date') }}</label>
            <x-bs-date name="date" :value="old('date', today())" required />
        </div>
        <div class="col-12">
            <label class="form-label">{{ __('Narration') }}</label>
            <input type="text" name="narration" class="form-control" maxlength="255" value="{{ old('narration') }}">
        </div>
    </div>
</x-acc-modal>
@endcan
@endsection
