@extends('layout.master')
{{--
    The POS counter, built to match the Nepal Connect reference design: same
    font (Noto Sans Devanagari), layout, Nepali / English labels and counter
    rules. Prices, stock and the bill itself are checked again on the server.
--}}
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=6" rel="stylesheet" />

<div class="ncpos" id="ncpos">
    <section class="pos-intro">
        <div>
            <h1 id="posTitle"></h1>
            <p id="posHint"></p>
            <div class="pos-intro-date"><span id="posToday"></span><button type="button" id="posCalendar"></button></div>
        </div>
        <div class="top-actions">
            <span class="mode-tag" id="modeTag"></span>
            <select id="language" aria-label="Language" data-no-search>
                <option value="ne">नेपाली</option>
                <option value="en">English</option>
            </select>
        </div>
    </section>

    {{-- Offline: no internet, or sales made offline still waiting to be sent. --}}
    <div class="pos-offline" id="posOffline" hidden role="status" aria-live="polite"></div>

    @if ($mode === 'counter')
        {{-- Photos set by the super admin on the client form; the maroon design when there are none. --}}
        <div class="pos-photo-banner{{ count($banners) ? '' : ' is-fallback' }}" id="posBanner">
            @if (count($banners))
                <div id="ncPosPhotoSlider" role="region">
                    @foreach ($banners as $i => $src)<img src="{{ $src }}" alt="" draggable="false">@endforeach
                </div>
                @if (count($banners) > 1)
                    <div id="ncPosPhotoDots">@foreach ($banners as $i => $src)<button type="button" data-photo="{{ $i }}" aria-current="{{ $i ? 'false' : 'true' }}"></button>@endforeach</div>
                @endif
            @else
                <div class="pos-banner-fallback"><strong id="bannerShop"></strong><span id="bannerText"></span></div>
            @endif
        </div>
    @endif

    <div class="workspace" id="counterWorkspace" @if ($mode === 'sales') hidden @endif>
        <div class="pos-mobile-segments">
            <button type="button" id="mobileProductsTop" aria-pressed="true"></button>
            <button type="button" id="mobileOrderTop" aria-pressed="false"></button>
        </div>
        <section class="catalogue" id="cataloguePanel">
            <div class="search-area">
                <div class="search-box">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg>
                    <input type="search" id="productSearch" autocomplete="off">
                </div>
                <span class="shortcut" id="scanHint"></span>
            </div>
            <nav class="categories" id="categories"></nav>
            <div class="grid-heading"><h2 id="itemsTitle"></h2><span id="productCount"></span></div>
            <div class="product-grid" id="productGrid"></div>
            <div class="pager" id="pager"></div>
        </section>

        <aside class="cart-panel" id="cartPanel">
            <div class="cart-header">
                <div><h2 id="cartTitle"></h2><p id="cartSubtitle"></p></div>
                <button type="button" class="icon-button" id="clearCart"></button>
            </div>
            <div class="customer-area">
                <label for="posCustomerSearch" id="customerLabel"></label>
                <div class="pos-customer-picker" id="customerPicker">
                    <input id="posCustomerSearch" type="search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="posCustomerChoices" aria-expanded="false">
                    <span class="pos-customer-chevron">⌄</span>
                    <div id="posCustomerChoices" class="pos-customer-list" role="listbox" hidden></div>
                </div>
            </div>
            <div class="cart-items" id="cartItems"></div>
            <div class="cart-controls">
                <div class="control-row">
                    <div><label for="discount" id="discountLabel"></label><input id="discount" type="number" min="0" step="0.01" value="0"></div>
                    <div><label for="tax" id="taxLabel"></label><select id="tax" data-no-search></select></div>
                </div>
            </div>
            <div class="summary">
                <div class="summary-row"><span id="subtotalLabel"></span><strong id="subtotal"></strong></div>
                <div class="summary-row"><span id="taxAmountLabel"></span><strong id="taxAmount"></strong></div>
                <div class="grand-total"><span id="totalLabel"></span><strong id="total"></strong></div>
            </div>
            <div class="payment">
                <div class="control-row">
                    <div><label id="methodLabel" for="method"></label><select id="method" data-no-search></select></div>
                    <div>
                        <label id="tenderLabel" for="tender"></label>
                        <input id="tender" type="number" min="0" step="0.01" placeholder="0.00">
                        <button type="button" id="fillTotal">पूरा रकम / Exact</button>
                    </div>
                </div>
                <div id="accountWrap" hidden><label for="account" id="accountLabel"></label><select id="account" data-no-search></select></div>
                <div id="referenceWrap" hidden style="margin-top:10px"><label for="reference" id="referenceLabel"></label><input id="reference" maxlength="100"></div>
                <div class="payment-result" id="paymentResult"></div>
            </div>
            <details class="nc-reference-fields" id="posRefs">
                <summary id="refsTitle"></summary>
                <div class="nc-ref-grid">
                    @if ($decisions !== null)
                        <div class="nc-ref-field">
                            <label for="refDecisionPicker" id="refDecisionLabel"></label>
                            <div class="nc-ref-row">
                                <button type="button" class="nc-ref-select" id="refDecisionPicker" aria-haspopup="dialog"></button>
                                <button type="button" class="nc-ref-view-button" id="refDecisionView"></button>
                            </div>
                        </div>
                    @endif
                    @if ($agreements !== null)
                        <div class="nc-ref-field">
                            <label for="refAgreementPicker" id="refAgreementLabel"></label>
                            <div class="nc-ref-row">
                                <button type="button" class="nc-ref-select" id="refAgreementPicker" aria-haspopup="dialog"></button>
                                <button type="button" class="nc-ref-view-button" id="refAgreementView"></button>
                            </div>
                        </div>
                    @endif
                    <div class="nc-ref-field">
                        <label for="refNote" id="refNoteLabel"></label>
                        <textarea id="refNote" maxlength="4000" rows="3"></textarea>
                    </div>
                    <p class="nc-ref-linked" id="refLinked"></p>
                    <p class="nc-ref-hint" id="refHint"></p>
                </div>
            </details>
            <div class="cart-actions">
                <button type="button" id="holdCart"></button>
                <button type="button" id="previewCart"></button>
                <button type="button" class="primary checkout" id="checkout"></button>
            </div>
            <div class="cart-foot" id="cartFoot"></div>
        </aside>
        <p id="notice" class="notice" hidden role="status"></p>
    </div>

    <div class="bottom-panels">
        @if ($mode === 'counter')
            {{-- As on the reference page: held orders and the sales records each open in place under the counter. --}}
            <button type="button" class="nc-archive-toggle" data-fold="heldPanel" aria-controls="heldPanel" aria-expanded="false"><span class="nc-fold-label"></span><span class="nc-fold-arrow" aria-hidden="true"></span></button>
            <section class="panel" id="heldPanel" hidden data-kind="holds"></section>
            <button type="button" class="nc-archive-toggle" data-fold="recentPanel" aria-controls="recentPanel" aria-expanded="false"><span class="nc-fold-label"></span><span class="nc-fold-arrow" aria-hidden="true"></span></button>
            <section class="panel" id="recentPanel" hidden data-kind="sales"></section>
        @else
            <a class="nc-archive-toggle" href="{{ route('accounts.pos.index') }}" id="counterLink"><span class="nc-fold-label"></span><span class="nc-fold-arrow" aria-hidden="true">←</span></a>
            <section class="panel" id="recentPanel" data-kind="sales"></section>
        @endif
        @if (count($related))
            <details class="panel pos-related" id="posRelated">
                <summary id="relatedTitle"></summary>
                <div class="pos-related-links">@foreach ($related as $link)<a href="{{ $link['href'] }}" data-ne="{{ $link['ne'] }}" data-en="{{ $link['en'] }}"></a>@endforeach</div>
            </details>
        @endif
    </div>

    <div class="mobile-cart" hidden>
        <div><small id="mobileCount"></small><strong id="mobileTotal"></strong></div>
        <button type="button" class="primary" id="goCart"></button>
    </div>
</div>

<dialog id="receiptDialog" class="ncpos-dlg">
    <div class="receipt" id="receipt"></div>
    <div class="dialog-actions">
        <button type="button" id="receiptClose"></button>
        <button type="button" class="primary" id="receiptPrint"></button>
    </div>
</dialog>
<dialog id="confirmDialog" class="ncpos-dlg">
    <h2 id="confirmTitle"></h2>
    <p id="confirmText"></p>
    <div class="dialog-actions">
        <button type="button" id="confirmCancel"></button>
        <button type="button" class="primary" id="confirmAccept"></button>
    </div>
</dialog>
<dialog id="posArchivePreview" class="ncpos-dlg"></dialog>
<dialog id="refPicker" class="ncpos-dlg nc-reference-picker">
    <h2 id="refPickerTitle"></h2>
    <input type="search" id="refPickerSearch" autocomplete="off">
    <p class="nc-ref-count" id="refPickerCount"></p>
    <div class="nc-ref-list" id="refPickerList"></div>
    <div class="nc-ref-picker-footer"><button type="button" id="refPickerClose"></button></div>
</dialog>
<dialog id="refView" class="ncpos-dlg nc-reference-view">
    <h3 id="refViewTitle"></h3>
    <p id="refViewText"></p>
    <div class="dialog-actions"><button type="button" id="refViewClose"></button></div>
</dialog>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    products: @json($products),
    customers: @json($customers),
    accounts: @json($accounts),
    taxes: @json($taxes),
    mode: @json($mode),
    // One language for the whole app: the one picked in the top bar (or here).
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    decisions: @json($decisions),
    agreements: @json($agreements),
    holds: @json($holds),
    sales: @json($sales),
    shop: @json($settings->business_name ?: config('app.name')),
    routes: {
        store: @json(route('accounts.pos.store')),
        hold: @json(route('accounts.pos.holds.store')),
        release: @json(url('accounts/pos/holds')),
        login: @json(route('login')),
    },
    csrf: @json(csrf_token()),
    office: @json($office),
    user: @json($user),
};

const NCSearch = window.NCSearch;

