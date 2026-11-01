{{--
    "Also sell this item": a purchase item that is sold on gets a twin under
    Income, so it is pickable on income entries too. $modal: the popup on the
    entry form (fields read by its script) rather than the item form.
--}}
@php
    $modal = $modal ?? false;
    $checked = (bool) old('also_sell', $checked ?? false);
@endphp
<div class="border rounded p-2 mt-3" data-also-sell>
    <label class="mb-0 d-flex align-items-center" style="gap:6px;cursor:pointer">
        <input type="checkbox" value="1" @if ($modal) data-new="also_sell" @else name="also_sell" @endif @checked($checked)
               onchange="this.closest('[data-also-sell]').querySelector('[data-sell-box]').classList.toggle('d-none', !this.checked)">
        <strong>{{ __('Also sell this item') }}</strong>
        <small class="text-muted">— {{ __('it will show under Income too') }}</small>
    </label>
    <div class="mt-2 {{ $checked ? '' : 'd-none' }}" data-sell-box>
        <label class="form-label mb-1">{{ __('Selling rate') }}</label>
        <input type="number" step="0.01" min="0" class="form-control" placeholder="0.00"
               @if ($modal) data-new="sell_rate" @else name="sell_rate" value="{{ old('sell_rate') }}" @endif>
    </div>
</div>
