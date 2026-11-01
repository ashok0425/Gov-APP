@extends('mobile.layout')

@section('title', $notice->title)

@section('appbar')
    <header class="appbar">
        <span class="icon-btn"></span>
        <span class="appbar-title">सूचना</span>
        <span class="icon-btn"></span>
    </header>
@endsection

@section('content')
    <div class="rich">
        <h2>{{ $notice->title }}</h2>

        <p class="notice-date">{{ bs_datetime($notice->sent_at) }}</p>

        @if (filled($notice->thumbnail))
            <img src="{{ asset('storage/' . $notice->thumbnail) }}" alt="" data-fallback-hide>
        @endif

        @if (filled($notice->description))
            {!! $body !!}
        @elseif (filled($notice->short_description))
            <p>{{ $notice->short_description }}</p>
        @endif

        @if (filled($notice->link))
            <p><a href="{{ $notice->link }}" target="_blank" rel="noopener">{{ $notice->link }}</a></p>
        @endif
    </div>

    <div style="height:10px"></div>
@endsection
