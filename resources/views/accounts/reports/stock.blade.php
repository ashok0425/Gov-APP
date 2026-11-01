@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Stock report') }}</h1>
            <div class="lg-sub">{{ __('Stock on hand, its cost value and low stock') }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary">{{ __('Reports') }}</a>
            <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="fas fa-print"></i> {{ __('Print / PDF') }}</button>
        </div>
    </div>
    <div class="lg-stats three">
        <div class="lg-card"><div class="lg-stat-label">{{ __('Products') }}</div><div class="lg-stat-value">{{ $products->count() }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Low or out of stock') }}</div><div class="lg-stat-value lg-neg">{{ $products->filter(fn ($p) => \App\Support\Accounts\Stock::status($p) !== 'ok')->count() }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Stock value at cost') }}</div><div class="lg-stat-value">{{ money($value) }}</div></div>
    </div>
    <div class="lg-card">
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Product') }}</th><th class="num">{{ __('On hand') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Minimum') }}</th><th class="num">{{ __('Average cost') }}</th><th class="num">{{ __('Value') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    @php $status = \App\Support\Accounts\Stock::status($product); $cost = $costs[$product->id] ?? 0; @endphp
                    <tr>
                        <td>{{ $product->sku ?: '—' }}</td>
                        <td>{{ $product->name }}</td>
                        <td class="num">{{ $product->quantity + 0 }}</td>
                        <td>{{ $product->unit }}</td>
                        <td class="num">{{ $product->min_stock + 0 }}</td>
                        <td class="num">{{ money($cost, false) }}</td>
                        <td class="num">{{ money(max(0, $product->quantity) * $cost, false) }}</td>
                        <td>@include('accounts.products.status', ['status' => $status])</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">{{ __('No products yet') }}</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr><td colspan="6">{{ __('Total') }}</td><td class="num">{{ money($value, false) }}</td><td></td></tr></tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
