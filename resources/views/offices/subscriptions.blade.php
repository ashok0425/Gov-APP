{{--
    An office's subscriptions: a form to add one, and the list with each
    row editable in place. Shown on the office's edit page and in the popup
    on the offices list. $modal is the popup's id there, so a form that comes
    back with errors opens it again.
--}}
@php
    $modal ??= null;
    $periods = [1 => __('1 month'), 3 => __('3 months'), 6 => __('6 months'), 12 => __('1 year'), 24 => __('2 years')];
    // A renewal runs on from the day after the current one ends.
    $nextStart = $office->expires_on && $office->expires_on->gte(today()) ? $office->expires_on->copy()->addDay() : today();
    $subFields = ['plan', 'starts_on', 'months', 'expires_on', 'amount', 'note'];
@endphp

@foreach (array_merge([null], $subscriptions->all()) as $subscription)
    @php
        $key = $subscription ? "edit-{$subscription->id}" : "new-{$office->id}";
        $mine = old('_sub') === $key;
        $val = fn ($field, $default = null) => $mine ? old($field) : $default;
    @endphp
    @if (! $subscription)
        <form method="POST" action="{{ route('offices.subscriptions.store', $office) }}" class="border rounded p-3 mb-3" data-sub-form>
    @else
        @if ($loop->index === 1)
            <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>{{ __('Plan') }}</th>
                        <th>{{ __('Starts on') }}</th>
                        <th>{{ __('Expires on') }}</th>
                        <th class="num">{{ __('Amount') }}</th>
                        <th>{{ __('Note') }}</th>
                        <th>{{ __('Added by') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
        @endif
        <tr>
            <td>{{ $subscription->plan ?: '—' }}</td>
            <td>{{ bs_date($subscription->starts_on) }}</td>
            <td>{{ bs_date($subscription->expires_on) }}</td>
            <td class="num">{{ number_format((float) $subscription->amount, 2) }}</td>
            <td>{{ $subscription->note }}</td>
            <td><small class="text-muted">{{ $subscription->creator?->name }} · {{ bs_date($subscription->created_at) }}</small></td>
            <td class="text-right text-nowrap">
                <button type="button" class="btn btn-primary btn-sm" data-sub-edit="{{ $key }}" title="{{ __('Edit') }}"><i class="far fa-edit"></i></button>
                <a href="{{ route('offices.subscriptions.destroy', [$office, $subscription]) }}" class="btn btn-danger btn-sm delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
            </td>
        </tr>
        <tr data-sub-row="{{ $key }}" @style(['display:none' => ! $mine])>
            <td colspan="7">
        <form method="POST" action="{{ route('offices.subscriptions.update', [$office, $subscription]) }}" class="border rounded p-3 bg-light" data-sub-form>
            @method('PUT')
    @endif
            @csrf
            <input type="hidden" name="_sub" value="{{ $key }}">
            @if ($modal)<input type="hidden" name="_modal" value="{{ $modal }}">@endif
            @if ($mine && $errors->hasAny($subFields))
                <div class="alert alert-danger py-2">@foreach (collect($subFields)->flatMap(fn ($field) => $errors->get($field)) as $error)<div>{{ $error }}</div>@endforeach</div>
            @endif
            <div class="row">
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Plan') }}</label>
                    <input type="text" name="plan" class="form-control" maxlength="255" value="{{ $val('plan', $subscription?->plan) }}" placeholder="{{ __('e.g. Yearly') }}">
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Starts on') }}</label>
                    <x-bs-date name="starts_on" :value="$val('starts_on', $subscription?->starts_on ?? $nextStart)" required />
                </div>
                @php $months = $val('months', $subscription ? '' : 12); @endphp
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Period') }}</label>
                    <select name="months" class="form-control" data-sub-months>
                        @foreach ($periods as $value => $label)
                            <option value="{{ $value }}" @selected((string) $months === (string) $value)>{{ $label }}</option>
                        @endforeach
                        <option value="" @selected((string) $months === '')>{{ __('Pick expiry date') }}</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2" data-sub-expires>
                    <label class="form-label">{{ __('Expires on') }}</label>
                    <x-bs-date name="expires_on" :value="$val('expires_on', $subscription?->expires_on)" />
                </div>
                <div class="col-md-3 mb-2">
                    <label class="form-label">{{ __('Amount') }}</label>
                    <input type="number" name="amount" class="form-control" min="0" step="0.01" value="{{ $val('amount', $subscription ? (float) $subscription->amount : null) }}">
                </div>
                <div class="col-md-6 mb-2">
                    <label class="form-label">{{ __('Note') }}</label>
                    <input type="text" name="note" class="form-control" maxlength="255" value="{{ $val('note', $subscription?->note) }}" placeholder="{{ __('Note (receipt no., how paid...)') }}">
                </div>
                <div class="col-md-3 mb-2 d-flex align-items-end">
                    @if ($subscription)
                        <button class="btn btn-primary mb-1 w-100"><i class="fas fa-save"></i> {{ __('Save') }}</button>
                    @else
                        <button class="btn btn-primary mb-1 w-100"><i class="fas fa-plus"></i> {{ __('Add subscription') }}</button>
                    @endif
                </div>
            </div>
        </form>
    @if ($subscription)
            </td>
        </tr>
        @if ($loop->last)
                </tbody>
            </table>
            </div>
        @endif
    @endif
@endforeach

@if ($subscriptions->isEmpty())
    <p class="text-center text-muted mb-0">{{ __('No subscription yet.') }}</p>
@endif

@once
@push('scripts')
<script>
    // The expiry date box is only for "Pick expiry date"; a period works it out.
    document.querySelectorAll('[data-sub-form]').forEach(function (form) {
        var months = form.querySelector('[data-sub-months]');
        var expires = form.querySelector('[data-sub-expires]');
        function show() { expires.style.display = months.value === '' ? '' : 'none'; }
        months.addEventListener('change', show);
        show();
    });
    // Edit opens the row's form under it.
    document.querySelectorAll('[data-sub-edit]').forEach(function (button) {
        button.addEventListener('click', function () {
            var row = document.querySelector('[data-sub-row="' + button.dataset.subEdit + '"]');
            row.style.display = row.style.display === 'none' ? '' : 'none';
        });
    });
</script>
@endpush
@endonce
