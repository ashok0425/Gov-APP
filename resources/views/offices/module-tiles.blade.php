{{-- The module tiles, grouped common / optional, each group with an "All" box. $modules: the ticked keys. --}}
<fieldset class="border rounded p-3 mb-3">
    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ $legend ?? __('Modules') }}</legend>
    <small class="text-muted d-block mb-2">{{ $hint ?? __('Anything left unticked is hidden from this business: its menu, its forms and its reports.') }}</small>
    @foreach (\App\Models\Office::moduleGroups() as $group => $groupModules)
        @if ($group !== 'optional')
            <h6 class="module-system">{{ $group === 'digital' ? __('Digital system') : __('Accounting system') }}</h6>
        @endif
        <div class="lg-card" data-module-group>
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:6px">
                <b>{{ ['digital' => __('Website'), 'common' => __('Common modules'), 'optional' => __('Optional modules')][$group] }}</b>
                <small class="text-muted">{{ ['digital' => __('Posts, notices, pages and the menu of the website'), 'common' => __('The accounting every business keeps'), 'optional' => __('Switch on for the kind of business: shop, government office, organisation')][$group] }}</small>
                <label class="small mb-0"><input type="checkbox" data-module-all> {{ __('All') }}</label>
            </div>
            <div class="lg-grid lg-four">
                @foreach ($groupModules as $key => $label)
                    <label class="lg-module mb-0 module-tile" for="module-{{ $key }}" style="cursor:pointer">
                        <input class="float-right" type="checkbox" name="modules[]" value="{{ $key }}" id="module-{{ $key }}" @checked(in_array($key, $modules, true))>
                        <span class="lg-mi"><i class="{{ \App\Models\Office::MODULE_ICONS[$key] ?? 'fas fa-cube' }}"></i></span>
                        <strong>{{ __($label) }}</strong>
                        <small>{{ __(\App\Models\Office::MODULE_NOTES[$key] ?? '') }}</small>
                    </label>
                @endforeach
            </div>
        </div>
    @endforeach
</fieldset>

@once
@push('scripts')
<style>.module-system{margin:14px 0 8px;font-weight:600;color:#4b1d29}.module-system:first-of-type{margin-top:4px}</style>
@endpush
@push('scripts')
<script>
    // "All" ticks or clears a whole group, and follows its boxes.
    document.querySelectorAll('[data-module-group]').forEach(function (group) {
        var all = group.querySelector('[data-module-all]');
        var boxes = group.querySelectorAll('input[name="modules[]"]');
        function follow() { all.checked = Array.prototype.every.call(boxes, function (b) { return b.checked; }); }
        all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); });
        function paint() { boxes.forEach(function (b) { b.closest('.module-tile').classList.toggle('off', !b.checked); }); }
        boxes.forEach(function (b) { b.addEventListener('change', function () { follow(); paint(); }); });
        all.addEventListener('change', paint);
        follow();
        paint();
    });
</script>
@endpush
@endonce
