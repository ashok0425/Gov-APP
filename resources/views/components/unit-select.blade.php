@props(['name' => null, 'value' => null, 'required' => false])
{{-- The office's units (Units page); a unit already saved stays listed even if since removed. --}}
@php $units = \App\Models\Unit::names()->concat([$value])->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE); @endphp
<select @if ($name) name="{{ $name }}" @endif {{ $attributes->merge(['class' => 'form-control']) }} @required($required)>
    <option value=""></option>
    @foreach ($units as $unit)
        <option value="{{ $unit }}" @selected((string) $value === (string) $unit)>{{ $unit }}</option>
    @endforeach
</select>