const $ = id => document.getElementById(id);
let lang = DATA.lang, cart = [], category = '', page = 0, busy = false, confirmResolve = null, noticeTimer = null, lastBill = null;
let section = 'counter', mobilePane = 'products';
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    round = n => Math.round((n + Number.EPSILON) * 100) / 100,
    qround = n => Math.round(n * 1000) / 1000,
    key = v => String(v || '').normalize('NFC').toLowerCase().trim();

// Dialogs sit straight under <body> so the receipt prints on its own.
for (const id of ['receiptDialog', 'confirmDialog', 'posArchivePreview', 'refPicker', 'refView']) document.body.append($(id));

function products() { return DATA.products; }
function customers() { return DATA.customers; }
function holds() { return DATA.holds; }
function sales() { return [...queue().map(e => ({...e.bill, error: e.error})), ...DATA.sales]; }
function taxes() { return DATA.taxes; }
function find(id) { return products().find(p => String(p.id) === String(id)); }
function customer(id) { return customers().find(c => String(c.id) === String(id)); }
function available(p) { return p.stock === null ? Infinity : Math.max(0, Number(p.stock || 0)); }
function categoryName(id) { return products().find(p => String(p.category) === String(id))?.categoryName || t('अन्य', 'Other'); }
function today() { return new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date()); }
function methodLabel(m) { return ({cash: t('नगद', 'Cash'), bank: t('बैंक', 'Bank'), wallet: t('वालेट', 'Wallet'), online: t('वालेट', 'Wallet'), cheque: t('चेक', 'Cheque'), credit: t('उधारो', 'Credit'), other: t('अन्य', 'Other')})[m] || m || '—'; }

function notify(s, bad = false) {
    clearTimeout(noticeTimer);
    const n = $('notice');
    n.hidden = false; n.className = 'notice' + (bad ? ' bad' : ''); n.textContent = (bad ? '! ' : '✓ ') + s;
    n.setAttribute('role', bad ? 'alert' : 'status');
    noticeTimer = setTimeout(() => n.hidden = true, bad ? 8000 : 6000);
}

/* The sign-in's current token, from its cookie: a page opened from the offline copy may carry an old one. */
function tokenHeaders() {
    const cookie = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='));
    return cookie ? {'X-XSRF-TOKEN': decodeURIComponent(cookie.slice(11))} : {'X-CSRF-TOKEN': DATA.csrf};
}

async function send(url, method, body) {
    let res;
    try {
        res = await fetch(url, {method, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...tokenHeaders()}, body: body ? JSON.stringify(body) : undefined});
        unreachable = false;
    } catch (e) {
        unreachable = true;
        throw Object.assign(Error(t('इन्टरनेट छैन। इन्टरनेट आएपछि फेरि प्रयास गर्नुहोस्।', 'No internet connection. Try again when it is back.')), {network: true});
    }
    // Signed out (or the office closed): the answer is the login page, not the sale.
    if (res.status === 401 || res.status === 419 || res.redirected || !(res.headers.get('content-type') || '').includes('json')) {
        throw Object.assign(Error(t('लगइन सकिएको छ। फेरि लगइन गर्नुहोस्; अफलाइन बिक्री यही उपकरणमा सुरक्षित छन्।', 'You are signed out. Sign in again; offline sales stay saved on this device.')), {auth: true});
    }
    if (res.status >= 500) throw Object.assign(Error(t('सर्भरमा समस्या आयो। केही बेरपछि फेरि पठाइन्छ।', 'The server had a problem. It will be sent again shortly.')), {network: true});
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        throw Error(first || json.message || t('सुरक्षित गर्न सकिएन।', 'Could not save.'));
    }
    return json;
}

function rank(p, q) { return NCSearch.rank([p.name, p.code, p.barcode, p.categoryName], q); }
function matched() {
    const q = key($('productSearch').value);
    return products().filter(p => !category || String(p.category) === category)
        .map(p => ({p, rank: rank(p, q)})).filter(x => Number.isFinite(x.rank))
        .sort((a, b) => a.rank - b.rank || String(a.p.name).localeCompare(String(b.p.name))).map(x => x.p);
}

function totals() {
    const subtotal = round(cart.reduce((n, l) => n + round(l.qty * l.rate), 0)),
        discount = Number($('discount').value || 0),
        tax = taxes().find(x => String(x.id) === $('tax').value),
        taxAmount = round(Math.max(0, subtotal - discount) * Number(tax?.rate || 0) / 100),
        total = round(Math.max(0, subtotal - discount) + taxAmount),
        tender = Number($('tender').value || 0),
        method = $('method').value,
        posted = method === 'cheque' ? 0 : Math.min(total, Math.max(0, tender)),
        pending = method === 'cheque' ? Math.min(total, Math.max(0, tender)) : 0;
    return {subtotal, discount, tax: taxAmount, taxConfig: tax || null, total, tender, received: round(posted), pending: round(pending),
        change: method === 'cash' ? Math.max(0, round(tender - total)) : 0, balance: round(total - posted)};
}

function add(id) {
    try {
        const p = find(id);
        if (!p) throw Error(t('यो सामान बिक्रीमा उपलब्ध छैन।', 'Product is unavailable.'));
        if (available(p) <= 0) throw Error(t('यो सामानको बिक्रीयोग्य स्टक सकिएको छ: ', 'This product is out of saleable stock: ') + p.name);
        const price = Number(p.price || 0);
        if (!(price > 0)) throw Error(t('पहिले प्रोडक्टमा बिक्रीदर तोक्नुहोस्: ', 'Set the selling price in Products first: ') + p.name);
        if (p.cost !== null && price < Number(p.cost || 0)) throw Error(t('लागतभन्दा कम दरमा बिक्री गर्न आधिकारिक व्यक्तिको स्वीकृति चाहिन्छ।', 'Below-cost sales need owner approval.'));
        const old = cart.find(l => l.id === p.id), quantity = old ? qround(old.qty + 1) : 1;
        if (quantity > available(p)) throw Error(t('बिक्रीयोग्य स्टक पर्याप्त छैन।', 'Insufficient saleable stock.'));
        if (old) old.qty = quantity; else cart.push({id: p.id, code: p.code, name: p.name, unit: p.unit, qty: 1, rate: price});
        paintCart(); paintProducts();
    } catch (e) { notify(e.message, true); }
}

function changeQty(id, n) {
    try {
        const p = find(id), l = cart.find(l => String(l.id) === String(id));
        if (!l || !p) return;
        if (!Number.isFinite(n) || n <= 0 || Math.abs(n * 1000 - Math.round(n * 1000)) > .000001) throw Error(t('परिमाण शून्यभन्दा बढी, तीन दशमलवसम्म राख्नुहोस्।', 'Enter a positive quantity, at most three decimals.'));
        if (n > available(p)) throw Error(t('उपलब्ध स्टकभन्दा बढी छ।', 'Quantity exceeds stock.'));
        l.qty = qround(n); paintCart();
    } catch (e) { notify(e.message, true); paintCart(); }
}

function paintProducts() {
    const rows = matched(), size = 12, max = Math.max(0, Math.ceil(rows.length / size) - 1);
    page = Math.min(page, max);
    $('productCount').textContent = rows.length + ' ' + t('सामान', 'products');
    $('productGrid').innerHTML = rows.length ? rows.slice(page * size, (page + 1) * size).map(p => {
        const stock = available(p), price = Number(p.price || 0), disabled = stock <= 0 || price <= 0;
        return '<button type="button" class="product" data-add="' + esc(p.id) + '" aria-disabled="' + String(disabled) + '"><div class="product-top"><span class="product-icon">' + esc(Array.from(p.name || 'P')[0]) + '</span><span class="stock-pill ' + (disabled ? 'empty' : '') + '">'
            + (price <= 0 ? t('दर छैन', 'No price') : stock === Infinity ? t('उपलब्ध', 'Available') : stock <= 0 ? t('स्टक सकियो', 'Out of stock') : stock + ' ' + esc(p.unit || ''))
            + '</span></div><h3>' + esc(p.name) + '</h3><span class="product-code">' + esc(p.code) + '</span><div class="product-bottom"><span class="product-price">' + (price > 0 ? 'रु. ' + money(price) : '—') + (p.unit ? ' <small>/ ' + esc(p.unit) + '</small>' : '') + '</span><span class="plus">＋</span></div></button>';
    }).join('') : '<div class="empty-state"><div><span style="font-size:35px;color:#bc8498">▦</span><strong>' + t('सामान भेटिएन', 'No products found') + '</strong><p>' + t('खोजी बदल्नुहोस् वा प्रोडक्टमा सामान र बिक्रीदर दर्ता गर्नुहोस्। ', 'Change the search or register products and prices.') + '</p></div></div>';
    $('pager').replaceChildren();
    if (rows.length > size) for (const [delta, n, e] of [[-1, 'अघिल्लो', 'Previous'], [1, 'अर्को', 'Next']]) {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = t(n, e); b.disabled = delta < 0 ? page === 0 : page === max;
        b.onclick = () => { page += delta; paintProducts(); };
        $('pager').append(b);
    }
}

