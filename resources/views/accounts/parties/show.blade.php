@extends('layout.master')
@php
    $label = \App\Models\Party::label($party->type);
    $isCustomer = $party->type === 'customer';
    // The party itself answers to customers:/payees:, its bills and payments to income:/expense:.
    $group = $isCustomer ? 'customers' : 'payees';
    $side = $party->invoiceType();
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $party->name }} <small class="text-white-50">— {{ $party->role_label ?? $label }}</small></h5>
            <div class="acc-noprint">
                @can($side.':create')
                    @if ($isCustomer)
                        <a href="{{ route('accounts.invoices.create', ['type' => 'income', 'party' => $party->id]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('New invoice') }}</a>
                    @else
                        <a href="{{ route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase', 'party' => $party->id]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('New purchase') }}</a>
                        <a href="{{ route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense', 'party' => $party->id]) }}" class="btn btn-outline-info btn-sm"><i class="fas fa-plus"></i> {{ __('New expense') }}</a>
                    @endif
                    <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#paymentModal">{{ $isCustomer ? __('Receive payment') : __('Make payment') }}</button>
                @endcan
                @can($group.':edit')
                    <a href="{{ route('accounts.parties.edit', $party) }}" class="btn btn-light btn-sm"><i class="far fa-edit"></i></a>
                @endcan
                <button type="button" onclick="window.print()" class="btn btn-light btn-sm"><i class="fas fa-print"></i></button>
                <a href="{{ route('accounts.parties.index', ['type' => $party->type]) }}" class="btn btn-light btn-sm">{{ __('Back') }}</a>
            </div>
        </div>
        <div class="card-body">
            <div class="row mb-2">
                <div class="col-md-6">
                    <table class="table table-sm table-borderless mb-2">
                        @if ($party->code)<tr><td class="text-muted" style="width:140px">{{ __('Code') }}</td><td>{{ $party->code }}</td></tr>@endif
                        @if ($party->phone)<tr><td class="text-muted">{{ __('Phone') }}</td><td>{{ $party->phone }}</td></tr>@endif
                        @if ($party->email)<tr><td class="text-muted">{{ __('Email') }}</td><td>{{ $party->email }}</td></tr>@endif
                        @if ($party->address)<tr><td class="text-muted">{{ __('Address') }}</td><td>{{ $party->address }}</td></tr>@endif
                        @if ($party->tax_number)<tr><td class="text-muted">{{ __('PAN / VAT') }}</td><td>{{ $party->tax_number }}</td></tr>@endif
                        @if ($party->note)<tr><td class="text-muted">{{ __('Note') }}</td><td>{!! nl2br(e($party->note)) !!}</td></tr>@endif
                    </table>
                </div>
                <div class="col-md-6">
                    <div class="acc-figures">
                        <div><small>{{ __('Opening balance') }}</small><strong>{{ money($party->opening_balance) }}</strong></div>
                        <div><small>{{ __('Billed') }}</small><strong>{{ money($summary['billed']) }}</strong></div>
                        <div><small>{{ $isCustomer ? __('Received') : __('Paid') }}</small><strong>{{ money($summary['settled']) }}</strong></div>
                        <div><small>{{ $summary['balance'] >= 0 ? __('Balance due') : __('Advance') }}</small><strong class="{{ $summary['balance'] > 0 ? 'text-danger' : '' }}">{{ money(abs($summary['balance'])) }}</strong></div>
                    </div>
                </div>
            </div>

            @if ($summary['open_invoices']->isNotEmpty())
                <h6 class="mt-2">{{ __('Pending invoices') }}</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due date') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Paid') }}</th><th class="num">{{ __('Due') }}</th><th>{{ __('Status') }}</th><th class="acc-noprint"></th></tr></thead>
                        <tbody>
                            @foreach ($summary['open_invoices'] as $invoice)
                                <tr>
                                    <td><a href="{{ route('accounts.invoices.show', $invoice) }}">{{ $invoice->number }}</a></td>
                                    <td>{{ bs_date($invoice->date) }}</td>
                                    <td>{{ (bs_date($invoice->due_date) ?: '-') }}</td>
                                    <td class="num">{{ money($invoice->total, false) }}</td>
                                    <td class="num">{{ money($invoice->paid, false) }}</td>
                                    <td class="num text-danger">{{ money($invoice->due, false) }}</td>
                                    <td>@include('accounts.partials.status')</td>
                                    <td class="acc-noprint text-nowrap">
                                        @include('accounts.partials.pay-button', ['class' => 'btn-sm', 'label' => __('Pay')])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h6>{{ __('History') }}</h6>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Particulars') }}</th>
                            <th class="num">{{ __('Billed') }}</th>
                            <th class="num">{{ $isCustomer ? __('Received') : __('Paid') }}</th>
                            <th class="num">{{ __('Balance') }}</th>
                            <th class="acc-noprint"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>-</td>
                            <td>{{ __('Opening balance') }}</td>
                            <td></td>
                            <td></td>
                            <td class="num">{{ money($party->opening_balance, false) }}</td>
                            <td class="acc-noprint"></td>
                        </tr>
                        @foreach ($entries as $entry)
                            @php $model = $entry['model']; @endphp
                            <tr>
                                <td class="text-nowrap">{{ bs_date($entry['date']) }}</td>
                                <td>
                                    @if ($entry['kind'] === 'invoice')
                                        {{ $isCustomer ? __('Invoice') : __('Bill') }}
                                        <a href="{{ route('accounts.invoices.show', $model) }}">{{ $model->number }}</a>
                                        @if ($model->note)<br><small class="text-muted">{{ \Illuminate\Support\Str::limit($model->note, 80) }}</small>@endif
                                    @else
                                        {{ __('Payment') }} ({{ __(ucfirst($model->method)) }})
                                        @if ($model->invoice)<small class="text-muted">— {{ $model->invoice->number }}</small>@endif
                                        @if ($model->reference)<small class="text-muted">— {{ $model->reference }}</small>@endif
                                        @if ($model->note)<br><small class="text-muted">{{ $model->note }}</small>@endif
                                    @endif
                                </td>
                                <td class="num">{{ $entry['debit'] ? money($entry['debit'], false) : '' }}</td>
                                <td class="num">{{ $entry['credit'] ? money($entry['credit'], false) : '' }}</td>
                                <td class="num">{{ money($entry['balance'], false) }}</td>
                                <td class="acc-noprint">
                                    @if ($entry['kind'] === 'payment')
                                        @can($side.':delete')
                                            <a href="{{ route('accounts.payments.destroy', $model) }}" class="btn btn-sm btn-outline-danger delete_btn" title="{{ __('Remove payment') }}"><i class="fas fa-times"></i></a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-weight-bold">
                            <td></td>
                            <td>{{ __('Closing balance') }}</td>
                            <td class="num">{{ money($summary['billed'], false) }}</td>
                            <td class="num">{{ money($summary['settled'], false) }}</td>
                            <td class="num">{{ money($summary['balance'], false) }}</td>
                            <td class="acc-noprint"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @can($group.':delete')
                @if ($entries->isEmpty())
                    <div class="text-right acc-noprint">
                        <a href="{{ route('accounts.parties.destroy', $party) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i> {{ __('Delete') }}</a>
                    </div>
                @endif
            @endcan
        </div>
    </div>
</div>

@include('accounts.partials.pay-invoice-modal')

@can($side.':create')
    {{-- invoice null: the pending-invoices loop above leaves its own behind. --}}
    @include('accounts.partials.payment-form', ['party' => $party, 'invoice' => null])
@endcan
@endsection
