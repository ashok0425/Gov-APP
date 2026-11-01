@extends('layout.master')
@php
    $low = $products->filter(fn ($p) => \App\Support\Accounts\Stock::status($p) !== 'ok');
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Inventory / Stock') }}</h1>
            <div class="lg-sub">{{ __('Stock on hand, its value, low stock and expiry') }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.products.index') }}" class="btn btn-outline-secondary">{{ __('Products') }}</a>
            @can('stock:create')
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#adjustModal"><i class="fas fa-sliders-h"></i> {{ __('Stock adjustment') }}</button>
            @endcan
        </div>
    </div>

    <div class="lg-stats">
        <div class="lg-card"><div class="lg-stat-label">{{ __('Total products') }}</div><div class="lg-stat-value">{{ $products->count() }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Low stock') }}</div><div class="lg-stat-value lg-neg">{{ $low->count() }}</div></div>
        <div class="lg-card"><div class="lg-stat-label">{{ __('Stock value at cost') }}</div><div class="lg-stat-value">{{ money($value) }}</div></div>
        <a href="{{ route('accounts.reports.expiry') }}" class="lg-card"><div class="lg-stat-label">{{ __('Expiring within 30 days') }}</div><div class="lg-stat-value {{ $expiring->isNotEmpty() ? 'lg-neg' : '' }}">{{ $expiring->count() }}</div></a>
    </div>

    <div class="lg-card">
        <h3 class="lg-title">{{ __('Stock position') }}</h3>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Product') }}</th><th class="num">{{ __('Available stock') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Minimum stock') }}</th><th style="width:22%"></th><th>{{ __('Status') }}</th><th class="num">{{ __('Value') }}</th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    @php
                        $status = \App\Support\Accounts\Stock::status($product);
                        $fill = $product->min_stock > 0 ? min(100, max(0, $product->quantity / ($product->min_stock * 3) * 100)) : ($product->quantity > 0 ? 100 : 0);
                    @endphp
                    <tr>
                        <td>{{ $product->name }} @if ($product->sku)<small class="text-muted">· {{ $product->sku }}</small>@endif</td>
                        <td class="num">{{ $product->quantity + 0 }}</td>
                        <td>{{ $product->unit }}</td>
                        <td class="num">{{ $product->min_stock + 0 }}</td>
                        <td><div class="lg-bar"><span style="width:{{ round($fill) }}%"></span></div></td>
                        <td>@include('accounts.products.status', ['status' => $status])</td>
                        <td class="num">{{ money(max(0, $product->quantity) * ($costs[$product->id] ?? 0), false) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('No products yet') }} — <a href="{{ route('accounts.products.index') }}">{{ __('add one') }}</a></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="lg-grid lg-two">
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Expiry watch') }}</h3>
            <div class="lg-wrap">@include('accounts.products.expiry-table', ['batches' => $expiring->take(10)])</div>
        </div>
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Stock adjustments') }}</h3>
            <div class="lg-wrap">
                <table class="lg-table">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Product') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Reason') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($moves as $move)
                        <tr>
                            <td>{{ bs_date($move->date) }}</td>
                            <td>{{ $move->product?->name }}</td>
                            <td class="num {{ $move->quantity < 0 ? 'lg-neg' : 'lg-pos' }}">{{ $move->quantity > 0 ? '+' : '' }}{{ $move->quantity + 0 }}</td>
                            <td>{{ $move->note }} @if ($move->creator)<small class="text-muted">· {{ $move->creator->name }}</small>@endif</td>
                            <td class="text-right">
                                @can('stock:delete')
                                    <a href="{{ route('accounts.stock.moves.destroy', $move) }}" class="btn btn-sm btn-outline-danger delete_btn"><i class="fas fa-trash"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ __('No adjustments yet') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-2">{{ $moves->links() }}</div>
        </div>
    </div>
    <div class="lg-notice">{{ __('Every change to stock outside a bill is kept here with its reason. Purchases and sales move stock by themselves.') }}</div>
</div>

@can('stock:create')
<x-acc-modal id="adjustModal" :title="__('Stock adjustment')" :action="route('accounts.stock.adjust')">
    <div class="row">
        <div class="col-12 mb-3">
            <label class="form-label">{{ __('Product') }}</label>
            <select name="product_id" class="form-control" required>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }} — {{ $product->quantity + 0 }} {{ $product->unit }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Change') }}</label>
            <select name="direction" class="form-control">
                <option value="out" @selected(old('direction', 'out') === 'out')>{{ __('Reduce stock') }}</option>
                <option value="in" @selected(old('direction') === 'in')>{{ __('Add stock') }}</option>
            </select>
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Qty') }}</label>
            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control" required value="{{ old('quantity') }}">
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Reason') }}</label>
            <select name="reason" class="form-control">
                @foreach (['Damaged', 'Lost', 'Expired', 'Count correction', 'Opening stock', 'Own use'] as $reason)
                    <option value="{{ __($reason) }}" @selected(old('reason') === __($reason))>{{ __($reason) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Date') }}</label>
            <x-bs-date name="date" :value="old('date', today())" required />
        </div>
        <div class="col-12 mb-1">
            <label class="form-label">{{ __('Note') }}</label>
            <input type="text" name="note" class="form-control" maxlength="255" value="{{ old('note') }}">
        </div>
    </div>
</x-acc-modal>
@endcan
@endsection
