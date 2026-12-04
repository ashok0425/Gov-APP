@extends('layout.master')
@php
    $isIncome = $invoice->type === 'income';
    // The history, oldest first: the invoice itself, then each payment with
    // what had been paid and what was still owed after it.
    $paidSoFar = 0;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
        <h3 class="mb-0">{{ $invoice->number }} @include('accounts.partials.status')</h3>
        <div>
            <a href="{{ route('accounts.invoices.print', $invoice) }}" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> {{ __('Print') }}</a>
            {{-- Goods back from this sale, or back to the supplier of this purchase. --}}
            @if (\App\Models\Office::uses('returns') && auth()->user()->can('returns:create') && (($invoice->type === 'income' && $invoice->kind === null) || $invoice->kind === 'purchase'))
                <a href="{{ route('accounts.returns.index', ['bill' => $invoice->id, 'side' => $invoice->type === 'income' ? 'sales' : 'purchase']) }}" class="btn btn-warning btn-sm"><i class="fas fa-undo-alt"></i> {{ __('Return') }}</a>
            @endif
            {{-- A sale, purchase, income or expense is corrected on its own page, with a reason and the owner's approval. --}}
            @if (\App\Http\Controllers\Accounts\BillController::isBill($invoice))
                @can($invoice->type.':edit')
                    <a href="{{ route('accounts.bills.'.\App\Http\Controllers\Accounts\BillController::sideOf($invoice), ['bill' => $invoice->id]) }}" class="btn btn-primary btn-sm"><i class="far fa-edit"></i> {{ $invoice->is_saved ? __('Correct the bill') : __('Request a correction') }}</a>
                @endcan
            @else
                @can($invoice->type.':edit')
                    <a href="{{ route('accounts.invoices.edit', $invoice) }}" class="btn btn-primary btn-sm"><i class="far fa-edit"></i> {{ __('Edit') }}</a>
                @endcan
                @can($invoice->type.':delete')
                    <a href="{{ route('accounts.invoices.destroy', $invoice) }}" class="btn btn-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                @endcan
            @endif
            <a href="{{ route('accounts.invoices.index', ['type' => $invoice->type]) }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-body">
                    @include('accounts.invoices.document', ['withHistory' => false])
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header">{{ __('Balance') }}</div>
                <div class="card-body">
                    <table class="table table-sm table-borderless mb-3">
                        <tr><td class="text-muted">{{ __('Total') }}</td><td class="num">{{ money($invoice->total) }}</td></tr>
                        <tr><td class="text-muted">{{ __('Paid so far') }} ({{ $invoice->payments->count() }})</td><td class="num">{{ money($invoice->paid) }}</td></tr>
                        <tr class="font-weight-bold" style="font-size:1.1rem">
                            <td>{{ __('Balance due') }}</td>
                            <td class="num {{ $invoice->due > 0 ? 'text-danger' : '' }}">{{ money($invoice->due) }}</td>
                        </tr>
                    </table>
                    @if ($invoice->due > 0)
                        @can($invoice->type.':create')
                            <button type="button" class="btn btn-success btn-block" data-toggle="modal" data-target="#paymentModal">
                                <i class="fas fa-money-bill-wave"></i> {{ $isIncome ? __('Receive payment') : __('Make payment') }}
                            </button>
                            <small class="text-muted d-block mt-2">{{ __('Pay part now and the rest later — every payment is kept in the invoice history.') }}</small>
                        @endcan
                    @else
                        <div class="alert alert-success mb-0 py-2">{{ __('Fully paid.') }}</div>
                    @endif
                </div>
            </div>

            @if ($invoice->lines->count() > 1)
                <div class="card">
                    <div class="card-header">{{ __('By item') }}</div>
                    <div class="card-body table-responsive p-2">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('Item') }}</th>
                                    <th class="num">{{ __('Amount') }}</th>
                                    <th class="num">{{ __('Paid') }}</th>
                                    <th class="num">{{ __('Due') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($invoice->lines as $line)
                                    <tr>
                                        <td>{{ $line->description }}</td>
                                        <td class="num">{{ money($line->payable, false) }}</td>
                                        <td class="num">{{ money($line->paid, false) }}</td>
                                        <td class="num {{ $line->due > 0 ? 'text-danger' : 'text-success' }}">
                                            @if ($line->due > 0){{ money($line->due, false) }}@else<i class="fas fa-check" title="{{ __('Paid') }}"></i>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($invoice->discount > 0 || $invoice->tax_amount > 0)
                            <small class="text-muted">{{ __('Discount and tax are shared over the items.') }}</small>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-body small text-muted">
                    @if ($invoice->party)
                        <a href="{{ route('accounts.parties.show', $invoice->party) }}">{{ $invoice->party->name }}</a> — {{ __('Full history & total balance') }}<br>
                    @endif
                    @if ($invoice->minute)
                        <i class="fas fa-book"></i> {{ __('Decision') }} {{ $invoice->minute->label }} ({{ bs_date($invoice->minute->date) }})<br>
                    @endif
                    @if ($invoice->creator){{ __('Recorded by :name', ['name' => $invoice->creator->name]) }}, @endif
                    {{ bs_datetime($invoice->created_at) }}
                </div>
            </div>
        </div>
    </div>

    @if ($invoice->attachments->isNotEmpty())
        <div class="card">
            <div class="card-header">{{ __('Pictures') }} ({{ $invoice->attachments->count() }})</div>
            <div class="card-body">
                <div class="acc-pictures">
                    @foreach ($invoice->attachments as $attachment)
                        <a href="{{ $attachment->url }}" target="_blank" class="acc-picture">
                            <img src="{{ $attachment->url }}" alt="{{ $attachment->name }}">
                            <span>{{ $attachment->name }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">{{ __('Payment history') }}</div>
        <div class="card-body table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Details') }}</th>
                        <th class="num">{{ __('Amount') }}</th>
                        <th class="num">{{ __('Paid so far') }}</th>
                        <th class="num">{{ __('Balance due') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td></td>
                        <td>{{ bs_date($invoice->date) }}</td>
                        <td><strong>{{ $isIncome ? __('Invoice raised') : __('Bill recorded') }}</strong> — {{ $invoice->number }}</td>
                        <td class="num">{{ money($invoice->total, false) }}</td>
                        <td class="num">0.00</td>
                        <td class="num">{{ money($invoice->total, false) }}</td>
                        <td></td>
                    </tr>
                    @foreach ($invoice->payments as $payment)
                        @php $paidSoFar += $payment->amount; @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="text-nowrap">{{ bs_date($payment->date) }}</td>
                            <td>
                                {{ $isIncome ? __('Payment received') : __('Payment made') }} — {{ __(ucfirst($payment->method)) }}
                                @if ($payment->reference)<small class="text-muted">({{ $payment->reference }})</small>@endif
                                @if ($payment->note)<br><small class="text-muted">{{ $payment->note }}</small>@endif
                                @if ($invoice->lines->count() > 1 && $payment->allocations->isNotEmpty())
                                    <br><small>
                                        @foreach ($payment->allocations as $allocation)
                                            <span class="badge bg-light text-dark border">{{ $invoice->lines->firstWhere('id', $allocation->invoice_line_id)?->description }}: {{ money($allocation->amount, false) }}</span>
                                        @endforeach
                                    </small>
                                @endif
                                <br><small class="text-muted">
                                    @if ($payment->creator){{ __('Recorded by :name', ['name' => $payment->creator->name]) }}, @endif
                                    {{ bs_datetime($payment->created_at) }}
                                </small>
                            </td>
                            <td class="num">{{ money($payment->amount, false) }}</td>
                            <td class="num">{{ money($paidSoFar, false) }}</td>
                            <td class="num {{ $invoice->total - $paidSoFar > 0.004 ? 'text-danger' : '' }}">{{ money(max(0, $invoice->total - $paidSoFar), false) }}</td>
                            <td class="text-right">
                                @can($invoice->type.':delete')
                                    <a href="{{ route('accounts.payments.destroy', $payment) }}" class="btn btn-sm btn-outline-danger delete_btn" title="{{ __('Remove payment') }}"><i class="fas fa-times"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    @if ($invoice->payments->isEmpty())
                        <tr><td colspan="7" class="text-center text-muted">{{ __('No payments yet.') }}</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>

@if ($invoice->due > 0)
    @can($invoice->type.':create')
        @include('accounts.partials.payment-form', ['invoice' => $invoice])
    @endcan
@endif
@endsection
