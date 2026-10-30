{{-- Which minute-book decision is behind this entry. Only for offices that
     keep the minute book; $selected is the decision already picked. --}}
@if (\App\Models\Office::uses('minutes'))
    <div class="{{ $class ?? 'mb-3' }}">
        <label class="form-label"><i class="fas fa-book"></i> {{ __('Decision') }} <small class="text-info">({{ __('optional') }})</small></label>
        <select name="minute_id" class="form-control">
            <option value="">{{ __('— No decision linked —') }}</option>
            @foreach (\App\Models\Minute::options() as $minute)
                <option value="{{ $minute->id }}" @selected(old('minute_id', $selected ?? null) == $minute->id)>
                    {{ $minute->label }} ({{ $minute->date->format('Y-m-d') }})
                </option>
            @endforeach
        </select>
    </div>
@endif
