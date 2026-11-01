@extends('layout.master')
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">
            {{ $item->exists ? __('Edit Item') : ($type === 'income' ? __('Add Sales Item') : __('Add Purchase Item')) }}
        </h5>
        <a href="{{ route('accounts.items.index', ['type' => $type]) }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        @unless ($item->exists)
            {{-- Which side the new item belongs to; the category list follows. --}}
            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link {{ $type === 'income' ? 'active' : '' }}" href="{{ route('accounts.items.create', ['type' => 'income']) }}">{{ __('Sales Item') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $type === 'expense' ? 'active' : '' }}" href="{{ route('accounts.items.create', ['type' => 'expense']) }}">{{ __('Purchase Item') }}</a>
                </li>
            </ul>
        @endunless
        <form method="POST" action="{{ $item->exists ? route('accounts.items.update', $item) : route('accounts.items.store') }}">
            @csrf
            @if ($item->exists) @method('PUT') @endif

            <div class="row">
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Category') }}</label>
                    <select name="account_category_id" class="form-control" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('account_category_id', $item->account_category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @can('items:create')
                        <small><a href="{{ route('accounts.categories.create', ['type' => $type]) }}">{{ __('New category') }}</a></small>
                    @endcan
                </div>
                <div class="mb-3 col-md-8">
                    <label class="form-label">{{ __('Item name') }}</label>
                    <input type="text" name="name" class="form-control" required value="{{ old('name', $item->name) }}"
                           placeholder="{{ $type === 'income' ? __('e.g. Grade 5 monthly fee') : __('e.g. Electricity bill') }}">
                </div>
                <div class="mb-3 col-6 col-md-3">
                    <label class="form-label">{{ __('Default rate') }}</label>
                    <input type="number" step="0.01" min="0" name="rate" class="form-control" value="{{ old('rate', $item->exists ? $item->rate : '') }}" placeholder="0.00">
                </div>
                <div class="mb-3 col-6 col-md-2">
                    <label class="form-label">{{ __('Unit') }}</label>
                    <input type="text" name="unit" class="form-control" value="{{ old('unit', $item->unit) }}" placeholder="{{ __('pcs, month…') }}">
                </div>
                <div class="mb-3 col-md-2">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="1" @selected(old('status', $item->status) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $item->status) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="mb-3 col-md-5">
                    <label class="form-label">{{ __('Description') }} <small class="text-info">({{ __('optional') }})</small></label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $item->description) }}">
                </div>
                <div class="mb-3 col-md-6">@include('accounts.items.keep-stock', ['checked' => (bool) $item->stock_product_id])</div>
                @if ($type === 'expense' && ! $item->exists)
                    <div class="mb-3 col-md-6">@include('accounts.items.also-sell')</div>
                @endif
            </div>

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            @unless ($item->exists)
                <button type="submit" name="after" value="new" class="btn btn-outline-primary">{{ __('Save and add another') }}</button>
            @endunless
        </form>
    </div>
</div>
@endsection
