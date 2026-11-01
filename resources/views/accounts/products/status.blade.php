{{-- ok | low | out, as a pill. --}}
@if ($status === 'out')
    <span class="lg-pill red">{{ __('Out of stock') }}</span>
@elseif ($status === 'low')
    <span class="lg-pill red">{{ __('Low stock') }}</span>
@else
    <span class="lg-pill">{{ __('Enough') }}</span>
@endif
