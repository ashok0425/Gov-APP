{{-- The office's subscription at a glance: its expiry and days left. --}}
@php $days = $office->daysLeft(); @endphp
@switch ($office->subscriptionState())
    @case('none')
        <span class="badge bg-light text-muted border">{{ __('No subscription') }}</span>
        @break
    @case('expired')
        <span class="badge bg-danger">{{ __('Expired') }} {{ bs_date($office->expires_on) }}</span>
        @break
    @case('soon')
        <span class="badge bg-warning text-dark">{{ bs_date($office->expires_on) }} · {{ trans_choice(':count day left|:count days left', $days, ['count' => $days]) }}</span>
        @break
    @default
        <span class="badge bg-success">{{ bs_date($office->expires_on) }}</span>
@endswitch
