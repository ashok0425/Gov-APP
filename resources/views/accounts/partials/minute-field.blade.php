{{-- Which minute-book decision is behind this entry. Only for offices that
     keep the minute book; $selected is the decision already picked, and
     $required makes one a must. A new decision can be recorded from here in
     a popup (minute-modal) and is picked straight away. --}}
@if (\App\Models\Office::uses('minutes'))
    <div class="{{ $class ?? 'mb-3' }}">
        <label class="form-label"><i class="fas fa-book"></i> {{ __('Decision') }}
            @if ($required ?? false)<span class="text-danger">*</span>@else<small class="text-info">({{ __('optional') }})</small>@endif
        </label>
        <select name="minute_id" class="form-control {{ $small ?? false ? 'form-control-sm' : '' }}" data-minute-select @required($required ?? false)>
            <option value="">{{ __('— No decision linked —') }}</option>
            @foreach (\App\Models\Minute::options() as $minute)
                <option value="{{ $minute->id }}" @selected(old('minute_id', $selected ?? null) == $minute->id)>
                    {{ $minute->label }} ({{ bs_date($minute->date) }})
                </option>
            @endforeach
        </select>
        @can('minutes:create')
            <small><a href="{{ route('accounts.minutes.index') }}" data-minute-modal><i class="fas fa-plus"></i> {{ __('Add decision') }}</a></small>
            {{-- The popup goes once, at the end of the page: never inside this form. --}}
            @once
                @push('scripts')
                    @include('accounts.partials.minute-modal')
                @endpush
            @endonce
        @endcan
    </div>
@endif
