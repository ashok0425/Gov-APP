{{-- Period picker for a filter form: a preset, or "Custom" with dates. --}}
<div class="col-6 col-md-2 mb-2">
    <label>{{ __('Period') }}</label>
    <select name="period" class="form-control" onchange="this.form.querySelectorAll('[data-custom]').forEach(function (el) { el.classList.toggle('d-none', this.value !== 'custom'); }, this); if (this.value !== 'custom') { this.form.querySelectorAll('[data-custom] input').forEach(function (i) { i.value = ''; }); this.form.submit(); }">
        @foreach (\App\Support\Accounts\Period::presetLabels() as $key => $label)
            <option value="{{ $key }}" @selected($period->preset === $key)>{{ __($label) }}</option>
        @endforeach
        <option value="custom" @selected($period->preset === 'custom')>{{ __('Custom dates') }}</option>
    </select>
</div>
<div class="col-6 col-md-2 mb-2 {{ $period->preset === 'custom' ? '' : 'd-none' }}" data-custom>
    <label>{{ __('From') }}</label>
    <input type="date" name="from" class="form-control" value="{{ $period->preset === 'custom' ? $period->from?->toDateString() : '' }}">
</div>
<div class="col-6 col-md-2 mb-2 {{ $period->preset === 'custom' ? '' : 'd-none' }}" data-custom>
    <label>{{ __('To') }}</label>
    <input type="date" name="to" class="form-control" value="{{ $period->preset === 'custom' ? $period->to?->toDateString() : '' }}">
</div>
