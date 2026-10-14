@extends('layout.master')
@section('main-content')
    @php
        define('PAGE', 'setting');
    @endphp

    <div class="container">
        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __('Banner List') }}</h5>
                </div>
                <div>
                    @can('banners:create')
                        <a href="{{ route('banners.create',['type'=>request()->query('type')]) }}" class="btn btn-info btn-sm">
                            <o class="fas fa-plus"></o>
                            {{ __('Add Banner') }}
                        </a>
                    @endcan
                </div>
            </div>

            <table id="myTable" class="table table-responsive-sm">
                <thead>
                    <tr>
                        <th>#</th>

                        <th>{{ __('Banner Image') }}</th>
                        <th>{{ __('Title') }}</th>
                        <th>{{ __('Palika') }}</th>

                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($banners as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><img src="{{ getImage($item->thumbnail) }}" alt="" width="70" /></td>
                            <td>{{ $item->title }}</td>
                            <td>{{ $item->business?->name?? __('Home Page Banner') }}</td>


                            <td>
                                @if ($item->status == 1)
                                    <a class="badge bg-success">{{ __('Publish') }}</a>
                                @else
                                    <a class="badge bg-danger">{{ __('Draft') }}</a>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group" role="group">
                                    @can('banners:edit')
                                        <a
                                            href="{{ route('banners.edit', $item) }}"
                                            class="btn btn-primary"
                                        >
                                            <i class="far fa-edit"></i>
                                        </a>
                                    @endcan
                                    @can('banners:delete')
                                        <a
                                            href="{{ route('banners.destroy',$item) }}"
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
        {{$banners->withQueryString()->links()}}
    </div>
@endsection
