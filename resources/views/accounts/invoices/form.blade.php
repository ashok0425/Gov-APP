@extends('layout.master')
@php
    $isIncome = $type === 'income';
    $partyType = $isIncome ? 'customer' : 'supplier';
    $partyLabel = \App\Models\Party::label($partyType);
    $isPurchase = $kind === 'purchase';
    $isOther = $kind === 'other';
    $title = $invoice->exists
        ? __('Edit :number', ['number' => $invoice->number])
        : ($isOther ? __('New income') : ($isIncome ? __('New Sale') : ($isPurchase ? __('New Purchase') : __('New Expense'))));
    // Goods bought: each line may carry its batch and expiry date.
    $withBatch = $isPurchase && $useItems;

    // Expenses and purchases keep to the essentials; the rest waits behind
    // "More options", which opens by itself whenever any of it is in use.
    // Every bill starts short; the rest waits behind "More options".
    $simple = true;
    $moreOpen = ! $simple || $errors->any() || (float) $invoice->tax_percent > 0
        || ($invoice->exists && ($invoice->due_date || $invoice->minute_id || $invoice->discount > 0 || $invoice->attachments->isNotEmpty()));
    $more = $simple ? 'acc-more'.($moreOpen ? '' : ' d-none') : '';
    // An expense, or other income, is one amount per line; sales and
    // purchases are quantity x rate, so they always show the Qty box.
    $amountOnly = $simple && ($kind === 'expense' || $isOther) && collect($lines)->every(fn ($line) => (float) ($line['quantity'] ?? 1) == 1);
    // A sale picks its item, and the item's name is the line: no description box.
    $noDesc = $isIncome && ! $isOther && $useItems;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ $title }}</h1>
            <div class="lg-sub">
                @unless ($invoice->exists){{ $invoice->number }} · @endunless
                {{ $isPurchase ? __('Goods bought from a supplier: bill, items and what is paid') : ($isIncome ? ($isOther ? __('Income other than sales') : __('Pick the items and take the payment')) : __('What was spent and how it was paid')) }}
            </div>
        </div>
        <div class="lg-actions">
            <a href="{{ $invoice->exists ? route('accounts.invoices.show', $invoice) : route('accounts.invoices.index', array_filter(['type' => $type, 'kind' => $isIncome && ! $isOther ? 'sale' : $kind])) }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
        </div>
    </div>

    <form method="POST" id="invoiceForm" enctype="multipart/form-data" action="{{ $invoice->exists ? route('accounts.invoices.update', $invoice) : route('accounts.invoices.store') }}">
            @csrf
            @if ($invoice->exists)
                @method('PUT')
                <input type="hidden" name="redirect_to" value="{{ request('back') }}">
                <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
            @endif
            <input type="hidden" name="type" value="{{ $type }}">
            @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif


        <div class="bill-layout">
            <div>
                <div class="lg-card">
                    <h3 class="lg-title">{{ $isPurchase ? __('Supplier & bill') : ($isIncome && ! $isOther ? __('Customer & bill') : __('Details')) }}</h3>
            <div class="row">
                @if ($useParties)
                <div class="mb-3 col-md-5">
                    <label class="form-label">{{ $partyLabel }}</label>
                    <select name="party_id" class="form-control" data-party-select="{{ $partyType }}">
                        <option value="">{{ __('Walk-in / none') }}</option>
                        @foreach ($parties as $party)
                            <option value="{{ $party->id }}" @selected(old('party_id', $invoice->party_id) == $party->id)>
                                {{ $party->name }}{{ $party->code ? ' ('.$party->code.')' : '' }}{{ $party->phone ? ' - '.$party->phone : '' }}
                            </option>
                        @endforeach
                    </select>
                    @can(($isIncome ? 'customers' : 'payees').':create')
                        <small><a href="{{ route('accounts.parties.create', ['type' => $partyType]) }}" data-party-modal="{{ $partyType }}"><i class="fas fa-plus"></i> {{ __('Add :name', ['name' => $partyLabel]) }}</a></small>
                    @endcan
                </div>
                @endif
                <div class="mb-3 col-6 col-md-3">
                    <label class="form-label">{{ __('Date') }}</label>
                    <x-bs-date name="date" :value="old('date', $invoice->date)" required />
                </div>
                <div class="mb-3 col-6 col-md-3 {{ $more }}">
                    <label class="form-label">{{ __('Due date') }}</label>
                    <x-bs-date name="due_date" :value="old('due_date', $invoice->due_date)" />
                </div>
                @if ($isPurchase)
                <div class="mb-3 col-6 col-md-3">
                    <label class="form-label">{{ __('Supplier bill no.') }}</label>
                    <input type="text" name="bill_number" class="form-control" maxlength="60" value="{{ old('bill_number', $invoice->bill_number) }}">
                </div>
                <div class="mb-3 col-6 col-md-4">
                    <label class="form-label">{{ __('Bill photo') }}</label>
                    <input type="file" name="bill_photo" class="form-control-file" accept="image/*" capture="environment">
                    @error('bill_photo')<small class="text-danger d-block">{{ $message }}</small>@enderror
                    @if ($invoice->exists && $invoice->attachments->isNotEmpty())
                        <small class="text-muted">{{ trans_choice(':count picture kept|:count pictures kept', $invoice->attachments->count(), ['count' => $invoice->attachments->count()]) }}</small>
                    @endif
                </div>
                @endif
                <div class="mb-3 col-md-3">
                    <label class="form-label">{{ __('Note') }} <small class="text-info">({{ __('optional') }})</small></label>
                    <input type="text" name="note" class="form-control" value="{{ old('note', $invoice->note) }}">
                </div>
                @include('accounts.partials.minute-field', ['class' => 'mb-3 col-md-5 '.$more, 'selected' => $invoice->minute_id])
            </div>

                </div>

                <div class="lg-card">
                    <h3 class="lg-title">{{ $isPurchase ? __('Goods bought') : ($isIncome && ! $isOther ? __('Goods sold') : __('What for')) }}</h3>
            @if ($useItems && $items->isEmpty())
                <div class="alert alert-info py-2">
                    {{ __('No items yet — type a description on each line, or') }}
                    @if (\App\Models\Office::usesProducts())
                        <a href="{{ route('accounts.products.index') }}">{{ __('add products') }}</a>.
                    @else
                        <a href="{{ route('accounts.items.create', ['type' => $type]) }}">{{ __('add items') }}</a>.
                    @endif
                </div>
            @endif

            <div class="acc-lines {{ $useItems ? '' : 'acc-lines-plain' }} {{ $amountOnly ? 'acc-lines-amount' : '' }} {{ $withBatch ? 'acc-lines-batch' : '' }} {{ $noDesc ? 'acc-lines-nodesc' : '' }}" id="lines">
                <div class="acc-line acc-line-head">
                    <div>{{ __('Item') }}</div>
                    <div class="acc-line-desc">{{ __('Description') }}</div>
                    @if ($withBatch)
                        <div>{{ __('Batch') }}</div>
                        <div>{{ __('Expiry date') }}</div>
                    @endif
                    <div>{{ __('Qty') }}</div>
                    <div>{{ $amountOnly ? __('Amount') : __('Rate') }}</div>
                    <div class="text-right">{{ __('Amount') }}</div>
                    <div></div>
                </div>
                @foreach ($lines as $i => $line)
                    @include('accounts.invoices.line', ['i' => $i, 'line' => $line])
                @endforeach
            </div>
            <template id="lineTemplate">
                @include('accounts.invoices.line', ['i' => '__I__', 'line' => ['account_item_id' => null, 'description' => '', 'quantity' => 1, 'rate' => '', 'batch' => '', 'expiry_date' => null]])
            </template>
            <button type="button" class="btn btn-outline-primary btn-sm" id="addLine"><i class="fas fa-plus"></i> {{ __('Add line') }}</button>
            @if ($useItems)
            @can('items:create')
                <button type="button" class="btn btn-outline-success btn-sm" id="newItemButton"><i class="fas fa-plus"></i> {{ __('New item') }}</button>
            @endcan
            @endif

                </div>

            <div class="lg-card {{ $more }}">
                <h3 class="lg-title">{{ __('Pictures') }} <small class="text-muted">({{ __('optional') }})</small></h3>
                @error('new_attachments.*')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror

                @if ($invoice->exists && $invoice->attachments->isNotEmpty())
                    <div class="acc-pictures mb-3">
                        @foreach ($invoice->attachments as $attachment)
                            <div class="acc-picture">
                                <a href="{{ $attachment->url }}" target="_blank"><img src="{{ $attachment->url }}" alt="{{ $attachment->name }}"></a>
                                <input type="text" name="attachments[{{ $attachment->id }}][name]" class="form-control form-control-sm" maxlength="255"
                                       value="{{ old('attachments.'.$attachment->id.'.name', $attachment->name) }}">
                                <label class="small mb-0 text-danger">
                                    <input type="checkbox" name="remove_attachments[]" value="{{ $attachment->id }}" @checked(in_array($attachment->id, old('remove_attachments', [])))>
                                    {{ __('Remove') }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div id="attachmentRows"></div>
                <template id="attachmentTemplate">
                    <div class="acc-attachment" data-attachment>
                        <input type="file" name="new_attachments[__I__][file]" class="form-control-file" accept="image/*">
                        <input type="text" name="new_attachments[__I__][name]" class="form-control form-control-sm" maxlength="255">
                        <button type="button" class="btn btn-sm btn-outline-danger" data-remove-attachment title="{{ __('Remove') }}"><i class="fas fa-times"></i></button>
                    </div>
                </template>
                <button type="button" class="btn btn-outline-primary btn-sm" id="addAttachment"><i class="fas fa-plus"></i> {{ __('Add picture') }}</button>
                <small class="text-muted d-block mt-1">{{ __('Add as many as you need. Leave the name empty to use the file name.') }}</small>
            </div>
            </div>

            <div class="bill-side">
                <div class="lg-card">
                    <h3 class="lg-title">{{ __('Bill summary') }}</h3>
                    <table class="table table-sm mb-2 bill-totals">
                            <tr><td>{{ __('Subtotal') }}</td><td class="num" id="tSubtotal">0.00</td></tr>
                            <tr class="{{ $more }}">
                                <td>{{ __('Discount') }}</td>
                                <td><input type="number" step="0.01" min="0" name="discount" id="discount" class="form-control form-control-sm" value="{{ old('discount', $invoice->discount ?: '') }}"></td>
                            </tr>
                            <tr class="{{ $more }}">
                                <td>{{ __('Tax / VAT') }} %</td>
                                <td><input type="number" step="0.01" min="0" max="100" name="tax_percent" id="taxPercent" class="form-control form-control-sm" value="{{ old('tax_percent', $invoice->tax_percent ?: '') }}"></td>
                            </tr>
                            <tr class="{{ $more }}"><td>{{ __('Tax amount') }}</td><td class="num" id="tTax">0.00</td></tr>
                            <tr class="font-weight-bold" style="font-size:1.1rem"><td>{{ __('Total') }}</td><td class="num">{{ $settings->currency }} <span id="tTotal">0.00</span></td></tr>
                    </table>

                    @unless ($invoice->exists)
                        <div class="bill-pay">
                            <label class="form-label">{{ $isIncome ? __('Received now') : __('Paid now') }}</label>
                            <div class="input-group mb-2">
                                <input type="number" step="0.01" min="0" name="paid_now" id="paidNow" class="form-control" value="{{ old('paid_now') }}" aria-label="{{ __('Amount') }}">
                                <div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="payFull">{{ __('Full') }}</button></div>
                            </div>
                            <select name="payment_method" class="form-control mb-2" aria-label="{{ __('Method') }}">
                                @foreach (\App\Models\Payment::METHODS as $method)
                                    <option value="{{ $method }}" @selected(old('payment_method') === $method)>{{ __(ucfirst($method)) }}</option>
                                @endforeach
                            </select>
                            <div class="{{ $more }}">
                                <label class="form-label small">{{ __('Reference') }}</label>
                                <input type="text" name="payment_reference" class="form-control mb-2" value="{{ old('payment_reference') }}">
                            </div>
                            <small class="text-muted d-block mb-2">{{ __('Leave empty to record it as pending.') }}</small>
                        </div>
                    @else
                        <p class="text-muted small">
                            {{ __('Paid so far') }}: <strong>{{ money($invoice->paid) }}</strong>.
                            {{ __('Record further payments from the invoice page.') }}
                        </p>
                    @endunless

                    @if ($simple)
                        <button type="button" class="btn btn-link px-0 mb-2 {{ $moreOpen ? 'd-none' : '' }}" id="moreOptions">
                            <i class="fas fa-sliders-h"></i> {{ __('More options') }}
                            <small class="text-muted d-block">{{ __('due date, discount, VAT, decision, pictures') }}</small>
                        </button>
                    @endif

                    <button type="submit" class="btn btn-primary btn-block">{{ __('Save') }}</button>
                    @unless ($invoice->exists)
                        <button type="submit" name="after" value="new" class="btn btn-outline-primary btn-block">{{ __('Save and add another') }}</button>
                    @endunless
                    {{-- Posts the same form to the preview page in a new tab; nothing is saved. --}}
                    <button type="submit" formaction="{{ route('accounts.invoices.preview') }}" formtarget="_blank" formnovalidate class="btn btn-link btn-block">
                        <i class="far fa-eye"></i> {{ __('Preview') }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

@if ($useItems)
@can('items:create')
{{-- "+ New item": not a <form> - it sits outside the invoice form and
     saves over fetch, so the invoice being typed is never lost. --}}
<div class="modal fade" id="newItemModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $isIncome ? __('Add Sales Item') : ($isPurchase ? __('Add Purchase Item') : __('Add Purchase Item')) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" data-errors></div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Item name') }}</label>
                    <input type="text" class="form-control" data-new="name" maxlength="255">
                </div>
                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Default rate') }}</label>
                        <input type="number" step="0.01" min="0" class="form-control" data-new="rate">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Unit') }}</label>
                        <x-unit-select data-new="unit" />
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label">{{ __('Category') }} <small class="text-muted">({{ __('for reports') }})</small></label>
                    <select class="form-control" data-new="category">
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                        <option value="__new" @selected($categories->isEmpty())>{{ __('+ New category…') }}</option>
                    </select>
                </div>
                <div class="{{ $categories->isEmpty() ? '' : 'd-none' }}" data-new-category-box>
                    <input type="text" class="form-control" data-new="new_category" maxlength="255">
                </div>
                @include('accounts.items.keep-stock', ['checked' => $isPurchase, 'modal' => true])
                @unless ($isIncome)
                    @include('accounts.items.also-sell', ['checked' => $isPurchase, 'modal' => true])
                @endunless
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary" data-new-save>{{ __('Save and use') }}</button>
            </div>
        </div>
    </div>
</div>
@endcan
@endif

@if ($useParties)
@can(($isIncome ? 'customers' : 'payees').':create')
    @include('accounts.partials.party-modal')
@endcan
@endif
@endsection

@push('scripts')
@include('partials.select2-assets')
<style>
    .acc-line .select2-container { width: 100% !important; }
    .acc-line .select2-container .select2-selection--single { height: calc(1.5em + .75rem + 2px); border-color: #ced4da; }
    .acc-line .select2-container .select2-selection__rendered { line-height: calc(1.5em + .75rem); }
    .acc-line .select2-container .select2-selection__arrow { height: calc(1.5em + .75rem); }
</style>
<script>
(function () {
    var lines = document.getElementById('lines');
    var template = document.getElementById('lineTemplate').innerHTML;
    var next = {{ count($lines) }};

    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function fmt(n) { return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function total() {
        var subtotal = 0;
        lines.querySelectorAll('.acc-line[data-line]').forEach(function (row) {
            var amount = Math.round(num(row.querySelector('input[data-qty]').value) * num(row.querySelector('input[data-rate]').value) * 100) / 100;
            row.querySelector('[data-amount]').textContent = fmt(amount);
            subtotal += amount;
        });
        var discount = Math.min(num(document.getElementById('discount').value), subtotal);
        var tax = Math.round((subtotal - discount) * num(document.getElementById('taxPercent').value)) / 100;
        var grand = subtotal - discount + tax;
        document.getElementById('tSubtotal').textContent = fmt(subtotal);
        document.getElementById('tTax').textContent = fmt(tax);
        document.getElementById('tTotal').textContent = fmt(grand);
        return grand;
    }

    // Every item box is searchable. The template's copy is set up as each
    // row is added, never in the <template> itself.
    function searchable(select) {
        if (window.jQuery && jQuery.fn.select2) {
            jQuery(select).select2({
                width: '100%',
                placeholder: @json(__('Search item…')),
                allowClear: true,
                escapeMarkup: function (markup) { return markup; },
                language: {
                    noResults: function () {
                        if (!document.getElementById('newItemModal')) return @json(__('No results found'));
                        return '<a href="#" class="text-success" data-new-from-search>+ ' + @json(__('Add as new item')) + '</a>';
                    }
                }
            });
            // Remember which row the search belongs to, for "Add as new item".
            jQuery(select).on('select2:open', function () { targetRow = select.closest('.acc-line'); });
        }
    }
    var targetRow = null;
    lines.querySelectorAll('[data-item]').forEach(searchable);

    // Picking an item fills in its rate, unless one was typed by hand.
    // select2 fires jQuery's change, which addEventListener never hears.
    jQuery(lines).on('change', '[data-item]', function () {
        var row = this.closest('.acc-line');
        var option = this.selectedOptions[0];
        var rate = row.querySelector('input[data-rate]');
        // Hidden description: let the new item's name be the line.
        if (lines.classList.contains('acc-lines-nodesc')) row.querySelector('[data-desc]').value = '';
        if (option && option.dataset.price !== undefined && (!num(rate.value) || rate.dataset.auto === '1')) {
            rate.value = option.dataset.price;
            rate.dataset.auto = '1';
        }
        total();
    });

    lines.addEventListener('input', function (e) {
        if (e.target.matches('input[data-rate]')) e.target.dataset.auto = '0';
        total();
    });

    lines.addEventListener('click', function (e) {
        var button = e.target.closest('[data-remove]');
        if (!button) return;
        var rows = lines.querySelectorAll('.acc-line[data-line]');
        if (rows.length > 1) {
            button.closest('.acc-line').remove();
        } else {
            rows[0].querySelectorAll('input').forEach(function (i) { i.value = i.matches('[data-qty]') ? 1 : ''; });
            jQuery(rows[0].querySelector('select')).val('').trigger('change.select2');
        }
        total();
    });

    document.getElementById('addLine').addEventListener('click', function () {
        lines.insertAdjacentHTML('beforeend', template.replace(/__I__/g, next++));
        if (window.BsDate) window.BsDate.init(lines.lastElementChild);
        var select = lines.lastElementChild.querySelector('select');
        if (!select) {
            // No item box here: straight into the description.
            lines.lastElementChild.querySelector('input[type=text]').focus();
            return;
        }
        searchable(select);
        if (window.jQuery && jQuery.fn.select2) {
            jQuery(select).select2('open');
        } else {
            select.focus();
        }
    });

    ['discount', 'taxPercent'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', total);
    });

    var payFull = document.getElementById('payFull');
    if (payFull) {
        payFull.addEventListener('click', function () {
            document.getElementById('paidNow').value = total().toFixed(2);
        });
    }

    total();

    // ---- "More options" ----------------------------------------------
    var moreButton = document.getElementById('moreOptions');
    if (moreButton) {
        moreButton.addEventListener('click', function () {
            document.querySelectorAll('.acc-more').forEach(function (el) { el.classList.remove('d-none'); });
            moreButton.classList.add('d-none');
        });
    }

    // ---- Pictures ----------------------------------------------------
    var attachmentRows = document.getElementById('attachmentRows');
    var attachmentTemplate = document.getElementById('attachmentTemplate').innerHTML;
    var nextAttachment = 0;

    function addAttachment() {
        attachmentRows.insertAdjacentHTML('beforeend', attachmentTemplate.replace(/__I__/g, nextAttachment++));
        return attachmentRows.lastElementChild;
    }

    document.getElementById('addAttachment').addEventListener('click', function () {
        addAttachment().querySelector('input[type=file]').click();
    });

    attachmentRows.addEventListener('click', function (e) {
        var button = e.target.closest('[data-remove-attachment]');
        if (button) button.closest('[data-attachment]').remove();
    });

    // Picking a file fills an empty name with the file's own name.
    attachmentRows.addEventListener('change', function (e) {
        if (!e.target.matches('input[type=file]') || !e.target.files.length) return;
        var name = e.target.closest('[data-attachment]').querySelector('input[type=text]');
        if (!name.value) name.value = e.target.files[0].name.replace(/\.[^.]+$/, '');
    });

    // ---- "+ New item" -------------------------------------------------
    var modal = document.getElementById('newItemModal');
    if (modal) {
        var $modal = jQuery(modal);
        var field = function (name) { return modal.querySelector('[data-new="' + name + '"]'); };
        var errors = modal.querySelector('[data-errors]');

        // The row the new item goes into: the one being searched, else the
        // first row with no item, else a fresh row.
        function rowForNewItem() {
            if (targetRow && document.body.contains(targetRow)) return targetRow;
            var empty = Array.prototype.find.call(lines.querySelectorAll('.acc-line[data-line]'), function (row) {
                return !row.querySelector('[data-item]').value && !row.querySelector('input[type=text]').value;
            });
            if (empty) return empty;
            document.getElementById('addLine').click();
            if (window.jQuery && jQuery.fn.select2) jQuery(lines.lastElementChild.querySelector('select')).select2('close');
            return lines.lastElementChild;
        }

        function openModal(name) {
            errors.classList.add('d-none');
            field('name').value = name || '';
            field('rate').value = '';
            field('unit').value = '';
            if (window.Searchable) window.Searchable.refresh(field('unit'));
            field('new_category').value = '';
            if (field('sell_rate')) field('sell_rate').value = '';
            $modal.modal('show');
        }

        document.getElementById('newItemButton').addEventListener('click', function () {
            targetRow = null;
            openModal('');
        });

        // From an item search that found nothing: carry the typed words over.
        // Caught on the way down (capture): select2 stops mousedown inside its
        // dropdown from bubbling, so a delegated handler never heard it.
        document.addEventListener('mousedown', function (e) {
            if (!e.target.closest || !e.target.closest('[data-new-from-search]')) return;
            e.preventDefault();
            e.stopPropagation();
            var typed = jQuery('.select2-container--open .select2-search__field').val() || '';
            if (targetRow) jQuery(targetRow.querySelector('[data-item]')).select2('close');
            openModal(typed);
        }, true);

        $modal.on('shown.bs.modal', function () { field('name').focus(); });

        field('category').addEventListener('change', function () {
            modal.querySelector('[data-new-category-box]').classList.toggle('d-none', this.value !== '__new');
        });

        modal.querySelector('[data-new-save]').addEventListener('click', function () {
            var button = this;
            var category = field('category').value;
            var body = new FormData();
            body.append('type', @json($type));
            body.append('name', field('name').value);
            body.append('rate', field('rate').value);
            body.append('unit', field('unit').value);
            if (field('keep_stock') && field('keep_stock').checked) {
                body.append('keep_stock', '1');
            }
            if (field('also_sell') && field('also_sell').checked) {
                body.append('also_sell', '1');
                body.append('sell_rate', field('sell_rate').value);
            }
            if (category === '__new') {
                body.append('new_category', field('new_category').value);
            } else {
                body.append('account_category_id', category);
            }

            button.disabled = true;
            fetch(@json(route('accounts.items.quick')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
                body: body,
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json().then(function (json) { return { ok: response.ok, json: json }; });
            }).then(function (result) {
                button.disabled = false;
                if (!result.ok) {
                    var messages = result.json.errors ? Object.values(result.json.errors).flat() : [result.json.message || 'Error'];
                    errors.innerHTML = messages.map(function (m) { return jQuery('<div>').text(m).html(); }).join('<br>');
                    errors.classList.remove('d-none');
                    return;
                }

                var item = result.json;

                // Offer it on every line, and on lines added later.
                var html = '<option value="' + item.id + '" data-price="' + item.rate + '">' + jQuery('<div>').text(item.label).html() + '</option>';
                lines.querySelectorAll('[data-item]').forEach(function (select) { select.insertAdjacentHTML('beforeend', html); });
                template = template.replace('</select>', html + '</select>');

                // A category made here is offered next time too.
                if (category === '__new') {
                    var option = new Option(item.category.name, item.category.id, true, true);
                    field('category').insertBefore(option, field('category').querySelector('[value="__new"]'));
                    modal.querySelector('[data-new-category-box]').classList.add('d-none');
                }

                var row = rowForNewItem();
                var rate = row.querySelector('input[data-rate]');
                rate.value = '';
                rate.dataset.auto = '1';
                jQuery(row.querySelector('[data-item]')).val(String(item.id)).trigger('change');

                $modal.modal('hide');
                if (window.toastr) toastr.success(item.sold ? @json(__('Item added - it shows under Sales too')) : @json(__('Item added')));
            }).catch(function () {
                button.disabled = false;
                errors.textContent = @json(__('Could not save. Check your connection and try again.'));
                errors.classList.remove('d-none');
            });
        });
    }
})();
</script>
@endpush
