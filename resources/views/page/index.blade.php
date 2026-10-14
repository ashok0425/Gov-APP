@extends('layout.master')
@section('main-content')
    <div class="container">
        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __('Pages List') }}</h5>
                </div>
                <div>
                    @can('page:create')
                        <a href="{{ route('pages.create') }}" class="btn btn-info btn-sm">
                            <o class="fas fa-plus"></o>
                            {{ __('Add Page') }}
                        </a>
                    @endcan
                </div>
            </div>
            <div class="card-body">
                <table id="myTable" class="table table-responsive-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Page') }}</th>
                            <th>{{ __('Path') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pages as $page)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $page->name }}</td>
                                <td>{{ $page->slug }}</td>

                                <td>
                                    <div class="btn-group" role="group">
                                        <a
                                            href="{{ route('m.page', $page->slug) }}"
                                            class="btn btn-success"
                                            target="_blank"
                                            rel="noopener"
                                            title="{{ __('View public page') }}"
                                        >
                                            <i class="far fa-eye"></i>
                                        </a>
                                        @can('page:edit')
                                            <a
                                                href="{{ route('pages.edit', $page) }}"
                                                class="btn btn-primary"
                                            >
                                                <i class="far fa-edit"></i>
                                            </a>
                                        @endcan
                                        @can('page:delete')
                                            <a
                                                href="{{ route('pages.destroy', $page) }}"
                                                class="btn btn-danger delete_btn"
                                            >
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
