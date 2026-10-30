@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    @include('accounts.labour.tabs')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ __('Wages paid') }}</h5>
            <a href="{{ route('accounts.labour.voucher') }}" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> {{ __('Voucher') }}</a>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Worker') }}</th>
                        <th>{{ __('Work') }}</th>
                        <th class="num">{{ __('Days') }}</th>
                        <th class="num">{{ __('Wage') }}</th>
                        <th>{{ __('Bill') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td class="text-nowrap">{{ $entry->date->format('Y-m-d') }}</td>
                            <td>{{ $entry->worker }}</td>
                            <td>{{ $entry->work }} @include('accounts.partials.minute-link', ['minute' => $entry->minute])</td>
                            <td class="num">{{ $entry->days + 0 }}</td>
                            <td class="num">{{ money($entry->amount, false) }}</td>
                            <td><a href="{{ route('accounts.invoices.show', $entry->invoice_id) }}" class="badge bg-success">{{ $entry->invoice?->number }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">{{ __('No wages paid yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $entries->links() }}
        </div>
    </div>
</div>
@endsection
