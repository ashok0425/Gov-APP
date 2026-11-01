@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex justify-content-end mb-2">
        @can('minutes:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addMinuteModal"><i class="fas fa-plus"></i> {{ __('New decision') }}</button>
        @endcan
    </div>
    <div class="row">
        
        <div class="col-lg">
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:6px">
                    <h5 class="card-title mb-0"><i class="fas fa-book"></i> {{ __('Minute book') }}</h5>
                    <form method="GET"><input type="search" name="q" class="form-control form-control-sm" value="{{ request('q') }}"></form>
                </div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('Record each decision here once; income, expenses, wages and registers can then point to the decision behind them.') }}</p>
                    @forelse ($minutes as $minute)
                        <div class="border-bottom py-2 d-flex justify-content-between" style="gap:8px">
                            <div>
                                <strong>{{ $minute->number }}</strong> — <span class="text-primary">{{ $minute->title }}</span>
                                @if ($minute->summary)<div class="small text-muted">{{ $minute->summary }}</div>@endif
                                @if ($minute->invoices_count)
                                    <small class="text-muted">{{ __(':count entries in the books', ['count' => $minute->invoices_count]) }}</small>
                                @endif
                            </div>
                            <div class="text-right text-nowrap">
                                <small class="text-muted d-block">{{ bs_date($minute->date) }}</small>
                                @can('minutes:edit')
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-toggle="collapse" data-target="#edit-minute-{{ $minute->id }}" title="{{ __('Edit') }}"><i class="far fa-edit"></i></button>
                                @endcan
                                @can('minutes:delete')
                                    <a href="{{ route('accounts.minutes.destroy', $minute) }}" class="btn btn-sm btn-outline-danger delete_btn"><i class="fas fa-trash"></i></a>
                                @endcan
                            </div>
                        </div>
                        @can('minutes:edit')
                            <form method="POST" action="{{ route('accounts.minutes.update', $minute) }}" class="collapse bg-light border rounded p-2 my-2" id="edit-minute-{{ $minute->id }}">
                                @csrf
                                @method('PUT')
                                <div class="row">
                                    <div class="col-4 mb-2"><label class="small">{{ __('Decision no.') }}</label><input type="text" name="number" class="form-control form-control-sm" value="{{ $minute->number }}" required maxlength="50"></div>
                                    <div class="col-8 mb-2"><label class="small">{{ __('Date') }}</label><x-bs-date name="date" :value="$minute->date" required small /></div>
                                </div>
                                <div class="mb-2"><label class="small">{{ __('Subject') }}</label><input type="text" name="title" class="form-control form-control-sm" value="{{ $minute->title }}" required maxlength="255"></div>
                                <div class="mb-2"><label class="small">{{ __('Summary') }}</label><textarea name="summary" rows="2" class="form-control form-control-sm">{{ $minute->summary }}</textarea></div>
                                <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                            </form>
                        @endcan
                    @empty
                        <p class="text-center text-muted mb-0">{{ __('No decisions yet.') }}</p>
                    @endforelse
                    <div class="mt-2">{{ $minutes->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</div>

@can('minutes:create')
<x-acc-modal id="addMinuteModal" :title="__('New decision')" size="modal-lg">
<form method="POST" action="{{ route('accounts.minutes.store') }}">
                        @csrf
                        <input type="hidden" name="_modal" value="addMinuteModal">
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Decision no.') }}</label>
                                <input type="text" name="number" class="form-control" required value="{{ old('number') }}">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Date') }}</label>
                                <x-bs-date name="date" :value="old('date', today())" required />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Subject') }}</label>
                            <input type="text" name="title" class="form-control" required value="{{ old('title') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Summary') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <textarea name="summary" rows="3" class="form-control">{{ old('summary') }}</textarea>
                        </div>
                        <button class="btn btn-primary btn-block">{{ __('Save to minute book') }}</button>
                    </form>
</x-acc-modal>
@endcan
@endsection
