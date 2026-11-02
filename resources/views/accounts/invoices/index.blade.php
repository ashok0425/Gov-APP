@extends('layout.master')
@php
    $isIncome = $type === 'income';
    $isOther = $isIncome && $kind === 'other';
    $partyLabel = \App\Models\Party::label($isIncome ? 'customer' : 'supplier');
    $due = max(0, $totals->total - $totals->paid);

    [$title, $sub] = match (true) {
        $isOther => [__('Income'), __('Income other than sales: commission, rent, service fees')],
        $isIncome => [__('Sales'), __('Retail and wholesale sales bills')],
        $kind === 'purchase' => [__('Purchases'), __('Goods bought from suppliers: bills and costs')],
        $kind === 'expense' => [__('Expenses'), __('Running costs of the business and their payment')],
        $kind === 'salary' => [__('Staff salary'), __('Salary paid from the staff screen')],
        default => [__('Expense & Purchase'), __('Everything paid out')],
    };
    $listKind = $kind;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $title }}</h1>
            <div class="lg-sub">{{ $sub }} · {{ $period->label() }}</div>
        </div>
        <div class="lg-actions">
            @can($type.':create')
                @if ($isOther)
                    <a href="{{ route('accounts.invoices.create', ['type' => $type, 'kind' => 'other']) }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('Add income') }}</a>
                @elseif ($isIncome)
                    @if (\App\Models\Office::uses('pos') && auth()->user()->can('pos:view'))
                        <a href="{{ route('accounts.pos.index') }}" class="btn btn-outline-primary"><i class="fas fa-cash-register"></i> {{ __('POS') }}</a>
                    @endif
                    <a href="{{ route('accounts.invoices.create', ['type' => $type]) }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('New sales bill') }}</a>
                @else
                    @foreach (\App\Models\Invoice::FORM_KINDS as $newKind)
                        @if (! $kind || $kind === $newKind)
                            <a href="{{ route('accounts.invoices.create', ['type' => $type, 'kind' => $newKind]) }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ $newKind === 'purchase' ? __('New Purchase') : __('New Expense') }}</a>
                        @endif
                    @endforeach
                @endif
            @endcan
        </div>
    </div>

    <div class="lg-stats three">
        <div class="lg-card">
            <div class="lg-stat-label">{{ __('Total') }} · {{ trans_choice(':count bill|:count bills', $totals->count, ['count' => $totals->count]) }}</div>
            <div class="lg-stat-value">{{ money($totals->total) }}</div>
        </div>
        <div class="lg-card">
            <div class="lg-stat-label">{{ $isIncome ? __('Received') : __('Paid') }}</div>
            <div class="lg-stat-value lg-pos">{{ money($totals->paid) }}</div>
        </div>
        <div class="lg-card">
            <div class="lg-stat-label">{{ $isIncome ? __('To collect') : __('To pay') }}</div>
            <div class="lg-stat-value {{ $due > 0 ? 'lg-neg' : '' }}">{{ money($due) }}</div>
        </div>
    </div>

    <div class="lg-card">
        @php
            $statusTabs = ['' => __('All'), 'unpaid' => $isIncome ? __('To collect') : __('To pay'), 'overdue' => __('Overdue'), 'paid' => __('Paid')];
            $moreFilters = request()->filled('party') || request()->filled('category');
            $keep = request()->except(['status', 'page']);
        @endphp
        <ul class="nav nav-tabs mb-3">
            @foreach ($statusTabs as $key => $tabLabel)
                <li class="nav-item">
                    <a class="nav-link {{ (string) request('status') === (string) $key ? 'active' : '' }}" href="{{ route('accounts.invoices.index', $keep + ['type' => $type] + array_filter(['kind' => $listKind, 'status' => $key])) }}">{{ $tabLabel }}</a>
                </li>
            @endforeach
        </ul>
        <form method="GET" class="row acc-filter mb-1 align-items-end">
            <input type="hidden" name="type" value="{{ $type }}">
            @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
            @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            @include('accounts.partials.period-fields')
            <div class="col-6 col-md-3 mb-2">
                <label>{{ __('Bill no. or name') }}</label>
                <input type="search" name="q" class="form-control" value="{{ request('q') }}">
            </div>
            <div class="col-auto mb-2" style="gap:4px">
                <button class="btn btn-primary">{{ __('Search') }}</button>
                <a href="#moreFilters" data-toggle="collapse" class="btn btn-link">{{ __('More filters') }}</a>
            </div>
            <div class="col mb-2 text-right">
                <a href="{{ route('accounts.invoices.export', request()->query() + ['type' => $type]) }}" class="small"><i class="fas fa-file-excel"></i> {{ __('Excel') }}</a>
                @if (\App\Models\Office::uses('categories') && ! $isOther && $kind !== 'expense')
                    <span class="text-muted mx-1">·</span>
                    @if (\App\Models\Office::usesProducts())
                        <a href="{{ route('accounts.products.index') }}" class="small">{{ __('Products') }}</a>
                    @else
                        <a href="{{ route('accounts.items.index', ['type' => $type]) }}" class="small">{{ $isIncome ? __('Sales items') : __('Purchase items') }}</a>
                    @endif
                @endif
            </div>
            <div class="col-12 collapse {{ $moreFilters ? 'show' : '' }}" id="moreFilters">
                <div class="row">
                    @if (\App\Models\Office::uses($isIncome ? 'customers' : 'payees'))
                    <div class="col-6 col-md-3 mb-2">
                        <label>{{ $partyLabel }}</label>
                        <select name="party" class="form-control" onchange="this.form.submit()">
                            <option value="">{{ __('All') }}</option>
                            @foreach ($parties as $party)
                                <option value="{{ $party->id }}" @selected(request('party') == $party->id)>{{ $party->name }}{{ $party->code ? ' ('.$party->code.')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    @if (\App\Models\Office::uses('categories') && ! $isOther && $kind !== 'expense')
                    <div class="col-6 col-md-3 mb-2">
                        <label>{{ __('Category') }}</label>
                        <select name="category" class="form-control" onchange="this.form.submit()">
                            <option value="">{{ __('All') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="col-auto mb-2 d-flex align-items-end">
                        <a href="{{ route('accounts.invoices.index', array_filter(['type' => $type, 'kind' => $listKind])) }}" class="btn btn-outline-secondary">{{ __('Reset') }}</a>
                    </div>
                </div>
            </div>
        </form>

        <div class="lg-wrap">
            <table class="lg-table">
                <thead>
                    <tr>
                        <th>{{ __('Bill no.') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ $partyLabel }}</th>
                        <th class="num">{{ $isIncome ? __('Sale amount') : __('Amount') }}</th>
                        <th class="num">{{ $isIncome ? __('To collect') : __('To pay') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td>
                                <a href="{{ route('accounts.invoices.show', $invoice) }}">{{ $invoice->number }}</a>
                                @if ($invoice->bill_number)<small class="text-muted d-block">{{ __('Supplier bill no.') }} {{ $invoice->bill_number }}</small>@endif
                                @if (! $isIncome && ! $kind)
                                    <span class="lg-pill {{ $invoice->kind === 'purchase' ? 'blue' : 'grey' }}">{{ \App\Models\Invoice::kindLabel($invoice->type, $invoice->kind) }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ bs_date($invoice->date) }}</td>
                            <td>
                                @if ($invoice->party)
                                    <a href="{{ route('accounts.parties.show', $invoice->party) }}" class="text-dark">{{ $invoice->party->name }}</a>
                                @else
                                    <span class="text-muted">{{ $isIncome ? __('Cash customer') : __('Walk-in') }}</span>
                                @endif
                            </td>
                            <td class="num">{{ money($invoice->total, false) }}</td>
                            <td class="num {{ $invoice->due > 0 ? 'lg-neg' : 'text-muted' }}">{{ money($invoice->due, false) }}</td>
                            <td>
                                @if ($invoice->is_overdue)
                                    <span class="lg-pill red">{{ __('Overdue') }}</span>
                                @elseif ($invoice->status === 'paid')
                                    <span class="lg-pill">{{ __('Paid') }}</span>
                                @elseif ($invoice->status === 'partial')
                                    <span class="lg-pill warn">{{ __('Partial') }}</span>
                                @else
                                    <span class="lg-pill warn">{{ $isIncome ? __('To collect') : __('To pay') }}</span>
                                @endif
                            </td>
                            <td class="text-right" style="white-space:nowrap">
                                @include('accounts.partials.pay-button', ['class' => 'btn-sm'])
                                <a href="{{ route('accounts.invoices.print', $invoice) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="{{ __('Print') }}"><i class="fas fa-print"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ __('Nothing recorded in this period.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $invoices->links() }}</div>
    </div>

</div>

@include('accounts.partials.pay-invoice-modal')
@endsection
