@extends('layout.master')
@php
    $uses = fn ($m) => \App\Models\Office::uses($m);
    $user = auth()->user();
    $cards = array_filter([
        $uses('income') ? ['Sales report', 'Sales by day, month, customer and item', route('accounts.reports.index', ['show' => 'income']), 'fas fa-arrow-up'] : null,
        $uses('expense') ? ['Purchase report', 'Purchases by supplier and item', route('accounts.reports.index', ['show' => 'purchase']), 'fas fa-arrow-down'] : null,
        $uses('expense') ? ['Expense report', 'Running costs by category', route('accounts.reports.index', ['show' => 'expense']), 'fas fa-minus-circle'] : null,
        ['Profit & loss', 'Income − cost of goods − running costs', route('accounts.reports.profit-loss'), 'fas fa-balance-scale'],
        $uses('inventory') ? ['Stock report', 'Stock on hand, its value and low stock', route('accounts.reports.stock'), 'fas fa-warehouse'] : null,
        $uses('inventory') ? ['Expiry report', 'Goods expired or expiring soon', route('accounts.reports.expiry'), 'fas fa-hourglass-half'] : null,
        $uses('customers') && $user->can('customers:view') ? ['Customer ledger', 'Customers\' credit and what they paid', route('accounts.parties.index', ['type' => 'customer']), 'fas fa-user'] : null,
        $uses('payees') && $user->can('payees:view') ? ['Supplier ledger', 'Suppliers\' bills and what was paid', route('accounts.parties.index', ['type' => 'supplier']), 'fas fa-truck'] : null,
        ['Cash flow', 'Cash, bank and QR received and paid', route('accounts.reports.cash-flow'), 'fas fa-water'],
        ['Balance sheet', 'Assets, liabilities and capital', route('accounts.reports.balance-sheet'), 'fas fa-landmark'],
        $uses('ledger') && $user->can('ledger:view') ? ['Trial balance', 'Every account\'s debit and credit', route('accounts.ledger.trial'), 'fas fa-list-ol'] : null,
        $uses('cash_bank') && $user->can('cash:view') ? ['Day closing', 'Opening, received, paid and closing cash', route('accounts.cash.index'), 'fas fa-cash-register'] : null,
        ['Full report & Excel', 'Everything with filters, as a workbook', route('accounts.reports.index'), 'fas fa-file-excel'],
    ]);
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Reports') }}</h1>
            <div class="lg-sub">{{ __('Sales, profit, stock and the financial position of the business') }}</div>
        </div>
    </div>
    <div class="lg-grid lg-three">
        @foreach ($cards as [$title, $note, $url, $icon])
            <a href="{{ $url }}" class="lg-module">
                <span class="lg-mi"><i class="{{ $icon }}"></i></span>
                <strong>{{ __($title) }}</strong>
                <small>{{ __($note) }}</small>
            </a>
        @endforeach
    </div>
</div>
@endsection
