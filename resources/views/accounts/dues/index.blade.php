@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="row">
        @can('accounts:create')
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Add a due') }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('accounts.dues.store') }}">
                        @csrf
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
                            <input type="text" name="description" class="form-control" value="{{ old('description') }}" placeholder="{{ __('Membership dues') }}">
                        </div>
                        @include('accounts.partials.minute-field')
                        <button class="btn btn-primary btn-block">{{ __('Add to dues list') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @endcan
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
                                    <td class="text-right">
                                        @can('accounts:create')
                                            <form method="POST" action="{{ route('accounts.dues.receive', $member) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-success btn-sm"><i class="fas fa-check"></i> {{ __('Received') }}</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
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
@endsection
