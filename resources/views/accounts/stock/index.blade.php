@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
        <h3 class="mb-0">{{ __('Stock') }}</h3>
        @can('stock:create')
            <button type="button" class="btn btn-primary btn-sm" data-toggle="collapse" data-target="#newProduct"><i class="fas fa-plus"></i> {{ __('Add product') }}</button>
        @endcan
    </div>

    @can('stock:create')
    <div id="newProduct" class="card collapse {{ $products->isEmpty() || $errors->has('name') ? 'show' : '' }}">
        <div class="card-body">
            <form method="POST" action="{{ route('accounts.stock.store') }}" class="row align-items-end">
                @csrf
                <div class="col-md-4 mb-2">
                    <label class="form-label">{{ __('Product') }}</label>
                    <input type="text" name="name" class="form-control" required value="{{ old('name') }}" placeholder="{{ __('e.g. Timber logs') }}">
                </div>
                <div class="col-6 col-md-2 mb-2">
                    <label class="form-label">{{ __('Unit') }}</label>
                    <input type="text" name="unit" class="form-control" required value="{{ old('unit') }}" placeholder="{{ __('cft, stack, kg') }}">
                </div>
                <div class="col-6 col-md-3 mb-2">
                    <label class="form-label">{{ __('Opening stock') }}</label>
                    <input type="number" step="0.01" min="0" name="opening" class="form-control" value="{{ old('opening') }}">
                </div>
                <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block">{{ __('Save') }}</button></div>
            </form>
        </div>
    </div>
    @endcan

    <div class="row">
        @foreach ($products as $product)
            <div class="col-md-6 col-xl-4">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">{{ $product->name }}</span>
                            <span>
                                @can('stock:edit')
                                    <a href="#" class="small mr-2" data-toggle="collapse" data-target="#edit-product-{{ $product->id }}" title="{{ __('Edit') }}"><i class="far fa-edit"></i></a>
                                @endcan
                                @can('stock:delete')
                                    <a href="{{ route('accounts.stock.destroy', $product) }}" class="text-danger small delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
                                @endcan
                            </span>
                        </div>
                        @can('stock:edit')
                            <form method="POST" action="{{ route('accounts.stock.update', $product) }}" class="collapse mt-2" id="edit-product-{{ $product->id }}">
                                @csrf
                                @method('PUT')
                                <div class="input-group input-group-sm">
                                    <input type="text" name="name" class="form-control" value="{{ $product->name }}" required>
                                    <input type="text" name="unit" class="form-control" value="{{ $product->unit }}" required style="max-width:90px">
                                    <div class="input-group-append"><button class="btn btn-primary">{{ __('Save') }}</button></div>
                                </div>
                            </form>
                        @endcan
                        <h2 class="my-2 {{ $product->quantity > 0 ? 'text-success' : 'text-danger' }}">{{ $product->quantity + 0 }} <small class="h5">{{ $product->unit }}</small></h2>
                        @if ($product->cost !== null)
                            <small class="text-muted d-block">{{ __('Worth about :amount', ['amount' => money(max(0, $product->quantity) * $product->cost)]) }} <span title="{{ __('at the purchase rate') }}">({{ money($product->cost, false) }}/{{ $product->unit }})</span></small>
                        @endif
                        @if ($product->items->isNotEmpty())
                            <small class="text-muted d-block mb-2">
                                <i class="fas fa-link"></i>
                                {{ $product->items->map(fn ($item) => ($item->category?->type === 'income' ? __('Sold as') : __('Bought as')).' '.$item->name)->unique()->implode(' · ') }}
                            </small>
                        @endif
                        @can('stock:create')
                            <form method="POST" action="{{ route('accounts.stock.move', $product) }}">
                                @csrf
                                <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                                <div class="input-group input-group-sm mb-2">
                                    <input type="number" step="0.01" min="0.01" name="quantity" class="form-control" required placeholder="{{ __('Quantity') }}">
                                    <input type="text" name="note" class="form-control" placeholder="{{ __('Note') }}">
                                </div>
                                @include('accounts.partials.minute-field', ['class' => 'mb-2'])
                                <div class="d-flex" style="gap:6px">
                                    <button name="direction" value="out" class="btn btn-outline-secondary btn-sm flex-fill">− {{ __('Out / sold') }}</button>
                                    <button name="direction" value="in" class="btn btn-primary btn-sm flex-fill">+ {{ __('In / collected') }}</button>
                                </div>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    @error('quantity')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror

    <div class="card">
        <div class="card-header">{{ __('Stock moves') }}</div>
        <div class="card-body table-responsive">
            <table class="table table-sm">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Product') }}</th><th class="num">{{ __('Quantity') }}</th><th>{{ __('Note') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($moves as $move)
                        <tr>
                            <td class="text-nowrap">{{ bs_date($move->date) }}</td>
                            <td>{{ $move->product?->name }}</td>
                            <td class="num {{ $move->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ $move->quantity > 0 ? '+' : '' }}{{ $move->quantity + 0 }} {{ $move->product?->unit }}</td>
                            <td>
                                @if ($move->invoice)
                                    <a href="{{ route('accounts.invoices.show', $move->invoice) }}"><i class="fas fa-file-invoice"></i> {{ $move->note }}</a>
                                @else
                                    {{ $move->note }}
                                @endif
                                @include('accounts.partials.minute-link', ['minute' => $move->minute])
                            </td>
                            <td class="text-right">
                                @if (! $move->invoice_id)
                                    @can('stock:delete')
                                        <form method="POST" action="{{ route('accounts.stock.moves.destroy', $move) }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete this stock move?')) }})">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-link btn-sm text-danger p-0" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">{{ __('No moves yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $moves->links() }}
        </div>
    </div>
</div>
@endsection
