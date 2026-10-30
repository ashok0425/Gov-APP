{{-- Every permission a login can hold, as a grid: what (rows, from
     OfficeController::permissionRows, as $rows) by what to do with it
     (columns). $granted: the names already held. $key: makes the checkbox
     ids unique on a page with several grids. --}}
@php
    $groups = $rows;
    $actions = \App\Http\Controllers\OfficeController::PERMISSION_ACTIONS;
    $granted = collect($granted ?? []);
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
            });
        </script>
    @endpush
@endonce
