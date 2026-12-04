@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Product categories') }}</h1>
            <div class="lg-sub">{{ __('Groups of products, used on purchases, sales and the POS') }}</div>
        </div>
        @can('stock:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addCategoryModal"><i class="fas fa-plus"></i> {{ __('Add category') }}</button>
        @endcan
    </div>

    <div class="lg-card">
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Category') }}</th><th class="num">{{ __('Products') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $i => $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num"><a href="{{ route('accounts.products.index', ['category' => $row['name']]) }}">{{ $row['products'] }}</a></td>
                        <td class="text-right" style="white-space:nowrap">
                            @can('stock:edit')
                                <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#renameCategory{{ $i }}" title="{{ __('Edit') }}"><i class="fas fa-edit"></i></button>
                            @endcan
                            @can('stock:delete')
                                @if ($row['items'] === 0)
                                    <form method="POST" action="{{ route('accounts.products.categories.destroy') }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete :name?', ['name' => $row['name']])) }})">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="name" value="{{ $row['name'] }}">
                                        <button class="btn btn-sm btn-outline-danger" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">{{ __('No product categories yet. Add one, then add products and sell them.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="lg-notice">{{ __('A category with products or items in it cannot be deleted; rename it instead.') }}</div>
</div>

@can('stock:create')
<x-acc-modal id="addCategoryModal" :title="__('Add category')" :action="route('accounts.products.categories.store')">
    <label class="form-label">{{ __('Name') }}</label>
    <input type="text" name="category_name" class="form-control" required maxlength="255" value="{{ old('_modal') === 'addCategoryModal' ? old('category_name') : '' }}">
</x-acc-modal>
@endcan
@can('stock:edit')
    @foreach ($rows as $i => $row)
        <x-acc-modal :id="'renameCategory'.$i" :title="__('Edit :name', ['name' => $row['name']])" :action="route('accounts.products.categories.update')" method="PUT">
            <input type="hidden" name="old_name" value="{{ $row['name'] }}">
            <label class="form-label">{{ __('Name') }}</label>
            <input type="text" name="category_name" class="form-control" required maxlength="255" value="{{ $row['name'] }}">
        </x-acc-modal>
    @endforeach
@endcan
@endsection
