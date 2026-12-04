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
{{-- One card per menu, as the reports page has them: icon, name, its ticks
     and "All"; a search box over all cards; cards grouped by menu section. --}}
@php
    $icons = [
        'accounts' => 'fas fa-calculator', 'pos' => 'fas fa-cash-register', 'income' => 'fas fa-file-invoice-dollar', 'expense' => 'fas fa-shopping-cart',
        'returns' => 'fas fa-undo-alt', 'stock' => 'fas fa-cube', 'items' => 'fas fa-tags', 'customers' => 'fas fa-users', 'payees' => 'fas fa-truck',
        'cash' => 'fas fa-university', 'receivables' => 'fas fa-hand-holding-usd', 'vouchers' => 'fas fa-file-invoice', 'members' => 'fas fa-id-card',
        'dues' => 'fas fa-coins', 'labour' => 'fas fa-user-clock', 'minutes' => 'fas fa-book', 'letters' => 'fas fa-envelope', 'agreements' => 'fas fa-file-signature',
        'budgets' => 'fas fa-chart-pie', 'plans' => 'fas fa-tasks', 'assets' => 'fas fa-boxes', 'advances' => 'fas fa-hand-holding', 'registers' => 'fas fa-clipboard-list',
        'funds' => 'fas fa-percentage', 'writing' => 'fas fa-pen-nib', 'reports' => 'fas fa-file-alt', 'ledger' => 'fas fa-book-open', 'settings' => 'fas fa-cog',
        'audit' => 'fas fa-history', 'organization' => 'fas fa-building', 'category' => 'fas fa-sitemap', 'post' => 'fas fa-newspaper', 'banners' => 'fas fa-images',
        'attachment' => 'fas fa-copy', 'notice' => 'fas fa-bell', 'page' => 'far fa-file-alt', 'cms' => 'fas fa-sliders-h', 'user' => 'fas fa-user-shield',
    ];
