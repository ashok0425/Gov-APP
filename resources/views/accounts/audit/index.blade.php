@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Audit trail') }}</h1>
            <div class="lg-sub">{{ __('Who created or changed which record, and when') }}</div>
        </div>
    </div>
    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-6 col-md-2 mb-2">
                <label>{{ __('User') }}</label>
                <select name="user" class="form-control">
                    <option value="">{{ __('All') }}</option>
                    @foreach ($users as $user)<option value="{{ $user->id }}" @selected(request('user') == $user->id)>{{ $user->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2 mb-2">
                <label>{{ __('Action') }}</label>
                <select name="action" class="form-control">
                    <option value="">{{ __('All') }}</option>
                    @foreach (['created' => 'Create', 'updated' => 'Update', 'deleted' => 'Delete'] as $key => $label)<option value="{{ $key }}" @selected(request('action') === $key)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2 mb-2">
                <label>{{ __('Record') }}</label>
                <select name="subject" class="form-control">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Models\AuditLog::SUBJECTS as $key => $label)<option value="{{ $key }}" @selected(request('subject') === $key)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Date / time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Record') }}</th><th>{{ __('Details') }}</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td style="white-space:nowrap">{{ bs_datetime($log->created_at) }}</td>
                        <td>{{ $log->user?->name ?? __('System') }}</td>
                        <td>
                            @if ($log->action === 'created')<span class="lg-pill">{{ __('Create') }}</span>
                            @elseif ($log->action === 'updated')<span class="lg-pill warn">{{ __('Update') }}</span>
                            @else<span class="lg-pill red">{{ __('Delete') }}</span>@endif
                        </td>
                        <td>{{ $log->subject_label }} {{ $log->label }}</td>
                        <td>
                            @foreach ((array) $log->changes as $field => $pair)
                                <div class="small"><span class="text-muted">{{ __(ucfirst(str_replace('_', ' ', $field))) }}:</span> {{ \Illuminate\Support\Str::limit((string) ($pair[0] ?? ''), 40) ?: '—' }} → {{ \Illuminate\Support\Str::limit((string) ($pair[1] ?? ''), 40) ?: '—' }}</div>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing recorded in this period') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $logs->links() }}</div>
    </div>
    <div class="lg-notice">{{ __('Bills and vouchers already posted should not be quietly deleted. To correct one, make a correction entry; every change is kept here.') }}</div>
</div>
@endsection
