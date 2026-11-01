@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    @include('accounts.labour.tabs')

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:6px">
            <h5 class="card-title mb-0">{{ __('Mark attendance') }}</h5>
            <form method="GET" class="d-flex align-items-center" style="gap:6px">
                <a href="{{ route('accounts.labour.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="btn btn-light btn-sm" title="{{ __('Previous day') }}"><i class="fas fa-chevron-left"></i></a>
                <x-bs-date name="date" :value="$date" :max="today()" small onchange="this.form.submit()" />
                @if ($date->lt(today()))
                    <a href="{{ route('accounts.labour.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="btn btn-light btn-sm" title="{{ __('Next day') }}"><i class="fas fa-chevron-right"></i></a>
                @endif
            </form>
        </div>
        <div class="card-body">
            @if ($workers->isEmpty())
                <p class="text-muted mb-0">
                    {{ __('No workers yet.') }}
                    <a href="{{ route('accounts.labour.workers') }}">{{ __('Add your workers first') }}</a>.
                </p>
            @else
                <form method="POST" action="{{ route('accounts.labour.mark') }}" id="attendanceForm">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>{{ __('Worker') }}</th>
                                    <th class="num">{{ __('Daily rate') }}</th>
                                    <th class="text-center">{{ __('Present') }}</th>
                                    <th class="text-center">{{ __('Half day') }}</th>
                                    <th class="text-center">{{ __('Absent') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($workers as $worker)
                                    @php
                                        $mark = $marks->get($worker->id);
                                        $value = $mark ? (string) ($mark->days + 0) : '0';
                                        $paid = $mark?->is_paid;
                                    @endphp
                                    <tr>
                                        <td>
                                            <strong>{{ $worker->name }}</strong>
                                            @if ($worker->work)<small class="text-muted d-block">{{ $worker->work }}</small>@endif
                                        </td>
                                        <td class="num">{{ money($mark?->rate ?? $worker->rate, false) }}</td>
                                        @php $leave = $onLeave->get($worker->id); @endphp
                                        @foreach (['1', '0.5', '0'] as $option)
                                            <td class="text-center">
                                                <input type="radio" name="marks[{{ $worker->id }}]" value="{{ $option }}" style="transform:scale(1.4)"
                                                       @checked($value === $option) @disabled($paid || $leave) data-mark="{{ $option }}">
                                            </td>
                                        @endforeach
                                        <td>
                                            @if ($leave)
                                                <span class="badge badge-warning" title="{{ $leave->reason }}">{{ __('On leave') }} ({{ $leave->paid ? __('paid') : __('unpaid') }})</span>
                                                <input type="hidden" name="marks[{{ $worker->id }}]" value="0">
                                            @elseif ($paid)
                                                <span class="badge bg-success">{{ __('Paid') }}</span>
                                                <input type="hidden" name="marks[{{ $worker->id }}]" value="{{ $value }}">
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @can('labour:create')
                        <button type="button" class="btn btn-outline-success btn-sm" id="allPresent"><i class="fas fa-check-double"></i> {{ __('Everyone present') }}</button>
                        <button class="btn btn-primary">{{ __('Save attendance for :date', ['date' => bs_date($date)]) }}</button>
                    @endcan
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center" style="gap:6px">
            <h5 class="card-title mb-0">{{ __('Attendance sheet') }} — {{ $monthLabel }}</h5>
            <div class="d-flex" style="gap:6px">
                <a href="{{ route('accounts.labour.index', ['date' => $previousMonth->toDateString()]) }}" class="btn btn-light btn-sm"><i class="fas fa-chevron-left"></i> {{ __('Previous month') }}</a>
                @if ($nextMonth)
                    <a href="{{ route('accounts.labour.index', ['date' => $nextMonth->toDateString()]) }}" class="btn btn-light btn-sm">{{ __('Next month') }} <i class="fas fa-chevron-right"></i></a>
                @endif
            </div>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered acc-sheet mb-2">
                <thead>
                    <tr>
                        <th>{{ __('Worker') }}</th>
                        @for ($d = 1; $d <= $daysInMonth; $d++)
                            <th class="text-center {{ $month->copy()->addDays($d - 1)->isSaturday() ? 'table-secondary' : '' }}">{{ $d }}</th>
                        @endfor
                        <th class="num">{{ __('Days') }}</th>
                        <th class="num">{{ __('Unpaid') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sheetWorkers as $worker)
                        @php $days = $sheet->get($worker->id, collect()); @endphp
                        <tr>
                            <td class="text-nowrap">{{ $worker->name }}</td>
                            @for ($d = 1; $d <= $daysInMonth; $d++)
                                @php $day = $days->get($d); $leaveDay = $leaveSheet->get($worker->id)[$d] ?? null; @endphp
                                @if (! $day && ! $leaveDay && $worker->isDayOff($month->copy()->addDays($d - 1)))
                                    <td class="text-center table-secondary text-muted" title="{{ __('Day off') }}">–</td>
                                @elseif ($leaveDay && ! $day)
                                    <td class="text-center table-warning" title="{{ __('Leave') }}{{ $leaveDay->reason ? ': '.$leaveDay->reason : '' }}">{{ $leaveDay->days < 1 ? 'L½' : 'L' }}</td>
                                @else
                                <td class="text-center {{ $day ? ($day->is_paid ? 'acc-sheet-paid' : 'acc-sheet-due') : '' }}"
                                    title="{{ $day ? ($day->is_paid ? __('Paid') : __('Not paid yet')) : '' }}">
                                    @if ($day){{ $day->days == 1 ? '✓' : '½' }}@endif
                                </td>
                                @endif
                            @endfor
                            <td class="num">{{ $days->sum('days') + 0 }}</td>
                            <td class="num text-danger">{{ isset($unpaid[$worker->id]) ? money($unpaid[$worker->id]['amount'], false) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $daysInMonth + 3 }}" class="text-center text-muted">{{ __('No attendance yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <small class="text-muted">
                <span class="acc-sheet-due px-2">✓</span> {{ __('Not paid yet') }} &nbsp;
                <span class="acc-sheet-paid px-2">✓</span> {{ __('Paid') }} &nbsp;
                ½ {{ __('Half day') }} &nbsp; <span class="table-warning px-2">L</span> {{ __('Leave') }} &nbsp; <span class="table-secondary px-2">–</span> {{ __('Day off') }} — {{ __('Pay workers from "Workers & pay".') }}
            </small>
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        var button = document.getElementById('allPresent');
        if (!button) return;
        button.addEventListener('click', function () {
            document.querySelectorAll('#attendanceForm input[data-mark="1"]:not(:disabled)').forEach(function (r) { r.checked = true; });
        });
    })();
</script>
@endpush
@endsection
