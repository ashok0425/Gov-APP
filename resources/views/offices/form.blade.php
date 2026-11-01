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
                    <input type="text" name="name" class="form-control" required value="{{ old('name', $office->name) }}">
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
                @foreach (\App\Models\Office::moduleGroups() as $group => $groupModules)
                    <div class="lg-card" data-module-group>
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:6px">
                            <b>{{ $group === 'common' ? __('Common modules') : __('Optional modules') }}</b>
                            <small class="text-muted">{{ $group === 'common' ? __('The accounting every office keeps') : __('Switch on for the kind of office: shop, ward office, organisation') }}</small>
                            <label class="small mb-0"><input type="checkbox" data-module-all> {{ __('All') }}</label>
                        </div>
                        <div class="lg-grid lg-four">
                            @foreach ($groupModules as $key => $label)
                                <label class="lg-module mb-0 module-tile" for="module-{{ $key }}" style="cursor:pointer">
                                    <input class="float-right" type="checkbox" name="modules[]" value="{{ $key }}" id="module-{{ $key }}" @checked(in_array($key, $modules, true))>
                                    <span class="lg-mi"><i class="{{ \App\Models\Office::MODULE_ICONS[$key] ?? 'fas fa-cube' }}"></i></span>
                                    <strong>{{ __($label) }}</strong>
                                    <small>{{ __(\App\Models\Office::MODULE_NOTES[$key] ?? '') }}</small>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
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

@if ($office->exists)
<div class="lg-card mt-3" id="office-admin">
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:6px">
        <h3 class="lg-title mb-0"><i class="fas fa-user-shield"></i> {{ __('Office admin') }}</h3>
        <a href="{{ route('offices.users', $office) }}" class="btn btn-sm btn-outline-secondary">{{ __('All logins of this office') }}</a>
    </div>
    <p class="text-muted small">{{ __('The office admin can do everything in this office\'s books — every module ticked above, now and when more are switched on — and manages its staff logins. The website is not included.') }}</p>

    @foreach ($admins->isEmpty() ? [null] : $admins as $admin)
        @php $mine = old('admin_id') == ($admin?->id); @endphp
        <form method="POST" action="{{ route('offices.admin', $office) }}" class="border rounded p-3 mb-2">
            @csrf
            @method('PUT')
            @if ($admin)<input type="hidden" name="admin_id" value="{{ $admin->id }}">@endif
            @if (! $admin)
                <div class="alert alert-warning py-2">{{ __('This office has no admin login yet. Add one:') }}</div>
            @endif
            @if ($mine && $errors->hasAny(['admin_name', 'admin_email', 'admin_phone', 'admin_password']))
                <div class="alert alert-danger py-2">@foreach (collect(['admin_name', 'admin_email', 'admin_phone', 'admin_password'])->flatMap(fn ($field) => $errors->get($field)) as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif
            <div class="row">
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Name') }}</label>
                    <input type="text" name="admin_name" class="form-control" required maxlength="255" value="{{ $mine ? old('admin_name') : $admin?->name }}">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Email') }}</label>
                    <input type="email" name="admin_email" class="form-control" required value="{{ $mine ? old('admin_email') : $admin?->email }}">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label">{{ __('Phone') }}</label>
                    <input type="text" name="admin_phone" class="form-control" required value="{{ $mine ? old('admin_phone') : $admin?->phone }}">
                </div>
                <div class="col-md-2 mb-2">
                    <label class="form-label">{{ $admin ? __('New password') : __('Password') }}</label>
                    <input type="password" name="admin_password" class="form-control" minlength="6" autocomplete="new-password" @required(! $admin)>
                </div>
                <div class="col-md-2 mb-2 d-flex align-items-end" style="gap:8px">
                    @if ($admin)
                        <label class="small mb-2"><input type="checkbox" name="admin_status" value="1" @checked($admin->status)> {{ __('Active') }}</label>
                    @endif
                    <button class="btn btn-primary mb-1">{{ __('Save') }}</button>
                </div>
            </div>
        </form>
    @endforeach
    <small class="text-muted">{{ __('To make another login an admin, tick "Office admin" for it on the logins page.') }}</small>
</div>
@endif
@endsection

@push('scripts')
<script>
    // "All" ticks or clears a whole group, and follows its boxes.
    document.querySelectorAll('[data-module-group]').forEach(function (group) {
        var all = group.querySelector('[data-module-all]');
        var boxes = group.querySelectorAll('input[name="modules[]"]');
        function follow() { all.checked = Array.prototype.every.call(boxes, function (b) { return b.checked; }); }
        all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); });
        function paint() { boxes.forEach(function (b) { b.closest('.module-tile').classList.toggle('off', !b.checked); }); }
        boxes.forEach(function (b) { b.addEventListener('change', function () { follow(); paint(); }); });
        all.addEventListener('change', paint);
        follow();
        paint();
    });
</script>
@endpush
