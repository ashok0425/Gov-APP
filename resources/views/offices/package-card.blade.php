{{--
    The office's package at a glance: which plan, from when to when, how
    much of it is used and how many days are left. On the dashboard and the
    profile page.
--}}
@php
    $package = $office->activeSubscription();
    $state = $office->subscriptionState();
    $days = $office->daysLeft();
    $total = $package ? max(1, $package->starts_on->diffInDays($package->expires_on) + 1) : 1;
    $used = $package ? min(100, max(0, round($package->starts_on->diffInDays(today(), false) / $total * 100))) : 0;
    $tone = ['active' => 'lg-pos', 'soon' => '', 'expired' => 'lg-neg', 'none' => 'text-muted'][$state];
    $barColor = ['active' => 'var(--ledger-green)', 'soon' => 'var(--ledger-amber)', 'expired' => 'var(--ledger-red)', 'none' => 'var(--ledger-line)'][$state];
@endphp
<div class="lg-card pkg-card {{ $class ?? '' }}">
    <div class="d-flex justify-content-between align-items-start flex-wrap" style="gap:8px">
        <div>
            <div class="lg-stat-label"><i class="fas fa-box-open"></i> {{ __('Active package') }}</div>
            <div class="pkg-plan">{{ $package?->plan ?: ($package ? __('Subscription') : __('No package')) }}</div>
            <small class="text-muted">{{ $office->name }}</small>
        </div>
        @switch ($state)
            @case('active') <span class="lg-pill">{{ __('Active') }}</span> @break
            @case('soon') <span class="lg-pill warn">{{ __('Expiring soon') }}</span> @break
            @case('expired') <span class="lg-pill red">{{ __('Expired') }}</span> @break
            @default <span class="lg-pill grey">{{ __('No subscription') }}</span>
        @endswitch
    </div>

    @if ($package)
        <div class="pkg-days {{ $tone }}" @if ($state === 'soon') style="color:var(--ledger-amber)" @endif>
            @if ($days < 0)
                {{ trans_choice('Ended :count day ago|Ended :count days ago', -$days, ['count' => -$days]) }}
            @else
                {{ trans_choice(':count day left|:count days left', $days, ['count' => $days]) }}
            @endif
        </div>
        <div class="lg-bar" title="{{ $used }}%"><span style="width:{{ $used }}%;background:{{ $barColor }}"></span></div>
        <div class="pkg-dates">
            <div><small class="text-muted d-block">{{ __('Starts on') }}</small><b>{{ bs_date($package->starts_on) }}</b></div>
            <div class="text-right"><small class="text-muted d-block">{{ __('Expires on') }}</small><b>{{ bs_date($office->expires_on) }}</b></div>
        </div>
        @if ($state !== 'active')
            <small class="d-block mt-2 text-muted"><i class="fas fa-info-circle"></i> {{ __('Contact the service provider to renew.') }}</small>
        @endif
    @else
        <p class="text-muted small mb-0 mt-2">{{ __('No package has been set for this business yet.') }}</p>
    @endif
</div>

