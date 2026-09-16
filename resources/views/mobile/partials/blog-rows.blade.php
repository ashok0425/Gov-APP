{{-- The elevation-1 news row used by every list in the app. Pass
     compact: true for home's rows — title only, smaller thumbnail. --}}
@php
    $compact = $compact ?? false;
@endphp

@foreach ($blogs as $blog)
    <a class="blog-row {{ $compact ? 'blog-row-compact' : '' }}" href="{{ route('m.blog', $blog->id) }}">
        {{-- The post's own thumbnail. Without one — or when it will not
             load — a document glyph holds the slot, as on the menu tiles. --}}
        @if (filled($blog->thumbnail))
            <img src="{{ asset('storage/' . $blog->thumbnail) }}"
                 alt=""
                 loading="lazy"
                 data-fallback-icon="article"
                 data-fallback-wrap="blog-row-glyph">
        @else
            <span class="blog-row-glyph">
                <span class="material-symbols-rounded">article</span>
            </span>
        @endif

        <span class="blog-row-body">
            <span class="blog-row-title">{{ $blog->title }}</span>

            @unless ($compact)
                <span class="blog-row-desc">{{ $blog->short_description }}</span>
            @endunless
        </span>
    </a>
@endforeach
