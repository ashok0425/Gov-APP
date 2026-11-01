@extends('layout.master')
@php
    $isIncome = $type === 'income';
    $partyLabel = \App\Models\Party::label($isIncome ? 'customer' : 'supplier');
    $due = max(0, $totals->total - $totals->paid);
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $isIncome ? __('Income') : ($kind ? \App\Models\Invoice::kindLabel($type, $kind, true) : __('Expense & Purchase')) }}</h5>
            <div>
                @if (\App\Models\Office::uses('categories'))
                    <a href="{{ route('accounts.categories.index', ['type' => $type]) }}" class="btn btn-light btn-sm">{{ __('Categories') }}</a>
                @endif
                <a href="{{ route('accounts.invoices.export', request()->query() + ['type' => $type]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> {{ __('Excel') }}</a>
                @can($type.':create')
                    @if ($isIncome)
                        <a href="{{ route('accounts.invoices.create', ['type' => $type]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('New Income') }}</a>
                    @else
                        @foreach (\App\Models\Invoice::FORM_KINDS as $newKind)
                            @if (! $kind || $kind === $newKind)
                                <a href="{{ route('accounts.invoices.create', ['type' => $type, 'kind' => $newKind]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ $newKind === 'purchase' ? __('New Purchase') : __('New Expense') }}</a>
                            @endif
                        @endforeach
                    @endif
                @endcan
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row acc-filter mb-1">
                <input type="hidden" name="type" value="{{ $type }}">
                @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
                @include('accounts.partials.period-fields')
                @if (\App\Models\Office::uses($isIncome ? 'customers' : 'payees'))
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ $partyLabel }}</label>
                    <select name="party" class="form-control">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($parties as $party)
                            <option value="{{ $party->id }}" @selected(request('party') == $party->id)>{{ $party->name }}{{ $party->code ? ' ('.$party->code.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                @if (\App\Models\Office::uses('categories'))
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Category') }}</label>
                    <select name="category" class="form-control">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="">{{ __('All') }}</option>
                        @foreach (['paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'] as $key => $text)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Search') }}</label>
                    <input type="search" name="q" class="form-control" value="{{ request('q') }}" placeholder="{{ __('Number or name') }}">
                </div>
                <div class="col-12 col-md-auto mb-2 d-flex align-items-end" style="gap:4px">
                    <button class="btn btn-primary">{{ __('Filter') }}</button>
                    <a href="{{ route('accounts.invoices.index', ['type' => $type]) }}" class="btn btn-secondary">{{ __('Reset') }}</a>
                </div>
            </form>

            <div class="acc-figures">
                <div><small>{{ __('Total') }} ({{ $totals->count }})</small><strong>{{ money($totals->total) }}</strong></div>
                <div><small>{{ $isIncome ? __('Received') : __('Paid') }}</small><strong>{{ money($totals->paid) }}</strong></div>
                <div><small>{{ __('Pending') }}</small><strong class="{{ $due > 0 ? 'text-danger' : '' }}">{{ money($due) }}</strong></div>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Number') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ $partyLabel }}</th>
                            <th class="num">{{ __('Total') }}</th>
                            <th class="num">{{ __('Paid') }}</th>
                            <th class="num">{{ __('Due') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td>
                                    <a href="{{ route('accounts.invoices.show', $invoice) }}">{{ $invoice->number }}</a>
                                    @if (! $isIncome && ! $kind)
                                        <span class="badge {{ $invoice->kind === 'purchase' ? 'badge-info' : 'badge-secondary' }}">{{ \App\Models\Invoice::kindLabel($invoice->type, $invoice->kind) }}</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ bs_date($invoice->date) }}</td>
                                <td>
                                    @if ($invoice->party)
                                        <a href="{{ route('accounts.parties.show', $invoice->party) }}" class="text-dark">{{ $invoice->party->name }}</a>
                                    @else
                                        <span class="text-muted">{{ __('Walk-in') }}</span>
                                    @endif
                                </td>
                                <td class="num">{{ money($invoice->total, false) }}</td>
                                <td class="num">{{ money($invoice->paid, false) }}</td>
                                <td class="num {{ $invoice->due > 0 ? 'text-danger' : 'text-muted' }}">{{ money($invoice->due, false) }}</td>
                                <td>@include('accounts.partials.status')</td>
                                <td>
                                    <div class="btn-group" role="group">
                                        @include('accounts.partials.pay-button')
                                        <a href="{{ route('accounts.invoices.show', $invoice) }}" class="btn btn-info" title="{{ __('Details & history') }}"><i class="far fa-eye"></i></a>
                                        <a href="{{ route('accounts.invoices.print', $invoice) }}" target="_blank" class="btn btn-secondary"><i class="fas fa-print"></i></a>
                                        @can($type.':edit')
                                            <a href="{{ route('accounts.invoices.edit', ['invoice' => $invoice, 'back' => request()->fullUrl()]) }}" class="btn btn-primary"><i class="far fa-edit"></i></a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">{{ __('Nothing recorded in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{ $invoices->links() }}
</div>

@include('accounts.partials.pay-invoice-modal')
@endsection
