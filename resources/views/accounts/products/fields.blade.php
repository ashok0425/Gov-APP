@php
    $mine = old('_modal') === $prefix;
    $val = fn ($field, $current) => $mine ? old($field) : $current;
    $buy = $product->exists ? $product->items->first(fn ($i) => $i->category?->type === 'expense') : null;
    $sell = $product->exists ? $product->items->first(fn ($i) => $i->category?->type === 'income') : null;
@endphp
<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">{{ __('Product name') }}</label>
        <input type="text" name="name" class="form-control" required maxlength="255" value="{{ $val('name', $product->name) }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">{{ __('SKU / barcode') }}</label>
        <input type="text" name="sku" class="form-control" maxlength="60" value="{{ $val('sku', $product->sku) }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">{{ __('Category') }}</label>
        @php $current = $val('category', ($sell ?? $buy)?->category?->name); @endphp
        {{-- Pick one, or type a new name: it is made when the product is saved. --}}
        <select name="category" class="form-control" data-tags="true">
            <option value=""></option>
            @foreach (collect($categories)->concat([$current])->filter()->unique()->sort() as $name)
                <option value="{{ $name }}" @selected($current === $name)>{{ $name }}</option>
            @endforeach
        </select>
        <small class="text-muted">{{ __('Pick one, or type a new name.') }}</small>
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label">{{ __('Unit') }}</label>
        <x-unit-select name="unit" :value="$val('unit', $product->unit)" required />
        <small class="text-muted">{{ __('Add more on the Units page.') }}</small>
    </div>
    <div class="col-6 mb-3">
        <label class="form-label">{{ __('Purchase price') }}</label>
        <input type="number" step="0.01" min="0" name="cost" class="form-control" value="{{ $val('cost', $buy ? $buy->rate + 0 : '') }}">
    </div>
    <div class="col-6 mb-3">
        <label class="form-label">{{ __('Selling price') }}</label>
        <input type="number" step="0.01" min="0" name="price" class="form-control" value="{{ $val('price', $sell ? $sell->rate + 0 : '') }}">
    </div>
    @unless ($product->exists)
        <div class="col-6 mb-3">
            <label class="form-label">{{ __('Opening stock') }}</label>
            <input type="number" step="0.01" min="0" name="opening" class="form-control" value="{{ $val('opening', '') }}">
        </div>
    @endunless
    <div class="col-6 mb-3">
        <label class="form-label">{{ __('Minimum stock') }}</label>
        <input type="number" step="0.01" min="0" name="min_stock" class="form-control" value="{{ $val('min_stock', $product->exists ? $product->min_stock + 0 : 5) }}">
    </div>
</div>
