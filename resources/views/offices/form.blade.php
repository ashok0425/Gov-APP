@extends('layout.master')
@php
    $modules = old('modules', $office->exists ? array_keys(array_filter(
        \App\Models\Office::MODULES, fn ($label, $key) => $office->hasModule($key), ARRAY_FILTER_USE_BOTH
    )) : array_keys(\App\Models\Office::MODULES));
@endphp
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">{{ $office->exists ? __('Edit Office') : __('Add Office') }}</h5>
        <a href="{{ route('offices.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ $office->exists ? route('offices.update', $office) : route('offices.store') }}">
            @csrf
            @if ($office->exists) @method('PUT') @endif

            <div class="row">
                <div class="mb-3 col-md-6">
                    <label class="form-label">{{ __('Name') }}</label>
                    <input type="text" name="name" class="form-control" required value="{{ old('name', $office->name) }}"
                           placeholder="{{ __('e.g. Shree Community Forest User Group') }}">
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Phone') }}</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $office->phone) }}">
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="1" @selected(old('status', $office->status) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $office->status) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="mb-3 col-md-6">
                    <label class="form-label">{{ __('Email') }}</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $office->email) }}">
                </div>
                <div class="mb-3 col-md-6">
                    <label class="form-label">{{ __('Address') }}</label>
                    <input type="text" name="address" class="form-control" value="{{ old('address', $office->address) }}">
                </div>
            </div>

            <fieldset class="border rounded p-3 mb-3">
                <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('What this office uses') }}</legend>
                <small class="text-muted d-block mb-2">{{ __('Anything left unticked is hidden from this office: its menu, its forms and its reports.') }}</small>
                <div class="row">
                    @foreach (\App\Models\Office::MODULES as $key => $label)
                        <div class="col-sm-6 col-lg-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="modules[]" value="{{ $key }}" id="module-{{ $key }}" @checked(in_array($key, $modules, true))>
                                <label class="form-check-label" for="module-{{ $key }}">{{ __($label) }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>

            @unless ($office->exists)
                <fieldset class="border rounded p-3 mb-3">
                    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('Office admin login') }}</legend>
                    <small class="text-muted d-block mb-2">{{ __('Can keep this office\'s books and add its own staff.') }}</small>
                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">{{ __('Name') }}</label>
                            <input type="text" name="admin_name" class="form-control" required value="{{ old('admin_name') }}">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">{{ __('Email') }}</label>
                            <input type="email" name="admin_email" class="form-control" required value="{{ old('admin_email') }}">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">{{ __('Phone') }}</label>
                            <input type="text" name="admin_phone" class="form-control" required value="{{ old('admin_phone') }}">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">{{ __('Password') }}</label>
                            <input type="password" name="admin_password" class="form-control" required minlength="6" autocomplete="new-password">
                        </div>
                    </div>
                </fieldset>
            @endunless

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </form>
    </div>
</div>
@endsection
