@extends('layout.master')
@section('main-content')
    <div class="container">
        <form action="" class="mb-3 card">
            <div class="row card-body">
                <div class="col-md-3 mb-2">
                    <input type="search" name="keyword" value="{{request()->query('keyword')}}" class="form-control" placeholder="{{ __('Search...') }}">
                </div>
                @include('partials.category-cascade', [
                    'categoryTree' => $categoryTree,
                    'labels' => \App\Models\Category::POST_LEVEL_NAMES,
                    'selected' => $selectedTrail,
                    'columns' => 3,
                ])
                <div class="col-md-2 mb-2">
                        <select name="status" id="status" class="form-control form-select">
                            <option value="" selected>{{ __('All') }}</option>
                            <option value="1" {{ request()->query('status')? 'selected' : '' }}>{{ __('Publish') }}</option>
                            <option value="0" {{ request()->query('status')!=''&&request()->query('status')==0 ? 'selected' : '' }}>{{ __('Draft') }}</option>
                        </select>
                    </div>
                    {{-- <div class="col-md-2 mb-2">
                        <input type="text" name="dates" id="" class="form-control" value="{{request()->query('dates')}}">
                    </div> --}}
                    <div class="col-md-1">
                        <button class="btn btn-primary"><i class="fas fa-search"></i></button>
                    </div>
            </div>
        </form>
        <div class="card">
            <div class="card-header d-flex justify-content-between bg-dark">
                <div>
                    <h5 class="card-title text-white">{{ __('Post List') }}</h5>
                </div>
                <div>
                    @can('post:create')
                        <a href="{{ route('blogs.create') }}" class="btn btn-info btn-sm">
                            <o class="fas fa-plus"></o>
                            {{ __('Add Post') }}
                        </a>
                    @endcan
                </div>
            </div>

            <div class="card-body">
                <table id="myTable" class="table table-responsive-sm">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Title') }}</th>
                            <th>{{ __('Thumbnail') }}</th>
                            <th>{{ __('Author') }}</th>
                            <th>{{ __('Created At') }}</th>
                            <th>{{ __('Status') }}</th>

                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($posts as $post)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $post->title }}</td>

                                <td><img src="{{ getImage($post->thumbnail) }}" width="80" alt="" /></td>
                                {{-- Stays on the post after the account is gone; it just reads "Deleted user". --}}
                                <td>{{ $post->author->name }}</td>
                                <td>{{ Carbon\Carbon::parse($post->created_at)->format('d/m/Y') }}</td>

                                <td>
                                    @if ($post->status == 1)
                                        <a class="badge bg-success">{{ __('Publish') }}</a>
                                    @else
                                        <a class="badge bg-danger">{{ __('Draft') }}</a>
                                    @endif

                                    @if ($post->is_breaking)
                                        <a class="badge bg-warning text-dark">{{ __('Breaking') }}</a>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group" role="group">
                                        {{-- Only the author (or a super admin) edits and deletes; others just view. --}}
                                        @php $mine = $post->isManageableBy(auth()->user()); @endphp
                                        @if ($mine)
                                            @can('post:edit')
                                                <a
                                                    href="{{ route('blogs.edit', ['post' => $post, 'back' => request()->fullUrl()]) }}"
                                                    class="btn btn-primary"
                                                >
                                                    <i class="far fa-edit"></i>
                                                </a>
                                            @endcan
                                        @endif
                                        <a
                                            href="{{ route('blogs.show', $post) }}"
                                            class="btn btn-primary"
                                            target="_blank"
                                        >
                                            <i class="far fa-eye"></i>
                                        </a>
                                        @if ($mine)
                                            @can('post:delete')
                                                <a
                                                    href="{{ route('blogs.destroy',$post) }}"
                                                    class="btn btn-danger delete_btn"
                                                >
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        {{ $posts->withQueryString()->links() }}

    </div>
@endsection

@push('scripts')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
@include('partials.category-cascade-script')

<script>
    $('input[name="dates"]').daterangepicker();
</script>
@endpush
