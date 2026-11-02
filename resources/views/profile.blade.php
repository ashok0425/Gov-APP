@extends('layout.master')
@php
    $role = $user->isSuperAdmin() ? __('Super admin') : ($user->is_office_admin ? __('Business admin') : __('Staff'));
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('My profile') }}</h1>
            <div class="lg-sub">{{ __('Your login, your details and your office\'s package') }}</div>
        </div>
    </div>

    <div class="lg-grid pf-grid">
        {{-- Who you are --}}
        <div>
            <div class="lg-card pf-hero">
                <img src="{{ getImage($user->profile_photo_path) }}" alt="{{ $user->name }}" class="pf-avatar">
                <div class="pf-name">{{ $user->name }}</div>
                <span class="lg-pill {{ $user->isSuperAdmin() ? 'red' : 'blue' }}">{{ $role }}</span>

                <ul class="pf-facts">
                    @if ($office)
                        <li><i class="fas fa-store"></i> <span>{{ $office->name }}</span></li>
                    @endif
                    <li><i class="fas fa-envelope"></i> <span>{{ $user->email }}</span></li>
                    @if ($user->phone)
                        <li><i class="fas fa-phone"></i> <span>{{ $user->phone }}</span></li>
                    @endif
                    <li><i class="fas fa-calendar-plus"></i> <span>{{ __('Member since') }} {{ bs_date($user->created_at) }}</span></li>
                    <li><i class="fas fa-clock"></i> <span>{{ __('Updated') }} {{ \Carbon\Carbon::parse($user->updated_at)->diffForHumans() }}</span></li>
                </ul>

                <a href="{{ route('logout') }}" class="btn btn-outline-danger btn-block mt-3"><i class="fas fa-sign-out-alt"></i> {{ __('Logout') }}</a>
            </div>

            @if ($office)
                @include('offices.package-card', ['office' => $office])

                @if ($subscriptions->isNotEmpty())
                    <div class="lg-card">
                        <h3 class="lg-title">{{ __('Package history') }}</h3>
                        <ul class="pf-facts mt-0">
                            @foreach ($subscriptions as $subscription)
                                <li class="justify-content-between">
                                    <span><b>{{ $subscription->plan ?: __('Subscription') }}</b><br><small class="text-muted">{{ bs_date($subscription->starts_on) }} → {{ bs_date($subscription->expires_on) }}</small></span>
                                    @if ($subscription->expires_on->lt(today()))
                                        <span class="lg-pill grey">{{ __('Ended') }}</span>
                                    @elseif ($subscription->starts_on->gt(today()))
                                        <span class="lg-pill blue">{{ __('Upcoming') }}</span>
                                    @else
                                        <span class="lg-pill">{{ __('Running') }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endif
        </div>

        {{-- What you can change --}}
        <div>
            @if ($errors->any())
                <div class="alert alert-danger">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif

            <div class="lg-card">
                <h3 class="lg-title"><i class="fas fa-user-edit"></i> {{ __('Edit Profile') }}</h3>
                <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="pf-photo">
                        <img src="{{ getImage($user->profile_photo_path) }}" alt="" id="pf-preview">
                        <div class="flex-grow-1">
                            <label class="form-label mb-1">{{ __('Photo') }}</label>
                            <input type="file" name="file" accept="image/*" class="form-control" id="pf-file">
                            <small class="text-muted">{{ __('JPG or PNG, up to 2 MB. Leave empty to keep the current one.') }}</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">{{ __('Name') }}</label>
                            <input type="text" name="name" class="form-control" required maxlength="255" value="{{ old('name', $user->name) }}">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">{{ __('Phone') }}</label>
                            <input type="text" name="phone" class="form-control" maxlength="20" value="{{ old('phone', $user->phone) }}">
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">{{ __('Email') }}</label>
                            <input type="email" name="email" class="form-control" required value="{{ old('email', $user->email) }}">
                        </div>
                    </div>
                    <button class="btn btn-primary"><i class="fas fa-save"></i> {{ __('Save') }}</button>
                </form>
            </div>

            <div class="lg-card">
                <h3 class="lg-title"><i class="fas fa-key"></i> {{ __('Change Password') }}</h3>
                <form action="{{ route('password') }}" method="POST">
                    @csrf
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">{{ __('Current Password') }}</label>
                            <input type="password" name="currentpassword" class="form-control" required autocomplete="current-password">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">{{ __('New Password') }}</label>
                            <input type="password" name="newpassword" class="form-control" required minlength="8" maxlength="16" autocomplete="new-password">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">{{ __('Confirm Password') }}</label>
                            <input type="password" name="confirmpassword" class="form-control" required minlength="8" maxlength="16" autocomplete="new-password">
                        </div>
                    </div>
                    <small class="text-muted d-block mb-3">{{ __('8 to 16 characters. You will be signed out and asked to sign in again.') }}</small>
                    <button class="btn btn-primary"><i class="fas fa-lock"></i> {{ __('Change Password') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Shows the picked photo before it is saved.
    document.getElementById('pf-file')?.addEventListener('change', function () {
        var file = this.files && this.files[0];
        if (file) document.getElementById('pf-preview').src = URL.createObjectURL(file);
    });
</script>
@endpush
