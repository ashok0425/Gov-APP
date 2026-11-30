@extends('layout.master')
{{--
    पेश्की / धरौटी (Advances & deposits), as in the Nepal Connect reference:
    figures, "+ new registration / action" (register; hand in a bill or
    evidence; correct the details), and the records with the original
    amount, what is still unsettled, view and actions.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncadv-dlg{width:min(96vw,640px)}
.ncadv-dlg h2{color:#741128}.ncadv-dlg h3{color:#741128;font-size:16px;margin:12px 0 6px}
.ncadv-dlg dl{display:grid;grid-template-columns:38% 1fr;gap:4px 12px}.ncadv-dlg dt{color:#741128;font-weight:600}.ncadv-dlg dd{margin:0}
.ncadv-dlg .hist{border-top:1px solid #eadde3;padding:6px 0;font-size:14px}
.ncadv .hint-box{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:14px;color:#581e2b;margin:0 0 10px}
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

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.advances.store') }}" enctype="multipart/form-data" hidden>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="_action" id="actionField" value="create">
                <input type="hidden" name="_record" id="recordField">
                <section class="bcard customer-section">
                    <div class="fields">
                        <div><label for="action" id="lAction"></label><select id="action" data-no-search></select></div>
                        <div id="recordWrap" hidden><label for="record" id="lRecord"></label><select id="record"></select></div>
                    </div>
                    <p class="hint-box" id="actionHint"></p>
                    <div class="fields" id="fields">
                        <div data-for="create update"><label for="f-name" id="lName"></label><input id="f-name" name="name" maxlength="255"></div>
                        <div data-for="create evidence update"><label for="f-date" id="lDate"></label><input type="date" id="f-date" name="date"><small class="field-hint" id="dateBs"></small></div>
                        <div data-for="create"><label for="f-kind" id="lKind"></label><select id="f-kind" name="kind" data-no-search></select></div>
                        <div data-for="create update"><label for="f-party" id="lParty"></label><select id="f-party" name="party_id"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select></div>
                        <div data-for="create evidence"><label for="f-amount" id="lAmount"></label><input type="number" id="f-amount" name="amount" min="0" step="0.01" inputmode="decimal"><small class="field-hint" id="leftNote"></small></div>
                        <div data-for="create update"><label for="f-due" id="lDue"></label><input type="date" id="f-due" name="due_date"></div>
                        <div data-for="create evidence update"><label for="f-ref" id="lRef"></label><input id="f-ref" name="reference" maxlength="100"></div>
                        @if (count($agreements))<div data-for="create update"><label for="f-agr" id="lAgr"></label><select id="f-agr" name="agreement_id"><option value=""></option>@foreach ($agreements as [$id, $label])<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></div>@endif
                        <div data-for="create update" style="grid-column:1/-1"><label for="f-purpose" id="lPurpose"></label><textarea id="f-purpose" name="purpose" rows="2" maxlength="255"></textarea></div>
                        <div data-for="evidence" style="grid-column:1/-1"><label for="f-desc" id="lDesc"></label><textarea id="f-desc" name="description" rows="2" maxlength="255"></textarea></div>
                        <div data-for="create evidence" style="grid-column:1/-1"><label for="f-files" id="lFiles"></label><input type="file" id="f-files" name="files[]" multiple accept="image/*,.pdf,.doc,.docx,.xlsx"></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="cart-actions" style="grid-template-columns:1fr;padding:14px 0 0"><button type="submit" class="primary" id="save"></button></div>
                </section>
            </form>
        @endif

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fKindLabel"></span><select id="fKind" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>
<dialog id="viewDialog" class="ncpos-dlg ncadv-dlg"><div id="viewContent"></div><div class="dialog-actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div></dialog>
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
const KINDS = {given: ['दिएको पेश्की', 'Advance given'], received: ['लिएको पेश्की', 'Advance received'], 'deposit-given': ['दिएको धरौटी', 'Deposit given'], 'deposit-held': ['लिएको धरौटी', 'Deposit held']};
const ACTIONS = {create: ['नयाँ दर्ता', 'New registration'], evidence: ['बिल / प्रमाण बुझाउने', 'Submit bill / evidence'], update: ['दर्ता विवरण सच्याउने', 'Edit registered details']};
const kindName = k => KINDS[k] ? t(KINDS[k][0], KINDS[k][1]) : k;
const find = id => DATA.records.find(r => String(r.id) === String(id));

let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('पेश्की / धरौटी', 'Advances & Deposits');
    $('pageHint').textContent = t('पेश्की / धरौटी दर्ता, बुझाएको बिल / प्रमाण र जोडिएको हिसाबको अवस्था।', 'Advance / deposit records, submitted evidence and linked accounting status.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, open = R.filter(r => r.unsettled > 0.004);
    $('metrics').innerHTML = [[t('जम्मा अभिलेख', 'Total records'), R.length, ''], [t('सक्रिय / खुला', 'Active / open'), open.length, ''], [t('फर्छ्योट बाँकी', 'Unsettled'), money(open.reduce((n, r) => n + r.unsettled, 0)), 'received']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता / कारबाही', 'New registration / action');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- The form: register, hand in evidence, or correct ---------- */
function paintForm(keep) {
    if (!$('entryForm')) return;
    const action = $('action').value || 'create', r = find($('record').value);
    $('lAction').textContent = t('के गर्ने?', 'Action'); $('lRecord').textContent = t('सम्बन्धित अभिलेख', 'Record');
    const av = $('action').value; $('action').innerHTML = Object.entries(ACTIONS).filter(([k]) => k === 'create' ? DATA.can.create : DATA.can.edit).map(([k, v]) => '<option value="' + k + '">' + esc(t(v[0], v[1])) + '</option>').join(''); $('action').value = av || $('action').options[0]?.value;
    const rv = $('record').value; $('record').innerHTML = '<option value="">' + esc(t('— अभिलेख छान्नुहोस् —', '— Select record —')) + '</option>' + DATA.records.filter(x => action !== 'evidence' || x.unsettled > 0.004).map(x => '<option value="' + x.id + '">' + esc(x.name + ' · ' + kindName(x.kind) + ' · ' + money(x.amount)) + '</option>').join(''); $('record').value = rv;
    $('recordWrap').hidden = action === 'create';
    document.querySelectorAll('#fields [data-for]').forEach(el => { el.hidden = !el.dataset.for.split(' ').includes(action); el.querySelectorAll('input,select,textarea').forEach(i => i.disabled = el.hidden); });
    const kv = $('f-kind').value; $('f-kind').innerHTML = Object.keys(KINDS).map(k => '<option value="' + k + '">' + esc(kindName(k)) + '</option>').join(''); $('f-kind').value = kv || 'given';
    $('lName').textContent = t('नाम / विषय *', 'Name / subject *'); $('lDate').textContent = t('मिति *', 'Date *'); $('lKind').textContent = t('प्रकार *', 'Type *');
    $('lParty').textContent = t('व्यक्ति / संस्था', 'Party'); $('f-party').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lAmount').textContent = action === 'evidence' ? t('यो बिल / प्रमाणले फर्छ्योट गर्ने रकम', 'Amount this bill / evidence settles') : t('रकम (रु.) *', 'Amount (Rs.) *');
    $('lDue').textContent = t('फर्छ्योट गर्ने म्याद', 'Due date'); $('lRef').textContent = t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number');
    if ($('lAgr')) { $('lAgr').textContent = t('सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'); $('f-agr').options[0].textContent = t('— छान्नुहोस् —', '— Select —'); }
    $('lPurpose').textContent = t('विवरण / प्रयोजन', 'Description / purpose'); $('lDesc').textContent = t('विवरण', 'Description');
    $('lFiles').textContent = t('प्रमाण / कागजात — ५ वटासम्म, प्रति फाइल २ MB', 'Evidence — up to 5 files, 2 MB each');
    $('actionHint').textContent = action === 'create' ? t('दर्ताले आफैँ नगद/बैंक बदल्दैन। रकम दिँदा/लिँदा दैनिक कारोबारबाट हिसाब गर्नुहोस्।', 'Registration does not move money. Record the cash / bank side in daily transactions.')
        : action === 'evidence' ? t('बुझाएको बिल वा प्रमाणले खुला रकम घटाउँछ; पूरा भएपछि फर्छ्योट हुन्छ।', 'Each bill or evidence handed in reduces what is open; once nothing is left it is settled.')
        : t('नाम, पक्ष, म्याद र सन्दर्भ मात्र सच्याइन्छ; रकम र प्रकार यथावत् रहन्छ।', 'Only the name, party, due date and reference change; the amount and type stay.');
    $('leftNote').textContent = action === 'evidence' && r ? t('बाँकी: रु. ', 'Unsettled: Rs. ') + money(r.unsettled) : '';
    if (action === 'evidence' && r) $('f-amount').max = r.unsettled; else $('f-amount').removeAttribute('max');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    if (!keep && action === 'update' && r) { $('f-name').value = r.name; $('f-date').value = r.date; $('f-party').value = r.partyId || ''; $('f-due').value = r.due || ''; $('f-ref').value = r.reference || ''; $('f-purpose').value = r.description || ''; if ($('f-agr')) $('f-agr').value = r.agreement || ''; }
    $('entryForm').action = action === 'create' ? DATA.store : (r ? (action === 'update' ? r.update : r.evidence) : DATA.store);
    $('formMethod').value = action === 'update' ? 'PUT' : 'POST'; $('actionField').value = action; $('recordField').value = $('record').value;
}
function openAction(action, id) { $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('action').value = action; paintForm(true); $('record').value = id || ''; paintForm(); if (!$('f-date').value || action !== 'update') $('f-date').value = action === 'update' ? $('f-date').value : today(); $('f-date').oninput(); $('entryForm').scrollIntoView({behavior: 'smooth'}); }
if ($('entryForm')) {
    $('begin').onclick = () => { $('entryForm').hidden = !$('entryForm').hidden; $('begin').setAttribute('aria-expanded', String(!$('entryForm').hidden)); };
    $('action').onchange = () => paintForm(); $('record').onchange = () => paintForm();
    $('f-date').oninput = () => { $('dateBs').textContent = bsOf($('f-date').value) ? t('वि.सं. ', 'BS ') + bsOf($('f-date').value) : ''; };
    $('entryForm').onsubmit = e => {
        const a = $('action').value, errors = [];
        if (a !== 'create' && !$('record').value) errors.push(t('सम्बन्धित अभिलेख छान्नुहोस्।', 'Choose the record.'));
        if (a !== 'evidence' && !$('f-name').value.trim()) errors.push(t('नाम राख्नुहोस्।', 'Enter the name.'));
        if (!$('f-date').value) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
        if (a === 'create' && !(Number($('f-amount').value) > 0)) errors.push(t('रकम राख्नुहोस्।', 'Enter the amount.'));
        if (errors.length) { e.preventDefault(); $('formErrors').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); }
    };
}

/* ---------- Records ---------- */
const F = {q: '', kind: '', state: ''};
function filtered() { return DATA.records.filter(r => NCSearch.match([r.name, r.party, r.reference, r.description].join(' '), F.q) && (!F.kind || r.kind === F.kind) && (!F.state || (F.state === 'open' ? r.unsettled > 0.004 : r.unsettled <= 0.004))); }
function paintRecords() {
    $('recordsTitle').textContent = t('पेश्की / धरौटी अभिलेख', 'Advance / deposit records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम / सन्दर्भ', 'Name / reference'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fKindLabel').textContent = t('प्रकार', 'Type'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    const fill = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fKind'), [['', t('सबै', 'All')], ...Object.keys(KINDS).map(k => [k, kindName(k)])]);
    fill($('fState'), [['', t('सबै', 'All')], ['open', t('खुला', 'Open')], ['settled', t('फर्छ्योट भएको', 'Settled')]]);
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(kindName(r.kind)) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.name) + '</h4><small>' + esc([r.party, r.reference, r.dueBs ? t('म्याद: ', 'Due: ') + r.dueBs : ''].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('मूल रकम', 'Original amount') + '</small><strong>' + money(r.amount) + '</strong></div><div><small>' + t('फर्छ्योट बाँकी', 'Unsettled') + '</small><strong>' + money(r.unsettled) + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.unsettled <= 0.004 ? 'paid' : r.overdue ? 'overdue' : '') + '">' + esc(r.unsettled <= 0.004 ? t('फर्छ्योट भएको', 'Settled') + (r.settled ? ' ' + r.settled : '') : r.overdue ? t('म्याद नाघेको', 'Overdue') : t('सक्रिय', 'Active')) + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit && r.unsettled > 0.004 ? '<button type="button" data-ev="' + r.id + '">' + t('बिल / प्रमाण', 'Evidence') + '</button> ' : '')
        + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
        + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new registration.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ev = e.target.closest('[data-ev]'), ed = e.target.closest('[data-edit]');
    if (v) view(find(v.dataset.view)); if (ev) openAction('evidence', ev.dataset.ev); if (ed) openAction('update', ed.dataset.edit);
};
function view(r) {
    const rows = [[t('प्रकार', 'Type'), kindName(r.kind)], [t('मिति', 'Date'), r.bs], [t('पक्ष', 'Party'), r.party], [t('मूल रकम', 'Original amount'), money(r.amount)], [t('फर्छ्योट बाँकी', 'Unsettled'), money(r.unsettled)], [t('म्याद', 'Due date'), r.dueBs], [t('सन्दर्भ', 'Reference'), r.reference], [t('विवरण', 'Description'), r.description], [t('निर्णय', 'Decision'), r.minute]];
    $('viewContent').innerHTML = '<h2>' + esc(r.name) + '</h2><dl>' + rows.filter(([, x]) => x).map(([k, x]) => '<dt>' + esc(k) + '</dt><dd>' + esc(x) + '</dd>').join('') + '</dl>' + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('')
        + '<h3>' + t('बुझाएको बिल / प्रमाण', 'Bills / evidence handed in') + '</h3>' + (r.settlements.map(s => '<div class="hist"><b>' + esc(s.bs) + '</b> · ' + money(s.amount) + (s.reference ? ' · ' + esc(s.reference) : '') + (s.description ? ' · ' + esc(s.description) : '') + (s.by ? ' · ' + esc(s.by) : '') + s.files.map(f => ' <a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join('') + '</div>').join('') || '<p class="field-hint">' + t('अहिलेसम्म छैन।', 'None yet.') + '</p>');
    $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('viewDialog').showModal();
}
$('closeView').onclick = () => $('viewDialog').close();
$('printView').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Advance</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}dl{display:grid;grid-template-columns:35% 1fr;gap:4px}dt{font-weight:700}.hist{border-top:1px solid #ddd;padding:5px 0}</style>' + $('viewContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fKind').onchange = () => { F.kind = $('fKind').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.kind = F.state = ''; $('fq').value = $('fKind').value = $('fState').value = ''; paintRecords(); };
$('csv').onclick = () => {
    const head = [t('नाम', 'Name'), t('प्रकार', 'Type'), t('मिति', 'Date'), t('पक्ष', 'Party'), t('रकम', 'Amount'), t('बाँकी', 'Unsettled'), t('म्याद', 'Due'), t('सन्दर्भ', 'Reference')];
    const rows = filtered().map(r => [r.name, kindName(r.kind), r.date, r.party || '', r.amount, r.unsettled, r.due || '', r.reference || '']);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'advances-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(true); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
if ($('entryForm')) { $('f-date').value = today(); $('f-date').oninput(); }
render();
if ($('entryForm') && DATA.old && DATA.old._action) {
    openAction(DATA.old._action, DATA.old._record);
    for (const [k, v] of Object.entries(DATA.old)) { const el = $('entryForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'file' && typeof v === 'string') el.value = v; }
}
})();
</script>
@endpush
