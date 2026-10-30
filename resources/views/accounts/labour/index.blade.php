@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="row">
        @can('accounts:create')
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Record attendance') }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('accounts.labour.store') }}" id="labourForm">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ __('Worker') }}</label>
                            <input type="text" name="worker" class="form-control" required value="{{ old('worker') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Work') }}</label>
                            <input type="text" name="work" class="form-control" required value="{{ old('work') }}" placeholder="{{ __('e.g. Weeding and bush clearing') }}">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Daily rate') }}</label>
                                <input type="number" step="0.01" min="0" name="rate" class="form-control" required value="{{ old('rate') }}" data-rate>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Days') }}</label>
                                <input type="number" step="0.5" min="0.5" name="days" class="form-control" required value="{{ old('days', 1) }}" data-days>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Date') }}</label>
                            <input type="date" name="date" class="form-control" required value="{{ old('date', today()->toDateString()) }}">
                        </div>
                        @include('accounts.partials.minute-field')
                        <p class="mb-2">{{ __('Wage') }}: <strong data-wage>0.00</strong></p>
                        <button class="btn btn-primary btn-block">{{ __('Add to attendance') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @endcan
        <div class="col-lg">
            <div class="row">
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Wages due') }}</small>
                    <h4 class="mb-0 text-danger">{{ money($totals['due']) }}</h4>
                </div></div></div>
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Wages paid') }}</small>
                    <h4 class="mb-0">{{ money($totals['paid']) }}</h4>
                </div></div></div>
            </div>
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:6px">
                    <h5 class="card-title mb-0">{{ __('Labour attendance & payroll') }}</h5>
                    <div class="d-flex" style="gap:6px">
                        <form method="GET">
                            <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                                <option value="">{{ __('All') }}</option>
                                <option value="due" @selected($status === 'due')>{{ __('Due') }}</option>
                                <option value="paid" @selected($status === 'paid')>{{ __('Paid') }}</option>
                            </select>
                        </form>
                        <a href="{{ route('accounts.labour.voucher', ['status' => $status]) }}" target="_blank" class="btn btn-secondary btn-sm text-nowrap"><i class="fas fa-print"></i> {{ __('Voucher') }}</a>
                    </div>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ __('Date') }}</th>
                                <th>{{ __('Worker') }}</th>
                                <th>{{ __('Work') }}</th>
                                <th class="num">{{ __('Wage') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($entries as $entry)
                                <tr>
                                    <td class="text-nowrap">{{ $entry->date->format('Y-m-d') }}</td>
                                    <td>{{ $entry->worker }}</td>
                                    <td>
                                        {{ $entry->work }}
                                        <small class="text-muted d-block">{{ $entry->days + 0 }} {{ __('days') }} × {{ money($entry->rate, false) }}</small>
                                        @include('accounts.partials.minute-link', ['minute' => $entry->minute])
                                    </td>
                                    <td class="num">{{ money($entry->amount, false) }}</td>
                                    <td>
                                        @if ($entry->is_paid)
                                            <a href="{{ route('accounts.invoices.show', $entry->invoice_id) }}" class="badge bg-success">{{ __('Paid') }} · {{ $entry->invoice?->number }}</a>
                                        @else
                                            <span class="badge bg-warning text-dark">{{ __('Due') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap">
                                        @unless ($entry->is_paid)
                                            @can('accounts:create')
                                                <form method="POST" action="{{ route('accounts.labour.pay', $entry) }}" class="d-inline">
                                                    @csrf
                                                    <button class="btn btn-success btn-sm"><i class="fas fa-money-bill-wave"></i> {{ __('Pay') }}</button>
                                                </form>
                                            @endcan
                                            @can('accounts:delete')
                                                <a href="{{ route('accounts.labour.destroy', $entry) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                                            @endcan
                                        @endunless
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ __('No attendance yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    {{ $entries->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('labourForm');
        if (!form) return;
        function wage() {
            var w = (parseFloat(form.querySelector('[data-rate]').value) || 0) * (parseFloat(form.querySelector('[data-days]').value) || 0);
            form.querySelector('[data-wage]').textContent = w.toFixed(2);
        }
        form.addEventListener('input', wage);
        wage();
    })();
</script>
@endpush
@endsection
