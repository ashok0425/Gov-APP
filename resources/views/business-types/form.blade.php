@extends('layout.master')
@php
    $modules = old('modules', $type->exists ? $type->moduleKeys() : \App\Models\Office::COMMON_MODULES);
@endphp
@section('main-content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark">
        <h5 class="card-title text-white mb-0">{{ $type->exists ? __('Edit business type') : __('Add business type') }}</h5>
        <a href="{{ route('business-types.index') }}" class="btn btn-info btn-sm">{{ __('Back') }}</a>
    </div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        @endif
        <form method="POST" action="{{ $type->exists ? route('business-types.update', $type) : route('business-types.store') }}">
            @csrf
            @if ($type->exists) @method('PUT') @endif

            <div class="row">
                <div class="mb-3 col-md-4">
                    <label class="form-label">{{ __('Name') }}</label>
                    <input type="text" name="name" class="form-control" required maxlength="100" value="{{ old('name', $type->name) }}" placeholder="{{ __('e.g. Shop, Government office') }}">
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Icon') }}</label>
                    <select name="icon" class="form-control">
                        @foreach (\App\Models\BusinessType::ICONS as $icon => $label)
                            <option value="{{ $icon }}" @selected(old('icon', $type->icon) === $icon)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3 col-md-2">
                    <label class="form-label">{{ __('Order') }}</label>
                    <input type="number" name="sort" class="form-control" min="0" value="{{ old('sort', $type->sort ?? 0) }}">
                </div>
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Status') }}</label>
                    <select name="status" class="form-control">
                        <option value="1" @selected(old('status', $type->status) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $type->status) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="mb-3 col-12">
                    <label class="form-label">{{ __('Description') }}</label>
                    <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description', $type->description) }}">
                </div>
            </div>

            @include('offices.module-tiles', [
                'modules' => $modules,
                'legend' => __('Modules for this type'),
                'hint' => __('A business added under this type starts with these switched on. Each business can still be changed on its own page.'),
            ])

            @if ($type->exists && $type->offices_count)
                <label class="d-block mb-3">
                    <input type="checkbox" name="apply" value="1">
                    {{ trans_choice('Also give these exact modules to its :count business now|Also give these exact modules to its :count businesses now', $type->offices_count, ['count' => $type->offices_count]) }}
                </label>
            @endif

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </form>
    </div>
</div>
@endsection