function paintCart() {
    const v = totals();
    $('cartItems').innerHTML = cart.length ? cart.map(l => '<article class="cart-item"><div class="cart-item-head"><div><strong>' + esc(l.name) + '</strong><small>' + esc(l.code) + ' · रु. ' + money(l.rate) + (l.unit ? ' / ' + esc(l.unit) : '') + '</small></div><button type="button" class="remove-item" data-remove="' + esc(l.id) + '" aria-label="Remove">×</button></div><div class="cart-item-bottom"><div class="quantity"><button type="button" data-minus="' + esc(l.id) + '">−</button><input type="number" data-qty="' + esc(l.id) + '" min="0.001" step="0.001" value="' + l.qty + '" aria-label="' + esc(l.name) + ' quantity"><button type="button" data-plus="' + esc(l.id) + '">＋</button></div><span class="line-amount">' + money(round(l.qty * l.rate)) + '</span></div></article>').join('')
        : '<div class="cart-empty">' + t('कार्ट खाली छ।<br>बायाँबाट सामान छान्नुहोस्।', 'Your cart is empty.<br>Select a product to begin.') + '</div>';
    $('cartSubtitle').textContent = cart.length + ' ' + t('प्रकारका सामान', 'product lines');
    $('subtotal').textContent = money(v.subtotal);
    $('taxAmount').textContent = money(v.tax);
    $('total').textContent = 'रु. ' + money(v.total);
    $('mobileTotal').textContent = 'रु. ' + money(v.total);
    $('mobileCount').textContent = cart.length + ' ' + t('सामान कार्टमा', 'items in cart');
    $('paymentResult').className = 'payment-result' + (v.balance > 0 ? ' due' : '');
    $('paymentResult').textContent = v.change > 0 ? t('फिर्ता दिनुपर्ने: रु. ', 'Change: Rs. ') + money(v.change)
        : v.pending > 0 ? t('चेक साटिन बाँकी: रु. ', 'Cheque pending: Rs. ') + money(v.pending)
        : v.balance > 0 ? t('लिन बाँकी: रु. ', 'Receivable: Rs. ') + money(v.balance) : t('पूरा रकम प्राप्त', 'Paid in full');
    $('checkout').disabled = !cart.length || busy;
    $('previewCart').disabled = !cart.length;
    $('holdCart').disabled = !cart.length;
    syncCustomer();
    layout();
}

function syncAccounts() {
    const method = $('method').value, need = ['bank', 'wallet', 'cheque'].includes(method);
    $('accountWrap').hidden = !need; $('referenceWrap').hidden = !need;
    const old = $('account').value, list = DATA.accounts.filter(a => a.kind === (method === 'wallet' ? 'wallet' : 'bank'));
    $('account').replaceChildren(new Option(t('खाता छान्नुहोस्', 'Select account'), ''));
    for (const a of list) $('account').add(new Option(a.name, String(a.id)));
    $('account').value = list.some(a => String(a.id) === old) ? old : '';
    paintCart();
}

function render() {
    try {
        document.documentElement.lang = lang === 'en' ? 'en' : 'ne';
        $('language').value = lang;
        $('modeTag').textContent = t('बिक्री काउन्टर', 'Sales counter');
        paintIntro();
        $('productSearch').placeholder = t('सामान खोज्नुहोस् वा बारकोड स्क्यान गर्नुहोस्', 'Search products or scan a barcode');
        $('scanHint').textContent = t('बारकोड + Enter', 'Barcode + Enter');
        paintBanner();
        $('itemsTitle').textContent = t('सामान छान्नुहोस्', 'Choose products');
        const cats = [...new Set(products().map(p => String(p.category ?? '')).filter(Boolean))];
        $('categories').innerHTML = [['', t('सबै सामान', 'All products')], ...cats.map(c => [c, categoryName(c)])].map(([v, n]) => '<button type="button" data-category="' + esc(v) + '" aria-pressed="' + (category === v) + '">' + esc(n) + '</button>').join('');
        $('cartTitle').textContent = t('बिक्री कार्ट', 'Current order');
        $('clearCart').textContent = t('खाली', 'Clear');
        $('customerLabel').textContent = t('ग्राहक — नगदमा नाम ऐच्छिक', 'Customer — optional for paid cash sales');
        $('discountLabel').textContent = t('छुट रकम', 'Discount amount');
        $('taxLabel').textContent = t('स्वीकृत कर सेटिङ', 'Approved tax setting');
        const tax = $('tax').value;
        $('tax').replaceChildren(new Option(t('कर छैन', 'No tax'), ''));
        for (const tx of taxes()) $('tax').add(new Option(tx.name + ' ' + tx.rate + '%', String(tx.id)));
        $('tax').value = tax;
        $('subtotalLabel').textContent = t('उपजम्मा', 'Subtotal');
        $('taxAmountLabel').textContent = t('कर', 'Tax');
        $('totalLabel').textContent = t('कुल रकम', 'Total amount');
        $('methodLabel').textContent = t('भुक्तानी माध्यम', 'Payment method');
        const method = $('method').value;
        $('method').innerHTML = [['', t('छान्नुहोस्', 'Select')], ['cash', t('नगद', 'Cash')], ['bank', t('बैंक', 'Bank')], ['wallet', t('वालेट', 'Wallet')], ['cheque', t('चेक', 'Cheque')]].map(([v, n]) => '<option value="' + v + '">' + n + '</option>').join('');
        $('method').value = method;
        $('tenderLabel').textContent = t('अहिले प्राप्त रकम', 'Tendered / received');
        $('accountLabel').textContent = t('रकम प्राप्त हुने आफ्नो खाता', 'Your receiving account');
        $('referenceLabel').textContent = t('सन्दर्भ / चेक नम्बर', 'Reference / cheque no.');
        paintReferences();
        $('holdCart').textContent = t('मस्यौदा', 'Hold order');
        $('previewCart').textContent = t('प्रिभ्यु', 'Preview');
        $('checkout').textContent = t('बिक्री जारी गर्नुहोस् →', 'Complete sale →');
        $('cartFoot').textContent = t('प्रिभ्यु/मस्यौदाले स्टक र रकम बदल्दैन।', 'Preview and held orders do not change stock or money.');
        $('goCart').textContent = t('कार्ट हेर्नुहोस्', 'View cart');
        paintProducts(); syncAccounts(); paintRecent();
    } catch (e) { notify(e.message, true); }
}

/* Photo banner: dots follow the slide; with no photos the maroon design names the shop. */
function paintBanner() {
    if ($('bannerShop')) { $('bannerShop').textContent = DATA.shop; $('bannerText').textContent = t('बिक्री काउन्टर · सामान छान्नुहोस्, भुक्तानी लिनुहोस्', 'Sales counter · choose products, take payment'); }
    const slider = $('ncPosPhotoSlider');
    if (slider) {
        slider.setAttribute('aria-label', t('फोटो', 'Photos'));
        [...slider.querySelectorAll('img')].forEach((img, i) => img.alt = DATA.shop + ' — ' + t('फोटो ', 'Photo ') + (i + 1));
        for (const b of document.querySelectorAll('#ncPosPhotoDots button')) b.setAttribute('aria-label', t('फोटो ', 'Photo ') + (Number(b.dataset.photo) + 1));
    }
}
if ($('ncPosPhotoSlider')) {
    const slider = $('ncPosPhotoSlider'), dots = $('ncPosPhotoDots');
    if (dots) {
        dots.onclick = e => { const b = e.target.closest('[data-photo]'); if (b) slider.scrollTo({left: Number(b.dataset.photo) * slider.clientWidth, behavior: 'smooth'}); };
        slider.addEventListener('scroll', () => { const i = Math.round(slider.scrollLeft / Math.max(1, slider.clientWidth)); [...dots.children].forEach((b, n) => b.setAttribute('aria-current', String(n === i))); }, {passive: true});
    }
}

