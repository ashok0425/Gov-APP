{{-- One list for every level below the top: subcategories and child
     categories differ only in what they hang off and what they can hold,
     so they share a screen. --}}
@extends('layout.master')
@section('main-content')
    @php
        $levelName = \App\Models\Category::LEVEL_NAMES[$level];
        $parentName = \App\Models\Category::LEVEL_NAMES[$level - 1];
        $childName = \App\Models\Category::LEVEL_NAMES[$level + 1] ?? null;
    @endphp

    <div class="container">
        <form action="" class="mb-3 card">
            <div class="row card-body">
                <div class="col-md-5 mb-2">
                    <select name="parent" class="form-control form-select searchable"
                            data-placeholder="{{ __('All :items', ['items' => Str::lower(__(Str::plural($parentName)))]) }}"
                            onchange="this.form.submit()">
                        <option value="">{{ __('All :items', ['items' => Str::lower(__(Str::plural($parentName)))]) }}</option>
                        @foreach ($parents as $parent)
                            <option value="{{ $parent->id }}"
                                {{ request()->query('parent') == $parent->id ? 'selected' : '' }}>
                                {{ $parent->pathName() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4 mb-2">
                    <input type="text" name="keyword" class="form-control" placeholder="{{ __('search by name') }}"
                           value="{{ request()->query('keyword') }}">
                </div>

                <div class="col-md-1">
                    <button class="btn btn-primary"><i class="fas fa-search"></i></button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __(':level List', ['level' => __($levelName)]) }}</h5>
                </div>
                <div class="btn-group" role="group">
                    @can('subcategory:edit')
                        <a href="{{ route('categories.reorder.page', ['level' => $level, 'parent' => request()->query('parent')]) }}"
                           class="btn btn-secondary btn-sm">
                            <i class="fas fa-sort"></i>
                            {{ __('Reorder') }}
                        </a>
                    @endcan
                    @can('subcategory:create')
                        <a href="{{ route('categories.create', ['level' => $level, 'parent' => request()->query('parent'), 'back' => request()->fullUrl()]) }}"
                           class="btn btn-info btn-sm">
                            <i class="fas fa-plus"></i>
                            {{ __('Add :level', ['level' => __($levelName)]) }}
                        </a>
                    @endcan
                </div>
            </div>

            <div class="card-body">
                <table class="table table-responsive-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __($levelName) }}</th>
                            <th>{{ __('Sits under') }}</th>
                            @if ($childName)
                                <th>{{ __($childName) }}</th>
                            @endif
                            <th>{{ __('Thumbnail') }}</th>
                            <th>{{ __('Contact') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $row->name }}</td>
                                <td>{{ $row->parent?->pathName() }}</td>

                                @if ($childName)
                                    <td>
                                        <a href="{{ route($childRoute, ['parent' => $row->id]) }}"
                                           class="badge bg-secondary text-decoration-none">
                                            {{ $row->children_count }}
                                        </a>
                                        @can('subcategory:create')
                                            <a href="{{ route('categories.create', ['parent' => $row->id, 'back' => request()->fullUrl()]) }}"
                                               class="badge bg-info text-decoration-none"
                                               title="{{ __('Add a :level under :name', ['level' => Str::lower(__($childName)), 'name' => $row->name]) }}">+ {{ __('add') }}</a>
                                        @endcan
                                    </td>
                                @endif

                                <td>
                                    <img src="{{ getImage($row->thumbnail) }}" width="70" alt="">
                                </td>
                                <td>
                                    @if ($row->hasContact())
                                        <span class="badge bg-success">{{ $row->phone ?: __('on') }}</span>
                                    @else
                                        <span class="badge bg-secondary">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->status == 1)
                                        <a class="badge bg-success">{{ __('Publish') }}</a>
                                    @else
                                        <a class="badge bg-danger">{{ __('Draft') }}</a>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group" role="group">
                                        @can('subcategory:edit')
                                            <a href="{{ route('categories.edit', ['category' => $row, 'back' => request()->fullUrl()]) }}" class="btn btn-primary">
                                                <i class="far fa-edit"></i>
                                            </a>
                                        @endcan
                                        @can('subcategory:delete')
                                            <a href="{{ route('categories.destroy', $row->id) }}"
                                               class="btn btn-danger delete_btn">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $childName ? 8 : 7 }}" class="text-center">
                                    {{ __('No :level yet — use', ['level' => Str::lower(__($levelName))]) }}
                                    <b>{{ __('Add :level', ['level' => __($levelName)]) }}</b> {{ __('to create one.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $rows->links() }}
    </div>

    @push('scripts')
        @include('partials.select2-assets')
        <script>
            $(function () {
                $('.searchable').select2({ width: '100%' });
            });
        </script>
    @endpush
@endsection
