@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="row">
        @can('registers:create')
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-dark"><h5 class="card-title text-white mb-0">{{ __('Add to register') }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('accounts.registers.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">{{ __('Kind') }}</label>
                            <select name="kind" class="form-control">
                                @foreach (\App\Models\RegisterEntry::KINDS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('kind', $kind) === $key)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Title') }}</label>
                            <input type="text" name="title" class="form-control" required value="{{ old('title') }}" placeholder="{{ __('e.g. Office building, or an unreceipted bill') }}">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Amount / value') }}</label>
                                <input type="number" step="0.01" min="0" name="amount" class="form-control" required value="{{ old('amount') }}">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Date') }}</label>
                                <input type="date" name="date" class="form-control" required value="{{ old('date', today()->toDateString()) }}">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Person responsible') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="responsible" class="form-control" value="{{ old('responsible') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('Note') }} <small class="text-info">({{ __('optional') }})</small></label>
                            <input type="text" name="note" class="form-control" value="{{ old('note') }}" placeholder="{{ __('Audit remark, or the asset\'s condition') }}">
                        </div>
                        @include('accounts.partials.minute-field')
                        <button class="btn btn-primary btn-block">{{ __('Save to register') }}</button>
                    </form>
                </div>
            </div>
        </div>
        @endcan
        <div class="col-lg">
            <div class="row">
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Irregularities to recover') }}</small>
                    <h4 class="mb-0 text-danger">{{ money($totals['irregularity']) }}</h4>
                </div></div></div>
                <div class="col-6"><div class="card shadow-sm border-0"><div class="card-body">
                    <small class="text-muted">{{ __('Fixed assets') }}</small>
                    <h4 class="mb-0 text-primary">{{ money($totals['asset']) }}</h4>
                </div></div></div>
            </div>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Irregularities & assets') }}</h5>
                    <form method="GET">
                        <select name="kind" class="form-control form-control-sm" onchange="this.form.submit()">
                            <option value="">{{ __('All') }}</option>
                            @foreach (\App\Models\RegisterEntry::KINDS as $key => $label)
                                <option value="{{ $key }}" @selected($kind === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ __('Kind') }}</th>
                                <th>{{ __('Title') }}</th>
                                <th>{{ __('Responsible') }}</th>
                                <th class="num">{{ __('Amount') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($entries as $entry)
                                @php $isAsset = $entry->kind === 'asset'; @endphp
                                <tr @class(['text-muted' => $entry->cleared_on])>
                                    <td><span class="badge {{ $isAsset ? 'bg-primary' : 'bg-danger' }}">{{ $isAsset ? __('Asset') : __('Irregularity') }}</span></td>
                                    <td>
                                        {{ $entry->title }}
                                        <small class="text-muted d-block">{{ $entry->date->format('Y-m-d') }}{{ $entry->note ? ' · '.$entry->note : '' }}</small>
                                        @include('accounts.partials.minute-link', ['minute' => $entry->minute])
                                    </td>
                                    <td>{{ $entry->responsible }}</td>
                                    <td class="num">{{ money($entry->amount, false) }}</td>
                                    <td>
                                        @if ($entry->cleared_on)
                                            <span class="badge bg-success">{{ $isAsset ? __('Written off') : __('Recovered') }} {{ $entry->cleared_on->format('Y-m-d') }}</span>
                                        @else
                                            <span class="badge {{ $isAsset ? 'bg-info' : 'bg-warning text-dark' }}">{{ $isAsset ? __('Held') : __('To recover') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap">
                                        @unless ($entry->cleared_on)
                                            @can('registers:edit')
                                                <form method="POST" action="{{ route('accounts.registers.clear', $entry) }}" class="d-inline">
                                                    @csrf
                                                    <button class="btn btn-sm {{ $isAsset ? 'btn-outline-secondary' : 'btn-success' }}">{{ $isAsset ? __('Write off') : __('Recovered') }}</button>
                                                </form>
                                            @endcan
                                        @endunless
                                        @can('registers:delete')
                                            <a href="{{ route('accounts.registers.destroy', $entry) }}" class="btn btn-outline-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ __('Nothing here.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    {{ $entries->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
