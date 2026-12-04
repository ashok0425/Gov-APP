@extends('layout.master')
@php $products = \App\Models\Office::usesProducts(); @endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $type === 'income' ? __('Sales Categories') : __('Purchase Categories') }}</h5>
            <div>
                <a href="{{ $products ? route('accounts.products.index') : route('accounts.items.index', ['type' => $type]) }}" class="btn btn-light btn-sm">{{ $products ? __('Products') : __('Items') }}</a>
                @can('items:create')
                    <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#addCategoryModal"><i class="fas fa-plus"></i> {{ __('Add Category') }}</button>
                @endcan
            </div>
        </div>
        <div class="card-body table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Items') }}</th>
                        <th class="num">{{ __('Total so far') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                {{ $category->name }}
                                @if ($category->description)<br><small class="text-muted">{{ $category->description }}</small>@endif
                            </td>
                            <td>
                                @if ($products)
                                    {{ $category->items_count }}
                                @else
                                    <a href="{{ route('accounts.items.index', ['type' => $type, 'category' => $category->id]) }}">{{ $category->items_count }}</a>
                                @endif
                            </td>
                            <td class="num">{{ money($category->lines_sum_amount ?? 0) }}</td>
                            <td>
                                @if ($category->status)
                                    <span class="badge bg-success">{{ __('Active') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('Inactive') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group" role="group">
                                    @if (! $products)
                                    @can('items:create')
                                        <a href="{{ route('accounts.items.create', ['type' => $type, 'category' => $category->id]) }}" class="btn btn-info" title="{{ __('Add Item') }}"><i class="fas fa-plus"></i></a>
                                    @endcan
                                    @endif
                                    @can('items:edit')
                                        <a href="{{ route('accounts.categories.edit', $category) }}" class="btn btn-primary"><i class="far fa-edit"></i></a>
                                    @endcan
                                    @can('items:delete')
                                        <a href="{{ route('accounts.categories.destroy', $category) }}" class="btn btn-danger delete_btn"><i class="fas fa-trash"></i></a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">{{ __('No categories yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@can('items:create')
<x-acc-modal id="addCategoryModal" :title="$type === 'income' ? __('Add Sales Category') : __('Add Purchase Category')" :action="route('accounts.categories.store')">
    <input type="hidden" name="type" value="{{ $type }}">
    <input type="hidden" name="status" value="1">
    <div class="mb-3">
        <label class="form-label">{{ __('Name') }}</label>
        <input type="text" name="name" class="form-control" required maxlength="255" value="{{ old('name') }}">
    </div>
    <div class="mb-1">
        <label class="form-label">{{ __('Description') }} <small class="text-info">({{ __('optional') }})</small></label>
        <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description') }}">
    </div>
</x-acc-modal>
@endcan
@endsection
