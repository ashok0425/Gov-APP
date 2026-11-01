@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="d-flex justify-content-end mb-2">
        @can('labour:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addWorkerModal"><i class="fas fa-plus"></i> {{ __('Add staff') }}</button>
        @endcan
    </div>
    @include('accounts.labour.tabs')

    <div class="row">
        
        <div class="col-lg">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">{{ __('Staff') }}</h5>
                    <strong class="text-danger">{{ __('Salary & wages due') }}: {{ money($unpaid->sum('amount')) }}</strong>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('Name') }}</th>
                                <th class="num">{{ __('Rate') }}</th>
                                <th class="num">{{ __('Unpaid') }}</th>
                                <th class="num">{{ __('Due') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($workers as $worker)
                                @php
                                    $owed = $unpaid->get($worker->id);
                                    $owedText = ! $owed ? '0'
                                        : ($worker->isMonthly() ? trans_choice(':count month|:count months', $owed['months'] ?? 0) : trans_choice(':count day|:count days', $owed['days'] + 0));
                                    $confirm = $owed ? __('Pay :amount to :name for :what?', ['amount' => money($owed['amount']), 'name' => $worker->name, 'what' => $owedText]) : '';
                                @endphp
                                <tr @class(['text-muted' => ! $worker->status])>
                                    <td>
                                        <strong>{{ $worker->name }}</strong>
                                        <span class="badge {{ $worker->isMonthly() ? 'badge-primary' : 'badge-info' }}">{{ $worker->isMonthly() ? __('Monthly') : __('Daily') }}</span>
                                        @unless ($worker->status)<span class="badge bg-secondary">{{ __('Inactive') }}</span>@endunless
                                        <small class="d-block text-muted">
                                            {{ collect([$worker->work, $worker->phone, $worker->isMonthly() && $worker->joined_on ? __('from :date', ['date' => bs_date($worker->joined_on)]) : null, $worker->weekly_off_name ? __('off on :day', ['day' => $worker->weekly_off_name]) : null])->filter()->implode(' · ') }}
                                        </small>
                                        @if (! $worker->isMonthly() && $worker->minute)
                                            <small>@include('accounts.partials.minute-link', ['minute' => $worker->minute])</small>
                                        @endif
                                        @if ($worker->leave_allowance !== null)
                                            @php $left = $worker->leaveLeft(); @endphp
                                            <a href="{{ route('accounts.labour.leaves', ['worker' => $worker->id]) }}" class="small {{ $left < 0 ? 'text-danger' : 'text-muted' }}">
                                                <i class="fas fa-umbrella-beach"></i> {{ __('Paid leave left: :left of :allowed :period', ['left' => $left + 0, 'allowed' => $worker->leave_allowance, 'period' => $worker->leave_period_label]) }}
                                            </a>
                                        @endif
                                    </td>
                                    <td class="num">
                                        {{ money($worker->rate, false) }} <small class="text-muted">/{{ $worker->isMonthly() ? __('month') : __('day') }}</small>
                                        @if ($worker->isMonthly())
                                            <small class="text-muted d-block">≈ {{ money($worker->rate / $monthDays, false) }} /{{ __('day') }}</small>
                                        @endif
                                    </td>
                                    <td class="num">{{ $owedText }}</td>
                                    <td class="num {{ $owed ? 'text-danger' : '' }}">{{ money($owed['amount'] ?? 0, false) }}</td>
                                    <td class="text-right text-nowrap">
                                        @if ($owed)
                                            @can('labour:create')
                                                <form method="POST" action="{{ route('accounts.labour.pay', $worker) }}" class="d-inline"
                                                      onsubmit="return confirm({{ json_encode($confirm) }})">
                                                    @csrf
                                                    <button class="btn btn-success btn-sm"><i class="fas fa-money-bill-wave"></i> {{ __('Pay') }}</button>
                                                </form>
                                            @endcan
                                        @endif
                                        @can('labour:edit')
                                            <button type="button" class="btn btn-outline-primary btn-sm" data-toggle="collapse" data-target="#edit-worker-{{ $worker->id }}"><i class="far fa-edit"></i></button>
                                        @endcan
                                    </td>
                                </tr>
                                @can('labour:edit')
                                    <tr class="collapse" id="edit-worker-{{ $worker->id }}">
                                        <td colspan="5" class="bg-light">
                                            <form method="POST" action="{{ route('accounts.labour.workers.update', $worker) }}" class="row align-items-end">
                                                @csrf
                                                @method('PUT')
                                                <div class="col-md-3 mb-2"><label class="small">{{ __('Name') }}</label><input type="text" name="name" class="form-control form-control-sm" value="{{ $worker->name }}" required></div>
                                                <div class="col-6 col-md-2 mb-2">
                                                    <label class="small">{{ __('Paid') }}</label>
                                                    <select name="pay_type" class="form-control form-control-sm">
                                                        @if ($dayWork || ! $worker->isMonthly())
                                                            <option value="daily" @selected(! $worker->isMonthly())>{{ __('By the day') }}</option>
                                                        @endif
                                                        <option value="monthly" @selected($worker->isMonthly())>{{ __('Monthly salary') }}</option>
                                                    </select>
                                                </div>
                                                @if (! $worker->isMonthly() && $dayWork)
                                                    @include('accounts.partials.minute-field', ['class' => 'col-md-4 mb-2', 'selected' => $worker->minute_id, 'required' => true, 'small' => true])
                                                @endif
                                                <div class="col-6 col-md-2 mb-2"><label class="small">{{ $worker->isMonthly() ? __('Monthly salary') : __('Daily rate') }}</label><input type="number" step="0.01" min="0" name="rate" class="form-control form-control-sm" value="{{ $worker->rate }}" required @if ($worker->isMonthly()) data-salary @endif>@if ($worker->isMonthly())<small class="text-muted" data-per-day></small>@endif</div>
                                                <div class="col-6 col-md-2 mb-2"><label class="small">{{ __('Phone') }}</label><input type="text" name="phone" class="form-control form-control-sm" value="{{ $worker->phone }}"></div>
                                                <div class="col-6 col-md-3 mb-2"><label class="small">{{ __('Salary from') }} <small>({{ __('monthly') }})</small></label><x-bs-date name="joined_on" :value="$worker->joined_on ?? $worker->created_at" small /></div>
                                                <div class="col-6 col-md-2 mb-2">
                                                    <label class="small">{{ __('Weekly day off') }}</label>
                                                    <select name="weekly_off" class="form-control form-control-sm">
                                                        <option value="">{{ __('None') }}</option>
                                                        @foreach (\App\Models\Worker::dayNames() as $n => $dayName)
                                                            <option value="{{ $n }}" @selected($worker->weekly_off === $n)>{{ $dayName }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12 col-md-3 mb-2">
                                                    <label class="small">{{ __('Paid leave') }}</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" min="0" max="366" step="1" name="leave_allowance" class="form-control" value="{{ $worker->leave_allowance }}">
                                                        <select name="leave_period" class="form-control">
                                                            <option value="month" @selected($worker->leave_period !== 'year')>{{ __('a month') }}</option>
                                                            <option value="year" @selected($worker->leave_period === 'year')>{{ __('a year') }}</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-md-2 mb-2">
                                                    <label class="small d-block"><input type="checkbox" name="status" value="1" @checked($worker->status)> {{ __('Active') }}</label>
                                                    <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                                </div>
                                            </form>
                                            @can('labour:delete')
                                                <form method="POST" action="{{ route('accounts.labour.workers.destroy', $worker) }}" class="d-inline" onsubmit="return confirm({{ json_encode(__('Delete :name?', ['name' => $worker->name])) }})">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-link btn-sm text-danger px-0"><i class="fas fa-trash"></i> {{ __('Delete (only if added by mistake)') }}</button>
                                                </form>
                                            @endcan
                                            <small class="text-muted">{{ __('A new daily rate applies to days marked from now on. Pay monthly staff before switching them off: inactive staff stop earning.') }}</small>
                                        </td>
                                    </tr>
                                @endcan
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">{{ __('No staff yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var form = document.querySelector('[data-staff-form]');
    if (!form) return;
    function sync() {
        // The Daily/Monthly buttons, or the hidden field when only monthly is offered.
        var checked = form.querySelector('input[name=pay_type]:checked') || form.querySelector('input[type=hidden][name=pay_type]');
        var monthly = !!checked && checked.value === 'monthly';
        form.querySelector('[data-per-day]').classList.toggle('d-none', !monthly);
        var label = form.querySelector('[data-rate-label]');
        label.textContent = monthly ? label.dataset.monthly : label.dataset.daily;
        form.querySelector('[data-monthly-only]').classList.toggle('d-none', !monthly);
        var daily = form.querySelector('[data-daily-only]');
        if (daily) {
            daily.classList.toggle('d-none', monthly);
            daily.querySelector('select').required = !monthly;
        }
    }
    // Bootstrap's toggle buttons change the radio without a native change event on every browser.
    jQuery(form).on('change click', 'input[name=pay_type], .btn-group-toggle .btn', function () { setTimeout(sync); });
    sync();

    // A monthly salary's worth a day: salary ÷ the days in this BS month.
    var monthDays = {{ $monthDays }};
    var dayText = @json(__('≈ :amount a day (:days days this month)'));
    function perDay(input) {
        var box = input.parentNode.querySelector('[data-per-day]');
        if (!box) return;
        var salary = parseFloat(input.value);
        box.textContent = salary > 0
            ? dayText.replace(':amount', (salary / monthDays).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })).replace(':days', monthDays)
            : '';
    }
    document.querySelectorAll('input[data-salary]').forEach(function (input) {
        input.addEventListener('input', function () { perDay(input); });
        perDay(input);
    });
})();
</script>
@endpush

