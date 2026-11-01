{{-- The minute-book decision an entry points to: "Decision 2", its subject
     on hover. A link into the minute book for whoever may open it. --}}
@if ($minute)
    @can('minutes:view')
        <a href="{{ route('accounts.minutes.index', ['q' => $minute->number]) }}" class="badge bg-light text-dark border" title="{{ __('Minute-book decision') }}: {{ $minute->title }}">
            <i class="fas fa-book"></i> {{ __('Decision :number', ['number' => $minute->number]) }}
        </a>
    @else
        <span class="badge bg-light text-dark border" title="{{ __('Minute-book decision') }}: {{ $minute->title }}">
            <i class="fas fa-book"></i> {{ __('Decision :number', ['number' => $minute->number]) }}
        </span>
    @endcan
@endif
