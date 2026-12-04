@extends('layout.master')
@php
    // A new business starts with its type's modules; an existing one keeps its own.
    $modules = old('modules', $office->exists ? array_keys(array_filter(
        \App\Models\Office::MODULES, fn ($label, $key) => $office->hasModule($key), ARRAY_FILTER_USE_BOTH
    )) : ($office->type?->moduleKeys() ?? array_keys(\App\Models\Office::MODULES)));
    $backUrl = route('offices.index', array_filter(['type' => $office->business_type_id]));
@endphp
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">
            {{ $office->exists ? __('Edit Business / Organization') : __('Add client') }}
            @if ($office->type)<small class="text-white-50">· {{ $office->type->name }}</small>@endif
        </h5>
        <a href="{{ $backUrl }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ $office->exists ? route('offices.update', $office) : route('offices.store') }}" enctype="multipart/form-data">
            @csrf
            @if ($office->exists) @method('PUT') @endif

            <div class="row">
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Business type') }}</label>
                    <select name="business_type_id" class="form-control" data-business-type>
                        <option value="">{{ __('— No type —') }}</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}" data-modules='@json($type->moduleKeys())' @selected(old('business_type_id', $office->business_type_id) == $type->id)>{{ $type->name }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">{{ $office->exists ? __('Changing the type does not change the modules below unless you pick them.') : __('Picking a type ticks its modules below.') }}</small>
                </div>
                <div class="mb-3 col-md-8">
                    <label class="form-label">{{ __('Business / Organization name') }}</label>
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

            @include('offices.module-tiles', ['modules' => $modules, 'legend' => __('What this business uses')])

            @include('offices.bill-settings', ['settings' => $settings])

            {{-- Set here only: the office sees the photos on its POS counter but cannot change them. --}}
            <fieldset class="border rounded p-3 mb-3" id="posBannerSettings">
                <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('POS photo banner') }}</legend>
                <small class="text-muted d-block mb-2">{{ __('Up to 3 photos shown as a slider above the POS counter. With none, the counter shows its maroon design.') }}</small>
                @php $banners = array_values((array) ($office->pos_banners ?? [])); @endphp
                <div class="row">
                    @for ($slot = 0; $slot < \App\Http\Controllers\OfficeController::POS_BANNERS; $slot++)
                        <div class="mb-3 col-md-4">
                            <label class="form-label">{{ __('Photo :n', ['n' => $slot + 1]) }}</label>
                            <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                                <input name="pos_banners[{{ $slot }}]" type="file" accept="image/*" class="file-upload-field">
                            </div>
                            @error('pos_banners.'.$slot)<small class="text-danger d-block">{{ $message }}</small>@enderror
                            @if (! empty($banners[$slot]))
                                <div class="mt-2">
                                    <img src="{{ getImage($banners[$slot]) }}" alt="" style="height:48px;max-width:110px;object-fit:cover;border-radius:6px">
                                    <label class="ml-2 mb-0 small"><input type="checkbox" name="remove_pos_banners[]" value="{{ $slot }}"> {{ __('Remove') }}</label>
                                </div>
                            @endif
                        </div>
                    @endfor
                </div>
            </fieldset>

            {{-- Document writing's letterhead: set here only; the office prints with it but cannot change it. --}}
            <fieldset class="border rounded p-3 mb-3" id="letterheadSettings">
                <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">लेटरहेड — कागजात लेखन / Letterhead — document writing</legend>
                <small class="text-muted d-block mb-2">लोगो र संस्थाको विवरण माथिको व्यवसाय विवरणबाट आउँछ। तयार लेटरहेड राखे नाम / ठेगानाको सट्टा त्यही छापिन्छ। / The logo and details come from the business details above. A designed letterhead, when set, prints in place of the name and address.</small>
                <div class="row">
                    <div class="mb-3 col-md-6">
                        <label class="form-label">तयार लेटरहेड — PNG/JPG/WebP, ८०० KB सम्म / Designed letterhead — PNG/JPG/WebP, up to 800 KB</label>
                        <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                            <input name="letterhead_image" type="file" accept="image/png,image/jpeg,image/webp" class="file-upload-field">
                        </div>
                        @error('letterhead_image')<small class="text-danger d-block">{{ $message }}</small>@enderror
                        @if ($office->letterhead_image)
                            <div class="mt-2">
                                <img src="{{ asset('storage/'.$office->letterhead_image) }}" alt="" style="height:48px;max-width:260px;object-fit:contain;border:1px solid #eee;border-radius:6px">
                                <label class="ml-2 mb-0 small"><input type="checkbox" name="remove_letterhead_image" value="1"> {{ __('Remove') }}</label>
                            </div>
                        @endif
                    </div>
                    <div class="mb-3 col-md-6">
                        <label class="form-label">फुटर / Footer</label>
                        <input type="text" name="letterhead_footer" class="form-control" maxlength="500" value="{{ old('letterhead_footer', $office->letterhead_footer) }}">
                        @error('letterhead_footer')<small class="text-danger d-block">{{ $message }}</small>@enderror
                    </div>
                </div>
            </fieldset>

            @unless ($office->exists)
                <fieldset class="border rounded p-3 mb-3">
                    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('Subscription') }}</legend>
                    <small class="text-muted d-block mb-2">{{ __("Starts today. Renew it later from this office's edit page.") }}</small>
                    <div class="row">
                        <div class="mb-3 col-md-4">
                            <label class="form-label">{{ __('Plan') }}</label>
                            <input type="text" name="sub_plan" class="form-control" maxlength="255" value="{{ old('sub_plan') }}" placeholder="{{ __('e.g. Yearly') }}">
                        </div>
                        <div class="mb-3 col-md-4">
                            <label class="form-label">{{ __('Period') }}</label>
                            <select name="sub_months" class="form-control">
                                <option value="">{{ __('No subscription yet') }}</option>
                                @foreach ([1 => __('1 month'), 3 => __('3 months'), 6 => __('6 months'), 12 => __('1 year'), 24 => __('2 years')] as $months => $label)
                                    <option value="{{ $months }}" @selected(old('sub_months') == $months)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3 col-md-4">
                            <label class="form-label">{{ __('Amount') }}</label>
                            <input type="number" name="sub_amount" class="form-control" min="0" step="0.01" value="{{ old('sub_amount') }}">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="border rounded p-3 mb-3">
                    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('Business admin login') }}</legend>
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
        <h3 class="lg-title mb-0"><i class="fas fa-user-shield"></i> {{ __('Business admin') }}</h3>
        <a href="{{ route('offices.users', $office) }}" class="btn btn-sm btn-outline-secondary">{{ __('All logins of this business') }}</a>
    </div>
    <p class="text-muted small">{{ __('The office admin can do everything in this office\'s books — every module ticked above, now and when more are switched on. Staff logins and the website are set by the super admin.') }}</p>

    @foreach ($admins->isEmpty() ? [null] : $admins as $admin)
        @php $mine = old('admin_id') == ($admin?->id); @endphp
        <form method="POST" action="{{ route('offices.admin', $office) }}" class="border rounded p-3 mb-2">
            @csrf
            @method('PUT')
            @if ($admin)<input type="hidden" name="admin_id" value="{{ $admin->id }}">@endif
            @if (! $admin)
                <div class="alert alert-warning py-2">{{ __('This business has no admin login yet. Add one:') }}</div>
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
    <small class="text-muted">{{ __('To make another login an admin, tick "Business admin" for it on the logins page.') }}</small>
</div>
@endif

@if ($office->exists)
<div class="lg-card mt-3" id="subscription">
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:6px">
        <h3 class="lg-title mb-0"><i class="fas fa-calendar-check"></i> {{ __('Subscription') }}</h3>
        <div>{{ __('Expires') }}: @include('offices.expiry-badge', ['office' => $office])</div>
    </div>

    @include('offices.subscriptions', ['office' => $office, 'subscriptions' => $subscriptions])
</div>
@endif
@endsection

@push('scripts')
<script>
    // Picking a type ticks that type's modules (on a new business, or when asked on an existing one).
    (function () {
        var select = document.querySelector('[data-business-type]');
        if (!select) return;
        var existing = @json($office->exists);
        select.addEventListener('change', function () {
            var option = select.options[select.selectedIndex];
            if (!option.dataset.modules) return;
            if (existing && !confirm(@json(__("Tick this type's modules for this business?")))) return;
            var keys = JSON.parse(option.dataset.modules);
            document.querySelectorAll('input[name="modules[]"]').forEach(function (box) {
                box.checked = keys.indexOf(box.value) !== -1;
                box.dispatchEvent(new Event('change'));
            });
        });
    })();
</script>
@endpush