/* Title, hint and today's date, AD or BS. */
let showBS = false;
function paintIntro() {
    const en = lang === 'en', now = new Date(), ad = today(),
        parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(now),
        get = k => parts.find(x => x.type === k)?.value || '',
        convert = x => en ? String(x) : String(x).replace(/[0-9]/g, n => '०१२३४५६७८९'[n]),
        monthsNe = ['बैशाख','जेठ','असार','साउन','भदौ','असोज','कार्तिक','मंसिर','पुस','माघ','फागुन','चैत'],
        monthsEn = ['Baisakh','Jestha','Ashadh','Shrawan','Bhadra','Ashwin','Kartik','Mangsir','Poush','Magh','Falgun','Chaitra'];
    let bd = '';
    if (showBS && window.NepaliFunctions) { try { bd = NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD'); } catch (e) { bd = ''; } }
    $('posTitle').textContent = DATA.mode === 'sales' ? t('POS बिक्री अभिलेख', 'POS sales records') : t('पीओएस', 'POS');
    $('posHint').textContent = DATA.mode === 'sales'
        ? t('काउन्टरबाट जारी भएका बिल: खोज्नुहोस्, फिल्टर गर्नुहोस्, CSV निकाल्नुहोस् वा बिल हेर्नुहोस्।', 'Bills issued at the counter: search, filter, export CSV or view a receipt.')
        : t('सामान छान्नुहोस्, भुक्तानी लिनुहोस् र बिल निकाल्नुहोस्।', 'Choose products, take payment and issue a receipt.');
    $('posToday').textContent = (en ? 'Today · ' : 'आज · ') + (bd ? (() => { const [y, mo, da] = bd.split('-').map(Number); return convert(y) + ' – ' + (en ? monthsEn : monthsNe)[mo - 1] + ' – ' + convert(da); })() : get('year') + ' – ' + get('month') + ' – ' + get('day')) + ' – ' + get('weekday');
    $('posCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('posCalendar').setAttribute('aria-label', en ? 'Switch AD / BS date' : 'मिति ई.सं. / वि.सं. बदल्नुहोस्');
}
$('posCalendar').onclick = () => { showBS = !showBS; paintIntro(); };

function validateSale() {
    const v = totals();
    if (!cart.length) throw Error(t('कार्टमा सामान थप्नुहोस्।', 'Add a product first.'));
    if (!Number.isFinite(v.discount) || v.discount < 0 || (v.discount > 0 && v.discount >= v.subtotal)) throw Error(t('छुट उपजम्माभन्दा कम र शून्य वा बढी राख्नुहोस्।', 'Discount must be nonnegative and less than subtotal.'));
    if (!Number.isFinite(v.tender) || v.tender < 0 || Math.abs(v.tender * 100 - Math.round(v.tender * 100)) > .000001) throw Error(t('सही प्राप्त रकम राख्नुहोस्।', 'Enter a valid received amount.'));
    const method = $('method').value;
    if (v.tender > 0 && !method) throw Error(t('भुक्तानी माध्यम छान्नुहोस्।', 'Select a payment method.'));
    if (method && method !== 'cash' && v.tender > v.total) throw Error(t('नगदबाहेक प्राप्त रकम कुलभन्दा बढी हुन मिल्दैन।', 'Noncash payment cannot exceed the total.'));
    if ((v.balance > 0 || (method === 'cheque' && v.tender > 0)) && !selectedCustomer) throw Error(t('बाँकी वा चेकको हिसाब राख्न ग्राहक छान्नुहोस्।', 'Select a customer for credit or cheque tracking.'));
    if (v.tender > 0 && ['bank', 'wallet', 'cheque'].includes(method) && !DATA.accounts.some(a => String(a.id) === $('account').value && a.kind === (method === 'wallet' ? 'wallet' : 'bank'))) throw Error(t('वास्तविक प्राप्ति खाता छान्नुहोस्।', 'Select the receiving account.'));
    if (v.tender > 0 && method === 'cheque' && !$('reference').value.trim()) throw Error(t('चेक नम्बर राख्नुहोस्।', 'Enter the cheque number.'));
    let cost = 0;
    for (const line of cart) {
        const p = find(line.id);
        if (!p) throw Error(t('सामानको दर/स्टक बदलिएको छ। कार्ट खाली गरी फेरि छान्नुहोस्।', 'Product price/stock changed. Clear the cart and reselect.'));
        if (!(line.qty > 0) || !Number.isFinite(line.qty) || Math.abs(line.qty * 1000 - Math.round(line.qty * 1000)) > .000001 || line.qty > available(p)) throw Error(t('परिमाण वा उपलब्ध स्टक मिलेन: ', 'Invalid quantity or insufficient stock: ') + line.name);
        cost += line.qty * Number(p.cost || 0);
    }
    if (v.subtotal - v.discount < round(cost)) throw Error(t('छुटपछि लागतभन्दा कम बिक्री हुन्छ। आधिकारिक व्यक्तिको स्वीकृति चाहिन्छ।', 'Discount puts the sale below cost; owner approval is required.'));
    return v;
}

function showReceipt(bill, saved = false) {
    lastBill = saved ? bill : null;
    const rows = [[t('उपजम्मा', 'Subtotal'), bill.subtotal], [t('छुट', 'Discount'), bill.discount], [t('कर', 'Tax'), bill.tax]];
    $('receipt').innerHTML = '<h2>' + esc(DATA.shop) + '</h2><div class="center">' + t('बिक्री बिल', 'Sales receipt') + '</div>'
        + '<div class="receipt-meta"><div>' + t('बिल नं.: ', 'Bill no.: ') + esc(bill.number || t('प्रिभ्यु', 'Preview')) + '</div><div>' + t('मिति: ', 'Date: ') + esc(bill.date || today()) + '</div><div>' + t('ग्राहक: ', 'Customer: ') + esc(bill.customer || t('साधारण ग्राहक', 'Walk-in')) + '</div></div>'
        + '<table><thead><tr><th>' + t('सामान', 'Item') + '</th><th>' + t('मात्रा', 'Qty') + '</th><th>' + t('दर', 'Rate') + '</th><th>' + t('रकम', 'Amount') + '</th></tr></thead><tbody>'
        + bill.items.map(i => '<tr><td>' + esc(i.name) + (i.batch || i.expiry ? '<br><small>' + esc([i.batch, i.expiry ? t('म्याद ', 'Exp. ') + i.expiry : ''].filter(Boolean).join(' · ')) + '</small>' : '') + '</td><td>' + i.qty + ' ' + esc(i.unit || '') + '</td><td>' + money(i.rate) + '</td><td>' + money(i.amount ?? i.qty * i.rate) + '</td></tr>').join('') + '</tbody></table>'
        + rows.map(([label, value]) => '<div class="receipt-total"><span>' + label + '</span><span>' + money(value) + '</span></div>').join('')
        + '<div class="receipt-total bold"><span>' + t('कुल', 'Total') + '</span><span>रु. ' + money(bill.total) + '</span></div>'
        + '<div class="receipt-total"><span>' + t('प्राप्त रकम', 'Received') + ' (' + esc(methodLabel(bill.method)) + (bill.account ? ' · ' + esc(bill.account) : '') + ')</span><span>' + money(bill.received) + '</span></div>'
        + (bill.change > 0 ? '<div class="receipt-total"><span>' + t('नगद फिर्ता', 'Change') + '</span><span>' + money(bill.change) + '</span></div>' : '')
        + (bill.due > 0 ? '<div class="receipt-total"><span>' + t('लिन बाँकी', 'Receivable') + '</span><span>' + money(bill.due) + '</span></div>' : '')
        + (bill.taxName ? '<div class="receipt-total"><span>' + t('कर सेटिङ', 'Tax setting') + '</span><span>' + esc(bill.taxName) + '</span></div>' : '')
        + (bill.cheque > 0 ? '<p>' + t('चेक साटिन बाँकी छ; प्राप्त रकममा जोडिएको छैन।', 'Cheque awaiting clearance; not counted as received.') + (bill.reference ? ' (' + esc(bill.reference) + ')' : '') + '</p>' : '')
        + [[t('बैठक / निर्णय', 'Meeting / decision'), bill.decision], [t('सम्झौता', 'Agreement'), bill.agreement], [t('सन्दर्भ नोट', 'Reference note'), bill.referenceNote]]
            .filter(([, v]) => v).map(([label, v]) => '<p class="receipt-ref">' + label + ': ' + esc(v) + '</p>').join('')
        + '<div class="center" style="margin-top:18px">' + t('धन्यवाद। फेरि आउनुहोला।', 'Thank you. Please visit again.') + '</div>'
        + '<p id="receiptNote" class="center">' + (bill.pending ? t('अफलाइन बिक्री — इन्टरनेट आएपछि आफैं पठाइन्छ र बिल नम्बर दिइन्छ।', 'Offline sale — sent automatically when the internet is back, then given its bill number.') : saved ? t('जारी बिल · संशोधनका लागि बिक्री व्यवस्थापन प्रयोग गर्नुहोस्।', 'Issued receipt · use Sales management for correction requests.') : t('प्रिभ्यु मात्र — बिक्री जारी भएको छैन।', 'Preview only — sale not issued.')) + '</p>';
    $('receiptClose').textContent = t('बन्द', 'Close');
    $('receiptPrint').textContent = t('प्रिन्ट / PDF', 'Print / PDF');
    $('receiptPrint').disabled = !saved;
    $('receiptDialog').showModal();
}

function preview() {
    try {
        const v = totals();
        if (!cart.length) return;
        showReceipt({date: today(), customer: selectedCustomer?.name, taxName: v.taxConfig ? v.taxConfig.name + ' ' + v.taxConfig.rate + '%' : '', items: cart.map(l => ({...l, amount: round(l.qty * l.rate)})), ...v,
            method: $('method').value || 'credit', account: $('account').value ? $('account').selectedOptions[0]?.textContent : '', received: v.received, change: v.change, due: v.balance, cheque: v.pending, reference: $('reference').value.trim(),
            decision: refRecord('decision', refDecision) ? decisionLabel(refRecord('decision', refDecision)) : '', agreement: refRecord('agreement', refAgreement) ? decisionLabel(refRecord('agreement', refAgreement)) : '', referenceNote: $('refNote').value.trim()}, false);
    } catch (e) { notify(e.message, true); }
}

function ask(title, message, accept) {
    $('confirmTitle').textContent = title; $('confirmText').textContent = message;
    $('confirmCancel').textContent = t('रद्द', 'Cancel'); $('confirmAccept').textContent = accept || t('पुष्टि', 'Confirm');
    $('confirmDialog').showModal();
    return new Promise(resolve => confirmResolve = resolve);
}
function finish(v) { $('confirmDialog').close(); confirmResolve?.(v); confirmResolve = null; }
$('confirmCancel').onclick = () => finish(false);
$('confirmAccept').onclick = () => finish(true);
$('confirmDialog').oncancel = e => { e.preventDefault(); finish(false); };

function resetCart() {
    cart = [];
    // The tax setting stays as picked for the next sale.
    $('discount').value = '0'; $('tender').value = ''; $('method').value = ''; $('reference').value = '';
    setReferences({});
    chooseCustomer('');
    syncAccounts(); paintCart(); paintProducts();
}

async function checkout() {
    if (busy) return;
    busy = true; paintCart();
    try {
        const v = validateSale();
        if (!await ask(t('बिक्री जारी गर्ने?', 'Complete sale?'), t('कुल: रु. ', 'Total: Rs. ') + money(v.total) + ' · ' + t('प्राप्त: ', 'Received: ') + money(v.received) + (v.pending ? ' · ' + t('साटिन बाँकी चेक: ', 'Pending cheque: ') + money(v.pending) : '') + ' · ' + t('बाँकी: ', 'Due: ') + money(v.balance), t('जारी गर्नुहोस्', 'Complete sale'))) return;
        const payload = {
            // The counter's own id for this sale: sent twice (a lost reply, or from the offline queue) it is still booked once.
            client_ref: newRef(),
            party_id: selectedCustomer?.id || null,
            lines: cart.map(l => ({item: l.id, qty: l.qty, rate: l.rate})),
            discount: v.discount, tax_rate_id: v.taxConfig ? v.taxConfig.id : null,
            method: v.tender > 0 ? $('method').value : null, tendered: v.tender,
            account_id: v.tender > 0 && $('account').value ? Number($('account').value) : null,
            reference: $('reference').value.trim(),
            minute_id: refDecision || null, agreement_id: refAgreement || null, reference_note: $('refNote').value.trim(),
        };
        if (!navigator.onLine) return keepOffline(payload, v);
        let res;
        try { res = await send(DATA.routes.store, 'POST', payload); }
        catch (e) { if (e.network) return keepOffline(payload, v); throw e; }
        freshProducts(res.products || []);
        if (!DATA.sales.some(b => b.id === res.bill.id)) DATA.sales.unshift(res.bill);
        resetCart(); render();
        showReceipt(res.bill, true);
        notify(t('बिक्री जारी भयो। बिल र स्टक सुरक्षित भयो।', 'Sale issued. Invoice and stock saved.') + ' ' + res.bill.number);
    } catch (e) { notify(e.message, true); }
    finally { busy = false; paintCart(); }
}

/* Link a decision and/or an agreement and describe the reference — all optional, as on every form of the reference design. */
let refDecision = '', refAgreement = '', refKind = 'decision';
const REF = {
    decision: {list: () => DATA.decisions || [], picker: 'refDecisionPicker', view: 'refDecisionView', label: 'refDecisionLabel',
        find: ['बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision'], choose: ['बैठक / निर्णय छान्नुहोस्', 'Choose a meeting / decision']},
    agreement: {list: () => DATA.agreements || [], picker: 'refAgreementPicker', view: 'refAgreementView', label: 'refAgreementLabel',
        find: ['सम्झौता खोज्नुहोस्', 'Find an agreement'], choose: ['सम्झौता छान्नुहोस्', 'Choose an agreement']},
};
function refValue(kind) { return kind === 'agreement' ? refAgreement : refDecision; }
function refRecord(kind, id) { return id ? REF[kind].list().find(d => String(d.id) === String(id)) : null; }
function decision(id) { return refRecord('decision', id); }
function decisionLabel(d) { return [...new Set([d.date, d.title, d.number].filter(Boolean))].join(' · '); }
function setReferences(r) {
    refDecision = r.minute_id ? String(r.minute_id) : '';
    refAgreement = r.agreement_id ? String(r.agreement_id) : '';
    $('refNote').value = r.note || '';
    // A restored link opens the section so it is seen.
    $('posRefs').open = !!(refDecision || refAgreement || r.note);
    paintReferences();
}
function paintReferences() {
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    $('refNoteLabel').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Description of this reference — optional');
    $('refNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।', 'Example: Materials purchased under clause 3 of agreement no. 12.');
    $('refHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may add a description alone or leave everything blank.');
    const linked = [];
    for (const kind of ['decision', 'agreement']) {
        const c = REF[kind], d = refRecord(kind, refValue(kind));
        if (d) linked.push(decisionLabel(d));
        if (!$(c.picker)) continue;
        $(c.label).textContent = t(...c.find);
        $(c.picker).textContent = d ? decisionLabel(d) : t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
        $(c.view).textContent = t('हेर्नुहोस्', 'View');
        $(c.view).disabled = !d;
    }
    $('refLinked').textContent = linked.length ? t('जोडिएको सन्दर्भ: ', 'Linked reference: ') + linked.join(' / ') : '';
}
function paintPicker() {
    const q = $('refPickerSearch').value, rows = [{id: '', label: t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave blank —')}, ...REF[refKind].list()
        .map(d => ({id: String(d.id), label: decisionLabel(d), small: [d.bs, d.number, d.party].filter(Boolean).join(' · '), score: NCSearch.rank([d.title, d.number, d.date, d.bs, d.summary, d.party], q)}))
        .filter(d => Number.isFinite(d.score)).sort((a, b) => a.score - b.score)];
    $('refPickerCount').textContent = t('भेटिएका: ', 'Found: ') + (rows.length - 1);
    $('refPickerList').innerHTML = rows.map(r => '<button type="button" data-ref="' + esc(r.id) + '">' + esc(r.label) + (r.small ? '<small>' + esc(r.small) + '</small>' : '') + '</button>').join('');
}
for (const kind of ['decision', 'agreement']) {
    const c = REF[kind];
    if (!$(c.picker)) continue;
    $(c.picker).onclick = () => {
        refKind = kind;
        $('refPickerTitle').textContent = t(...c.choose);
        $('refPickerSearch').placeholder = t('नाम, नम्बर वा मितिबाट खोज्नुहोस्…', 'Search by name, number or date…');
        $('refPickerClose').textContent = t('बन्द गर्नुहोस्', 'Close');
        $('refPickerSearch').value = ''; paintPicker(); $('refPicker').showModal(); $('refPickerSearch').focus();
    };
    $(c.view).onclick = () => {
        const d = refRecord(kind, refValue(kind)); if (!d) return;
        $('refViewTitle').textContent = decisionLabel(d);
        $('refViewText').textContent = [d.bs ? t('मिति (वि.सं.): ', 'Date (BS): ') + d.bs : '', d.party ? t('व्यक्ति / संस्था: ', 'Person / organization: ') + d.party : '', d.summary || ''].filter(Boolean).join('\n\n');
        $('refViewClose').textContent = t('बन्द गर्नुहोस्', 'Close');
        $('refView').showModal();
    };
}
$('refPickerSearch').oninput = paintPicker;
$('refPickerList').onclick = e => {
    const b = e.target.closest('[data-ref]'); if (!b) return;
    if (refKind === 'agreement') refAgreement = b.dataset.ref; else refDecision = b.dataset.ref;
    $('refPicker').close(); paintReferences();
};
$('refPickerClose').onclick = () => $('refPicker').close();
$('refViewClose').onclick = () => $('refView').close();

/* Customer picker: search by name or code; walk-in by default. */
let selectedCustomer = null, pickerOpen = false;
const picker = $('posCustomerSearch'), choices = $('posCustomerChoices');
function customerLabel() { return selectedCustomer ? selectedCustomer.name + (selectedCustomer.code ? ' · ' + selectedCustomer.code : '') : t('साधारण ग्राहक / नगद बिक्री', 'Walk-in / cash sale'); }
function syncCustomer() {
    picker.placeholder = t('ग्राहकको नाम वा कोड खोज्नुहोस्', 'Search customer name or code');
    picker.setAttribute('aria-label', picker.placeholder);
    if (!pickerOpen) picker.value = customerLabel();
}
function closePicker() { pickerOpen = false; choices.hidden = true; picker.setAttribute('aria-expanded', 'false'); syncCustomer(); }
function chooseCustomer(id) { selectedCustomer = id ? customer(id) || null : null; closePicker(); paintCart(); }
function drawPicker() {
    const q = key(picker.value);
    const rows = [{value: '', name: t('साधारण ग्राहक / नगद बिक्री', 'Walk-in / cash sale'), code: ''}, ...customers().map(c => ({value: String(c.id), name: c.name, code: c.code || ''}))]
        .map(c => ({...c, score: NCSearch.rank([c.name, c.code], q)})).filter(c => Number.isFinite(c.score)).sort((a, b) => a.score - b.score);
    const current = selectedCustomer ? String(selectedCustomer.id) : '';
    choices.innerHTML = '';
    for (const c of rows) {
        const b = document.createElement('button');
        b.type = 'button'; b.setAttribute('role', 'option'); b.setAttribute('aria-selected', String(current === c.value));
        b.innerHTML = '<span>' + esc(c.name) + (c.code ? '<small>' + esc(c.code) + '</small>' : '') + '</span>' + (current === c.value ? '<span aria-hidden="true">✓</span>' : '');
        b.onmousedown = e => e.preventDefault();
        b.onclick = () => { chooseCustomer(c.value); picker.focus(); closePicker(); };
        choices.append(b);
    }
    if (!rows.length) choices.innerHTML = '<p>' + t('मिल्ने ग्राहक भेटिएन।', 'No matching customer.') + '</p>';
    choices.hidden = false; picker.setAttribute('aria-expanded', 'true');
}
picker.onfocus = picker.onclick = () => { if (!pickerOpen) { pickerOpen = true; picker.value = ''; drawPicker(); } };
picker.oninput = () => { pickerOpen = true; drawPicker(); };
picker.onkeydown = e => {
    if (e.key === 'Escape') { e.preventDefault(); closePicker(); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); choices.querySelector('button')?.focus(); }
    else if (e.key === 'Enter' && pickerOpen) { e.preventDefault(); choices.querySelector('button')?.click(); }
};
choices.onkeydown = e => {
    const buttons = [...choices.querySelectorAll('button')], index = buttons.indexOf(document.activeElement);
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); buttons[(index + (e.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length]?.focus(); }
    if (e.key === 'Escape') { e.preventDefault(); closePicker(); picker.focus(); closePicker(); }
};
document.addEventListener('click', e => { if (!$('customerPicker').contains(e.target)) closePicker(); });
$('customerPicker').addEventListener('focusout', e => { if (!$('customerPicker').contains(e.relatedTarget)) closePicker(); });

/* Held orders and POS sales records: search, filters, CSV, preview. */
const states = {holds: {q: '', status: '', customer: '', category: '', from: '', to: '', page: 0, open: false}, sales: {q: '', status: '', customer: '', category: '', from: '', to: '', page: 0, open: false}};
function walkIn() { return t('नगद बिक्री / साधारण ग्राहक', 'Cash sale / Walk-in'); }
function records(kind) {
    if (kind === 'sales') return sales().map(b => ({...b, key: b.id, id: b.number, person: b.customer || walkIn(), received: Number(b.received || 0), balance: Number(b.due || 0), total: Number(b.total || 0)}));
    return holds().map(h => {
        const items = (h.cart || []).map(l => { const p = find(l.item); return {name: p?.name || '#' + l.item, code: p?.code || '', qty: l.qty, unit: p?.unit || '', rate: Number(p?.price || 0), category: p?.category}; });
        return {key: h.id, id: 'H-' + h.id, date: String(h.at || '').slice(0, 10), person: customer(h.party_id)?.name || walkIn(), items, received: 0, balance: 0, discount: Number(h.discount || 0),
            total: Math.max(0, items.reduce((a, l) => a + l.qty * l.rate, 0) - Number(h.discount || 0)), draft: true};
    });
}
function filtered(kind) {
    const f = states[kind];
    return records(kind).filter(b => {
        const txt = [b.id, b.person, ...b.items.flatMap(i => [i.name, i.code])].join(' ');
        return NCSearch.match(txt, f.q) && (!f.customer || b.person === f.customer)
            && (!f.category || b.items.some(i => String(i.category) === f.category))
            && (!f.from || b.date >= f.from) && (!f.to || b.date <= f.to)
            && (!f.status || (f.status === 'paid' ? b.balance <= 0 : f.status === 'partial' ? b.balance > 0 && b.received > 0 : b.balance > 0 && b.received <= 0));
    });
}
function panelOf(kind) { return $(kind === 'holds' ? 'heldPanel' : 'recentPanel'); }
function mount(kind) {
    const root = panelOf(kind), p = kind;
    root.innerHTML = '<button type="button" class="archive-search-icon" id="' + p + 'ArchiveToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>'
        + '<div class="archive-filters" id="' + p + 'ArchiveFilters" hidden><label><span data-l="query"></span><input type="search" autocomplete="off" id="' + p + 'ArchiveQuery"></label><div class="archive-suggestions" id="' + p + 'ArchiveSuggestions"></div>'
        + (kind === 'sales' ? '<label><span data-l="status"></span><select id="' + p + 'ArchiveStatus" data-no-search></select></label>' : '')
        + '<label><span data-l="customer"></span><select id="' + p + 'ArchiveCustomer" data-no-search></select></label><label><span data-l="category"></span><select id="' + p + 'ArchiveCategory" data-no-search></select></label>'
        + '<label><span data-l="from"></span><input type="date" id="' + p + 'ArchiveFrom"></label><label><span data-l="to"></span><input type="date" id="' + p + 'ArchiveTo"></label><button type="button" id="' + p + 'ArchiveClear"></button></div>'
        + '<div class="archive-actions"><button type="button" id="' + p + 'ArchiveCSV"></button><button type="button" id="' + p + 'ArchivePreview"></button></div>'
        + '<div class="archive-count" id="' + p + 'ArchiveCount"></div><div class="archive-results" id="' + p + 'ArchiveResults"></div>'
        + '<div class="archive-page"><button type="button" id="' + p + 'ArchivePrev">‹</button><span id="' + p + 'ArchivePage"></span><button type="button" id="' + p + 'ArchiveNext">›</button></div>';
    const f = states[kind];
    $(p + 'ArchiveToggle').onclick = () => { const panel = $(p + 'ArchiveFilters'); panel.hidden = !panel.hidden; $(p + 'ArchiveToggle').setAttribute('aria-expanded', String(!panel.hidden)); if (!panel.hidden) $(p + 'ArchiveQuery').focus(); };
    $(p + 'ArchiveQuery').oninput = e => { f.q = e.target.value; f.page = 0; paint(kind); suggest(kind); };
    for (const [suffix, k] of [['Status', 'status'], ['Customer', 'customer'], ['Category', 'category'], ['From', 'from'], ['To', 'to']]) { const el = $(p + 'Archive' + suffix); if (el) el.onchange = () => { f[k] = el.value; f.page = 0; paint(kind); }; }
    $(p + 'ArchiveClear').onclick = () => { Object.assign(f, {q: '', status: '', customer: '', category: '', from: '', to: '', page: 0}); for (const s of ['Query', 'Status', 'Customer', 'Category', 'From', 'To']) { const el = $(p + 'Archive' + s); if (el) el.value = ''; } $(p + 'ArchiveSuggestions').innerHTML = ''; paint(kind); };
    $(p + 'ArchivePrev').onclick = () => { f.page = Math.max(0, f.page - 1); paint(kind); };
    $(p + 'ArchiveNext').onclick = () => { f.page++; paint(kind); };
    $(p + 'ArchiveCSV').onclick = () => csv(kind);
    $(p + 'ArchivePreview').onclick = () => previewRecords(kind);
    $(p + 'ArchiveResults').onclick = e => recordAction(kind, e);
}
function suggest(kind) {
    const f = states[kind], root = $(kind + 'ArchiveSuggestions');
    root.innerHTML = '';
    if (!f.q.trim()) return;
    const names = [...new Set(records(kind).flatMap(b => [b.id, b.person, ...b.items.map(i => i.name)]))].filter(x => NCSearch.match(x, f.q)).slice(0, 5);
    for (const name of names) { const b = document.createElement('button'); b.type = 'button'; b.textContent = name; b.onclick = () => { f.q = name; $(kind + 'ArchiveQuery').value = name; f.page = 0; root.innerHTML = ''; paint(kind); }; root.append(b); }
}
function labels(kind) {
    const p = kind, root = panelOf(kind), L = {query: t('बिल, ग्राहक वा सामान', 'Bill, customer or item'), status: t('अवस्था', 'Status'), customer: t('ग्राहक', 'Customer'), category: t('वर्ग', 'Category'), from: t('मिति देखि (AD)', 'Date from (AD)'), to: t('मिति सम्म (AD)', 'Date to (AD)')};
    for (const el of root.querySelectorAll('[data-l]')) el.textContent = L[el.dataset.l];
    $(p + 'ArchiveToggle').setAttribute('aria-label', t('खोजी खोल्नुहोस्', 'Open search'));
    $(p + 'ArchiveQuery').placeholder = t('नम्बर वा नाम खोज्नुहोस्', 'Search number or name');
    $(p + 'ArchiveClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters');
    $(p + 'ArchiveCSV').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    if ($(p + 'ArchiveStatus')) { const el = $(p + 'ArchiveStatus'), old = el.value; el.innerHTML = [['', t('सबै अवस्था', 'All statuses')], ['paid', t('रकम प्राप्त भएको', 'Paid')], ['partial', t('आंशिक प्राप्त', 'Partially paid')], ['unpaid', t('लिन बाँकी', 'Unpaid')]].map(([v, n]) => '<option value="' + v + '">' + n + '</option>').join(''); el.value = old; }
    const all = records(kind);
    for (const [suffix, values, label] of [['Customer', [...new Set(all.map(b => b.person))], t('सबै ग्राहक', 'All customers')], ['Category', [...new Set(all.flatMap(b => b.items.map(i => i.category)).filter(Boolean).map(String))], t('सबै वर्ग', 'All categories')]]) {
        const el = $(p + 'Archive' + suffix), old = el.value;
        el.innerHTML = '<option value="">' + label + '</option>' + values.map(v => '<option value="' + esc(v) + '">' + esc(suffix === 'Category' ? categoryName(v) : v) + '</option>').join('');
        el.value = old;
    }
}
function paint(kind) {
    if (!$(kind + 'ArchiveQuery')) mount(kind);
    labels(kind);
    const f = states[kind], list = filtered(kind), pages = Math.max(1, Math.ceil(list.length / 20)), filtering = f.q || f.status || f.customer || f.category || f.from || f.to;
    f.page = Math.min(f.page, pages - 1);
    $(kind + 'ArchiveCount').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $(kind + 'ArchivePage').textContent = (f.page + 1) + ' / ' + pages;
    $(kind + 'ArchivePage').parentElement.hidden = pages <= 1;
    $(kind + 'ArchivePrev').disabled = f.page === 0;
    $(kind + 'ArchiveNext').disabled = f.page >= pages - 1;
    $(kind + 'ArchivePreview').textContent = filtering ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    $(kind + 'ArchiveResults').innerHTML = list.slice(f.page * 20, f.page * 20 + 20).map(b => '<article class="archive-card"><header><strong>' + esc(b.id) + '</strong><small>' + esc(b.date) + '</small></header><h4>' + esc(b.person) + '</h4><small>' + esc(b.items.map(i => i.name).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t(b.draft ? 'सामान' : 'जम्मा बिक्री', b.draft ? 'Items' : 'Total') + '</small><strong>' + (b.draft ? b.items.length : money(b.total)) + '</strong></div><div><small>' + t(b.draft ? 'छुट' : 'प्राप्त रकम', b.draft ? 'Discount' : 'Received') + '</small><strong>' + money(b.draft ? b.discount : b.received) + '</strong></div><div><small>' + t(b.draft ? 'करअघिको रकम' : 'लिन बाँकी', b.draft ? 'Before tax' : 'Due') + '</small><strong>' + money(b.draft ? b.total : b.balance) + '</strong></div></div>'
        + '<footer><span class="badge-pos' + (b.pending ? ' is-pending' : '') + '">' + (b.pending ? (b.error ? t('पठाउन सकिएन', 'Not accepted') : t('पठाउन बाँकी', 'Not sent yet')) : '') + (b.pending ? '' : t(b.draft ? 'मस्यौदा' : b.balance <= 0 ? 'रकम प्राप्त भएको' : b.received > 0 ? 'आंशिक प्राप्त' : 'लिन बाँकी', b.draft ? 'Held' : b.balance <= 0 ? 'Paid' : b.received > 0 ? 'Partial' : 'Unpaid')) + '</span><div>'
        + (b.draft ? '<button type="button" data-load="' + esc(b.key) + '">' + t('खोल्नुहोस्', 'Open') + '</button> <button type="button" data-delete-hold="' + esc(b.key) + '" aria-label="' + t('मस्यौदा हटाउनुहोस्', 'Delete held order') + '">×</button>' : '<button type="button" data-view="' + esc(b.key) + '">' + t('हेर्नुहोस्', 'View') + '</button>')
        + '</div></footer></article>').join('') || '<p>' + t('मिल्ने अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
function model(kind) {
    const data = filtered(kind);
    return {title: t(kind === 'holds' ? 'POS मस्यौदा अभिलेख' : 'POS बिक्री अभिलेख', kind === 'holds' ? 'POS held orders' : 'POS sales records'),
        headers: [t('नम्बर', 'Number'), t('मिति (AD)', 'Date (AD)'), t('ग्राहक', 'Customer'), t('सामान', 'Items'), t(kind === 'holds' ? 'करअघिको रकम' : 'जम्मा बिक्री', kind === 'holds' ? 'Before tax' : 'Total'), t('प्राप्त रकम', 'Received'), t('लिन बाँकी', 'Due')],
        rows: data.map(b => [b.id, b.date, b.person, b.items.map(i => i.name + ' ' + i.qty + ' ' + (i.unit || '')).join(' · '), money(b.total), b.draft ? '—' : money(b.received), b.draft ? '—' : money(b.balance)])};
}
function csv(kind) {
    const m = model(kind), cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v)) ? "'" + v : v).replace(/"/g, '""') + '"';
    const blob = new Blob(['﻿' + [m.headers, ...m.rows].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'}), url = URL.createObjectURL(blob), a = document.createElement('a');
    a.href = url; a.download = 'POS-' + kind + '-' + today() + '.csv'; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
function previewRecords(kind) {
    const m = model(kind), html = '<h2>' + esc(m.title) + '</h2><p>' + t('अभिलेख: ', 'Records: ') + m.rows.length + '</p><table><thead><tr>' + m.headers.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>' + m.rows.map(r => '<tr>' + r.map(v => '<td>' + esc(v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>';
    // The shared A4 preview (zoom, fit page, print) as every other records list has it.
    if (window.NCPreview) {
        return NCPreview.open(null, '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8"><title>' + esc(m.title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px;color:#222;font-size:12px}h2{color:#741128;margin:0 0 6px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:4px 6px;text-align:left}th{background:#faedf0}</style></head><body>' + html + '</body></html>');
    }
    const d = $('posArchivePreview');
    d.innerHTML = html + '<div class="archive-actions"><button type="button" id="posArchivePrintButton">' + t('प्रिन्ट', 'Print') + '</button><button type="button" id="posArchiveClose">' + t('बन्द गर्नुहोस्', 'Close') + '</button></div>';
    $('posArchiveClose').onclick = () => d.close();
    $('posArchivePrintButton').onclick = () => {
        let area = $('posArchivePrint');
        if (!area) { area = document.createElement('div'); area.id = 'posArchivePrint'; document.body.append(area); }
        area.innerHTML = html; d.close(); document.body.classList.add('pos-archive-print'); window.print();
    };
    d.showModal();
}
window.addEventListener('afterprint', () => document.body.classList.remove('pos-archive-print'));

async function recordAction(kind, e) {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.view) { const bill = sales().find(x => String(x.id) === b.dataset.view); if (bill) showReceipt(bill, true); return; }
    const id = b.dataset.load || b.dataset.deleteHold, h = holds().find(h => String(h.id) === id);
    if (!h) return;
    try {
        if (b.dataset.load && cart.length && !await ask(t('हालको कार्ट बदल्ने?', 'Replace current cart?'), t('पहिले हालको कार्ट मस्यौदामा राख्नु राम्रो हुन्छ।', 'Hold the current cart first if you need it.'))) return;
        await send(DATA.routes.release + '/' + h.id, 'DELETE');
        DATA.holds = holds().filter(x => x.id !== h.id);
        if (b.dataset.load) {
            cart = h.cart.map(l => { const p = find(l.item); return p ? {id: p.id, code: p.code, name: p.name, unit: p.unit, qty: Number(l.qty), rate: Number(p.price)} : null; }).filter(Boolean);
            $('discount').value = h.discount;
            $('tax').value = h.tax_rate_id && taxes().some(x => x.id === h.tax_rate_id) ? String(h.tax_rate_id) : '';
            chooseCustomer(h.party_id ? String(h.party_id) : '');
            setReferences({minute_id: h.minute_id, agreement_id: h.agreement_id, note: h.reference_note});
            section = 'counter'; mobilePane = 'cart';
            paintCart(); paintProducts();
            $('cartPanel').scrollIntoView({block: 'start', behavior: 'smooth'});
        }
        paintRecent();
    } catch (err) { notify(err.message, true); }
}

function paintRecent() {
    for (const kind of ['holds', 'sales']) if (panelOf(kind)) paint(kind);
    if ($('counterLink')) $('counterLink').querySelector('.nc-fold-label').textContent = t('POS काउन्टरमा फर्कनुहोस्', 'Back to the POS counter');
    for (const button of document.querySelectorAll('[data-fold]')) {
        const host = $(button.dataset.fold), open = !host.hidden;
        button.querySelector('.nc-fold-label').textContent = button.dataset.fold === 'heldPanel' ? t('POS मस्यौदा अभिलेख', 'POS draft records') + ' (' + holds().length + ')' : t('POS बिक्री अभिलेख', 'POS sales records') + ' (' + sales().length + ')';
        button.querySelector('.nc-fold-arrow').textContent = open ? '👆' : '👇';
        button.setAttribute('aria-expanded', String(open));
    }
    if ($('posRelated')) {
        $('relatedTitle').textContent = t('सम्बन्धित ट्याब', 'Connected tabs');
        for (const a of $('posRelated').querySelectorAll('a')) a.textContent = (lang === 'en' ? a.dataset.en : a.dataset.ne) + ' ↗';
    }
}
for (const button of document.querySelectorAll('[data-fold]')) button.onclick = () => { const host = $(button.dataset.fold); host.hidden = !host.hidden; paintRecent(); };

/* Phones: products and cart take turns; landscape and desktop show both. */
function small() { return (window.innerWidth || 1024) <= 700; }
function layout() {
    const mobile = small();
    $('cataloguePanel').hidden = mobile && mobilePane === 'cart';
    $('cartPanel').hidden = mobile && mobilePane === 'products';
    $('mobileProductsTop').setAttribute('aria-pressed', String(mobilePane === 'products'));
    $('mobileOrderTop').setAttribute('aria-pressed', String(mobilePane === 'cart'));
    document.querySelector('.mobile-cart').hidden = !mobile || mobilePane === 'cart' || cart.length === 0;
    $('mobileProductsTop').textContent = t('सामान', 'Products');
    $('mobileOrderTop').textContent = t('कार्ट', 'Cart') + ' (' + cart.length + ')';
}
$('mobileProductsTop').onclick = () => { mobilePane = 'products'; layout(); };
$('mobileOrderTop').onclick = () => { mobilePane = 'cart'; layout(); };
$('goCart').onclick = () => { mobilePane = 'cart'; layout(); $('cartPanel').scrollIntoView({block: 'start', behavior: 'smooth'}); };
window.addEventListener('resize', layout);
window.addEventListener('orientationchange', layout);
if (window.visualViewport) window.visualViewport.addEventListener('resize', () => { const active = document.activeElement; if (active && active.matches('.ncpos input,.ncpos select')) setTimeout(() => active.scrollIntoView({block: 'nearest', behavior: 'smooth'}), 80); });

/* Wiring */
$('productSearch').oninput = () => { page = 0; paintProducts(); };
$('productSearch').onkeydown = e => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const q = key(e.target.value);
    if (!q) return;
    const exact = products().find(p => key(p.barcode) === q || key(p.code) === q);
    if (exact) { add(exact.id); e.target.value = ''; paintProducts(); }
    else { const list = matched(); if (list.length === 1) { add(list[0].id); e.target.value = ''; paintProducts(); } }
};
$('productGrid').onclick = e => { const b = e.target.closest('[data-add]'); if (b) add(b.dataset.add); };
$('categories').onclick = e => { const b = e.target.closest('[data-category]'); if (b) { category = b.dataset.category; page = 0; render(); } };
$('cartItems').onclick = e => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.remove) { cart = cart.filter(l => String(l.id) !== b.dataset.remove); paintCart(); return; }
    const id = b.dataset.plus || b.dataset.minus, line = cart.find(l => String(l.id) === id);
    if (line) changeQty(id, qround(line.qty + (b.dataset.plus ? 1 : -1)));
};
$('cartItems').onchange = e => { if (e.target.dataset.qty) changeQty(e.target.dataset.qty, Number(e.target.value)); };
for (const id of ['discount', 'tender']) $(id).oninput = paintCart;
$('tax').onchange = paintCart;
$('method').onchange = syncAccounts;
$('previewCart').onclick = preview;
$('checkout').onclick = checkout;
$('clearCart').onclick = async () => { if (!cart.length || await ask(t('कार्ट खाली गर्ने?', 'Clear cart?'), t('कार्टको विवरण हट्नेछ। सुरक्षित बिक्री बदलिँदैन।', 'Current entries will be removed. Saved sales stay unchanged.'))) resetCart(); };
$('holdCart').onclick = async () => {
    if (!cart.length) return;
    if (!navigator.onLine) return notify(t('मस्यौदा राख्न इन्टरनेट चाहिन्छ। अफलाइनमा बिक्री जारी गर्न मिल्छ।', 'Holding an order needs the internet. You can still complete sales offline.'), true);
    try {
        const res = await send(DATA.routes.hold, 'POST', {party_id: selectedCustomer?.id || null, cart: cart.map(l => ({item: l.id, qty: l.qty})), discount: Number($('discount').value || 0), tax_rate_id: $('tax').value ? Number($('tax').value) : null,
            minute_id: refDecision || null, agreement_id: refAgreement || null, reference_note: $('refNote').value.trim()});
        DATA.holds.unshift(res.hold);
        resetCart(); paintRecent();
        notify(t('मस्यौदा राखियो। स्टक बदलिएको छैन।', 'Order held. Stock unchanged.'));
    } catch (e) { notify(e.message, true); }
};
$('receiptClose').onclick = () => $('receiptDialog').close();
$('receiptPrint').onclick = () => { if (lastBill) window.print(); };
$('notice').onclick = () => $('notice').hidden = true;
$('fillTotal').onclick = () => { $('tender').value = totals().total; paintCart(); };
$('language').onchange = () => {
    lang = $('language').value; render(); paintCart();
    // The rest of the app follows (menu, top bar); the cart on screen is kept as it is.
    fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}).catch(() => {});
};

/* Offline. With no internet the counter keeps selling: each sale waits in this
   browser (tagged with the office and the login) with a receipt marked
   "offline", the goods leave the shelf on screen at once, and the sale is sent
   by itself when the internet is back. The server books it under the counter's
   own id for it, so a sale is never booked twice, with the day it was made and
   the prices shown then. A sale the server refuses (stock gone, credit limit…)
   stays here with the reason, to send again or to open in the cart. */
const QKEY = 'nc-pos-queue';
let syncing = false, signedOut = false;
// The device says it is online but the server cannot be reached (Wi-Fi with no internet, server down).
var unreachable = false;
function queueAll() { try { return JSON.parse(localStorage.getItem(QKEY) || '[]'); } catch (e) { return []; } }
function queueSave(list) { localStorage.setItem(QKEY, JSON.stringify(list)); }
function mine(e) { return String(e.office) === String(DATA.office) && String(e.user) === String(DATA.user); }
function queue() { return queueAll().filter(mine); }
function newRef() { return window.crypto?.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 14); }
function updateQueued(ref, fn) { queueSave(queueAll().flatMap(e => e.ref !== ref ? [e] : fn(e) || [])); }
function pendingQty(id) { return queue().reduce((n, e) => n + e.payload.lines.filter(l => String(l.item) === String(id)).reduce((m, l) => m + Number(l.qty), 0), 0); }

/* What is still waiting comes off the shelf on screen (the page may be the copy kept before those sales). */
function applyQueue() {
    for (const p of DATA.products) if (p.stock !== null) p.stock = qround(Math.max(0, Number(p.stock) - pendingQty(p.id)));
}
/* Fresh figures from the server, less what is still waiting here. */
function freshProducts(list) {
    for (const fresh of list) {
        if (fresh.stock !== null) fresh.stock = qround(Math.max(0, Number(fresh.stock) - pendingQty(fresh.id)));
        const i = DATA.products.findIndex(p => p.id === fresh.id);
        if (i > -1) DATA.products[i] = fresh; else DATA.products.push(fresh);
    }
}

function keepOffline(payload, v) {
    const ref = payload.client_ref, method = payload.method,
        bill = {id: ref, ref, pending: true, number: 'OFF-' + ref.replace(/-/g, '').slice(0, 6).toUpperCase(), date: today(),
            customer: selectedCustomer?.name || null, party_id: selectedCustomer?.id || null,
            items: cart.map(l => ({name: l.name, code: l.code, qty: l.qty, unit: l.unit, rate: l.rate, amount: round(l.qty * l.rate), category: find(l.id)?.category})),
            subtotal: v.subtotal, discount: v.discount, tax: v.tax, taxPercent: Number(v.taxConfig?.rate || 0), taxName: v.taxConfig ? v.taxConfig.name + ' ' + v.taxConfig.rate + '%' : '',
            total: v.total, received: v.received, due: v.balance, method: method || 'credit',
            account: payload.account_id ? $('account').selectedOptions[0]?.textContent : '', change: v.change, cheque: v.pending, reference: payload.reference,
            decision: refRecord('decision', refDecision) ? decisionLabel(refRecord('decision', refDecision)) : null,
            agreement: refRecord('agreement', refAgreement) ? decisionLabel(refRecord('agreement', refAgreement)) : null, referenceNote: payload.reference_note};
    const list = queueAll();
    list.push({ref, office: DATA.office, user: DATA.user, at: new Date().toISOString(), payload: {...payload, offline: true, sold_on: today()}, bill, error: null});
    // Throws when the browser's storage is full: then nothing is kept and the cart stays.
    queueSave(list);
    for (const l of payload.lines) { const p = find(l.item); if (p && p.stock !== null) p.stock = qround(Math.max(0, Number(p.stock) - Number(l.qty))); }
    resetCart(); render();
    showReceipt(bill, true);
    notify(t('इन्टरनेट छैन — बिक्री यही उपकरणमा सुरक्षित भयो र इन्टरनेट आएपछि आफैं पठाइन्छ।', 'No internet — the sale is saved on this device and will be sent automatically when the internet is back.') + ' ' + bill.number);
    paintOffline();
}

async function sync(retryRefused = false) {
    if (syncing || !navigator.onLine) return paintOffline();
    const list = queue().filter(e => retryRefused || !e.error);
    if (!list.length) return paintOffline();
    syncing = true; paintOffline();
    let sent = 0;
    try {
        for (const e of list) {
            try {
                const res = await send(DATA.routes.store, 'POST', e.payload);
                updateQueued(e.ref, () => null);
                if (!DATA.sales.some(b => b.id === res.bill.id)) DATA.sales.unshift(res.bill);
                freshProducts(res.products || []);
                sent++; signedOut = false;
            } catch (err) {
                if (err.network) break;
                if (err.auth) { signedOut = true; break; }
                updateQueued(e.ref, x => ({...x, error: err.message}));
            }
        }
    } finally { syncing = false; }
    if (sent) notify(t('इन्टरनेट आयो — अफलाइन बिक्री पठाइयो: ', 'Back online — offline sales sent: ') + sent);
    paintProducts(); paintRecent(); paintOffline();
}

/* A refused offline sale back into the cart, at today's prices, to fix and complete again. */
async function reopenQueued(ref) {
    const e = queue().find(x => x.ref === ref);
    if (!e) return;
    if (cart.length && !await ask(t('हालको कार्ट बदल्ने?', 'Replace current cart?'), t('पहिले हालको कार्ट मस्यौदामा राख्नु राम्रो हुन्छ।', 'Hold the current cart first if you need it.'))) return;
    updateQueued(ref, () => null);
    for (const l of e.payload.lines) { const p = find(l.item); if (p && p.stock !== null) p.stock = qround(Number(p.stock) + Number(l.qty)); }
    cart = e.payload.lines.map(l => { const p = find(l.item); return p ? {id: p.id, code: p.code, name: p.name, unit: p.unit, qty: Number(l.qty), rate: Number(p.price)} : null; }).filter(Boolean);
    $('discount').value = e.payload.discount || 0;
    $('tax').value = e.payload.tax_rate_id && taxes().some(x => x.id === e.payload.tax_rate_id) ? String(e.payload.tax_rate_id) : '';
    chooseCustomer(e.payload.party_id ? String(e.payload.party_id) : '');
    $('method').value = e.payload.method || ''; syncAccounts();
    $('tender').value = e.payload.tendered || ''; $('account').value = e.payload.account_id ? String(e.payload.account_id) : '';
    $('reference').value = e.payload.reference || '';
    setReferences({minute_id: e.payload.minute_id, agreement_id: e.payload.agreement_id, note: e.payload.reference_note});
    paintCart(); paintProducts(); paintRecent(); paintOffline();
    $('cartPanel')?.scrollIntoView({block: 'start', behavior: 'smooth'});
    notify(t('बिक्री कार्टमा खुल्यो। मिलाएर फेरि जारी गर्नुहोस्।', 'The sale is back in the cart. Fix it and complete it again.'));
}

function paintOffline() {
    const bar = $('posOffline'), waiting = queue(), refused = waiting.filter(e => e.error), online = navigator.onLine && !unreachable;
    bar.hidden = online && !waiting.length && !signedOut;
    if (bar.hidden) return;
    bar.className = 'pos-offline' + (!online ? ' is-offline' : refused.length || signedOut ? ' is-bad' : '');
    const head = !online
        ? t('इन्टरनेट छैन — बिक्री जारी गर्न मिल्छ। बिक्री यही उपकरणमा सुरक्षित हुन्छ र इन्टरनेट आएपछि आफैं पठाइन्छ।', 'No internet — you can keep selling. Sales are saved on this device and sent automatically when the internet is back.')
        : signedOut ? t('लगइन सकिएको छ। फेरि लगइन गरेपछि अफलाइन बिक्री पठाइन्छ।', 'You are signed out. Offline sales are sent after you sign in again.')
        : syncing ? t('अफलाइन बिक्री पठाउँदै…', 'Sending offline sales…') : '';
    bar.innerHTML = '<div class="pos-offline-head"><strong>' + esc(head || t('अफलाइन बिक्री', 'Offline sales')) + '</strong>'
        + (waiting.length ? '<span>' + t('पठाउन बाँकी: ', 'Waiting to be sent: ') + waiting.length + ' · ' + t('रु. ', 'Rs. ') + money(waiting.reduce((n, e) => n + Number(e.bill.total || 0), 0)) + '</span>' : '')
        + (online && waiting.length && !syncing ? '<button type="button" data-sync>' + (signedOut ? t('फेरि प्रयास', 'Try again') : t('अहिले पठाउनुहोस्', 'Send now')) + '</button>' : '')
        + (signedOut ? '<a href="' + esc(DATA.routes.login) + '">' + t('लगइन', 'Sign in') + '</a>' : '') + '</div>'
        + refused.map(e => '<div class="pos-offline-row"><span><b>' + esc(e.bill.number) + '</b> · ' + esc(e.bill.date) + ' · ' + t('रु. ', 'Rs. ') + money(e.bill.total) + ' — ' + esc(e.error) + '</span>'
            + '<span><button type="button" data-sync-one="' + esc(e.ref) + '">' + t('फेरि पठाउनुहोस्', 'Send again') + '</button> <button type="button" data-reopen="' + esc(e.ref) + '">' + t('कार्टमा खोल्नुहोस्', 'Open in cart') + '</button></span></div>').join('');
}
$('posOffline').onclick = e => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.reopen) return reopenQueued(b.dataset.reopen);
    if (b.dataset.syncOne) updateQueued(b.dataset.syncOne, x => ({...x, error: null}));
    sync(!!b.dataset.sync);
};

