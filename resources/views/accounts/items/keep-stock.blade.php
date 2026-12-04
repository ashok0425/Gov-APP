{{--
    "Keep in stock": the item is counted on the stock screen, and every
    purchase of it brings stock in and every sale takes it out. Only for
    offices that keep stock. $modal: the quick-add popup (fields read by its
    script) rather than the item form; $checked: ticked to start with.
--}}
@if (\App\Models\Office::uses('stock'))
    @php $modal = $modal ?? false; @endphp
    <div class="border rounded p-2 mt-3">
        <label class="mb-0 d-flex align-items-center" style="gap:6px;cursor:pointer">
            @unless ($modal)<input type="hidden" name="keep_stock" value="0">@endunless
            <input type="checkbox" value="1" @if ($modal) data-new="keep_stock" @else name="keep_stock" @endif @checked(old('keep_stock', $checked ?? false))>
            <strong><i class="fas fa-cubes"></i> {{ __('Keep in stock') }}</strong>
        </label>
        <small class="text-muted d-block">{{ __('Purchases of it add to stock, sales take it out.') }}</small>
    </div>
@endif
