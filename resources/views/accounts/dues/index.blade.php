@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex justify-content-end mb-2">
        @can('dues:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addDueModal"><i class="fas fa-plus"></i> {{ __('Add a due') }}</button>
        @endcan
    </div>
    <div class="row">
        
        <div class="col-lg">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Member dues') }}</h5>
                    <strong class="text-danger">{{ money($members->sum('balance')) }}</strong>
                </div>
                <div class="card-body table-responsive">
                    <p class="text-muted small">{{ __('Pressing "Received" records the whole amount as income.') }}</p>
                    <table class="table table-sm">
                        <thead>
                            <tr><th>{{ __('Member') }}</th><th class="num">{{ __('Due') }}</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($members as $member)
                                <tr>
                                    <td>
                                        @if (\App\Models\Office::uses('customers'))
                                            <a href="{{ route('accounts.parties.show', $member) }}">{{ $member->name }}</a>
                                        @else
                                            {{ $member->name }}
                                        @endif
                                        @if ($member->code)<small class="text-muted">{{ $member->code }}</small>@endif
                                    </td>
                                    <td class="num text-danger">{{ money($member->balance, false) }}</td>
                                    <td class="text-right text-nowrap">
                                        @if ($open->has($member->id))
                                            @canany(['dues:edit', 'dues:delete'])
                                                <button type="button" class="btn btn-outline-primary btn-sm" data-toggle="collapse" data-target="#dues-{{ $member->id }}" title="{{ __('Change dues') }}"><i class="far fa-edit"></i></button>
                                            @endcanany
                                        @endif
                                        @can('dues:create')
                                            <form method="POST" action="{{ route('accounts.dues.receive', $member) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-success btn-sm"><i class="fas fa-check"></i> {{ __('Received') }}</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                                @if ($open->has($member->id))
                                    @canany(['dues:edit', 'dues:delete'])
                                        <tr class="collapse" id="dues-{{ $member->id }}">
                                            <td colspan="3" class="bg-light">
                                                <small class="text-muted d-block mb-1">{{ __('Dues with nothing received yet:') }}</small>
                                                @foreach ($open->get($member->id) as $due)
                                                    @php $line = $due->lines->first(); @endphp
                                                    <div class="d-flex flex-wrap align-items-center mb-1" style="gap:6px">
                                                        <small class="text-muted text-nowrap">{{ bs_date($due->date) }} · {{ $due->number }}</small>
                                                        @if ($due->lines->count() === 1)
                                                            @can('dues:edit')
                                                                <form method="POST" action="{{ route('accounts.dues.update', $due) }}" class="d-flex flex-fill" style="gap:6px">
                                                                    @csrf
                                                                    @method('PUT')
                                                                    <input type="text" name="description" class="form-control form-control-sm" value="{{ $line?->description }}" maxlength="255">
                                                                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" value="{{ $due->total }}" required style="max-width:120px">
                                                                    <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                                                </form>
                                                            @else
                                                                <span class="flex-fill">{{ $line?->description }} — {{ money($due->total, false) }}</span>
                                                            @endcan
                                                            @can('dues:delete')
                                                                <form method="POST" action="{{ route('accounts.dues.destroy', $due) }}" onsubmit="return confirm({{ json_encode(__('Remove this due?')) }})">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button class="btn btn-outline-danger btn-sm" title="{{ __('Remove') }}"><i class="fas fa-trash"></i></button>
                                                                </form>
                                                            @endcan
                                                        @else
                                                            <a href="{{ route('accounts.invoices.show', $due) }}">{{ money($due->total, false) }}</a>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endcanany
                                @endif
                            @empty
                                <tr><td colspan="3" class="text-center text-muted">{{ __('Nobody owes anything.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@can('dues:create')
<x-acc-modal id="addDueModal" :title="__('Add a due')" size="modal-lg">
<form method="POST" action="{{ route('accounts.dues.store') }}">
                        @csrf
                        <input type="hidden" name="_modal" value="addDueModal">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Member') }}</label>
                            <input type="text" name="name" class="form-control" required list="memberNames" value="{{ old('name') }}" autocomplete="off">
                            <datalist id="memberNames">
                                @foreach ($names as $name)<option value="{{ $name }}">@endforeach
                            </datalist>
                            <small class="text-muted">{{ __('A new name is added as a member.') }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Amount due') }}</label>
                            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('For') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="description" class="form-control" value="{{ old('description') }}">
                        </div>
                        @include('accounts.partials.minute-field')
                        <button class="btn btn-primary btn-block">{{ __('Add to dues list') }}</button>
                    </form>
</x-acc-modal>
@endcan
@endsection
