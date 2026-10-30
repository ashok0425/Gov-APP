{{-- The decision an entry points to, as a small link into the minute book. --}}
@if ($minute)
    <a href="{{ route('accounts.minutes.index', ['q' => $minute->number]) }}" class="badge bg-light text-dark border" title="{{ $minute->title }}">
        <i class="fas fa-book"></i> {{ $minute->number }}
    </a>
@endif
