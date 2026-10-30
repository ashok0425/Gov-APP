@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    @include('accounts.labour.tabs')

    <div class="row">
        @can('accounts:create')
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Add worker') }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('accounts.labour.workers.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ __('Name') }}</label>
                            <input type="text" name="name" class="form-control" required value="{{ old('name') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Work') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="work" class="form-control" value="{{ old('work') }}" placeholder="{{ __('e.g. Weeding and bush clearing') }}">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Daily rate') }}</label>
                                <input type="number" step="0.01" min="0" name="rate" class="form-control" required value="{{ old('rate') }}">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Phone') }}</label>
                                <input type="text" name="phone" class="form-control" value="{{ old('phone') }}">
                            </div>
                        </div>
                        <button class="btn btn-primary btn-block">{{ __('Add worker') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @endcan
        <div class="col-lg">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Workers') }}</h5>
                    <strong class="text-danger">{{ __('Wages due') }}: {{ money($unpaid->sum('amount')) }}</strong>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('Worker') }}</th>
                                <th class="num">{{ __('Daily rate') }}</th>
                                <th class="num">{{ __('Unpaid days') }}</th>
                                <th class="num">{{ __('Due') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($workers as $worker)
                                @php
                                    $owed = $unpaid->get($worker->id);
                                    $confirm = $owed ? __('Pay :amount to :name for :days days?', ['amount' => money($owed['amount']), 'name' => $worker->name, 'days' => $owed['days'] + 0]) : '';
                                @endphp
                                <tr @class(['text-muted' => ! $worker->status])>
                                    <td>
                                        <strong>{{ $worker->name }}</strong>
                                        @unless ($worker->status)<span class="badge bg-secondary">{{ __('Inactive') }}</span>@endunless
                                        <small class="d-block text-muted">{{ collect([$worker->work, $worker->phone])->filter()->implode(' · ') }}</small>
                                    </td>
                                    <td class="num">{{ money($worker->rate, false) }}</td>
                                    <td class="num">{{ $owed ? $owed['days'] + 0 : 0 }}</td>
                                    <td class="num {{ $owed ? 'text-danger' : '' }}">{{ money($owed['amount'] ?? 0, false) }}</td>
                                    <td class="text-right text-nowrap">
                                        @if ($owed)
                                            @can('accounts:create')
                                                <form method="POST" action="{{ route('accounts.labour.pay', $worker) }}" class="d-inline"
                                                      onsubmit="return confirm({{ json_encode($confirm) }})">
                                                    @csrf
                                                    <button class="btn btn-success btn-sm"><i class="fas fa-money-bill-wave"></i> {{ __('Pay') }}</button>
                                                </form>
                                            @endcan
                                        @endif
                                        @can('accounts:edit')
                                            <button type="button" class="btn btn-outline-primary btn-sm" data-toggle="collapse" data-target="#edit-worker-{{ $worker->id }}"><i class="far fa-edit"></i></button>
                                        @endcan
                                    </td>
                                </tr>
                                @can('accounts:edit')
                                    <tr class="collapse" id="edit-worker-{{ $worker->id }}">
                                        <td colspan="5" class="bg-light">
                                            <form method="POST" action="{{ route('accounts.labour.workers.update', $worker) }}" class="row align-items-end">
                                                @csrf
                                                @method('PUT')
                                                <div class="col-md-3 mb-2"><label class="small">{{ __('Name') }}</label><input type="text" name="name" class="form-control form-control-sm" value="{{ $worker->name }}" required></div>
                                                <div class="col-md-3 mb-2"><label class="small">{{ __('Work') }}</label><input type="text" name="work" class="form-control form-control-sm" value="{{ $worker->work }}"></div>
                                                <div class="col-6 col-md-2 mb-2"><label class="small">{{ __('Daily rate') }}</label><input type="number" step="0.01" min="0" name="rate" class="form-control form-control-sm" value="{{ $worker->rate }}" required></div>
                                                <div class="col-6 col-md-2 mb-2"><label class="small">{{ __('Phone') }}</label><input type="text" name="phone" class="form-control form-control-sm" value="{{ $worker->phone }}"></div>
                                                <div class="col-md-2 mb-2">
                                                    <label class="small d-block"><input type="checkbox" name="status" value="1" @checked($worker->status)> {{ __('Active') }}</label>
                                                    <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                                </div>
                                            </form>
                                            <small class="text-muted">{{ __('A new rate applies to days marked from now on.') }}</small>
                                        </td>
                                    </tr>
                                @endcan
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">{{ __('No workers yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
