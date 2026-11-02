@extends('layout.master')
@php
    $goods = $items->map(fn ($item) => [
        'id' => $item->id,
        'name' => $item->name,
        'sku' => $item->stockProduct?->sku,
        'category' => $item->account_category_id,
        'categoryName' => $item->category?->name,
        'price' => (float) $item->rate,
        'unit' => $item->unit ?: $item->stockProduct?->unit,
        'stock' => $item->stockProduct ? (float) $item->stockProduct->quantity : null,
    ])->values();
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('POS / Sales bill') }}</h1>
            <div class="lg-sub">{{ __('Pick goods, set the quantity and make the bill') }}</div>
        </div>
        <div class="lg-actions">
            @if ($last)
                <a href="{{ route('accounts.invoices.print', $last) }}" target="_blank" class="btn btn-outline-primary"><i class="fas fa-print"></i> {{ __('Print :number', ['number' => $last->number]) }}</a>
            @endif
            <button type="button" class="btn btn-outline-secondary" id="posClear">{{ __('Clear cart') }}</button>
        </div>
    </div>

    <form method="POST" action="{{ route('accounts.pos.store') }}" id="posForm">
        @csrf
        <div class="pos-layout">
            <div class="lg-card">
                <div class="lg-toolbar">
                    <input type="search" class="form-control" id="posSearch" aria-label="{{ __('Search goods') }}" style="max-width:300px">
                    {{-- Goods kept in stock by default; fees and services only when asked for. --}}
                    <label class="mb-0 small text-muted" id="posServicesBox"><input type="checkbox" id="posServices"> {{ __('Services & fees') }}</label>
                    <select class="form-control" id="posCategory" aria-label="{{ __('Category') }}">
                        <option value="">{{ __('All categories') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="pos-grid" id="posGrid"></div>
            </div>

            <div class="lg-card">
                <h3 class="lg-title">{{ __('Bill / cart') }}</h3>
                @if ($errors->any())
                    <div class="alert alert-danger py-2">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
                @endif
                <div class="mb-2">
                    <label class="form-label">{{ __('Customer') }}</label>
                    <select name="party_id" class="form-control" data-party-select="customer">
                        <option value="">{{ __('Cash customer') }}</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(old('party_id') == $customer->id)>{{ $customer->name }}{{ $customer->phone ? ' - '.$customer->phone : '' }}</option>
                        @endforeach
                    </select>
                    @can('customers:create')
                        <small><a href="#" data-party-modal="customer"><i class="fas fa-plus"></i> {{ __('Add customer') }}</a></small>
                    @endcan
                </div>
                <div id="posCart" class="my-2"></div>
                <div id="posInputs"></div>
                <div class="mb-2">
                    <label class="form-label">{{ __('Discount') }} ({{ $settings->currency }})</label>
                    <input type="number" step="0.01" min="0" name="discount" id="posDiscount" class="form-control" value="{{ old('discount', 0) }}">
                </div>
                <div class="mb-2">
                    <label class="form-label">{{ __('Payment') }}</label>
                    <select name="payment" id="posPayment" class="form-control">
                        <option value="cash">{{ __('Cash') }}</option>
                        <option value="online">{{ __('Bank / QR') }}</option>
                        <option value="credit">{{ __('Credit') }}</option>
                        <option value="partial">{{ __('Part payment') }}</option>
                    </select>
                </div>
                <div class="row d-none" id="posPartial">
                    <div class="col-6 mb-2">
                        <label class="form-label">{{ __('Paid now') }}</label>
                        <input type="number" step="0.01" min="0" name="paid_amount" class="form-control" value="{{ old('paid_amount') }}">
                    </div>
                    <div class="col-6 mb-2">
                        <label class="form-label">{{ __('Method') }}</label>
                        <select name="method" class="form-control">
                            <option value="cash">{{ __('Cash') }}</option>
                            <option value="online">{{ __('Bank / QR') }}</option>
                        </select>
                    </div>
                </div>
                <div class="lg-totalrow"><span>{{ __('Subtotal') }}</span><b id="posSubtotal">0.00</b></div>
                <div class="lg-totalrow"><span>{{ __('Discount') }}</span><b id="posDiscountView">0.00</b></div>
                @if ($settings->default_tax_percent > 0)
                    <div class="lg-totalrow"><span>{{ __('Tax / VAT') }} {{ $settings->default_tax_percent + 0 }}%</span><b id="posTax">0.00</b></div>
                @endif
                <div class="lg-totalrow big"><span>{{ __('To pay') }}</span><span>{{ $settings->currency }} <span id="posTotal">0.00</span></span></div>
                <button type="submit" class="btn btn-primary btn-block mt-3" id="posSubmit">{{ __('Post sale') }}</button>
            </div>
        </div>
    </form>

    <div class="lg-notice">{{ __('Posting a sale takes the goods out of stock and adds the bill to sales. Credit sales go to the customer\'s balance.') }}</div>
</div>

@can('customers:create')
    @include('accounts.partials.party-modal')
@endcan
@endsection

@push('scripts')
<script>
(function () {
    var goods = @json($goods);
    // The counter sells products; fees and services only when ticked.
    var hasStock = goods.some(function (g) { return g.stock !== null; });
    var taxPercent = {{ (float) $settings->default_tax_percent }};
    var text = {
        stock: @json(__('Stock')),
        none: @json(__('No goods found')),
        noProducts: @json(__('No products yet.')) + ' <a href="' + @json(\Illuminate\Support\Facades\Route::has('accounts.products.index') && \App\Models\Office::uses('inventory') ? route('accounts.products.index') : route('accounts.items.index', ['type' => 'income'])) + '">' + @json(__('Add products')) + '</a> ' + @json(__('or tick Services & fees.')),
        empty: @json(__('Picked goods show here')),
        noStock: @json(__('Out of stock')),
        tooMany: @json(__('Not more than the stock on hand')),
        pick: @json(__('Pick goods first'))
    };
    var cart = [];
    var grid = document.getElementById('posGrid');
    var box = document.getElementById('posCart');
    var inputs = document.getElementById('posInputs');

    function fmt(n) { return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function esc(s) { return jQuery('<div>').text(s == null ? '' : s).html(); }
    function find(id) { return goods.find(function (g) { return g.id === id; }); }

    function renderGoods() {
        var q = document.getElementById('posSearch').value.toLowerCase();
        var cat = document.getElementById('posCategory').value;
        var services = document.getElementById('posServices').checked;
        var list = goods.filter(function (g) {
            return (services || g.stock !== null) && (!q || g.name.toLowerCase().indexOf(q) > -1 || (g.sku || '').toLowerCase().indexOf(q) > -1)
                && (!cat || String(g.category) === cat);
        });
        grid.innerHTML = list.map(function (g) {
            var out = g.stock !== null && g.stock <= 0;
            return '<button type="button" class="pos-tile" data-add="' + g.id + '"' + (out ? ' disabled' : '') + '>'
                + '<small>' + esc((g.sku ? g.sku + ' · ' : '') + (g.categoryName || '')) + '</small>'
                + '<strong>' + esc(g.name) + '</strong>'
                + '<span>' + fmt(g.price) + (g.unit ? ' / ' + esc(g.unit) : '') + '</span>'
                + (g.stock !== null ? '<small>' + (out ? text.noStock : text.stock + ': ' + g.stock) + '</small>' : '')
                + '</button>';
        }).join('') || '<div class="pos-empty">' + (!hasStock && !services ? text.noProducts : text.none) + '</div>';
    }

    function add(id, by) {
        var g = find(id);
        var line = cart.find(function (c) { return c.id === id; });
        var qty = (line ? line.qty : 0) + by;
        if (g.stock !== null && qty > g.stock) { toastr.warning(text.tooMany); return; }
        if (line) { line.qty = qty; } else if (qty > 0) { cart.push({ id: id, qty: qty }); }
        cart = cart.filter(function (c) { return c.qty > 0; });
        renderCart();
    }

    function renderCart() {
        box.innerHTML = cart.length ? cart.map(function (c) {
            var g = find(c.id);
            return '<div class="pos-cartrow"><div><b>' + esc(g.name) + '</b><br><small class="text-muted">' + fmt(g.price) + ' × ' + c.qty + '</small></div>'
                + '<div class="pos-qty"><button type="button" data-step="' + c.id + '" data-by="-1">−</button>' + c.qty
                + '<button type="button" data-step="' + c.id + '" data-by="1">+</button></div><b>' + fmt(g.price * c.qty) + '</b></div>';
        }).join('') : '<div class="pos-empty">' + text.empty + '</div>';

        inputs.innerHTML = cart.map(function (c, i) {
            return '<input type="hidden" name="lines[' + i + '][item]" value="' + c.id + '"><input type="hidden" name="lines[' + i + '][qty]" value="' + c.qty + '">';
        }).join('');

        var sub = cart.reduce(function (s, c) { return s + find(c.id).price * c.qty; }, 0);
        var disc = Math.min(Math.max(0, parseFloat(document.getElementById('posDiscount').value) || 0), sub);
        var tax = Math.round((sub - disc) * taxPercent) / 100;
        document.getElementById('posSubtotal').textContent = fmt(sub);
        document.getElementById('posDiscountView').textContent = fmt(disc);
        if (document.getElementById('posTax')) document.getElementById('posTax').textContent = fmt(tax);
        document.getElementById('posTotal').textContent = fmt(sub - disc + tax);
    }

    grid.addEventListener('click', function (e) {
        var b = e.target.closest('[data-add]');
        if (b) add(parseInt(b.dataset.add, 10), 1);
    });
    box.addEventListener('click', function (e) {
        var b = e.target.closest('[data-step]');
        if (b) add(parseInt(b.dataset.step, 10), parseInt(b.dataset.by, 10));
    });
    document.getElementById('posSearch').addEventListener('input', renderGoods);
    document.getElementById('posCategory').addEventListener('change', renderGoods);
    document.getElementById('posServices').addEventListener('change', renderGoods);
    document.getElementById('posDiscount').addEventListener('input', renderCart);
    document.getElementById('posClear').addEventListener('click', function () {
        cart = [];
        document.getElementById('posDiscount').value = 0;
        renderCart();
    });
    var payment = document.getElementById('posPayment');
    payment.value = @json(old('payment', 'cash'));
    if (window.Searchable) jQuery(window).on('load', function () { Searchable.refresh(payment); });
    function syncPayment() { document.getElementById('posPartial').classList.toggle('d-none', payment.value !== 'partial'); }
    payment.addEventListener('change', syncPayment);
    syncPayment();
    document.getElementById('posForm').addEventListener('submit', function (e) {
        if (!cart.length) { e.preventDefault(); toastr.warning(text.pick); }
    });

    // A cart that came back with an error is put back.
    @json(collect(old('lines', []))->map(fn ($l) => ['id' => (int) ($l['item'] ?? 0), 'qty' => (float) ($l['qty'] ?? 0)])->values()).forEach(function (l) {
        if (find(l.id)) cart.push(l);
    });

    renderGoods();
    renderCart();
})();
</script>
@endpush
