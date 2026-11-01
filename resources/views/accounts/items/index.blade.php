@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $type === 'income' ? __('Sales items') : __('Purchase items') }}</h5>
            <div>
                <a href="{{ route('accounts.categories.index', ['type' => $type]) }}" class="btn btn-light btn-sm"><i class="fas fa-tags"></i> {{ __('Categories') }}</a>
                @can('items:create')
                    @if ($categories->isNotEmpty())
                        <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#addItemModal"><i class="fas fa-plus"></i> {{ __('Add Item') }}</button>
                    @else
                        <a href="{{ route('accounts.categories.index', ['type' => $type]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('Add Item') }}</a>
                    @endif
                @endcan
            </div>
        </div>
        <div class="card-body">
            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link {{ $type === 'income' ? 'active' : '' }}" href="{{ route('accounts.items.index', ['type' => 'income']) }}">{{ __('Sales Items') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $type === 'expense' ? 'active' : '' }}" href="{{ route('accounts.items.index', ['type' => 'expense']) }}">{{ __('Purchase Items') }}</a>
                </li>
            </ul>

            <form method="GET" class="row acc-filter mb-2">
                <input type="hidden" name="type" value="{{ $type }}">
                <div class="col-md-4 mb-2">
                    <select name="category" class="form-control" onchange="this.form.submit()">
                        <option value="">{{ __('All categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-2">
                    <input type="search" name="q" class="form-control" value="{{ request('q') }}">
                </div>
                <div class="col-md-4 mb-2">
                    <button class="btn btn-primary">{{ __('Search') }}</button>
                    <a href="{{ route('accounts.items.index', ['type' => $type]) }}" class="btn btn-secondary">{{ __('Reset') }}</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Item') }}</th>
                            <th>{{ __('Category') }}</th>
                            <th class="num">{{ __('Rate') }}</th>
                            <th>{{ __('Unit') }}</th>
                            @if (\App\Models\Office::uses('stock'))<th class="num">{{ __('In stock') }}</th>@endif
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>{{ $items->firstItem() + $loop->index }}</td>
                                <td>{{ $item->name }}@if ($item->description)<br><small class="text-muted">{{ $item->description }}</small>@endif</td>
                                <td>{{ $item->category->name }}</td>
                                <td class="num">{{ money($item->rate, false) }}</td>
                                <td>{{ $item->unit }}</td>
                                @if (\App\Models\Office::uses('stock'))
                                    <td class="num">
                                        @if ($item->stockProduct)
                                            <strong class="{{ $item->stockProduct->quantity > 0 ? 'text-success' : 'text-danger' }}">{{ $item->stockProduct->quantity + 0 }}</strong> <small class="text-muted">{{ $item->stockProduct->unit }}</small>
                                        @else
                                            <small class="text-muted" title="{{ __('Not kept in stock') }}">—</small>
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    @if ($item->status)
                                        <span class="badge bg-success">{{ __('Active') }}</span>
                                    @else
                                        <span class="badge bg-secondary">{{ __('Inactive') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group" role="group">
                                        @can('items:edit')
                                            <a href="{{ route('accounts.items.edit', $item) }}" class="btn btn-primary"><i class="far fa-edit"></i></a>
                                        @endcan
                                        @can('items:delete')
                                            <a href="{{ route('accounts.items.destroy', $item) }}" class="btn btn-danger delete_btn"><i class="fas fa-trash"></i></a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ \App\Models\Office::uses('stock') ? 8 : 7 }}" class="text-center text-muted">{{ __('No items yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{ $items->links() }}
</div>

@can('items:create')
@if ($categories->isNotEmpty())
<x-acc-modal id="addItemModal" :title="$type === 'income' ? __('Add Sales Item') : __('Add Purchase Item')" :action="route('accounts.items.store')" size="modal-lg">
    <div class="row">
        <div class="mb-3 col-md-5">
            <label class="form-label">{{ __('Category') }}</label>
            <select name="account_category_id" class="form-control" required>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('account_category_id', request('category')) == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3 col-md-7">
            <label class="form-label">{{ __('Item name') }}</label>
            <input type="text" name="name" class="form-control" required maxlength="255" value="{{ old('name') }}">
        </div>
        <div class="mb-3 col-6 col-md-4">
            <label class="form-label">{{ __('Default rate') }}</label>
            <input type="number" step="0.01" min="0" name="rate" class="form-control" value="{{ old('rate') }}">
        </div>
        <div class="mb-3 col-6 col-md-3">
            <label class="form-label">{{ __('Unit') }}</label>
            <input type="text" name="unit" class="form-control" maxlength="30" value="{{ old('unit') }}">
        </div>
        <div class="mb-3 col-md-5">
            <label class="form-label">{{ __('Description') }} <small class="text-info">({{ __('optional') }})</small></label>
            <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description') }}">
        </div>
        <input type="hidden" name="status" value="1">
        <div class="mb-2 col-md-6">@include('accounts.items.keep-stock', ['checked' => $type === 'expense'])</div>
        @if ($type === 'expense')
            <div class="mb-2 col-md-6">@include('accounts.items.also-sell')</div>
        @endif
    </div>
</x-acc-modal>
@endif
@endcan
@endsection
