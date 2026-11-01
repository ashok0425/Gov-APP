@extends('layout.master')
@php
    $in = $side === 'receivable';
    $partyLabel = \App\Models\Party::label($in ? 'customer' : 'supplier');
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $in ? __('Receivables') : __('Payables') }}</h1>
            <div class="lg-sub">{{ $in ? __('Credit given to customers and what is still to collect') : __('What is owed to suppliers, and when it falls due') }}</div>
        </div>
    </div>

    <div class="lg-stats three">
        <div class="lg-card">
            <div class="lg-stat-label">{{ $in ? __('To collect') : __('To pay') }}</div>
            <div class="lg-stat-value lg-neg">{{ money($totals->total - $totals->paid) }}</div>
            <small class="text-muted">{{ trans_choice(':count bill|:count bills', $totals->count, ['count' => $totals->count]) }}</small>
        </div>
        <div class="lg-card">
            <div class="lg-stat-label">{{ __('Overdue') }}</div>
            <div class="lg-stat-value {{ $overdue > 0 ? 'lg-neg' : '' }}">{{ money($overdue) }}</div>
            <small class="text-muted">{{ __('Past the due date') }}</small>
        </div>
        <div class="lg-card">
            <div class="lg-stat-label">{{ __('Already paid on these bills') }}</div>
            <div class="lg-stat-value">{{ money($totals->paid) }}</div>
            <small class="text-muted">{{ __('of') }} {{ money($totals->total) }}</small>
        </div>
    </div>

    <div class="lg-card">
        <form method="GET" class="lg-toolbar">
            <input type="hidden" name="side" value="{{ $side }}">
            <select name="party" class="form-control" onchange="this.form.submit()" aria-label="{{ $partyLabel }}">
                <option value="">{{ __('All') }} — {{ $partyLabel }}</option>
                @foreach ($parties as $party)
                    <option value="{{ $party->id }}" @selected(request('party') == $party->id)>{{ $party->name }}</option>
                @endforeach
            </select>
            <select name="status" class="form-control" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
                <option value="">{{ __('All unpaid') }}</option>
                <option value="overdue" @selected(request('status') === 'overdue')>{{ __('Overdue only') }}</option>
            </select>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ $partyLabel }}</th><th>{{ __('Bill no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due date') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Paid') }}</th><th class="num">{{ __('Balance') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td>@if ($invoice->party)<a href="{{ route('accounts.parties.show', $invoice->party) }}">{{ $invoice->party->name }}</a>@else{{ __('Walk-in') }}@endif</td>
                        <td><a href="{{ route('accounts.invoices.show', $invoice) }}">{{ $invoice->number }}</a>@if ($invoice->bill_number) <small class="text-muted">/ {{ $invoice->bill_number }}</small>@endif</td>
                        <td>{{ bs_date($invoice->date) }}</td>
                        <td>{{ $invoice->due_date ? bs_date($invoice->due_date) : '—' }} @if ($invoice->is_overdue)<span class="lg-pill red">{{ __('Overdue') }}</span>@endif</td>
                        <td class="num">{{ money($invoice->total, false) }}</td>
                        <td class="num">{{ money($invoice->paid, false) }}</td>
                        <td class="num lg-neg">{{ money($invoice->due, false) }}</td>
                        <td class="text-right">@include('accounts.partials.pay-button', ['class' => 'btn-sm', 'label' => $in ? __('Collect') : __('Pay')])</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">{{ $in ? __('Nothing to collect') : __('Nothing to pay') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $invoices->links() }}</div>
    </div>
</div>
@include('accounts.partials.pay-invoice-modal')
@endsection
