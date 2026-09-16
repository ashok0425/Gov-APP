{{-- The elevation-1 news row used by every list in the app. Pass
     compact: true for home's rows — title only, smaller thumbnail. --}}
@php
    $compact = $compact ?? false;
@endphp

@foreach ($blogs as $blog)
    <a class="blog-row {{ $compact ? 'blog-row-compact' : '' }}" href="{{ route('m.blog', $blog->id) }}">
        {{-- The post's own thumbnail; a post with no picture shows the app's icon. --}}
        <img src="{{ filled($blog->thumbnail) ? asset('storage/' . $blog->thumbnail) : asset('mobile/img/post-fallback.png') }}"
             alt=""
             loading="lazy"
             data-fallback="{{ asset('mobile/img/post-fallback.png') }}">

        <span class="blog-row-body">
            <span class="blog-row-title">{{ $blog->title }}</span>

            @unless ($compact)
                <span class="blog-row-desc">{{ $blog->short_description }}</span>
            @endunless
        </span>
    </a>
@endforeach
