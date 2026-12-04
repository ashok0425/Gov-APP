@extends('layout.master')

@section('main-content')
    <div class="d-flex flex-column-fluid">
        <div class="container">
            <div class="card card-custom">
                <div class="card-header d-flex justify-content-between bg-dark">
                    <div>
                        <h5 class="card-title text-white">{{ __('User List') }}</h5>
                    </div>
                    <div>
                        @can('user:create')
                            <a href="{{ route('access.create') }}" class="btn btn-info btn-sm">
                                <o class="fas fa-plus"></o>
                                {{ __('Add User') }}
                            </a>
                        @endcan
                    </div>
                </div>
                <div class="card-body">
                    <table class="table" id="kt_datatable">
                        <thead>
                            <tr>
                                <th>{{ __('Name') }}</th>
                                <th>{{ __('Email') }}</th>
                                <th>{{ __('Category access') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($users as $user)
                                <tr>
                                    <td>{{ $user->name }}</td>
                                    <td>{{ $user->email }}</td>
                                    <td>{{ $user->categories->isEmpty() ? __('All') : $user->pinnedPaths()->implode(', ') }}</td>
                                    <td>
                                        @if ($user->status == 1)
                                            <a class="badge bg-success">{{ __('Publish') }}</a>
                                        @else
                                            <a class="badge bg-danger">{{ __('Draft') }}</a>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            @can('user:edit')
                                                <a href="{{ route('access.edit', ['id' => $user->id]) }}" class="btn btn-info btn-sm">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                            @endcan
                                            @can('user:delete')
                                                <a href="{{ route('access.destroy', $user->id) }}" class="btn btn-danger btn-sm delete_btn" title="{{ __('Delete') }}">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            @endcan

                                        </div>
                                    </td>
                                    <td></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')

@endpush
