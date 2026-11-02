@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Products') }}</h1>
            <div class="lg-sub">{{ __('Name, SKU, barcode, unit and prices of each product') }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('accounts.products.categories') }}" class="btn btn-outline-secondary"><i class="fas fa-tags"></i> {{ __('Categories') }}</a>
            <a href="{{ route('accounts.stock.index') }}" class="btn btn-outline-secondary">{{ __('Inventory / Stock') }}</a>
            @can('stock:create')
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#productModal"><i class="fas fa-plus"></i> {{ __('New product') }}</button>
            @endcan
        </div>
    </div>

    <div class="lg-card">
        <form method="GET" class="lg-toolbar">
            <input type="search" name="q" class="form-control" value="{{ request('q') }}" aria-label="{{ __('Name or barcode') }}" style="max-width:300px">
            <select name="category" class="form-control" onchange="this.form.submit()" aria-label="{{ __('Category') }}">
                <option value="">{{ __('All categories') }}</option>
                @foreach ($categories as $name)
                    <option value="{{ $name }}" @selected(request('category') === $name)>{{ $name }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline-primary">{{ __('Search') }}</button>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr>
                    <th>{{ __('Code') }}</th><th>{{ __('Product') }}</th><th>{{ __('Category') }}</th><th>{{ __('Unit') }}</th>
                    <th class="num">{{ __('Purchase price') }}</th><th class="num">{{ __('Selling price') }}</th><th class="num">{{ __('Stock') }}</th><th class="num">{{ __('Minimum') }}</th>
                    <th>{{ __('Expiry') }}</th><th>{{ __('Status') }}</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($products as $product)
                    @php
                        $buy = $product->items->first(fn ($i) => $i->category?->type === 'expense');
                        $sell = $product->items->first(fn ($i) => $i->category?->type === 'income');
                        $next = $expiry[$product->id] ?? null;
                    @endphp
                    <tr>
                        <td>{{ $product->sku ?: '—' }}</td>
                        <td>{{ $product->name }}</td>
                        <td>{{ ($sell ?? $buy)?->category?->name ?? '—' }}</td>
                        <td>{{ $product->unit }}</td>
                        <td class="num">{{ $buy ? money($buy->rate, false) : '—' }}</td>
                        <td class="num">{{ $sell ? money($sell->rate, false) : '—' }}</td>
                        <td class="num">{{ $product->quantity + 0 }}</td>
                        <td class="num">{{ $product->min_stock + 0 }}</td>
                        <td>
                            @if ($next)
                                <span class="lg-pill {{ $next->lt(today()) ? 'red' : ($next->lte(today()->addDays(30)) ? 'warn' : 'grey') }}">{{ bs_date($next) }}</span>
                            @else — @endif
                        </td>
                        <td>@include('accounts.products.status', ['status' => \App\Support\Accounts\Stock::status($product)])</td>
                        <td class="text-right" style="white-space:nowrap">
                            @can('stock:edit')
                                <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#editProduct{{ $product->id }}" title="{{ __('Edit') }}"><i class="fas fa-edit"></i></button>
                            @endcan
                            @can('stock:delete')
                                <a href="{{ route('accounts.products.destroy', $product) }}" class="btn btn-sm btn-outline-danger delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted py-4">{{ __('No products yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $products->links() }}</div>
    </div>
    <div class="lg-notice">{{ __('Each product can be picked on purchase bills, sales bills and the POS. Purchases add to its stock and sales take it away.') }}</div>
</div>

<datalist id="productCategories">
    @foreach ($categories as $name)<option value="{{ $name }}">@endforeach
</datalist>
<datalist id="productUnits">
    @foreach (['pcs', 'packet', 'kg', 'litre', 'bottle', 'carton', 'dozen', 'sack', 'box'] as $unit)<option value="{{ __($unit) }}">@endforeach
</datalist>

@can('stock:create')
<x-acc-modal id="productModal" :title="__('New product')" :action="route('accounts.products.store')" size="modal-lg">
    @include('accounts.products.fields', ['product' => new \App\Models\StockProduct, 'prefix' => 'productModal'])
</x-acc-modal>
@endcan
@can('stock:edit')
    @foreach ($products as $product)
        <x-acc-modal :id="'editProduct'.$product->id" :title="__('Edit :name', ['name' => $product->name])" :action="route('accounts.products.update', $product)" method="PUT" size="modal-lg">
            @include('accounts.products.fields', ['product' => $product, 'prefix' => 'editProduct'.$product->id])
        </x-acc-modal>
    @endforeach
@endcan

@endsection
