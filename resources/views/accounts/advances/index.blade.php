@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex justify-content-end mb-2">
        @can('advances:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addAdvanceModal"><i class="fas fa-plus"></i> {{ __('New advance or deposit') }}</button>
        @endcan
    </div>
    <div class="row">
        
        <div class="col-lg">
            <div class="row">
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Advances outstanding') }}</small>
                    <h4 class="mb-0 text-warning">{{ money($totals['advance']) }}</h4>
                </div></div></div>
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Deposits held') }}</small>
                    <h4 class="mb-0 text-primary">{{ money($totals['deposit']) }}</h4>
                </div></div></div>
            </div>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Advances & deposits') }}</h5>
                    <form method="GET">
                        <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                            <option value="open" @selected($status === 'open')>{{ __('Open') }}</option>
                            <option value="settled" @selected($status === 'settled')>{{ __('Settled') }}</option>
                            <option value="all" @selected($status === 'all')>{{ __('All') }}</option>
                        </select>
                    </form>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ __('Date') }}</th>
                                <th>{{ __('Kind') }}</th>
                                <th>{{ __('Name') }}</th>
                                <th class="num">{{ __('Amount') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($advances as $advance)
                                <tr>
                                    <td class="text-nowrap">{{ bs_date($advance->date) }}</td>
                                    <td><span class="badge {{ $advance->kind === 'advance' ? 'bg-warning text-dark' : 'bg-primary' }}">{{ __(\App\Models\Advance::KINDS[$advance->kind]) }}</span></td>
                                    <td>
                                        {{ $advance->name }}
                                        @if ($advance->purpose)<small class="text-muted d-block">{{ $advance->purpose }}</small>@endif
                                        @include('accounts.partials.minute-link', ['minute' => $advance->minute])
                                    </td>
                                    <td class="num">{{ money($advance->amount, false) }}</td>
                                    <td>
                                        @if ($advance->settled_on)
                                            <span class="badge bg-success">{{ __('Settled') }} {{ bs_date($advance->settled_on) }}</span>
                                            @if ($advance->settle_note)<small class="text-muted d-block">{{ $advance->settle_note }}</small>@endif
                                        @else
                                            <span class="badge bg-danger">{{ __('Open') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap">
                                        @unless ($advance->settled_on)
                                            @can('advances:edit')
                                                <form method="POST" action="{{ route('accounts.advances.settle', $advance) }}" class="d-inline-flex" style="gap:4px">
                                                    @csrf
                                                    <input type="text" name="settle_note" class="form-control form-control-sm" style="width:110px">
                                                    <button class="btn btn-success btn-sm">{{ __('Settle') }}</button>
                                                </form>
                                            @endcan
                                        @endunless
                                        @can('advances:delete')
                                            <a href="{{ route('accounts.advances.destroy', $advance) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ __('Nothing here.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    {{ $advances->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

@can('advances:create')
<x-acc-modal id="addAdvanceModal" :title="__('New advance or deposit')" size="modal-lg">
<form method="POST" action="{{ route('accounts.advances.store') }}">
                        @csrf
                        <input type="hidden" name="_modal" value="addAdvanceModal">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Kind') }}</label>
                            <select name="kind" class="form-control">
                                @foreach (\App\Models\Advance::KINDS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('kind') === $key)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Person or contractor') }}</label>
                            <input type="text" name="name" class="form-control" required value="{{ old('name') }}">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Amount') }}</label>
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Date') }}</label>
                                <x-bs-date name="date" :value="old('date', today())" required />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Purpose') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="purpose" class="form-control" value="{{ old('purpose') }}">
                        </div>
                        @include('accounts.partials.minute-field')
                        <button class="btn btn-primary btn-block">{{ __('Save to register') }}</button>
                    </form>
</x-acc-modal>
@endcan
@endsection
