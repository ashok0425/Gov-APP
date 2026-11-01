{{--
    A date field in Bikram Sambat. People see and pick a BS date; the form
    posts the AD date under `name`, so controllers and validation don't change.
    value/min/max are AD (a date, a Carbon or a "Y-m-d" string). `time` adds a
    time box and posts "Y-m-d H:i". Extra attributes (onchange...) go on the
    posted field, which fires `change` whenever the date changes.
--}}
@props(['name', 'value' => null, 'required' => false, 'min' => null, 'max' => null, 'time' => false, 'small' => false])
@php
    $ad = filled($value) ? \Carbon\Carbon::parse($value) : null;
    $sizing = $small ? 'form-control-sm' : '';
@endphp
<div class="bs-date" data-bs-date
     @if ($min) data-min="{{ bs_date($min) }}" @endif
     @if ($max) data-max="{{ bs_date($max) }}" @endif>
    <div class="{{ $time ? 'd-flex' : '' }}" style="gap:6px">
        <input type="text" class="form-control {{ $sizing }} bs-date-input" value="{{ bs_date($ad) }}"
               placeholder="{{ __('YYYY-MM-DD (BS)') }}" autocomplete="off" @required($required)>
        @if ($time)
            <input type="time" class="form-control {{ $sizing }} bs-date-time" value="{{ $ad?->format('H:i') }}" style="max-width:130px">
        @endif
    </div>
    <input type="hidden" name="{{ $name }}" value="{{ $ad ? ($time ? $ad->format('Y-m-d H:i') : $ad->toDateString()) : '' }}" {{ $attributes }}>
</div>
