{{-- The three labour screens. --}}
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:6px">
    <ul class="nav nav-pills">
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.index') ? 'active' : '' }}" href="{{ route('accounts.labour.index') }}"><i class="fas fa-calendar-check"></i> {{ __('Attendance') }}</a></li>
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.workers') ? 'active' : '' }}" href="{{ route('accounts.labour.workers') }}"><i class="fas fa-hard-hat"></i> {{ __('Workers & pay') }}</a></li>
        <li class="nav-item"><a class="nav-link {{ request()->routeIs('accounts.labour.payroll') ? 'active' : '' }}" href="{{ route('accounts.labour.payroll') }}"><i class="fas fa-history"></i> {{ __('Wages paid') }}</a></li>
    </ul>
    <a href="{{ route('accounts.labour.voucher', ['status' => 'due']) }}" target="_blank" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> {{ __('Voucher for wages due') }}</a>
</div>
