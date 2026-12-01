{{-- Every permission a login can hold, as a grid: what (rows, from
     OfficeController::permissionRows, as $rows) by what to do with it
     (columns). $granted: the names already held. $key: makes the checkbox
     ids unique on a page with several grids. --}}
@php
    $groups = $rows;
    $actions = \App\Http\Controllers\OfficeController::PERMISSION_ACTIONS;
    $granted = collect($granted ?? []);
    // Only the columns some row here has.
    $things = collect($groups)->flatMap(fn ($r) => array_keys($r));
    $actions = array_filter($actions, fn ($label, $action) => $things->contains(fn ($t) => $existing->contains("{$t}:{$action}")), ARRAY_FILTER_USE_BOTH);
@endphp
<div class="table-responsive">
    <table class="table table-sm table-bordered mb-2 acc-permission-grid">
        @foreach ($groups as $group => $rows)
            <thead>
                <tr class="table-light">
                    <th>{{ __($group) }}</th>
                    @foreach ($actions as $label)
                        <th class="text-center">{{ __($label) }}</th>
                    @endforeach
                    <th class="text-center">{{ __('All') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $thing => $label)
                    <tr>
                        <td>{{ __($label) }}</td>
                        @foreach ($actions as $action => $actionLabel)
                            @php $name = "{$thing}:{$action}"; @endphp
                            <td class="text-center">
                                @if ($existing->contains($name))
                                    <input type="checkbox" name="permissions[]" value="{{ $name }}" id="{{ $key }}-{{ $name }}" style="transform:scale(1.2)"
                                           title="{{ __($label) }} — {{ __($actionLabel) }}" @checked($granted->contains($name))>
                                @endif
                            </td>
                        @endforeach
                        <td class="text-center">
                            <input type="checkbox" data-row-all style="transform:scale(1.2)" title="{{ __('All') }}">
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
</div>

@once
    @push('scripts')
        <script>
            // "All" ticks or clears the whole row.
            document.addEventListener('change', function (e) {
                if (!e.target.matches('[data-row-all]')) return;
                e.target.closest('tr').querySelectorAll('input[name="permissions[]"]').forEach(function (box) { box.checked = e.target.checked; });
                offerMinuteBook(e.target.closest('tr').querySelector('input[name="permissions[]"]'));
            });

            // Staff pay is filed against minute-book decisions: whoever gets
            // the staff screens is offered the minute book too, once asked.
            document.addEventListener('change', function (e) {
                if (e.target.matches('input[name="permissions[]"]')) offerMinuteBook(e.target);
            });

            function offerMinuteBook(box) {
                if (!box || !box.checked || box.value.indexOf('labour:') !== 0) return;
                var grid = box.closest('table');
                var view = grid.querySelector('input[name="permissions[]"][value="minutes:view"]');
                if (!view || view.checked) return;
                if (confirm(@json(__('Staff salary and wages are paid against minute-book decisions. Also let this login see and add decisions in the Minute book?')))) {
                    ['minutes:view', 'minutes:create'].forEach(function (name) {
                        var b = grid.querySelector('input[name="permissions[]"][value="' + name + '"]');
                        if (b) b.checked = true;
                    });
                }
            }
        </script>
    @endpush
@endonce
