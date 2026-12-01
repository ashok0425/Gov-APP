@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">
                @if ($type)
                    <i class="{{ $type->iconClass() }}"></i> <span style="font-weight:500">{{ $type->name }}</span>
                @else
                    {{ __('All businesses / organizations') }}
                @endif
                <small class="text-white-50">({{ $offices->total() }})</small>
            </h5>
            <div class="d-flex" style="gap:6px">
                <form method="GET" class="d-flex" style="gap:6px">
                    @if ($typeKey !== '')<input type="hidden" name="type" value="{{ $typeKey }}">@endif
                    <input type="search" name="q" class="form-control form-control-sm" value="{{ request('q') }}">
                    <select name="state" class="form-control form-control-sm" onchange="this.form.submit()">
                        @foreach (['' => __('All'), 'active' => __('Active'), 'inactive' => __('Inactive'), 'subscribed' => __('Subscribed'), 'soon' => __('Expiring soon'), 'expired' => __('Expired'), 'none' => __('No subscription')] as $value => $label)
                            <option value="{{ $value }}" @selected(request('state', '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </form>
                <a href="{{ route('offices.create', array_filter(['type' => $type?->id])) }}" class="btn btn-info btn-sm text-nowrap"><i class="fas fa-plus"></i> {{ $type ? __('Add :type', ['type' => $type->name]) : __('Add Business') }}</a>
            </div>
        </div>
        <div class="card-body table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        @unless ($type)<th>{{ __('Type') }}</th>@endunless
                        <th>{{ __('Modules') }}</th>
                        <th class="num">{{ __('Entries') }}</th>
                        <th>{{ __('Expires') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($offices as $office)
                        <tr @class(['table-active' => $office->id === $currentId])>
                            <td>
                                <strong>{{ $office->name }}</strong>
                                @if ($office->id === $currentId)<span class="badge bg-info ml-1">{{ __('Open') }}</span>@endif
                                @if ($office->phone || $office->address)
                                    <br><small class="text-muted">{{ collect([$office->phone, $office->address])->filter()->implode(' · ') }}</small>
                                @endif
                            </td>
                            @unless ($type)
                                <td class="text-nowrap">
                                    @if ($office->type)
                                        <a href="{{ route('offices.index', ['type' => $office->type->id]) }}" class="lg-pill blue"><i class="{{ $office->type->iconClass() }}"></i> {{ $office->type->name }}</a>
                                    @else
                                        <span class="lg-pill grey">{{ __('No type') }}</span>
                                    @endif
                                </td>
                            @endunless
                            <td>
                                @foreach (\App\Models\Office::MODULES as $key => $label)
                                    @if ($office->hasModule($key))
                                        <span class="badge bg-light text-dark border">{{ __($label) }}</span>
                                    @endif
                                @endforeach
                            </td>
                            <td class="num">{{ $office->invoices_count }}</td>
                            <td class="text-nowrap">
                                <a href="#" data-toggle="modal" data-target="#subModal-{{ $office->id }}" title="{{ __('Subscription') }}">@include('offices.expiry-badge', ['office' => $office])</a>
                            </td>
                            <td>
                                @if ($office->status)
                                    <span class="badge bg-success">{{ __('Active') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('Inactive') }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <form method="POST" action="{{ route('offices.open', $office) }}" class="d-inline">
                                    @csrf
                                    <button class="btn btn-success btn-sm" title="{{ __('Open its accounts') }}"><i class="fas fa-sign-in-alt"></i> {{ __('Open') }}</button>
                                </form>
                                <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#subModal-{{ $office->id }}" title="{{ __('Subscription') }}"><i class="fas fa-calendar-check"></i></button>
                                <a href="{{ route('offices.users', $office) }}" class="btn btn-outline-dark btn-sm" title="{{ __('Logins') }}"><i class="fas fa-users"></i> {{ $office->users_count }}</a>
                                <a href="{{ route('offices.edit', $office) }}" class="btn btn-primary btn-sm"><i class="far fa-edit"></i></a>
                                <a href="{{ route('offices.destroy', $office) }}" class="btn btn-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">
                            {{ __('No businesses here yet.') }}
                            <a href="{{ route('offices.create', array_filter(['type' => $type?->id])) }}">{{ __('Add one') }}</a>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $offices->links() }}
        </div>
    </div>
</div>

{{-- Each office's subscriptions in a popup: add, edit or remove without leaving the list. --}}
@foreach ($offices as $office)
    <x-acc-modal :id="'subModal-'.$office->id" :title="__('Subscription').' — '.$office->name" size="modal-xl">
        <div class="mb-3">{{ __('Expires') }}: @include('offices.expiry-badge', ['office' => $office])</div>
        @include('offices.subscriptions', ['office' => $office, 'subscriptions' => $office->subscriptions, 'modal' => 'subModal-'.$office->id])
    </x-acc-modal>
@endforeach
@endsection
