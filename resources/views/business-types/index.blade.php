@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Business types') }}</h1>
            <div class="lg-sub">{{ __('Make a type first — Shop, Government, School — and pick its modules. Then add businesses inside it.') }}</div>
        </div>
        <div class="lg-actions">
            <a href="{{ route('business-types.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('Add business type') }}</a>
        </div>
    </div>

    <div class="lg-grid lg-three">
        @forelse ($types as $type)
            <div class="lg-card mb-0 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start" style="gap:8px">
                    <div class="d-flex align-items-center" style="gap:12px">
                        <span class="bt-icon"><i class="{{ $type->iconClass() }}"></i></span>
                        <div>
                            <div class="pkg-plan" style="font-size:17px;font-weight:500">{{ $type->name }}</div>
                            <small class="text-muted">{{ trans_choice(':count business|:count businesses', $type->offices_count, ['count' => $type->offices_count]) }}</small>
                        </div>
                    </div>
                    @unless ($type->status)<span class="lg-pill grey">{{ __('Inactive') }}</span>@endunless
                </div>
                @if ($type->description)<p class="text-muted small mt-2 mb-0">{{ $type->description }}</p>@endif
                <div class="mt-2 mb-3">
                    @foreach ($type->moduleKeys() as $key)
                        @isset (\App\Models\Office::MODULES[$key])
                            <span class="badge bg-light text-dark border">{{ __(\App\Models\Office::MODULES[$key]) }}</span>
                        @endisset
                    @endforeach
                </div>
                <div class="mt-auto d-flex flex-wrap" style="gap:6px">
                    <a href="{{ route('offices.index', ['type' => $type->id]) }}" class="btn btn-sm btn-primary"><i class="fas fa-list"></i> {{ __('Businesses') }}</a>
                    <a href="{{ route('offices.create', ['type' => $type->id]) }}" class="btn btn-sm btn-info"><i class="fas fa-plus"></i> {{ __('Add business') }}</a>
                    <a href="{{ route('business-types.edit', $type) }}" class="btn btn-sm btn-outline-primary" title="{{ __('Edit') }}"><i class="far fa-edit"></i></a>
                    @unless ($type->offices_count)
                        <a href="{{ route('business-types.destroy', $type) }}" class="btn btn-sm btn-danger delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
                    @endunless
                </div>
            </div>
        @empty
            <div class="lg-card">
                <h3 class="lg-title">{{ __('No business types yet') }}</h3>
                <p class="text-muted">{{ __('Start with one, like "Shop" or "Government office", and pick the modules it needs.') }}</p>
                <a href="{{ route('business-types.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('Add business type') }}</a>
            </div>
        @endforelse
    </div>
</div>
@endsection
