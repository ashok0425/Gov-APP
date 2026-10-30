@extends('layout.master')
@php
    $things = collect($rows)->collapse();
    $actions = \App\Http\Controllers\OfficeController::PERMISSION_ACTIONS;
    // "Posts / blog: See, Add" — one line per thing a login may touch.
    $summary = fn ($names) => collect($names)
        ->map(fn ($name) => explode(':', $name, 2))
        ->filter(fn ($pair) => isset($things[$pair[0]], $actions[$pair[1] ?? '']))
        ->groupBy(0)
        ->map(fn ($pairs, $thing) => __($things[$thing]).': '.collect($pairs)->map(fn ($pair) => __($actions[$pair[1]]))->implode(', '));
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
        <h3 class="mb-0"><i class="fas fa-building"></i> {{ $office->name }} <small class="text-muted h5">— {{ __('Logins') }}</small></h3>
        <div>
            <button type="button" class="btn btn-primary btn-sm" data-toggle="collapse" data-target="#newLogin"><i class="fas fa-plus"></i> {{ __('Add login') }}</button>
            @if ($super)
                <a href="{{ route('offices.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
            @endif
        </div>
    </div>

    <div id="newLogin" class="card collapse {{ $users->isEmpty() || $errors->any() ? 'show' : '' }}">
        <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Add login to :office', ['office' => $office->name]) }}</h5></div>
        <div class="card-body">
            <form method="POST" action="{{ route('offices.users.store', $office) }}">
                @csrf
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <label class="form-label">{{ __('Name') }}</label>
                        <input type="text" name="name" class="form-control" required value="{{ old('name') }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">{{ __('Email') }}</label>
                        <input type="email" name="email" class="form-control" required value="{{ old('email') }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">{{ __('Phone') }}</label>
                        <input type="text" name="phone" class="form-control" required value="{{ old('phone') }}">
                    </div>
                    <div class="col-md-3 mb-3">
                        <label class="form-label">{{ __('Password') }}</label>
                        <input type="password" name="password" class="form-control" required minlength="6" autocomplete="new-password">
                    </div>
                </div>

                <h6>{{ __('What this login can do') }}</h6>
                @include('offices.permission-grid', ['granted' => old('permissions', ['accounts:view', 'income:view', 'income:create', 'expense:view', 'expense:create']), 'key' => 'new'])

                @if ($super)
                    <h6 class="mt-3">{{ __('Posts only in these categories') }} <small class="text-muted">({{ __('optional — leave empty to allow every category') }})</small></h6>
                    @error('category')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    @include('partials.category-access-picker', ['categoryTree' => $categoryTree, 'selectedLevels' => [], 'columns' => 3])
                @else
                    <small class="text-muted d-block mb-2">{{ __('You can give only what you can do yourself.') }}</small>
                @endif

                <button class="btn btn-primary">{{ __('Add login') }}</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">{{ __('Logins of this office') }} ({{ $users->count() }})</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Can') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php $granted = $user->permissions->pluck('name'); @endphp
                        <tr>
                            <td>
                                <strong>{{ $user->name }}</strong>
                                <small class="d-block text-muted">{{ $user->email }} · {{ $user->phone }}</small>
                            </td>
                            <td class="small">
                                {{-- The first few, and the rest behind "See all". --}}
                                @php $lines = $summary($granted)->values(); @endphp
                                @foreach ($lines->take(3) as $line)
                                    <div>{{ $line }}</div>
                                @endforeach
                                @if ($lines->count() > 3)
                                    <div class="collapse" id="perms-{{ $user->id }}">
                                        @foreach ($lines->slice(3) as $line)
                                            <div>{{ $line }}</div>
                                        @endforeach
                                    </div>
                                    <a href="#perms-{{ $user->id }}" data-toggle="collapse" class="acc-see-all"
                                       data-more="{{ __('See all') }} (+{{ $lines->count() - 3 }})" data-less="{{ __('Show less') }}">{{ __('See all') }} (+{{ $lines->count() - 3 }})</a>
                                @endif
                                @if ($user->categories->isNotEmpty())
                                    <div class="text-muted"><i class="fas fa-thumbtack"></i> {{ $user->pinnedPaths()->implode(', ') }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($user->status)
                                    <span class="badge bg-success">{{ __('Active') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('Inactive') }}</span>
                                @endif
                            </td>
                            <td class="text-right text-nowrap">
                                <button type="button" class="btn btn-outline-primary btn-sm" data-toggle="collapse" data-target="#edit-user-{{ $user->id }}"><i class="far fa-edit"></i></button>
                                @unless ($user->id === auth()->id())
                                    <a href="{{ route('offices.users.destroy', [$office, $user]) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                                @endunless
                            </td>
                        </tr>
                        <tr class="collapse" id="edit-user-{{ $user->id }}">
                            <td colspan="4" class="bg-light">
                                <form method="POST" action="{{ route('offices.users.update', [$office, $user]) }}">
                                    @csrf
                                    @method('PUT')
                                    <div class="row">
                                        <div class="col-md-3 mb-2"><label class="small">{{ __('Name') }}</label><input type="text" name="name" class="form-control form-control-sm" value="{{ $user->name }}" required></div>
                                        <div class="col-md-3 mb-2"><label class="small">{{ __('Email') }}</label><input type="email" name="email" class="form-control form-control-sm" value="{{ $user->email }}" required></div>
                                        <div class="col-md-3 mb-2"><label class="small">{{ __('Phone') }}</label><input type="text" name="phone" class="form-control form-control-sm" value="{{ $user->phone }}" required></div>
                                        <div class="col-md-3 mb-2"><label class="small">{{ __('New password') }}</label><input type="password" name="password" class="form-control form-control-sm" minlength="6" autocomplete="new-password" placeholder="{{ __('Leave empty to keep') }}"></div>
                                    </div>
                                    @if (! $super && $user->id === auth()->id())
                                        {{-- Their own login: details and password only. --}}
                                        <small class="text-muted d-block mb-2">{{ __('Your own permissions are changed by the service provider.') }}</small>
                                    @else
                                        @include('offices.permission-grid', ['granted' => $granted, 'key' => 'u'.$user->id])
                                        @if ($super)
                                            <h6 class="mt-2 small">{{ __('Posts only in these categories') }} <span class="text-muted">({{ __('optional — leave empty to allow every category') }})</span></h6>
                                            @include('partials.category-access-picker', ['categoryTree' => $categoryTree, 'selectedLevels' => $levels[$user->id] ?? [], 'columns' => 3])
                                        @endif
                                        <label class="small mr-3"><input type="checkbox" name="status" value="1" @checked($user->status)> {{ __('Active (can log in)') }}</label>
                                    @endif
                                    <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted">{{ __('No logins yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @include('partials.select2-assets')
    @include('partials.category-access-picker-script')
    <script>
        // "See all (+5)" becomes "Show less" while the rest is open.
        jQuery(function ($) {
            $('.acc-see-all').each(function () {
                var link = $(this), box = $(link.attr('href'));
                box.on('shown.bs.collapse', function () { link.text(link.data('less')); });
                box.on('hidden.bs.collapse', function () { link.text(link.data('more')); });
            });
        });
    </script>
@endpush