function startOffline() {
    window.addEventListener('online', () => sync());
    window.addEventListener('offline', paintOffline);
    // Another tab of the counter sent or kept a sale.
    window.addEventListener('storage', e => { if (e.key === QKEY) { paintRecent(); paintOffline(); } });
    setInterval(() => {
        if (queue().some(e => !e.error)) return sync();
        // Nothing waiting: just see whether the server answers again, to clear the "no internet" bar.
        if (unreachable && navigator.onLine) fetch(location.pathname, {method: 'HEAD', cache: 'no-store', credentials: 'same-origin'}).then(() => { unreachable = false; paintOffline(); }).catch(() => {});
    }, 30000);
    sync();
    // Keep this page and its files for offline use (see public/sw.js).
    if ('serviceWorker' in navigator && window.isSecureContext) {
        const first = !navigator.serviceWorker.controller;
        navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready).then(reg => {
            if (!first || !navigator.onLine || !reg.active) return;
            const files = performance.getEntriesByType('resource').filter(r => ['link', 'script', 'css', 'img'].includes(r.initiatorType)).map(r => r.name).filter(u => /^https?:/.test(u));
            reg.active.postMessage({type: 'pos-keep', page: location.href, files: [...new Set(files)]});
        }).catch(() => {});
    }
}

applyQueue();
render();
paintCart();
paintOffline();
startOffline();

if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
document.body.classList.add('ncpos-page');
})();
</script>
@endpush
