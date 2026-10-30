@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ __('Offices') }}</h5>
            <div class="d-flex" style="gap:6px">
                <form method="GET" class="d-flex" style="gap:6px">
                    <input type="search" name="q" class="form-control form-control-sm" value="{{ request('q') }}" placeholder="{{ __('Search') }}">
                </form>
                <a href="{{ route('offices.create') }}" class="btn btn-info btn-sm text-nowrap"><i class="fas fa-plus"></i> {{ __('Add Office') }}</a>
            </div>
        </div>
        <div class="card-body table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Modules') }}</th>
                        <th class="num">{{ __('Entries') }}</th>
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
                            <td>
                                @foreach (\App\Models\Office::MODULES as $key => $label)
                                    @if ($office->hasModule($key))
                                        <span class="badge bg-light text-dark border">{{ __($label) }}</span>
                                    @endif
                                @endforeach
                            </td>
                            <td class="num">{{ $office->invoices_count }}</td>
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
                                <a href="{{ route('offices.users', $office) }}" class="btn btn-outline-dark btn-sm" title="{{ __('Logins') }}"><i class="fas fa-users"></i> {{ $office->users_count }}</a>
                                <a href="{{ route('offices.edit', $office) }}" class="btn btn-primary btn-sm"><i class="far fa-edit"></i></a>
                                <a href="{{ route('offices.destroy', $office) }}" class="btn btn-danger btn-sm delete_btn"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">{{ __('No offices yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $offices->links() }}
        </div>
    </div>
</div>
@endsection
