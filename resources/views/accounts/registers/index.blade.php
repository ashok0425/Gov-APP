@extends('layout.master')
{{--
    लेखापरीक्षण / बेरुजु / असुली (Audit / findings / recoveries), as in the
    Nepal Connect reference: figures, three tabs (audit reports, findings,
    recoveries), "+ new" for the tab, and the records with view, evidence /
    response, collection, resolution, edit, and "create finding" /
    "create recovery" from the record above it. Assets are kept on a fourth
    tab where the assets & supplies module is off.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncaud .tabs{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 14px}
.ncaud .tabs button{border:0;font-weight:700}
.ncaud .tabs button[aria-pressed=true]{background:#741128;color:#fff}
.ncaud-dlg{width:min(96vw,680px)}
.ncaud-dlg h2{color:#741128}.ncaud-dlg h3{color:#741128;font-size:16px;margin:12px 0 6px}
.ncaud-dlg dl{display:grid;grid-template-columns:36% 1fr;gap:4px 12px}.ncaud-dlg dt{color:#741128;font-weight:600}.ncaud-dlg dd{margin:0;white-space:pre-wrap}
.ncaud-dlg .hist{border-top:1px solid #eadde3;padding:6px 0;font-size:14px}
.ncaud-dlg .fields{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
@media(max-width:640px){.ncaud-dlg .fields{grid-template-columns:1fr}}
</style>

<div class="ncpos ncbill ncaud" id="ncaud">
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
        <div class="tabs" id="tabs"></div>

        @if ($can['create'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.registers.store') }}" enctype="multipart/form-data" hidden>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="kind" value="irregularity">
                <input type="hidden" name="full" value="1">
                <input type="hidden" name="record_type" id="recordType" value="audit">
                <input type="hidden" name="editing" id="editing">
                <section class="edit-banner" id="editBanner" hidden><div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div></section>
                <section class="bcard customer-section">
                    <div class="fields">
                        <div data-for="finding recovery"><label for="f-parent" id="lParent"></label><select id="f-parent" name="parent_id"></select></div>
                        <div data-for="audit finding recovery"><label for="f-title" id="lTitle"></label><input id="f-title" name="title" maxlength="255" required></div>
                        <div data-for="audit finding recovery"><label for="f-date" id="lDate"></label><input type="date" id="f-date" name="date" required><small class="field-hint" id="dateBs"></small></div>
                        <div data-for="audit"><label for="f-fy" id="lFy"></label><input id="f-fy" name="fiscal_year" maxlength="20" placeholder="२०८२/८३"></div>
                        <div data-for="audit"><label for="f-atype" id="lAtype"></label><select id="f-atype" name="audit_type" data-no-search></select></div>
                        <div data-for="audit"><label for="f-auditor" id="lAuditor"></label><input id="f-auditor" name="auditor" maxlength="255"></div>
                        <div data-for="audit"><label for="f-rdate" id="lRdate"></label><input type="date" id="f-rdate" name="report_date"></div>
                        <div data-for="finding recovery"><label for="f-resp" id="lResp"></label><input id="f-resp" name="responsible" maxlength="255"></div>
                        <div data-for="finding recovery"><label for="f-amount" id="lAmount"></label><input type="number" id="f-amount" name="amount" min="0" step="0.01" inputmode="decimal"></div>
                        <div data-for="finding recovery"><label for="f-deadline" id="lDeadline"></label><input type="date" id="f-deadline" name="deadline"></div>
                        <div data-for="audit" style="grid-column:1/-1"><label for="f-findings" id="lFindings"></label><textarea id="f-findings" name="findings" rows="3"></textarea></div>
                        <div data-for="audit" style="grid-column:1/-1"><label for="f-recs" id="lRecs"></label><textarea id="f-recs" name="recommendations" rows="2"></textarea></div>
                        <div data-for="audit finding recovery" style="grid-column:1/-1"><label for="f-note" id="lNote"></label><textarea id="f-note" name="note" rows="2" maxlength="1000"></textarea></div>
                        <div data-for="audit finding recovery" id="filesWrap" style="grid-column:1/-1"><label for="f-files" id="lFiles"></label><input type="file" id="f-files" name="files[]" multiple accept="image/*,.pdf,.doc,.docx,.xlsx"></div>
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
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg ncaud-dlg"><div id="viewContent"></div><div class="dialog-actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div></dialog>
@if ($can['edit'])
<dialog id="eventDialog" class="ncpos-dlg ncaud-dlg">
    <form method="POST" id="eventForm" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="action" id="evAction">
        <h2 id="evTitle"></h2>
        <div class="fields">
            <div><label for="ev-date" id="lEvDate"></label><input type="date" id="ev-date" name="date" required></div>
            <div id="evAmountWrap"><label for="ev-amount" id="lEvAmount"></label><input type="number" id="ev-amount" name="amount" min="0.01" step="0.01"></div>
            <div><label for="ev-ref" id="lEvRef"></label><input id="ev-ref" name="reference" maxlength="100"></div>
            <div style="grid-column:1/-1"><label for="ev-desc" id="lEvDesc"></label><textarea id="ev-desc" name="description" rows="3"></textarea></div>
            <div style="grid-column:1/-1"><label for="ev-files" id="lEvFiles"></label><input type="file" id="ev-files" name="files[]" multiple accept="image/*,.pdf,.doc,.docx,.xlsx"></div>
        </div>
        <p class="field-hint" id="evHint"></p>
        <div class="dialog-actions"><button type="button" id="evClose"></button><button class="primary" id="evSave"></button></div>
    </form>
</dialog>
@endif
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    assets: @json($assets),
    assetsMoved: @json($assetsMoved),
    can: @json($can),
    old: @json($oldInput ?: null),
    store: @json(route('accounts.registers.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, tab = 'audit', editing = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const TYPES = {audit: ['लेखापरीक्षण', 'Audit'], finding: ['बेरुजु / कैफियत', 'Findings'], recovery: ['असुली', 'Recoveries']};
const ATYPES = {internal: ['आन्तरिक', 'Internal'], external: ['बाह्य', 'External'], other: ['अन्य', 'Other']};
const STATUS = {open: ['खुला', 'Open'], evidence: ['प्रमाण / जवाफ बुझाइएको', 'Evidence / response submitted'], review: ['समीक्षामा', 'Under review'], resolved: ['फर्छ्योट', 'Resolved']};
const EVENTS = {evidence: ['प्रमाण / जवाफ बुझाउने', 'Submit evidence / response'], collection: ['असुली रकम प्राप्त', 'Collection received'], resolution: ['फर्छ्योट अभिलेख', 'Record resolution']};
const st = r => r.type === 'recovery' ? (r.status === 'resolved' ? t('पूरा असुल', 'Fully recovered') : t('असुली बाँकी', 'Recovery outstanding')) : t(STATUS[r.status][0], STATUS[r.status][1]);
const find = id => DATA.records.find(r => String(r.id) === String(id));

let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('लेखापरीक्षण / बेरुजु / असुली', 'Audit / Findings / Recoveries');
    $('pageHint').textContent = t('जाँच, निर्णयबाट कायम असुलयोग्य रकम, किस्ता असुली र फर्छ्योट।', 'Investigation, assessed recoveries, instalment collections and resolution.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, rec = R.filter(r => r.type === 'recovery');
    $('metrics').innerHTML = [[t('जम्मा अभिलेख', 'Total records'), R.length, ''], [t('खुला / बाँकी', 'Open / outstanding'), R.filter(r => r.status !== 'resolved').length, ''], [t('असुल भएको', 'Recovered'), money(rec.reduce((n, r) => n + r.collected, 0)) + ' / ' + money(rec.reduce((n, r) => n + r.amount, 0)), 'received']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    const tabs = [...Object.entries(TYPES), ...(DATA.assetsMoved ? [] : [['asset', ['सम्पत्ति', 'Assets']]])];
    $('tabs').innerHTML = tabs.map(([k, [ne, en2]]) => '<button type="button" data-tab="' + k + '" aria-pressed="' + (k === tab) + '">' + esc(t(ne, en2)) + '</button>').join('');
    if ($('begin')) { $('begin').hidden = tab === 'asset'; $('beginLabel').textContent = tab === 'audit' ? t('नयाँ लेखापरीक्षण', 'New audit') : tab === 'finding' ? t('नयाँ बेरुजु / कैफियत', 'New finding') : t('नयाँ असुली', 'New recovery'); }
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
$('tabs').onclick = e => { const b = e.target.closest('[data-tab]'); if (b) { tab = b.dataset.tab; if ($('entryForm') && !editing) $('entryForm').hidden = true; render(); } };

/* ---------- The form ---------- */
function paintForm() {
    if (!$('entryForm')) return;
    const type = editing ? editing.type : (tab === 'asset' ? 'audit' : tab);
    $('recordType').value = type;
    document.querySelectorAll('#entryForm [data-for]').forEach(el => { el.hidden = !el.dataset.for.split(' ').includes(type); el.querySelectorAll('input,select,textarea').forEach(i => i.disabled = el.hidden); });
    $('filesWrap').hidden = !!editing; $('f-files').disabled = !!editing;
    const parents = type === 'finding' ? DATA.records.filter(r => r.type === 'audit') : DATA.records.filter(r => r.type === 'finding');
    const pv = $('f-parent').value; $('f-parent').innerHTML = '<option value="">' + esc(t('— छान्नुहोस् —', '— Select —')) + '</option>' + parents.map(r => '<option value="' + r.id + '">' + esc(r.title + ' · ' + r.bs) + '</option>').join(''); $('f-parent').value = pv;
    const av = $('f-atype').value; $('f-atype').innerHTML = Object.entries(ATYPES).map(([k, v]) => '<option value="' + k + '">' + esc(t(v[0], v[1])) + '</option>').join(''); $('f-atype').value = av || 'internal';
    $('lParent').textContent = type === 'finding' ? t('स्रोत लेखापरीक्षण — भए मात्र', 'Source audit — optional') : t('स्रोत बेरुजु — भए मात्र', 'Source finding — optional');
    $('lTitle').textContent = t('विषय *', 'Subject *'); $('lDate').textContent = t('मिति *', 'Date *');
    $('lFy').textContent = t('आर्थिक वर्ष *', 'Fiscal year *'); $('lAtype').textContent = t('लेखापरीक्षणको प्रकार *', 'Audit type *'); $('lAuditor').textContent = t('लेखापरीक्षक / निकाय *', 'Auditor / organization *'); $('lRdate').textContent = t('प्रतिवेदन मिति', 'Report date');
    $('lResp').textContent = t('जिम्मेवार व्यक्ति / पक्ष', 'Responsible party'); $('lAmount').textContent = type === 'recovery' ? t('निर्णयअनुसार असुल गर्नुपर्ने रकम *', 'Decision amount *') : t('सम्बन्धित रकम *', 'Related amount *'); $('lDeadline').textContent = t('फर्छ्योट गर्ने म्याद', 'Deadline');
    $('lFindings').textContent = t('मुख्य कैफियत / बेरुजु *', 'Findings *'); $('lRecs').textContent = t('सुझाव', 'Recommendations'); $('lNote').textContent = t('विवरण', 'Description');
    $('lFiles').textContent = t('प्रतिवेदन / प्रमाण — ५ वटासम्म, प्रति फाइल २ MB', 'Report / evidence — up to 5 files, 2 MB each');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + editing.title : '';
}
function fill(r) {
    $('f-parent').value = r.parent || ''; $('f-title').value = r.title || ''; $('f-date').value = r.date || today(); $('f-date').oninput();
    $('f-fy').value = r.fiscalYear || ''; $('f-atype').value = r.auditType || 'internal'; $('f-auditor').value = r.auditor || ''; $('f-rdate').value = r.reportDate || '';
    $('f-resp').value = r.responsible || ''; $('f-amount').value = r.amount || ''; $('f-deadline').value = r.deadline || '';
    $('f-findings').value = r.findings || ''; $('f-recs').value = r.recommendations || ''; $('f-note').value = r.description || '';
}
function openNew(type, parent) {
    editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('entryForm').action = DATA.store; $('formMethod').value = 'POST';
    if (type) tab = type; render(); fill({parent: parent ? parent.id : '', title: parent ? parent.title : '', responsible: parent ? parent.responsible : '', amount: parent && type === 'recovery' ? parent.amount - (parent.collected || 0) : ''});
    $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('entryForm').scrollIntoView({behavior: 'smooth'});
}
function startEdit(r) { editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('entryForm').action = r.update; $('formMethod').value = 'PUT'; paintForm(); fill(r); $('entryForm').hidden = false; $('entryForm').scrollIntoView({behavior: 'smooth'}); }
if ($('entryForm')) {
    $('begin').onclick = () => { if (editing || $('entryForm').hidden) openNew(); else { $('entryForm').hidden = true; $('begin').setAttribute('aria-expanded', 'false'); } };
    $('cancelEdit').onclick = () => { editing = null; $('editBanner').hidden = true; $('entryForm').hidden = true; paintForm(); };
    $('f-date').oninput = () => { $('dateBs').textContent = bsOf($('f-date').value) ? t('वि.सं. ', 'BS ') + bsOf($('f-date').value) : ''; };
}

/* ---------- Records ---------- */
const F = {q: '', state: ''};
function filtered() {
    if (tab === 'asset') return DATA.assets.filter(a => NCSearch.match([a.title, a.responsible, a.note].join(' '), F.q));
    return DATA.records.filter(r => r.type === tab && NCSearch.match([r.title, r.auditor, r.findings, r.responsible, r.description, r.fiscalYear].join(' '), F.q) && (!F.state || r.status === F.state));
}
function paintRecords() {
    $('recordsTitle').textContent = (tab === 'asset' ? t('सम्पत्ति', 'Assets') : t(TYPES[tab][0], TYPES[tab][1])) + ' · ' + t('अभिलेख', 'records');
    $('fqLabel').textContent = t('विषय / पक्ष', 'Subject / party'); $('fq').placeholder = t('खोज्नुहोस्', 'Search'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    const v = $('fState').value; $('fState').innerHTML = [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATUS).map(k => [k, t(STATUS[k][0], STATUS[k][1])])].map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); $('fState').value = v;
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    if (tab === 'asset') {
        $('results').innerHTML = list.map(a => '<article class="archive-card"><header><strong>' + esc(a.title) + '</strong><small>' + esc(a.bs) + '</small></header><small>' + esc([a.responsible, a.note].filter(Boolean).join(' · ')) + '</small><div class="archive-metrics"><div><small>' + t('मूल्य', 'Value') + '</small><strong>' + money(a.amount) + '</strong></div></div><footer><span class="badge-pos ' + (a.cleared ? 'overdue' : 'paid') + '">' + esc(a.cleared ? t('हटाइएको ', 'Written off ') + a.cleared : t('राखिएको', 'Held')) + '</span><div>'
            + (DATA.can.edit && !a.cleared ? '<form method="POST" action="' + esc(a.clear) + '" style="display:inline"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><button>' + t('हटाउनुहोस्', 'Write off') + '</button></form> ' : '')
            + (DATA.can.delete ? '<form method="POST" action="' + esc(a.destroy) + '" style="display:inline" onsubmit="return confirm(\'?\')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '') + '</div></footer></article>').join('') || '<p>' + t('अभिलेख छैन।', 'No records.') + '</p>';
        return;
    }
    $('results').innerHTML = list.map(r => {
        const linked = DATA.records.filter(x => x.parent === r.id);
        const meta = r.type === 'audit' ? [r.fiscalYear, ATYPES[r.auditType] ? t(ATYPES[r.auditType][0], ATYPES[r.auditType][1]) : '', r.auditor] : [r.parentTitle ? '← ' + r.parentTitle : '', r.responsible, r.deadlineBs ? t('म्याद: ', 'Deadline: ') + r.deadlineBs : ''];
        const values = r.type === 'audit' ? [[t('जोडिएका बेरुजु', 'Linked findings'), linked.length]] : r.type === 'finding' ? [[t('सम्बन्धित रकम', 'Related amount'), money(r.amount)], [t('जोडिएका असुली', 'Linked recoveries'), linked.length]] : [[t('निर्णय रकम', 'Decision amount'), money(r.amount)], [t('असुल', 'Collected'), money(r.collected)], [t('बाँकी', 'Outstanding'), money(r.amount - r.collected)]];
        return '<article class="archive-card"><header><strong>' + esc(r.title) + '</strong><small>' + esc(r.bs) + '</small></header><small>' + esc(meta.filter(Boolean).join(' · ')) + '</small>'
            + '<div class="archive-metrics">' + values.map(([k, x]) => '<div><small>' + esc(k) + '</small><strong>' + esc(x) + '</strong></div>').join('') + '</div>'
            + '<footer><span class="badge-pos ' + (r.status === 'resolved' ? 'paid' : r.overdue ? 'overdue' : '') + '">' + esc(st(r)) + (r.overdue ? ' · ' + t('म्याद नाघेको', 'overdue') : '') + '</span><div>'
            + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
            + (DATA.can.edit && r.status !== 'resolved' ? '<button type="button" data-ev="evidence" data-id="' + r.id + '">' + t('प्रमाण / जवाफ', 'Evidence') + '</button> ' + (r.type === 'recovery' ? '<button type="button" data-ev="collection" data-id="' + r.id + '">' + t('असुली', 'Collection') + '</button> ' : '') + '<button type="button" data-ev="resolution" data-id="' + r.id + '">' + t('फर्छ्योट', 'Resolve') + '</button> ' : '')
            + (DATA.can.create && r.type === 'audit' ? '<button type="button" data-child="finding" data-id="' + r.id + '">' + t('बेरुजु बनाउनुहोस्', 'Create finding') + '</button> ' : '')
            + (DATA.can.create && r.type === 'finding' ? '<button type="button" data-child="recovery" data-id="' + r.id + '">' + t('असुली बनाउनुहोस्', 'Create recovery') + '</button> ' : '')
            + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button> ' : '')
            + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
            + '</div></footer></article>';
    }).join('') || '<p>' + t('मिल्ने अभिलेख छैन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ev = e.target.closest('[data-ev]'), ch = e.target.closest('[data-child]'), ed = e.target.closest('[data-edit]');
    if (v) view(find(v.dataset.view));
    if (ev) openEvent(find(ev.dataset.id), ev.dataset.ev);
    if (ch) openNew(ch.dataset.child, find(ch.dataset.id));
    if (ed) startEdit(find(ed.dataset.edit));
};
function openEvent(r, action) {
    if (!$('eventForm')) return;
    $('eventForm').reset(); $('eventForm').action = r.event; $('evAction').value = action; $('ev-date').value = today();
    $('evTitle').textContent = t(EVENTS[action][0], EVENTS[action][1]) + ' — ' + r.title;
    $('evAmountWrap').hidden = action !== 'collection'; $('ev-amount').disabled = action !== 'collection'; $('ev-amount').max = Math.max(0.01, r.amount - r.collected);
    $('lEvDate').textContent = t('मिति *', 'Date *'); $('lEvAmount').textContent = t('प्राप्त रकम *', 'Amount received *'); $('lEvRef').textContent = t('सन्दर्भ / रसिद नम्बर', 'Reference / receipt no.');
    $('lEvDesc').textContent = action === 'resolution' ? t('फर्छ्योटको विवरण / निर्णय *', 'Resolution / decision *') : t('विवरण', 'Description'); $('ev-desc').required = action === 'resolution';
    $('lEvFiles').textContent = t('प्रमाण — ५ वटासम्म, प्रति फाइल २ MB', 'Evidence — up to 5 files, 2 MB each');
    $('evHint').textContent = action === 'collection' ? t('रकम दैनिक कारोबारबाट प्राप्त गरी यहाँ जोड्नुहोस्। बाँकी: रु. ', 'Receive the money through daily transactions and link it here. Outstanding: Rs. ') + money(r.amount - r.collected) : '';
    $('evClose').textContent = t('बन्द', 'Close'); $('evSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    $('eventDialog').showModal();
}
if ($('evClose')) $('evClose').onclick = () => $('eventDialog').close();
function view(r) {
    const rows = r.type === 'audit'
        ? [[t('आर्थिक वर्ष', 'Fiscal year'), r.fiscalYear], [t('प्रकार', 'Audit type'), ATYPES[r.auditType] ? t(ATYPES[r.auditType][0], ATYPES[r.auditType][1]) : ''], [t('लेखापरीक्षक', 'Auditor'), r.auditor], [t('प्रतिवेदन मिति', 'Report date'), r.reportDate ? bsOf(r.reportDate) || r.reportDate : ''], [t('कैफियत', 'Findings'), r.findings], [t('सुझाव', 'Recommendations'), r.recommendations]]
        : [[t('स्रोत', 'Source'), r.parentTitle], [t('जिम्मेवार पक्ष', 'Responsible party'), r.responsible], [t('रकम', 'Amount'), money(r.amount)], ...(r.type === 'recovery' ? [[t('असुल', 'Collected'), money(r.collected)], [t('बाँकी', 'Outstanding'), money(r.amount - r.collected)]] : []), [t('म्याद', 'Deadline'), r.deadlineBs]];
    $('viewContent').innerHTML = '<h2>' + esc(r.title) + '</h2><p>' + esc(t(TYPES[r.type][0], TYPES[r.type][1]) + ' · ' + r.bs + ' · ' + st(r)) + '</p><dl>' + [...rows, [t('विवरण', 'Description'), r.description], [t('निर्णय', 'Decision'), r.minute]].filter(([, x]) => x).map(([k, x]) => '<dt>' + esc(k) + '</dt><dd>' + esc(x) + '</dd>').join('') + '</dl>'
        + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('')
        + '<h3>' + t('प्रमाण, जवाफ र फर्छ्योट', 'Evidence, responses and resolution') + '</h3>' + (r.events.map(e => '<div class="hist"><b>' + esc(t(EVENTS[e.action][0], EVENTS[e.action][1])) + '</b> · ' + esc(e.bs) + (e.amount ? ' · ' + money(e.amount) : '') + (e.reference ? ' · ' + esc(e.reference) : '') + (e.by ? ' · ' + esc(e.by) : '') + (e.description ? '<br>' + esc(e.description) : '') + e.files.map(f => ' <a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join('') + '</div>').join('') || '<p class="field-hint">' + t('अहिलेसम्म छैन।', 'None yet.') + '</p>');
    $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('viewDialog').showModal();
}
$('closeView').onclick = () => $('viewDialog').close();
$('printView').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Audit</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:24px}dl{display:grid;grid-template-columns:32% 1fr;gap:4px}dt{font-weight:700}dd{margin:0;white-space:pre-wrap}.hist{border-top:1px solid #ddd;padding:5px 0}</style>' + $('viewContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.state = ''; $('fq').value = $('fState').value = ''; paintRecords(); };
$('csv').onclick = () => {
    const head = [t('प्रकार', 'Type'), t('विषय', 'Subject'), t('मिति', 'Date'), t('आर्थिक वर्ष', 'Fiscal year'), t('लेखापरीक्षक', 'Auditor'), t('जिम्मेवार', 'Responsible'), t('रकम', 'Amount'), t('असुल', 'Collected'), t('अवस्था', 'Status')];
    const rows = tab === 'asset' ? [] : filtered().map(r => [t(TYPES[r.type][0], TYPES[r.type][1]), r.title, r.date, r.fiscalYear || '', r.auditor || '', r.responsible || '', r.amount, r.collected, st(r)]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'audit-' + tab + '-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
if ($('entryForm') && DATA.old && DATA.old.full) {
    const r = DATA.old.editing ? find(DATA.old.editing) : null;
    if (r) { tab = r.type; startEdit(r); } else { tab = DATA.old.record_type || 'audit'; openNew(tab); }
    for (const [k, v] of Object.entries(DATA.old)) { const el = $('entryForm').elements.namedItem(k); if (el && el.type !== 'hidden' && el.type !== 'file' && typeof v === 'string') el.value = v; }
}
})();
</script>
@endpush
