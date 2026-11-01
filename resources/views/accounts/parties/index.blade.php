@extends('layout.master')
@php
    $label = \App\Models\Party::label($type);
    $plural = \App\Models\Party::label($type, true);
    $group = $type === 'supplier' ? 'payees' : 'customers';
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ $plural }}</h5>
            <div>
                <a href="{{ route('accounts.parties.export', request()->query() + ['type' => $type]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> {{ __('Excel') }}</a>
                @can($group.':create')
                    <a href="{{ route('accounts.parties.create', ['type' => $type]) }}" data-party-modal="{{ $type }}" class="btn btn-info btn-sm"><i class="fas fa-plus"></i> {{ __('Add :name', ['name' => $label]) }}</a>
                @endcan
            </div>
        </div>
        <div class="card-body">
            <div class="acc-figures">
                <div><small>{{ __('Total records') }}</small><strong>{{ number_format($totals['count']) }}</strong></div>
                <div><small>{{ $type === 'customer' ? __('To receive') : __('To pay') }}</small><strong class="text-danger">{{ money($totals['outstanding']) }}</strong> <small class="d-inline">({{ $totals['with_due'] }})</small></div>
                <div><small>{{ __('Advance') }}</small><strong>{{ money($totals['advance']) }}</strong></div>
            </div>

            <form method="GET" class="row acc-filter mb-2">
                <input type="hidden" name="type" value="{{ $type }}">
                @if ($type === 'supplier')
                    <div class="col-6 col-md-2 mb-2">
                        <label>{{ __('Role') }}</label>
                        <select name="role" class="form-control" onchange="this.form.submit()">
                            <option value="">{{ __('All') }}</option>
                            @foreach (\App\Models\Party::ROLES as $key => $text)
                                <option value="{{ $key }}" @selected(request('role') === $key)>{{ __($text) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Balance') }}</label>
                    <select name="due" class="form-control" onchange="this.form.submit()">
                        <option value="">{{ __('All') }}</option>
                        <option value="due" @selected(request('due') === 'due')>{{ __('Has balance due') }}</option>
                        <option value="clear" @selected(request('due') === 'clear')>{{ __('Settled / advance') }}</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Status') }}</label>
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">{{ __('All') }}</option>
                        <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                        <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <label>{{ __('Search') }}</label>
                    <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ __('Name, code, phone or email') }}">
                </div>
                <div class="col-md-3 mb-2 d-flex align-items-end" style="gap:4px">
                    <button class="btn btn-primary">{{ __('Search') }}</button>
                    <a href="{{ route('accounts.parties.index', ['type' => $type]) }}" class="btn btn-secondary">{{ __('Reset') }}</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Phone') }}</th>
                            <th class="num">{{ __('Billed') }}</th>
                            <th class="num">{{ $type === 'customer' ? __('Received') : __('Paid') }}</th>
                            <th class="num">{{ __('Balance') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($parties as $party)
                            <tr>
                                <td>{{ $parties->firstItem() + $loop->index }}</td>
                                <td>
                                    <a href="{{ route('accounts.parties.show', $party) }}">{{ $party->name }}</a>
                                    @if ($party->code)<small class="text-muted">({{ $party->code }})</small>@endif
                                    @if ($party->role_label)<br><small class="text-muted">{{ $party->role_label }}</small>@endif
                                    @unless ($party->status)<span class="badge bg-secondary">{{ __('Inactive') }}</span>@endunless
                                </td>
                                <td>{{ $party->phone }}</td>
                                <td class="num">{{ money($party->billed + $party->opening_balance, false) }}</td>
                                <td class="num">{{ money($party->settled, false) }}</td>
                                <td class="num">
                                    @if ($party->balance > 0)
                                        <span class="text-danger">{{ money($party->balance, false) }}</span>
                                    @elseif ($party->balance < 0)
                                        {{ money(-$party->balance, false) }} <small class="text-muted">{{ __('advance') }}</small>
                                    @else
                                        <span class="text-muted">0.00</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group" role="group">
                                        <a href="{{ route('accounts.parties.show', $party) }}" class="btn btn-info" title="{{ __('History') }}"><i class="fas fa-list"></i></a>
                                        @can($group.':edit')
                                            <a href="{{ route('accounts.parties.edit', ['party' => $party, 'back' => request()->fullUrl()]) }}" class="btn btn-primary"><i class="far fa-edit"></i></a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">{{ __('No records found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{ $parties->links() }}
</div>
@can($group.':create')
    @include('accounts.partials.party-modal')
@endcan
@endsection
