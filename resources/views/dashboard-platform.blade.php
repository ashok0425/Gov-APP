{{-- The super admin's view of the whole service, when no office is open. --}}
<div class="lg-stats">
    <a href="{{ route('business-types.index') }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-store"></i> {{ __('Total businesses') }}</div>
        <div class="lg-stat-value">{{ $offices }}</div>
        <small class="text-muted">{{ __(':count new this month', ['count' => $newOffices]) }}</small>
    </a>
    <a href="{{ route('offices.index', ['state' => 'active']) }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-check-circle"></i> {{ __('Active businesses') }}</div>
        <div class="lg-stat-value lg-pos">{{ $activeOffices }}</div>
        <small class="text-muted">{{ __('Switched on') }}</small>
    </a>
    <a href="{{ route('offices.index', ['state' => 'inactive']) }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-ban"></i> {{ __('Inactive businesses') }}</div>
        <div class="lg-stat-value {{ $inactiveOffices ? 'lg-neg' : '' }}">{{ $inactiveOffices }}</div>
        <small class="text-muted">{{ __('Switched off') }}</small>
    </a>
    <a href="{{ route('access.index') }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-users"></i> {{ __('Employees') }}</div>
        <div class="lg-stat-value">{{ $employees }}</div>
        <small class="text-muted">{{ __(':active active · :admins office admins', ['active' => $activeEmployees, 'admins' => $officeAdmins]) }}</small>
    </a>

    <a href="{{ route('offices.index', ['state' => 'subscribed']) }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-calendar-check"></i> {{ __('Active subscriptions') }}</div>
        <div class="lg-stat-value lg-pos">{{ $subscribed }}</div>
        <small class="text-muted">{{ __('More than :days days left', ['days' => \App\Models\Office::EXPIRY_WARNING_DAYS]) }}</small>
    </a>
    <a href="{{ route('offices.index', ['state' => 'soon']) }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-hourglass-half"></i> {{ __('Expiring soon') }}</div>
        <div class="lg-stat-value" style="{{ $expiringSoon ? 'color:#99620d' : '' }}">{{ $expiringSoon }}</div>
        <small class="text-muted">{{ __('Within :days days', ['days' => \App\Models\Office::EXPIRY_WARNING_DAYS]) }}</small>
    </a>
    <a href="{{ route('offices.index', ['state' => 'expired']) }}" class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-exclamation-triangle"></i> {{ __('Expired') }}</div>
        <div class="lg-stat-value {{ $expired ? 'lg-neg' : '' }}">{{ $expired }}</div>
        <small class="text-muted">{{ __(':count with no subscription', ['count' => $unsubscribed]) }}</small>
    </a>
    <div class="lg-card">
        <div class="lg-stat-label"><i class="fas fa-coins"></i> {{ __('Subscription income') }}</div>
        <div class="lg-stat-value">{{ number_format($incomeMonth, 2) }}</div>
        <small class="text-muted">{{ __('This month') }} · {{ __('Total') }} {{ number_format($incomeTotal, 2) }}</small>
    </div>
</div>

<div class="lg-grid lg-two mb-3">
    <div class="lg-card mb-0">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h3 class="lg-title mb-0">{{ __('Expiring and expired') }}</h3>
            <a href="{{ route('offices.index', ['state' => 'soon']) }}" class="small">{{ __('View all') }}</a>
        </div>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Business') }}</th><th>{{ __('Expires') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($expiringList as $row)
                    <tr>
                        <td><b>{{ $row->name }}</b>@if ($row->phone)<br><small class="text-muted">{{ $row->phone }}</small>@endif</td>
                        <td>@include('offices.expiry-badge', ['office' => $row])</td>
                        <td class="text-right"><a href="{{ route('offices.edit', $row) }}#subscription" class="btn btn-sm btn-outline-primary">{{ __('Renew') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">{{ __('Nothing expiring soon') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="lg-card mb-0">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h3 class="lg-title mb-0">{{ __('Newest businesses') }}</h3>
            <a href="{{ route('offices.create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> {{ __('Add Business') }}</a>
        </div>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Business') }}</th><th class="num">{{ __('Logins') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @forelse ($latestOffices as $row)
                    <tr>
                        <td>
                            <form method="POST" action="{{ route('offices.open', $row) }}" class="d-inline">
                                @csrf
                                <button class="btn btn-link p-0 font-weight-bold" title="{{ __('Open its accounts') }}">{{ $row->name }}</button>
                            </form>
                            <br><small class="text-muted">{{ bs_date($row->created_at) }}</small>
                        </td>
                        <td class="num">{{ $row->users_count }}</td>
                        <td>@if ($row->status)<span class="lg-pill">{{ __('Active') }}</span>@else<span class="lg-pill grey">{{ __('Inactive') }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">{{ __('No businesses yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<p class="text-muted small mb-0"><i class="fas fa-info-circle"></i> {{ __('Open a business from the list to see its own dashboard.') }} · {{ __(':count entries in all books', ['count' => $entries]) }}</p>
