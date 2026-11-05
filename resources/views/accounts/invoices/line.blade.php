{{-- One invoice line. Also rendered into a <template> with $i = "__I__"
     for the "Add line" button to copy. A saved line carries its id. Offices
     without categories have no item box; the line is just its description. --}}
<div class="acc-line" data-line>
    <div>
        <input type="hidden" name="lines[{{ $i }}][id]" value="{{ $line['id'] ?? '' }}">
        @if (! $useItems && ! empty($line['account_item_id']))
            {{-- A line typed by hand keeps the item it was once picked from. --}}
            <input type="hidden" name="lines[{{ $i }}][account_item_id]" value="{{ $line['account_item_id'] }}">
        @endif
        @if ($useItems)
            <select name="lines[{{ $i }}][account_item_id]" class="form-control" data-item>
                <option value="">{{ __('Search item…') }}</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" data-price="{{ $item->rate }}" @selected(($line['account_item_id'] ?? null) == $item->id)>
                        {{ $item->name }}{{ $item->unit ? ' ('.$item->unit.')' : '' }}{{ $item->stockProduct ? ' — '.($item->stockProduct->quantity + 0).' '.__('in stock') : '' }}
                    </option>
                @endforeach
            </select>
        @endif
    </div>
    <div class="acc-line-desc">
        <input type="text" name="lines[{{ $i }}][description]" class="form-control" data-desc value="{{ $line['description'] ?? '' }}">
    </div>
    @if (! empty($withBatch))
        <div>
            <input type="text" name="lines[{{ $i }}][batch]" class="form-control" maxlength="60" value="{{ $line['batch'] ?? '' }}" aria-label="{{ __('Batch') }}">
        </div>
        <div>
            <x-bs-date :name="'lines['.$i.'][expiry_date]'" :value="$line['expiry_date'] ?? null" />
        </div>
    @endif
    <div>
        <input type="number" step="0.01" min="0.01" name="lines[{{ $i }}][quantity]" class="form-control" value="{{ $line['quantity'] ?? 1 }}" data-qty aria-label="{{ __('Qty') }}">
    </div>
    <div>
        <input type="number" step="0.01" min="0" name="lines[{{ $i }}][rate]" class="form-control" value="{{ $line['rate'] ?? '' }}" data-rate aria-label="{{ __('Rate') }}">
    </div>
    <div class="acc-line-amount" data-amount>0.00</div>
    <div>
        <button type="button" class="btn btn-outline-danger btn-sm" data-remove title="{{ __('Remove') }}"><i class="fas fa-times"></i></button>
    </div>
</div>
