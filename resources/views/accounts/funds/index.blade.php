@extends('layout.master')
@php
    $rows = old('funds', $funds->map(fn ($fund) => ['name' => $fund['name'], 'percent' => $fund['percent']])->all());
    // Always room for a couple more.
    $rows = array_merge($rows, array_fill(0, max(2, 4 - count($rows)), ['name' => '', 'percent' => '']));
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:8px">
        <h3 class="mb-0">{{ __('Fund split') }} <small class="text-muted h5">— {{ $period->label() }}</small></h3>
        <form method="GET" class="acc-filter">
            <select name="period" class="form-control form-control-sm" onchange="this.form.submit()">
                @foreach (\App\Support\Accounts\Period::presetLabels() as $key => $label)
                    <option value="{{ $key }}" @selected($period->preset === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">{{ __('Income received') }}: <strong>{{ money($base) }}</strong></div>
                <div class="card-body table-responsive">
                    <table class="table">
                        <thead><tr><th>{{ __('Fund') }}</th><th class="num">%</th><th class="num">{{ __('Amount') }}</th></tr></thead>
                        <tbody>
                            @foreach ($funds as $fund)
                                <tr>
                                    <td>{{ $fund['name'] }}</td>
                                    <td class="num">{{ $fund['percent'] + 0 }}%</td>
                                    <td class="num">{{ money($fund['amount'], false) }}</td>
                                </tr>
                            @endforeach
                            <tr class="text-muted">
                                <td>{{ __('General (not split)') }}</td>
                                <td class="num">{{ $generalPercent + 0 }}%</td>
                                <td class="num">{{ money($general, false) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <small class="text-muted">{{ __('Each fund is its share of the income actually received in the period.') }}</small>
                </div>
            </div>
        </div>
        @can('accounts:settings')
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">{{ __('Funds and their share') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('accounts.funds.update') }}">
                        @csrf
                        @method('PUT')
                        @foreach ($rows as $i => $row)
                            <div class="row mb-2">
                                <div class="col-8"><input type="text" name="funds[{{ $i }}][name]" class="form-control" value="{{ $row['name'] }}" placeholder="{{ __('e.g. Forest development fund') }}"></div>
                                <div class="col-4">
                                    <div class="input-group">
                                        <input type="number" step="0.01" min="0" max="100" name="funds[{{ $i }}][percent]" class="form-control" value="{{ $row['percent'] }}">
                                        <div class="input-group-append"><span class="input-group-text">%</span></div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                        @error('funds')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-primary">{{ __('Save') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @endcan
    </div>
</div>
@endsection