@endphp
<div class="perm-grid" data-perm-grid>
    <input type="search" class="form-control perm-search" data-perm-search placeholder="{{ __('Search menus…') }}" aria-label="{{ __('Search menus…') }}" autocomplete="off">
    @foreach ($groups as $group => $rows)
        <section class="perm-section" data-perm-section>
            <h6 class="perm-section-title">{{ __($group) }}</h6>
            <div class="perm-cards">
                @foreach ($rows as $thing => $label)
                    @php $mine = collect($actions)->filter(fn ($l, $action) => $existing->contains("{$thing}:{$action}")); @endphp
                    @continue($mine->isEmpty())
                    <div class="perm-card" data-perm-card data-search="{{ mb_strtolower(__($label).' '.$label.' '.$thing) }}">
                        <div class="perm-head">
                            <span class="perm-sym"><i class="{{ $icons[$thing] ?? 'fas fa-circle' }}"></i></span>
                            <span class="perm-name"><strong>{{ __($label) }}</strong>@if (__($label) !== $label)<small>{{ $label }}</small>@endif</span>
                            <label class="perm-all" title="{{ __('All') }}"><input type="checkbox" data-row-all> {{ __('All') }}</label>
                        </div>
                        <div class="perm-ticks">
                            @foreach ($mine as $action => $actionLabel)
                                @php $name = "{$thing}:{$action}"; @endphp
                                <label class="perm-tick" for="{{ $key }}-{{ $name }}">
                                    <input type="checkbox" name="permissions[]" value="{{ $name }}" id="{{ $key }}-{{ $name }}" title="{{ __($label) }} — {{ __($actionLabel) }}" @checked($granted->contains($name))>
                                    {{ __($actionLabel) }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
    <p class="perm-none text-muted" data-perm-none hidden>{{ __('No menu matches.') }}</p>
</div>

@once
    @push('scripts')
        <style>
            .perm-grid .perm-search{margin:0 0 14px}
            .perm-grid .perm-section{margin:0 0 16px}
            .perm-grid .perm-section-title{font-weight:700;color:#741128;margin:0 0 8px}
            .perm-grid .perm-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:10px}
            .perm-grid .perm-card{background:#fff;border:1px solid #eadde3;border-radius:12px;padding:12px 14px}
            .perm-grid .perm-card.has-some{border-color:#741128;box-shadow:0 3px 12px #74112818}
            .perm-grid .perm-head{display:flex;gap:10px;align-items:center;margin:0 0 8px}
            .perm-grid .perm-sym{display:inline-grid;place-items:center;width:40px;height:40px;border-radius:10px;background:#f7eff2;color:#741128;flex:0 0 40px}
            .perm-grid .perm-name{flex:1;min-width:0;line-height:1.3}
            .perm-grid .perm-name strong{display:block;color:#33262d;font-size:14px}
            .perm-grid .perm-name small{color:#85727a;font-size:12px}
            .perm-grid .perm-all{font-size:12px;color:#741128;margin:0;white-space:nowrap;display:flex;gap:4px;align-items:center}
            .perm-grid .perm-ticks{display:flex;flex-wrap:wrap;gap:6px}
            .perm-grid .perm-tick{display:inline-flex;gap:5px;align-items:center;border:1px solid #eadde3;border-radius:20px;padding:3px 10px;font-size:12.5px;margin:0;cursor:pointer;background:#fffafb}
            .perm-grid .perm-tick:has(input:checked){background:#f7eff2;border-color:#741128;color:#741128}
            .perm-grid [hidden]{display:none!important}
        </style>
    @endpush
    @push('scripts')
        <script>
            // "All" ticks or clears the whole row.
            document.addEventListener('change', function (e) {
                if (!e.target.matches('[data-row-all]')) return;
                e.target.closest('[data-perm-card]').querySelectorAll('input[name="permissions[]"]').forEach(function (box) { box.checked = e.target.checked; });
                offerMinuteBook(e.target.closest('[data-perm-card]').querySelector('input[name="permissions[]"]'));
            });

            // Staff pay is filed against minute-book decisions: whoever gets
            // the staff screens is offered the minute book too, once asked.
            document.addEventListener('change', function (e) {
                if (e.target.matches('input[name="permissions[]"]')) offerMinuteBook(e.target);
                syncAll(e.target.closest('[data-perm-grid]'));
            });

            // "All" shows ticked when every tick of the card is.
            function syncAll(grid) {
                if (!grid) return;
                grid.querySelectorAll('[data-perm-card]').forEach(function (card) {
                    var boxes = card.querySelectorAll('input[name="permissions[]"]'), on = card.querySelectorAll('input[name="permissions[]"]:checked').length;
                    var all = card.querySelector('[data-row-all]');
                    all.checked = boxes.length > 0 && on === boxes.length; all.indeterminate = on > 0 && on < boxes.length;
                    card.classList.toggle('has-some', on > 0);
                });
            }
            document.querySelectorAll('[data-perm-grid]').forEach(syncAll);

            // The search box: cards whose name (Nepali or English) has every word typed.
            document.addEventListener('input', function (e) {
                if (!e.target.matches('[data-perm-search]')) return;
                var grid = e.target.closest('[data-perm-grid]'), words = e.target.value.toLowerCase().split(/\s+/).filter(Boolean), any = false;
                grid.querySelectorAll('[data-perm-section]').forEach(function (section) {
                    var shown = 0;
                    section.querySelectorAll('[data-perm-card]').forEach(function (card) {
                        var hit = words.every(function (w) { return card.dataset.search.indexOf(w) !== -1; });
                        card.hidden = !hit; if (hit) shown++;
                    });
                    section.hidden = !shown; if (shown) any = true;
                });
                grid.querySelector('[data-perm-none]').hidden = any;
            });

            function offerMinuteBook(box) {
                if (!box || !box.checked || box.value.indexOf('labour:') !== 0) return;
                var grid = box.closest('[data-perm-grid]');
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
