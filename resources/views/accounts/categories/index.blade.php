@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $type === 'income' ? __('Income Categories') : __('Expense Categories') }}</h5>
            <div>
                <a href="{{ route('accounts.items.index', ['type' => $type]) }}" class="btn btn-light btn-sm">{{ __('Items') }}</a>
                @can('accounts:create')
                    <a href="{{ route('accounts.categories.create', ['type' => $type]) }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('Add Category') }}</a>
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
                            <td><a href="{{ route('accounts.items.index', ['type' => $type, 'category' => $category->id]) }}">{{ $category->items_count }}</a></td>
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
                                    @can('accounts:create')
                                        <a href="{{ route('accounts.items.create', ['type' => $type, 'category' => $category->id]) }}" class="btn btn-info" title="{{ __('Add Item') }}"><i class="fas fa-plus"></i></a>
                                    @endcan
                                    @can('accounts:edit')
                                        <a href="{{ route('accounts.categories.edit', $category) }}" class="btn btn-primary"><i class="far fa-edit"></i></a>
                                    @endcan
                                    @can('accounts:delete')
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
@endsection
