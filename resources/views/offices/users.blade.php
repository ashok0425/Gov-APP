@extends('layout.master')
@php
    // Plain words for the permission names.
    $labels = [
        'accounts:view' => 'See the books',
        'accounts:create' => 'Add entries',
        'accounts:edit' => 'Edit entries',
        'accounts:delete' => 'Delete entries',
        'accounts:settings' => 'Change settings',
        'user:view' => 'See staff',
        'user:create' => 'Add staff',
        'user:edit' => 'Edit staff',
        'user:delete' => 'Remove staff',
    ];
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
        <h3 class="mb-0"><i class="fas fa-building"></i> {{ $office->name }} <small class="text-muted h5">— {{ __('Logins') }}</small></h3>
        <a href="{{ route('offices.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>

    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Add login to :office', ['office' => $office->name]) }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('offices.users.store', $office) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ __('Name') }}</label>
                            <input type="text" name="name" class="form-control" required value="{{ old('name') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Email') }}</label>
                            <input type="email" name="email" class="form-control" required value="{{ old('email') }}">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Phone') }}</label>
                                <input type="text" name="phone" class="form-control" required value="{{ old('phone') }}">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Password') }}</label>
                                <input type="password" name="password" class="form-control" required minlength="6" autocomplete="new-password">
                            </div>
                        </div>
                        <label class="form-label">{{ __('Can') }}</label>
                        @foreach ($permissions as $permission)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->name }}" id="new-{{ $permission->id }}"
                                       @checked(in_array($permission->name, old('permissions', ['accounts:view', 'accounts:create']), true))>
                                <label class="form-check-label" for="new-{{ $permission->id }}">{{ __($labels[$permission->name] ?? $permission->name) }}</label>
                            </div>
                        @endforeach
                        <button class="btn btn-primary btn-block mt-3">{{ __('Add login') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg">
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
                                    <td>
                                        @foreach ($granted as $name)
                                            <span class="badge bg-light text-dark border">{{ __($labels[$name] ?? $name) }}</span>
                                        @endforeach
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
                                        <a href="{{ route('offices.users.destroy', [$office, $user]) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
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
                                            <div class="row">
                                                @foreach ($permissions as $permission)
                                                    <div class="col-6 col-md-4">
                                                        <label class="small"><input type="checkbox" name="permissions[]" value="{{ $permission->name }}" @checked($granted->contains($permission->name))> {{ __($labels[$permission->name] ?? $permission->name) }}</label>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <label class="small mr-3"><input type="checkbox" name="status" value="1" @checked($user->status)> {{ __('Active (can log in)') }}</label>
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
    </div>
</div>
@endsection
