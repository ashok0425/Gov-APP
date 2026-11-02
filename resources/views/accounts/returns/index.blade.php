@extends('layout.master')
@php
    $pack = fn ($side) => [
        'items' => $items[$side]->map(fn ($i) => ['id' => $i->id, 'name' => $i->name.($i->unit ? ' ('.$i->unit.')' : ''), 'rate' => (float) $i->rate, 'stock' => $i->stockProduct ? (float) $i->stockProduct->quantity : null])->values(),
        'bills' => $bills[$side]->map(fn ($b) => ['id' => $b->id, 'label' => $b->number.($b->bill_number ? ' / '.$b->bill_number : '').' — '.bs_date($b->date).($b->party ? ' — '.$b->party->name : ''), 'party' => $b->party_id, 'lines' => $b->lines->map(fn ($l) => ['item' => $l->account_item_id, 'qty' => (float) $l->quantity, 'rate' => (float) $l->rate])->values()])->values(),
        'parties' => $parties[$side]->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
    ];
    $data = ['sales' => $pack('sales'), 'purchase' => $pack('purchase')];
    // From a bill's "Return" button: that bill, picked, with the popup open.
    $fromBill = request('bill') && in_array(request('side'), ['sales', 'purchase'], true) && ! old('_modal')
        ? ['bill' => (int) request('bill'), 'side' => request('side')]
        : null;
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Returns') }}</h1>
            <div class="lg-sub">{{ __('Sales returns and purchase returns, each kept on its own') }}</div>
        </div>
        @can('returns:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#returnModal"><i class="fas fa-plus"></i> {{ __('Record a return') }}</button>
        @endcan
    </div>

    <div class="lg-grid lg-two mb-3">
        <div class="lg-card mb-0">
            <h3 class="lg-title">{{ __('Sales return') }}</h3>
            <p class="text-muted mb-2">{{ __('A customer brings goods back: the sale goes down, goods fit to sell go back into stock, and the customer gets money back or credit.') }}</p>
            <b>{{ money($totals['sales']->amount ?? 0) }}</b> <small class="text-muted">· {{ __('Refunded') }} {{ money($totals['sales']->refunded ?? 0) }}</small>
        </div>
        <div class="lg-card mb-0">
            <h3 class="lg-title">{{ __('Purchase return') }}</h3>
            <p class="text-muted mb-2">{{ __('Goods go back to the supplier: the stock goes down and what you owe them goes down, or they pay you back.') }}</p>
            <b>{{ money($totals['purchase']->amount ?? 0) }}</b> <small class="text-muted">· {{ __('Refunded') }} {{ money($totals['purchase']->refunded ?? 0) }}</small>
        </div>
    </div>

    <div class="lg-card">
        <form method="GET" class="lg-toolbar row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            <div class="col-6 col-md-2 mb-2">
                <label>{{ __('Type') }}</label>
                <select name="type" class="form-control" onchange="this.form.submit()">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Models\ProductReturn::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr>
                    <th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Bill') }}</th><th>{{ __('Party') }}</th>
                    <th>{{ __('Goods') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Refunded') }}</th><th>{{ __('Reason') }}</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($returns as $return)
                    <tr>
                        <td>{{ $return->number }}</td>
                        <td>{{ bs_date($return->date) }}</td>
                        <td><span class="lg-pill {{ $return->type === 'sales' ? 'blue' : 'warn' }}">{{ $return->type_label }}</span></td>
                        <td>@if ($return->invoice)<a href="{{ route('accounts.invoices.show', $return->invoice) }}">{{ $return->invoice->number }}</a>@else — @endif</td>
                        <td>{{ $return->party?->name ?? '—' }}</td>
                        <td>{{ $return->description }} @if ($return->type === 'sales' && ! $return->restock)<small class="text-muted">({{ __('not restocked') }})</small>@endif</td>
                        <td class="num">{{ $return->quantity + 0 }}</td>
                        <td class="num">{{ money($return->amount, false) }}</td>
                        <td class="num">{{ money($return->refunded, false) }}</td>
                        <td>{{ $return->reason }}</td>
                        <td class="text-right">
                            @can('returns:delete')
                                <a href="{{ route('accounts.returns.destroy', $return) }}" class="btn btn-sm btn-outline-danger delete_btn" title="{{ __('Delete') }}"><i class="fas fa-trash"></i></a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted py-4">{{ __('No returns yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $returns->links() }}</div>
    </div>
</div>

@can('returns:create')
<x-acc-modal id="returnModal" :title="__('Record a return')" :action="route('accounts.returns.store')" size="modal-lg">
    <div class="row">
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Type') }}</label>
            <select name="type" class="form-control" data-r="type">
                @foreach (\App\Models\ProductReturn::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected(old('type', 'sales') === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Bill') }} <small class="text-info">({{ __('optional') }})</small></label>
            <select name="invoice_id" class="form-control" data-r="bill"></select>
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Date') }}</label>
            <x-bs-date name="date" :value="old('date', today())" required />
        </div>
        <div class="col-md-6 mb-3">
            <label class="form-label" data-r="partyLabel">{{ __('Customer') }}</label>
            <select name="party_id" class="form-control" data-r="party"></select>
        </div>
        <div class="col-md-6 mb-3">
            <label class="form-label">{{ __('Goods') }}</label>
            <select name="account_item_id" class="form-control" data-r="item"></select>
        </div>
        <div class="col-md-12 mb-3">
            <label class="form-label">{{ __('Description') }} <small class="text-info">({{ __('optional') }})</small></label>
            <input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description') }}">
        </div>
        <div class="col-4 mb-3">
            <label class="form-label">{{ __('Qty') }}</label>
            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control" required value="{{ old('quantity', 1) }}" data-r="qty">
        </div>
        <div class="col-4 mb-3">
            <label class="form-label">{{ __('Rate') }}</label>
            <input type="number" step="0.01" min="0" name="rate" class="form-control" required value="{{ old('rate') }}" data-r="rate">
        </div>
        <div class="col-4 mb-3">
            <label class="form-label">{{ __('Amount') }}</label>
            <input type="text" class="form-control" readonly data-r="amount" tabindex="-1">
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Money paid back now') }}</label>
            <input type="number" step="0.01" min="0" name="refunded" class="form-control" value="{{ old('refunded') }}">
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Method') }}</label>
            <select name="refund_method" class="form-control">
                @foreach (\App\Models\Payment::METHODS as $method)
                    <option value="{{ $method }}" @selected(old('refund_method') === $method)>{{ __(ucfirst($method)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 mb-3 d-flex align-items-end" data-r="restockBox">
            <label class="mb-2"><input type="checkbox" name="restock" value="1" @checked(old('restock', '1'))> {{ __('Fit to sell — put back in stock') }}</label>
        </div>
        <div class="col-md-12 mb-1">
            <label class="form-label">{{ __('Reason') }}</label>
            <input type="text" name="reason" class="form-control" maxlength="255" value="{{ old('reason') }}">
        </div>
    </div>
    <small class="text-muted">{{ __('What is not paid back now comes off the party\'s balance. With no party, it is all paid back.') }}</small>
</x-acc-modal>
@endcan
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('returnModal');
    if (!modal) return;
    var data = @json($data);
    // From a bill's "Return" button: that bill, picked, with the popup open.
    var fromBill = @json($fromBill);
    var old = @json(['bill' => old('invoice_id'), 'party' => old('party_id'), 'item' => old('account_item_id')]);
    if (fromBill) old.bill = fromBill.bill;
    var text = { none: @json(__('None')), customer: @json(__('Customer')), supplier: @json(__('Supplier')), pick: @json(__('Pick goods')) };
    var f = function (n) { return modal.querySelector('[data-r="' + n + '"]'); };
    function esc(s) { return jQuery('<div>').text(s).html(); }
    function options(select, list, label, empty, selected) {
        select.innerHTML = '<option value="">' + esc(empty) + '</option>' + list.map(function (o) {
            return '<option value="' + o.id + '"' + (String(o.id) === String(selected) ? ' selected' : '') + '>' + esc(o[label]) + '</option>';
        }).join('');
        if (window.Searchable) Searchable.refresh(select);
    }
    function side() { return data[f('type').value]; }
    function fillType() {
        var s = side();
        options(f('bill'), s.bills, 'label', text.none, old.bill);
        options(f('party'), s.parties, 'name', text.none, old.party);
        f('partyLabel').textContent = f('type').value === 'purchase' ? text.supplier : text.customer;
        f('restockBox').classList.toggle('d-none', f('type').value === 'purchase');
        fillItems();
        old = {};
    }
    function fillItems() {
        var s = side();
        var bill = s.bills.find(function (b) { return String(b.id) === f('bill').value; });
        var list = bill ? s.items.filter(function (i) { return bill.lines.some(function (l) { return l.item === i.id; }); }) : s.items;
        options(f('item'), list, 'name', text.pick, old.item);
        if (bill && bill.party) { f('party').value = bill.party; if (window.Searchable) Searchable.refresh(f('party')); }
    }
    function fillRate() {
        var s = side();
        var id = parseInt(f('item').value, 10);
        var bill = s.bills.find(function (b) { return String(b.id) === f('bill').value; });
        var line = bill && bill.lines.find(function (l) { return l.item === id; });
        var item = s.items.find(function (i) { return i.id === id; });
        if (line) f('rate').value = line.rate; else if (item) f('rate').value = item.rate;
        amount();
    }
    function amount() {
        var a = (parseFloat(f('qty').value) || 0) * (parseFloat(f('rate').value) || 0);
        f('amount').value = a.toFixed(2);
    }
    f('type').addEventListener('change', fillType);
    f('bill').addEventListener('change', function () { fillItems(); fillRate(); });
    f('item').addEventListener('change', fillRate);
    f('qty').addEventListener('input', amount);
    f('rate').addEventListener('input', amount);
    if (fromBill) { f('type').value = fromBill.side; if (window.Searchable) Searchable.refresh(f('type')); }
    fillType();
    if (fromBill) {
        fillRate();
        jQuery(modal).modal('show');
    }
    amount();
})();
</script>
@endpush