@can('labour:create')
<x-acc-modal id="addWorkerModal" :title="__('Add staff')" size="modal-lg">
<form method="POST" action="{{ route('accounts.labour.workers.store') }}" data-staff-form>
                        @csrf
                        <input type="hidden" name="_modal" value="addWorkerModal">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Name') }}</label>
                            <input type="text" name="name" class="form-control" required value="{{ old('name') }}">
                        </div>
                        @php $payType = old('pay_type', $dayWork ? 'daily' : 'monthly'); @endphp
                        @error('pay_type')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                        @if ($dayWork)
                            <div class="mb-3">
                                <label class="form-label">{{ __('Paid') }}</label>
                                <div class="btn-group btn-group-toggle d-flex" data-toggle="buttons">
                                    @foreach (['daily' => __('By the day'), 'monthly' => __('Monthly salary')] as $value => $text)
                                        <label class="btn btn-outline-primary w-100 {{ $payType === $value ? 'active' : '' }}">
                                            <input type="radio" name="pay_type" value="{{ $value }}" @checked($payType === $value)> {{ $text }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            {{-- Day work is taken on under a minute-book decision. --}}
                            <div class="{{ $payType === 'daily' ? '' : 'd-none' }}" data-daily-only>
                                @include('accounts.partials.minute-field', ['class' => 'mb-3', 'required' => $payType === 'daily'])
                            </div>
                        @else
                            {{-- No minute book, no day-wise work: monthly staff only. --}}
                            <input type="hidden" name="pay_type" value="monthly">
                            <p class="small text-muted mb-3"><i class="fas fa-info-circle"></i> {{ __('Monthly staff only. Day-wise staff need a minute-book decision — ask your admin for minute book access.') }}</p>
                        @endif
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label" data-rate-label data-daily="{{ __('Daily rate') }}" data-monthly="{{ __('Monthly salary') }}">{{ $payType === 'monthly' ? __('Monthly salary') : __('Daily rate') }}</label>
                                <input type="number" step="0.01" min="0" name="rate" class="form-control" required value="{{ old('rate') }}" data-salary>
                                {{-- Monthly staff: the day's worth, worked out, not typed. --}}
                                <small class="text-muted {{ $payType === 'monthly' ? '' : 'd-none' }}" data-per-day></small>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">{{ __('Phone') }}</label>
                                <input type="text" name="phone" class="form-control" value="{{ old('phone') }}">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 col-md-5 mb-3">
                                <label class="form-label">{{ __('Weekly day off') }}</label>
                                <select name="weekly_off" class="form-control">
                                    <option value="">{{ __('None') }}</option>
                                    @foreach (\App\Models\Worker::dayNames() as $n => $dayName)
                                        <option value="{{ $n }}" @selected((string) old('weekly_off', \App\Models\Worker::DEFAULT_WEEKLY_OFF) === (string) $n)>{{ $dayName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-7 mb-3">
                                <label class="form-label">{{ __('Paid leave') }} <small class="text-info">({{ __('optional') }})</small></label>
                                <div class="input-group">
                                    <input type="number" min="0" max="366" step="1" name="leave_allowance" class="form-control" value="{{ old('leave_allowance') }}">
                                    <select name="leave_period" class="form-control">
                                        <option value="month" @selected(old('leave_period', 'month') === 'month')>{{ __('a month') }}</option>
                                        <option value="year" @selected(old('leave_period') === 'year')>{{ __('a year') }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3 {{ $payType === 'monthly' ? '' : 'd-none' }}" data-monthly-only>
                            <label class="form-label">{{ __('Salary from') }}</label>
                            <x-bs-date name="joined_on" :value="old('joined_on', today())" />
                            <small class="text-muted">{{ __('Salary is owed for every month from this day.') }}</small>
                        </div>
                        <button class="btn btn-primary btn-block">{{ __('Add staff') }}</button>
                    </form>
</x-acc-modal>
@endcan
@endsection
