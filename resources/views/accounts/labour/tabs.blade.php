{{-- The staff screens: daily attendance, staff and what they are owed, leave, salary paid. --}}
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
    <ul class="nav nav-pills">
        {{-- Day-wise work rests on the minute book: no minute book, no day work. --}}
        @if (\App\Models\Worker::dayWorkAllowed())
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.index') ? 'active' : '' }}" href="{{ route('accounts.labour.index') }}"><i class="fas fa-calendar-check"></i> {{ __('Daily attendance') }}</a></li>
        @endif
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.workers') ? 'active' : '' }}" href="{{ route('accounts.labour.workers') }}"><i class="fas fa-user-tie"></i> {{ __('Staff & salary due') }}</a></li>
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.leaves') ? 'active' : '' }}" href="{{ route('accounts.labour.leaves') }}"><i class="fas fa-umbrella-beach"></i> {{ __('Leave') }}</a></li>
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.payroll') ? 'active' : '' }}" href="{{ route('accounts.labour.payroll') }}"><i class="fas fa-history"></i> {{ __('Salary paid') }}</a></li>
    </ul>
    <a href="{{ route('accounts.labour.voucher', ['status' => 'due']) }}" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> {{ __('Voucher for salary due') }}</a>
</div>
