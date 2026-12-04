{{-- सूचना: the one-line ticker under the banner, fed by the notices the
     admin sent and the posts ticked as breaking (see tickerItems() in the
     controller; each item is a title and a url). The track holds the same run
     twice and slides by exactly half its width, so the loop has no seam. It
     is CSS, not a <marquee> tag: that element is deprecated and cannot be
     paused. --}}
@php
    $items = collect($items ?? [])->take(12)->values();
    // Long lists need longer to pass by, or short ones race.
    $seconds = max(14, $items->count() * 7);
@endphp

@if ($items->isNotEmpty())
    <div class="news-ticker">
        <span class="ticker-label">
            <span class="material-symbols-rounded">campaign</span>
            सूचना
        </span>

        <div class="ticker-window">
            <div class="ticker-track" style="--ticker-duration: {{ $seconds }}s">
                @foreach ([1, 2] as $pass)
                    {{-- The second run only fills the seam; screen readers read one. --}}
                    <div class="ticker-run" @if ($pass === 2) aria-hidden="true" @endif>
                        @foreach ($items as $item)
                            <a href="{{ $item->url }}"
                               class="ticker-item"
                               @if ($item->external ?? false) target="_blank" rel="noopener" @endif>{{ $item->title }}</a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif
