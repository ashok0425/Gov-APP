@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex justify-content-end mb-2">
        @can('labour:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addLeaveModal"><i class="fas fa-plus"></i> {{ __('Record leave') }}</button>
        @endcan
    </div>
    @include('accounts.labour.tabs')

    <div class="row">
        
        <div class="col-lg">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">{{ __('Paid leave') }} <small class="text-muted">({{ __('this month or year, as each person is allowed') }})</small></h5></div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ __('Staff') }}</th>
                                <th>{{ __('Day off') }}</th>
                                <th class="num">{{ __('Taken this year') }} <small>({{ $year }})</small></th>
                                <th class="num">{{ __('Allowed') }}</th>
                                <th class="num">{{ __('Taken') }}</th>
                                <th class="num">{{ __('Left') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($workers->where('status', true) as $worker)
                                @php $taken = $worker->paidLeaveThisYear(); $left = $worker->leaveLeft(); @endphp
                                <tr>
                                    <td><a href="{{ route('accounts.labour.leaves', ['worker' => $worker->id]) }}">{{ $worker->name }}</a></td>
                                    <td>{{ $worker->weekly_off_name ?? '—' }}</td>
                                    <td class="num">{{ $taken + 0 }}</td>
                                    <td class="num">{{ $worker->leave_allowance === null ? '—' : $worker->leave_allowance.' '.$worker->leave_period_label }}</td>
                                    <td class="num">{{ $worker->leave_allowance === null ? '—' : $worker->paidLeaveThisPeriod() + 0 }}</td>
                                    <td class="num {{ $left !== null && $left < 0 ? 'text-danger' : '' }}">{{ $left === null ? '—' : $left + 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <small class="text-muted">{{ __('Set each person\'s day off and paid leave on "Staff & salary due". The day off never counts as leave.') }}</small>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Leave taken') }}</h5>
                    @if (request('worker'))<a href="{{ route('accounts.labour.leaves') }}" class="btn btn-light btn-sm">{{ __('Everyone') }}</a>@endif
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('Staff') }}</th>
                                <th>{{ __('Dates') }}</th>
                                <th class="num">{{ __('Days') }}</th>
                                <th>{{ __('Leave') }}</th>
                                <th>{{ __('Reason') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($leaves as $leave)
                                <tr>
                                    <td>{{ $leave->worker?->name }}</td>
                                    <td class="text-nowrap">{{ bs_date($leave->from_date) }}{{ $leave->to_date->ne($leave->from_date) ? ' – '.bs_date($leave->to_date) : '' }}</td>
                                    <td class="num">{{ $leave->days + 0 }}</td>
                                    <td>
                                        <span class="badge {{ $leave->paid ? 'badge-success' : 'badge-warning' }}">{{ $leave->paid ? __('Paid') : __('Unpaid') }}</span>
                                        @if ($leave->entry)<small class="text-muted">{{ __('in salary paid') }}</small>@endif
                                    </td>
                                    <td>{{ $leave->reason }}</td>
                                    <td class="text-right">
                                        @can('labour:delete')
                                            <form method="POST" action="{{ route('accounts.labour.leaves.destroy', $leave) }}" onsubmit="return confirm({{ json_encode(__('Delete this leave?')) }})">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-outline-danger btn-sm" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ __('No leave recorded.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    {{ $leaves->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

@can('labour:create')
<x-acc-modal id="addLeaveModal" :title="__('Record leave')" size="modal-lg">
@if ($errors->any())
                        <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                    @endif
<form method="POST" action="{{ route('accounts.labour.leaves.store') }}">
                        @csrf
                        <input type="hidden" name="_modal" value="addLeaveModal">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Staff') }}</label>
                            <select name="worker_id" class="form-control" required>
                                <option value="">{{ __('Choose…') }}</option>
                                @foreach ($workers->where('status', true) as $worker)
                                    <option value="{{ $worker->id }}" @selected(old('worker_id', request('worker')) == $worker->id)>{{ $worker->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('From') }}</label>
                                <x-bs-date name="from_date" :value="old('from_date', today())" required />
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('To') }}</label>
                                <x-bs-date name="to_date" :value="old('to_date', today())" />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="small mb-0"><input type="checkbox" name="half_day" value="1" @checked(old('half_day'))> {{ __('Half day (one day only)') }}</label>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Leave is') }}</label>
                            <div class="btn-group btn-group-toggle d-flex" data-toggle="buttons">
                                {{-- PHP makes '1'/'0' keys integers: compare as strings. --}}
                                @foreach (['1' => __('Paid'), '0' => __('Unpaid')] as $value => $text)
                                    @php $on = (string) old('paid', '1') === (string) $value; @endphp
                                    <label class="btn btn-outline-primary w-100 {{ $on ? 'active' : '' }}">
                                        <input type="radio" name="paid" value="{{ $value }}" @checked($on)> {{ $text }}
                                    </label>
                                @endforeach
                            </div>
                            <small class="text-muted">{{ __('Unpaid leave comes off a monthly salary. Paid leave of daily staff is paid like a day worked.') }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Reason') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="reason" class="form-control" maxlength="255" value="{{ old('reason') }}">
                        </div>
                        <button class="btn btn-primary btn-block">{{ __('Save leave') }}</button>
                    </form>
</x-acc-modal>
@endcan
@endsection
