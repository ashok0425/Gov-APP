@extends('layout.master')
{{--
    पेश्की / धरौटी (Advances & deposits), as in the Nepal Connect reference:
    figures, "+ new registration / action" — register; hand in a bill or
    evidence (a record only); correct the details with a reason; and the
    money, posted as vouchers linked to the record: pay out / receive the
    registered amount, refund the balance, settle an expense from a bill.
    Each card shows the registered amount, the linked receipt / payment,
    settled, refunded and the balance, all read from posted vouchers.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncadv-dlg{width:min(96vw,680px)}
.ncadv-dlg h2{color:#741128}.ncadv-dlg h3{color:#741128;font-size:16px;margin:14px 0 6px}
.ncadv-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}.ncadv-dlg dt{color:#741128;font-weight:600}.ncadv-dlg dd{margin:0;white-space:pre-wrap}
.ncadv-dlg .hist{border-top:1px solid #eadde3;padding:6px 0;font-size:14px}
.ncadv .hint-box{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:14px;color:#581e2b;margin:0 0 10px}
.ncadv .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncadv .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncadv .archive-card .archive-metrics{grid-template-columns:repeat(auto-fit,minmax(110px,1fr))}
.ncadv .archive-filters .nc-period-custom{grid-column:1/-1}
.ncadv .form-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:14px 0 0}
</style>

<div class="ncpos ncbill ncadv" id="ncadv">
    <section class="pos-intro">
        <div>
            <h1 id="pageTitle"></h1>
            <p id="pageHint"></p>
            <div class="pos-intro-date"><span id="todayChip"></span><button type="button" id="todayCalendar"></button></div>
        </div>
        <div class="top-actions">
            <select id="language" aria-label="Language" data-no-search><option value="ne">नेपाली</option><option value="en">English</option></select>
        </div>
    </section>

    <div class="wrapb">
        <div class="metrics" id="metrics"></div>
        <p class="hint-box" id="moduleHint"></p>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.advances.store') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="_action" id="actionField" value="create">
                <input type="hidden" name="_record" id="recordField">
                <input type="hidden" name="action" id="postAction" disabled>
                <section class="bcard customer-section">
                    <div class="fields">
                        <div><label for="action" id="lAction"></label><select id="action" data-no-search></select></div>
                        <div id="recordWrap" hidden><label for="record" id="lRecord"></label><select id="record"></select></div>
                    </div>
                    <p class="hint-box" id="actionHint"></p>
                    <div class="fields" id="fields">
                        <div data-for="create update"><label for="f-name" id="lName"></label><input id="f-name" name="name" maxlength="255"></div>
                        <div data-for="create evidence update advance-post refund expense-settlement"><label id="lDate"></label><div class="rdate" data-date="date"><input type="date" class="dp-ad" id="f-date" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="BS date"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value"></div><small class="field-hint" id="dateBs"></small></div>
                        <div data-for="create"><label for="f-kind" id="lKind"></label><select id="f-kind" name="kind" data-no-search></select></div>
                        <div data-for="create"><label for="f-party" id="lParty"></label><select id="f-party" name="party_id"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select></div>
                        <div data-for="create evidence advance-post refund expense-settlement"><label for="f-amount" id="lAmount"></label><input type="number" id="f-amount" name="amount" min="0" step="0.01" inputmode="decimal"><small class="field-hint" id="leftNote"></small></div>
                        <div data-for="create"><label id="lDue"></label><div class="rdate" data-date="due"><input type="date" class="dp-ad" id="f-due" aria-label="Due date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="due_date" class="dp-value"></div></div>
                        <div data-for="advance-post refund"><label for="f-money" id="lMoney"></label><select id="f-money" name="account" data-no-search><option value=""></option>@foreach ($moneyAccounts as [$id, $label])<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></div>
                        <div data-for="expense-settlement"><label for="f-evidence" id="lEvidence"></label><select id="f-evidence" name="evidence_id" data-no-search></select></div>
                        <div data-for="expense-settlement"><label for="f-expense" id="lExpense"></label><select id="f-expense" name="account"><option value=""></option>@foreach ($expenseAccounts as [$id, $label])<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></div>
                        <div data-for="create evidence update advance-post refund expense-settlement"><label for="f-ref" id="lRef"></label><input id="f-ref" name="reference" maxlength="100"></div>
                        @if (count($agreements))<div data-for="create update"><label for="f-agr" id="lAgr"></label><select id="f-agr" name="agreement_id"><option value=""></option>@foreach ($agreements as [$id, $label])<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></div>@endif
                        <div data-for="create update" style="grid-column:1/-1"><label for="f-purpose" id="lPurpose"></label><textarea id="f-purpose" name="purpose" rows="2" maxlength="255"></textarea></div>
                        <div data-for="evidence advance-post refund expense-settlement" style="grid-column:1/-1"><label for="f-desc" id="lDesc"></label><textarea id="f-desc" name="description" rows="2" maxlength="255"></textarea></div>
                        <div data-for="update" style="grid-column:1/-1"><label for="f-reason" id="lReason"></label><textarea id="f-reason" name="reason" rows="2" maxlength="1000"></textarea></div>
                        <div data-for="create evidence" style="grid-column:1/-1"><label for="f-files" id="lFiles"></label><input type="file" id="f-files" name="files[]" multiple accept="image/*,.pdf,.doc,.docx,.xlsx"></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="form-actions"><button type="submit" class="primary" id="save"></button>@include('accounts.partials.draft-button', ['module' => 'advances'])</div>
                </section>
            </form>
        @endif

        @include('accounts.partials.drafts', ['module' => 'advances'])
        @include('accounts.partials.approval-requests', ['module' => 'advances'])

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fKindLabel"></span><select id="fKind" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="listPreview"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>
<dialog id="viewDialog" class="ncpos-dlg ncadv-dlg"><div id="viewContent"></div><div class="dialog-actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div></dialog>
@include('accounts.partials.print-preview')
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    can: @json($can),
    old: @json($oldInput ?: null),
    store: @json(route('accounts.advances.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const KINDS = {given: ['दिएको पेश्की', 'Advance given'], received: ['लिएको पेश्की', 'Advance received'], 'deposit-given': ['दिएको धरौटी', 'Deposit given'], 'deposit-held': ['लिएको धरौटी', 'Deposit held']};
const ACTIONS = {
    create: ['नयाँ दर्ता', 'New registration'], evidence: ['बिल / प्रमाण बुझाउने', 'Submit bill / evidence'], update: ['दर्ता विवरण सच्याउने', 'Edit registered details'],
    'advance-post': ['दर्ता रकम दिने / लिने', 'Pay out / receive the registered amount'], refund: ['बाँकी रकम फिर्ता', 'Refund the balance'], 'expense-settlement': ['बिलबाट खर्च फर्छ्योट', 'Settle expense from a bill'],
};
const POSTINGS = {'advance-post': ['मूल प्राप्ति / भुक्तानी', 'Original receipt / payment'], refund: ['रकम फिर्ता', 'Money refund'], 'expense-settlement': ['खर्च फर्छ्योटको हिसाब', 'Expense settlement posting']};
const STATUS = {'awaiting-money': ['प्राप्ति / भुक्तानी जोड्न बाँकी', 'Receipt / payment pending'], active: ['फर्छ्योट बाँकी', 'Outstanding'], resolved: ['पूरा फर्छ्योट', 'Fully settled'], review: ['जोडिएको हिसाब जाँच्नुहोस्', 'Review linked entries']};
const MONEY_ACTIONS = ['advance-post', 'refund', 'expense-settlement'];
const kindName = k => KINDS[k] ? t(KINDS[k][0], KINDS[k][1]) : k;
const statusName = r => t(STATUS[r.status][0], STATUS[r.status][1]);
const find = id => DATA.records.find(r => String(r.id) === String(id));

/* ---------- Dates: AD or BS, always posted as AD ---------- */
const dates = {};
document.querySelectorAll('#ncadv [data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; api.changed(); },
        get() { return value.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
        changed() {},
        input: value,
    };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); api.changed(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; api.changed(); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    dates[box.dataset.date] = api;
});

let showBS = true;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('पेश्की / धरौटी', 'Advances & Deposits');
    $('pageHint').textContent = t('पेश्की / धरौटी दर्ता, बुझाएको बिल / प्रमाण र जोडिएको हिसाबको अवस्था।', 'Advance / deposit records, submitted evidence and linked accounting status.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? 'BS' : 'AD';
    $('language').value = lang;
    $('moduleHint').textContent = t('यहाँ दर्ता र बिल / प्रमाण बुझाउने अभिलेख राख्नुहोस्। रकम दिने / लिने, फिर्ता र खर्च फर्छ्योट जोडिएको भौचरबाट मात्र हुन्छ।', 'Keep registration and submitted evidence here. Paying out / receiving, refunds and expense settlement happen only through linked vouchers.');
    const R = DATA.records, open = R.filter(r => r.status !== 'resolved');
    $('metrics').innerHTML = [[t('जम्मा अभिलेख', 'Total records'), R.length, ''], [t('सक्रिय / खुला', 'Active / open'), open.length, ''], [t('सम्बन्धित बक्यौता', 'Linked outstanding'), money(R.reduce((n, r) => n + r.report.balance, 0)), 'received']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता / कारबाही', 'New registration / action');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); paintRecords(); };

/* ---------- The form: register, hand in evidence, correct, or post money ---------- */
function eligible(action, x) {
    if (action === 'evidence' || action === 'update') return true;
    if (x.status === 'review' || x.report.legacy) return false;
    if (action === 'advance-post') return x.report.unfunded > 0.004;
    if (action === 'refund') return x.report.balance > 0.004;
    if (action === 'expense-settlement') return x.kind === 'given' && x.report.balance > 0.004 && x.evidence.length > 0;
    return true;
}
function paintForm(keep) {
    if (!$('entryForm')) return;
    const action = $('action').value || 'create', r = find($('record').value);
    $('lAction').textContent = t('के गर्ने?', 'Action'); $('lRecord').textContent = t('सम्बन्धित अभिलेख', 'Record');
    const av = $('action').value; $('action').innerHTML = Object.entries(ACTIONS).filter(([k]) => k === 'create' ? DATA.can.create : DATA.can.edit).map(([k, v]) => '<option value="' + k + '">' + esc(t(v[0], v[1])) + '</option>').join(''); $('action').value = av || $('action').options[0]?.value;
    const rv = $('record').value; $('record').innerHTML = '<option value="">' + esc(t('— अभिलेख छान्नुहोस् —', '— Select record —')) + '</option>' + DATA.records.filter(x => eligible(action, x)).map(x => '<option value="' + x.id + '">' + esc(x.code + ' · ' + x.name + ' · ' + kindName(x.kind) + ' · ' + money(x.amount)) + '</option>').join(''); $('record').value = rv;
    $('recordWrap').hidden = action === 'create';
    document.querySelectorAll('#fields [data-for]').forEach(el => { el.hidden = !el.dataset.for.split(' ').includes(action); el.querySelectorAll('input,select,textarea').forEach(i => i.disabled = el.hidden); });
    $('postAction').disabled = !MONEY_ACTIONS.includes(action); $('postAction').value = action;
    const kv = $('f-kind').value; $('f-kind').innerHTML = '<option value="">' + esc(t('— छान्नुहोस् —', '— Select —')) + '</option>' + Object.keys(KINDS).map(k => '<option value="' + k + '">' + esc(kindName(k)) + '</option>').join(''); $('f-kind').value = kv;
    $('lName').textContent = t('नाम / विषय *', 'Name / subject *'); $('lDate').textContent = t('मिति *', 'Date *'); $('lKind').textContent = t('प्रकार *', 'Type *');
    $('lParty').textContent = t('व्यक्ति / संस्था *', 'Party *'); $('f-party').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lAmount').textContent = action === 'evidence' ? t('बिलमा उल्लेखित रकम (रु.) — भएमा', 'Amount shown on bill — optional') : t('रकम (रु.) *', 'Amount (Rs.) *');
    $('lDue').textContent = t('तिर्ने म्याद', 'Due date'); $('lRef').textContent = MONEY_ACTIONS.includes(action) ? t('बिल / रसिद / निर्णयको सन्दर्भ *', 'Bill / receipt / decision reference *') : t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number');
    $('lMoney').textContent = t('नगद / बैंक / वालेट खाता *', 'Cash / bank / wallet account *'); $('f-money').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lExpense').textContent = t('खर्चको लेखा शीर्षक *', 'Expense account *'); $('f-expense').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lEvidence').textContent = t('बुझाएको बिल / प्रमाण *', 'Submitted bill / evidence *');
    const ev = $('f-evidence').value; $('f-evidence').innerHTML = '<option value="">' + esc(t('— छान्नुहोस् —', '— Select —')) + '</option>' + (r ? r.evidence.map(e => '<option value="' + e.id + '">' + esc(e.bs + (e.reference ? ' · ' + e.reference : '') + (e.amount > 0 ? ' · ' + money(e.amount) + ' (' + t('फर्छ्योट ', 'settled ') + money(e.applied) + ')' : '')) + '</option>').join('') : ''); $('f-evidence').value = ev;
    if ($('lAgr')) { $('lAgr').textContent = t('सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'); $('f-agr').options[0].textContent = t('— छान्नुहोस् —', '— Select —'); }
    $('lPurpose').textContent = t('विवरण / प्रयोजन', 'Description / purpose'); $('lDesc').textContent = MONEY_ACTIONS.includes(action) ? t('विवरण *', 'Details *') : t('विवरण', 'Description');
    $('lReason').textContent = t('कारण / निर्णय *', 'Reason / decision *');
    $('lFiles').textContent = action === 'evidence' ? t('बिल / प्रमाण (फोटो वा PDF) * — ५ वटासम्म, प्रति फाइल २ MB', 'Bill / evidence (image or PDF) * — up to 5 files, 2 MB each') : t('कागजात — ५ वटासम्म, प्रति फाइल २ MB', 'Documents — up to 5 files, 2 MB each');
    $('f-files').accept = action === 'evidence' ? 'image/*,application/pdf' : 'image/*,.pdf,.doc,.docx,.xlsx';
    $('actionHint').textContent = ({
        create: t('दर्ताले आफैँ नगद/बैंक बदल्दैन। रकम दिँदा/लिँदा "दर्ता रकम दिने / लिने" बाट जोड्नुहोस्।', 'Registration does not move money. Link the cash / bank side with "Pay out / receive the registered amount".'),
        evidence: t('बिल / प्रमाण बुझाउनु मात्रै खर्च स्वीकृत वा फर्छ्योट भएको होइन। फर्छ्योट "बिलबाट खर्च फर्छ्योट" बाट हुन्छ।', 'Submitting evidence does not approve or settle an expense. Settle it with "Settle expense from a bill".'),
        update: t('नाम, सन्दर्भ, विवरण, मिति र सम्झौता मात्र सच्याइन्छ; प्रकार, पक्ष, रकम र म्याद यथावत् रहन्छ। कारण इतिहासमा रहन्छ।', 'Only the name, reference, description, date and agreement change; type, party, amount and due date stay. The reason is kept in the history.'),
        'advance-post': t('दिएको पेश्की / धरौटी नगद/बैंकबाट तिर्छ; लिएको पेश्की / धरौटी नगद/बैंकमा प्राप्त हुन्छ। दर्ता रकमभन्दा बढी हुँदैन।', 'A given advance / deposit is paid out of cash / bank; a received one comes into cash / bank. Not more than the registered amount.'),
        refund: t('बाँकी रकम फिर्ता लिने वा फिर्ता दिने। बाँकीभन्दा बढी हुँदैन।', 'Get back or hand back the balance. Not more than the balance.'),
        'expense-settlement': t('दिएको पेश्कीमा बुझाएको बिल छानेर खर्चमा फर्छ्योट गर्नुहोस्। बाँकी वा बिलको रकमभन्दा बढी हुँदैन।', 'Pick a bill handed in against an advance given and settle it to an expense. Not more than the balance or the bill.'),
    })[action] + (MONEY_ACTIONS.includes(action) && !DATA.can.approve ? ' ' + t('यो कारोबार स्वीकृतिका लागि पठाइन्छ।', 'This posting is sent for approval.') : '');
    $('leftNote').textContent = r && MONEY_ACTIONS.includes(action) ? t('बाँकी रकम: रु. ', 'Balance: Rs. ') + money(r.report.balance) + ' · ' + t('जोड्न बाँकी: रु. ', 'Not yet funded: Rs. ') + money(r.report.unfunded) : '';
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    if (!keep && r) {
        if (action === 'update') { $('f-name').value = r.name; dates.date.set(r.date); $('f-ref').value = r.reference || ''; $('f-purpose').value = r.description || ''; if ($('f-agr')) $('f-agr').value = r.agreement || ''; $('f-reason').value = ''; }
        if (action === 'advance-post') $('f-amount').value = r.report.unfunded || '';
        if (action === 'refund') $('f-amount').value = r.report.balance || '';
        if (action === 'expense-settlement') $('f-amount').value = '';
    }
    $('entryForm').action = action === 'create' ? DATA.store : (r ? ({update: r.update, evidence: r.evidenceUrl})[action] || r.post : DATA.store);
    $('formMethod').value = action === 'update' ? 'PUT' : 'POST'; $('actionField').value = action; $('recordField').value = $('record').value;
}
function openAction(action, id) {
    if (!$('entryForm')) return;
    $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('action').value = action; paintForm(true); $('record').value = id || ''; paintForm();
    if (action !== 'update') dates.date.set(today());
    $('entryForm').scrollIntoView({behavior: 'smooth'});
}
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('action').onchange = () => { paintForm(); NC.issues($('entryForm'), []); }; $('record').onchange = () => paintForm();
    $('f-evidence').onchange = () => { const r = find($('record').value), e = r && r.evidence.find(x => String(x.id) === $('f-evidence').value); if (e && e.amount > 0) $('f-amount').value = Math.min(r.report.balance, Math.max(0, e.amount - e.applied)).toFixed(2); };
    dates.date.changed = () => { $('dateBs').textContent = bsOf(dates.date.get()) ? t('वि.सं. ', 'BS ') + bsOf(dates.date.get()) : ''; };
    $('entryForm').onsubmit = e => {
        if (e.submitter && e.submitter.hasAttribute('data-draft-save')) return;
        const a = $('action').value, r = find($('record').value), issues = [], need = (ok, el, ne, en) => { if (!ok) issues.push({el, msg: t(ne, en)}); };
        need(a === 'create' || r, $('record'), 'सम्बन्धित अभिलेख छान्नुहोस्।', 'Choose the record.');
        need(!['create', 'update'].includes(a) || $('f-name').value.trim(), $('f-name'), 'नाम / विषय राख्नुहोस्।', 'Enter the name / subject.');
        need(dates.date.get(), $('f-date'), 'मिति राख्नुहोस्।', 'Enter the date.');
        if (a === 'create') {
            need($('f-kind').value, $('f-kind'), 'प्रकार छान्नुहोस्।', 'Choose the type.');
            need($('f-party').value, $('f-party'), 'व्यक्ति / संस्था छान्नुहोस्।', 'Select the party.');
            need(Number($('f-amount').value) > 0, $('f-amount'), 'रकम राख्नुहोस्।', 'Enter the amount.');
            need(!dates.due.get() || dates.due.get() >= dates.date.get(), $('f-due'), 'तिर्ने म्याद दर्ता मितिभन्दा अगाडि भयो।', 'Due date precedes registration.');
        }
        if (a === 'update') need($('f-reason').value.trim(), $('f-reason'), 'कारण / निर्णय लेख्नुहोस्।', 'Enter the reason / decision.');
        if (a === 'evidence') {
            need($('f-files').files.length, $('f-files'), 'बिल / प्रमाणको फोटो वा PDF राख्नुहोस्।', 'Attach the bill / evidence as an image or PDF.');
            need(!r || !dates.date.get() || dates.date.get() >= r.date, $('f-date'), 'प्रमाणको मिति दर्ता मितिभन्दा अगाडि भयो।', 'Evidence date precedes registration.');
        }
        if (MONEY_ACTIONS.includes(a)) {
            need(Number($('f-amount').value) > 0, $('f-amount'), 'रकम राख्नुहोस्।', 'Enter the amount.');
            need(a === 'expense-settlement' ? $('f-expense').value : $('f-money').value, a === 'expense-settlement' ? $('f-expense') : $('f-money'), 'खाता छान्नुहोस्।', 'Choose the account.');
            need(a !== 'expense-settlement' || $('f-evidence').value, $('f-evidence'), 'पेश्कीमा बुझाएको सम्बन्धित बिल/प्रमाण छान्नुहोस्।', 'Select evidence submitted for this advance.');
            need($('f-ref').value.trim() && $('f-desc').value.trim(), $('f-ref').value.trim() ? $('f-desc') : $('f-ref'), 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्।', 'Enter details and a document reference.');
            need(!r || !dates.date.get() || dates.date.get() >= r.report.latest, $('f-date'), 'कारोबारको मिति यस अभिलेखको पछिल्लो हिसाबभन्दा अगाडि नराख्नुहोस्।', 'Use a date on or after the latest linked transaction.');
        }
        if (issues.length) { e.preventDefault(); NC.issues($('entryForm'), issues); }
    };
}

/* ---------- Records ---------- */
const F = {q: '', kind: '', state: ''};
const period = window.NCPeriod ? NCPeriod.bind('f', () => paintRecords()) : {test: () => true, reset() {}};
function stateOf(r) { return r.status === 'resolved' ? 'resolved' : r.evidence.length ? 'evidence' : r.status === 'awaiting-money' ? 'registered' : 'active'; }
function filtered() {
    return DATA.records.filter(r => NCSearch.match([r.code, r.name, r.party, r.partyCode, r.reference, r.description].join(' '), F.q) && (!F.kind || r.kind === F.kind)
        && (!F.state || (F.state === 'active' ? r.status !== 'resolved' : stateOf(r) === F.state)) && period.test(r.date));
}
function values(r) {
    const a = r.report;
    return [[t('दर्ता रकम', 'Registered amount'), money(a.registered)], [t('जोडिएको प्राप्ति / भुक्तानी', 'Linked receipt / payment'), money(a.original)], [t('फर्छ्योट भएको', 'Settled'), money(a.settled)], [t('फिर्ता भएको', 'Refunded'), money(a.refunded)], [t('बाँकी रकम', 'Outstanding'), money(a.balance)]];
}
function paintRecords() {
    $('recordsTitle').textContent = t('पेश्की / धरौटी अभिलेख', 'Advance / deposit records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम / सन्दर्भ', 'Name / reference'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fKindLabel').textContent = t('प्रकार', 'Type'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fKind'), [['', t('सबै', 'All')], ...Object.keys(KINDS).map(k => [k, kindName(k)])]);
    fill($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['active', t('खुला', 'Open')], ['registered', t('दर्ता भएको', 'Registered')], ['evidence', t('बिल / प्रमाण बुझाएको', 'Evidence submitted')], ['resolved', t('फर्छ्योट', 'Resolved')]]);
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('listPreview').textContent = list.length === DATA.records.length ? t('प्रिभ्यु', 'Preview') : t('फिल्टर अनुसार प्रिभ्यु', 'Preview filtered');
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.code) + '</strong><small>' + esc(showBS ? r.bs : r.date) + '</small></header>'
        + '<h4>' + esc(r.name) + '</h4><small>' + esc([kindName(r.kind), r.party, r.reference, r.dueBs ? t('तिर्ने म्याद: ', 'Due: ') + (showBS ? r.dueBs : r.due) : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics">' + values(r).map(([k, v]) => '<div><small>' + esc(k) + '</small><strong>' + esc(v) + '</strong></div>').join('') + '</div>'
        + '<footer><span class="badge-pos ' + (r.status === 'resolved' ? 'paid' : r.status === 'review' || r.overdue ? 'overdue' : '') + '">' + esc(statusName(r)) + (r.overdue ? ' · ' + t('म्याद नाघेको', 'overdue') : '') + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button> <button type="button" data-work="' + r.id + '">' + t('कारबाही', 'Actions') + '</button> ' : '')
        + (DATA.can.delete && !r.links.length ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new registration.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), w = e.target.closest('[data-work]'), ed = e.target.closest('[data-edit]');
    if (v) view(find(v.dataset.view)); if (w) openAction('evidence', w.dataset.work); if (ed) openAction('update', ed.dataset.edit);
};
function viewHtml(r) {
    const rows = [[t('प्रकार', 'Type'), kindName(r.kind)], [t('मिति', 'Date'), r.bs + ' (' + r.date + ')'], [t('व्यक्ति / संस्था', 'Party'), [r.party, r.partyCode].filter(Boolean).join(' · ')], [t('तिर्ने म्याद', 'Due date'), r.dueBs], [t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number'), r.reference], [t('विवरण / प्रयोजन', 'Description / purpose'), r.description], [t('निर्णय', 'Decision'), r.minute], [t('अवस्था', 'Status'), statusName(r)]];
    return '<h2>' + esc(r.code + ' · ' + r.name) + '</h2><dl>' + rows.filter(([, x]) => x).map(([k, x]) => '<dt>' + esc(k) + '</dt><dd>' + esc(x) + '</dd>').join('') + '</dl>'
        + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('')
        + '<h3>' + t('जोडिएको हिसाबको अवस्था', 'Linked accounting status') + '</h3>' + values(r).map(([k, v]) => '<p>' + esc(k) + ' · ' + esc(v) + '</p>').join('')
        + (r.report.legacy ? '<p class="field-hint">' + t('पुरानो तरिकाले (बिल / प्रमाणबाट) फर्छ्योट भएको अभिलेख।', 'Settled under the older evidence-based method.') + '</p>' : '')
        + (r.report.invalid.length ? '<p class="field-hint">' + t('मिलेन: ', 'Does not fit: ') + esc(r.report.invalid.join(', ')) + '</p>' : '')
        + '<p class="field-hint">' + t('बिल / प्रमाण बुझाउनु मात्रै खर्च स्वीकृत वा फर्छ्योट भएको होइन। जोडिएको भौचर पोस्ट भएपछि हिसाब अद्यावधिक हुन्छ।', 'Submitting evidence does not approve or settle an expense. Balances update when a linked voucher is posted.') + '</p>'
        + '<h3>' + t('सम्बन्धित हिसाब / इतिहास', 'Linked accounting / history') + '</h3>'
        + (r.links.map(l => '<div class="hist"><b>' + esc(l.number) + '</b> · ' + esc(t(POSTINGS[l.action][0], POSTINGS[l.action][1])) + ' · ' + esc(l.bs) + ' · ' + money(l.amount) + ' <a href="' + esc(l.url) + '" target="_blank">↗</a></div>').join(''))
        + (r.evidence.map(s => '<div class="hist"><b>' + t('बिल / प्रमाण बुझाउने', 'Submit bill / evidence') + '</b> · ' + esc(s.bs) + (s.amount ? ' · ' + money(s.amount) : '') + (s.reference ? ' · ' + esc(s.reference) : '') + (s.description ? ' · ' + esc(s.description) : '') + (s.by ? ' · ' + esc(s.by) : '') + s.files.map(f => ' <a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join('') + '</div>').join(''))
        + (r.history.map(h => '<div class="hist"><b>' + t('दर्ता विवरण सच्याउने', 'Edit registered details') + '</b> · ' + esc(bsOf(h.date) || h.date) + ' · ' + esc(h.reason || '') + (h.by ? ' · ' + esc(h.by) : '') + '</div>').join(''))
        + (!r.links.length && !r.evidence.length && !r.history.length ? '<p class="field-hint">' + t('अहिलेसम्म छैन।', 'None yet.') + '</p>' : '');
}
function sheet(body) {
    return '<!doctype html><html><head><meta charset="utf-8"><title>' + esc(t('पेश्की / धरौटी', 'Advances & Deposits')) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:28px;color:#222;font-size:13px}h2{color:#741128;margin:0 0 8px}h3{color:#741128;font-size:14px;margin:12px 0 4px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}dd{margin:0}.hist{border-top:1px solid #ddd;padding:5px 0}p{margin:3px 0}a{display:none}section+section{border-top:2px solid #741128;margin-top:18px;padding-top:12px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:4px 6px;text-align:left}td.n{text-align:right}</style></head><body>' + body + '</body></html>';
}
let viewing = null;
function view(r) {
    viewing = r;
    $('viewContent').innerHTML = viewHtml(r);
    $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('viewDialog').showModal();
}
$('closeView').onclick = () => $('viewDialog').close();
$('printView').onclick = () => { if (!viewing) return; $('viewDialog').close(); NCPreview.open(null, sheet('<section>' + viewHtml(viewing) + '</section>')); };
$('listPreview').onclick = () => {
    const list = filtered();
    const head = [t('कोड', 'Code'), t('नाम / विषय', 'Name / subject'), t('प्रकार', 'Type'), t('मिति', 'Date'), t('व्यक्ति / संस्था', 'Party'), t('दर्ता रकम', 'Registered'), t('जोडिएको प्राप्ति / भुक्तानी', 'Linked'), t('फर्छ्योट भएको', 'Settled'), t('फिर्ता भएको', 'Refunded'), t('बाँकी रकम', 'Outstanding'), t('अवस्था', 'Status')];
    NCPreview.open(null, sheet('<h2>' + esc(t('पेश्की / धरौटी अभिलेख', 'Advance / deposit records')) + '</h2><p>' + esc(t('अभिलेख: ', 'Records: ') + list.length) + '</p><table><tr>' + head.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr>'
        + list.map(r => '<tr><td>' + esc(r.code) + '</td><td>' + esc(r.name) + '</td><td>' + esc(kindName(r.kind)) + '</td><td>' + esc(r.bs) + '</td><td>' + esc(r.party || '') + '</td>' + [r.report.registered, r.report.original, r.report.settled, r.report.refunded, r.report.balance].map(v => '<td class="n">' + money(v) + '</td>').join('') + '<td>' + esc(statusName(r)) + '</td></tr>').join('') + '</table>'));
};
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fKind').onchange = () => { F.kind = $('fKind').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.kind = F.state = ''; $('fq').value = $('fKind').value = $('fState').value = ''; period.reset(); paintRecords(); };
$('csv').onclick = () => {
    const head = [t('कोड', 'Code'), t('नाम', 'Name'), t('प्रकार', 'Type'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('दर्ता रकम', 'Registered'), t('जोडिएको प्राप्ति / भुक्तानी', 'Linked receipt / payment'), t('फर्छ्योट भएको', 'Settled'), t('फिर्ता भएको', 'Refunded'), t('बाँकी रकम', 'Outstanding'), t('तिर्ने म्याद', 'Due'), t('सन्दर्भ', 'Reference'), t('अवस्था', 'Status')];
    const rows = filtered().map(r => [r.code, r.name, kindName(r.kind), r.date, r.party || '', r.report.registered, r.report.original, r.report.settled, r.report.refunded, r.report.balance, r.due || '', r.reference || '', statusName(r)]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'advances-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(true); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
if ($('entryForm')) dates.date.set(today());
render();
if (window.NCDrafts && $('entryForm')) NCDrafts.init({form: $('entryForm'), onOpen: d => { openAction(d.data._action || 'create', d.data._record); NCDrafts.fill($('entryForm'), d.data); if (d.data.date) dates.date.set(d.data.date); if (d.data.due_date) dates.due.set(d.data.due_date); $('entryForm').querySelector('input[name=draft_id]').value = d.id; }, onNew: () => openAction('create')});
if ($('entryForm') && DATA.old && DATA.old._action) {
    openAction(DATA.old._action, DATA.old._record);
    for (const [k, v] of Object.entries(DATA.old)) { const el = $('entryForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'file' && !(el instanceof RadioNodeList) && typeof v === 'string') el.value = v; }
    if (DATA.old.date) dates.date.set(DATA.old.date); if (DATA.old.due_date) dates.due.set(DATA.old.due_date);
    if (DATA.old.account) { $('f-money').value = DATA.old.account; $('f-expense').value = DATA.old.account; }
}
/* ?record=<id> (the vouchers page's "फर्छ्योट गर्नुहोस् →"): open that record — its next settling step when one is open to it, else its details. */
(() => {
    const id = new URLSearchParams(location.search).get('record'), r = id && find(id);
    if (!r || (DATA.old && DATA.old._action)) return;
    const next = $('entryForm') && DATA.can.edit ? ['expense-settlement', 'refund', 'advance-post', 'evidence'].find(a => eligible(a, r)) : null;
    if (next) openAction(next, r.id); else view(r);
})();
})();
</script>
@endpush
