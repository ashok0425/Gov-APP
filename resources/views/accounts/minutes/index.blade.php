@extends('layout.master')
{{--
    बैठक / निर्णय पुस्तिका (Meetings & minutes), as in the Nepal Connect
    reference: figures, "+ new meeting / decision" (name, number, date,
    opening statement, attendance, proposals with decisions), and the
    records with view, edit, signed copy, approval and the minutes print.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncmeet .step{color:#741128;font-size:17px;margin:16px 0 8px}
.ncmeet .rows .row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) 38px;gap:8px;margin-bottom:8px}
.ncmeet .rows .item{display:grid;grid-template-columns:minmax(0,1fr) 38px;gap:8px;margin-bottom:10px;background:#fffbfc;border:1px solid #eadde3;border-radius:10px;padding:10px}
.ncmeet .rows .item textarea{min-height:60px}
.ncmeet .rows button{padding:4px;min-height:38px}
.ncmeet-dlg{width:min(96vw,680px)}
.ncmeet-dlg h2{color:#741128}.ncmeet-dlg h3{color:#741128;font-size:16px;margin:14px 0 6px}
.ncmeet-dlg .item{border-left:3px solid #eadde3;padding-left:8px;margin:6px 0}
.ncmeet-dlg table{width:100%;border-collapse:collapse;font-size:14px}.ncmeet-dlg th,.ncmeet-dlg td{border-bottom:1px solid #eadde3;padding:5px 7px;text-align:left}
</style>

<div class="ncpos ncbill ncmeet" id="ncmeet">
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
            <form id="meetForm" method="POST" action="{{ route('accounts.minutes.store') }}" hidden>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="full" value="1">
                <input type="hidden" name="editing" id="editing">
                <section class="edit-banner" id="editBanner" hidden><div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div></section>
                <section class="bcard customer-section">
                    <div class="fields">
                        <div><label for="title" id="lTitle"></label><input id="title" name="title" maxlength="255" required></div>
                        <div><label for="number" id="lNumber"></label><input id="number" name="number" maxlength="50" required></div>
                        <div><label for="date" id="lDate"></label><input type="date" id="date" name="date" required><small class="field-hint" id="dateBs"></small></div>
                        <div style="grid-column:1/-1"><label for="opening" id="lOpening"></label><textarea id="opening" name="opening" rows="3" required></textarea></div>
                    </div>
                    <h2 class="step" id="hAttend"></h2>
                    <div class="rows"><div id="attendees"></div><button type="button" id="addAttendee"></button></div>
                    <h2 class="step" id="hAgenda"></h2>
                    <div class="rows"><div id="agenda"></div><button type="button" id="addItem"></button></div>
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
                <label><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

<dialog id="viewDialog" class="ncpos-dlg ncmeet-dlg"><div id="viewContent"></div><div class="dialog-actions"><button type="button" id="closeView"></button></div></dialog>
@if ($can['edit'])
<dialog id="evidenceDialog" class="ncpos-dlg ncmeet-dlg">
    <form method="POST" id="evidenceForm" enctype="multipart/form-data">
        @csrf
        <h2 id="evTitle"></h2>
        <label for="evFiles" id="lEvFiles"></label><input type="file" id="evFiles" name="files[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf" required>
        <label style="display:flex;gap:8px;align-items:center;margin-top:10px;font-weight:600"><input type="checkbox" name="signed" value="1" style="width:auto;min-height:0"><span id="lEvSigned"></span></label>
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
    next: @json($next),
    can: @json($can),
    old: @json($oldInput ?: null),
    store: @json(route('accounts.minutes.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, editing = null, attendees = [], agenda = [];
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const STATE = {recorded: ['दर्ता भएको', 'Recorded'], approved: ['स्वीकृत', 'Approved']};

let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('बैठक / निर्णय पुस्तिका', 'Meetings & Minutes');
    $('pageHint').textContent = t('नाम / मिति, प्रारम्भिक विवरण, उपस्थिति र प्रस्ताव / निर्णयको अभिलेख।', 'Meeting name/date, opening statement, attendance, proposals and decisions.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records;
    $('metrics').innerHTML = [[t('जम्मा अभिलेख', 'Total records'), R.length, ''], [t('स्वीकृत', 'Approved'), R.filter(r => r.status === 'approved').length, 'received'], [t('हस्ताक्षरित प्रति नभएका', 'Without signed copy'), R.filter(r => !r.signed).length, '']]
        .map(([l, v, c]) => '<div class="metric ' + c + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ बैठक / निर्णय', 'New meeting / decision');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* ---------- The meeting form ---------- */
function drawRows() {
    $('attendees').innerHTML = attendees.map((a, i) => '<div class="row"><input name="attendees[' + i + '][name]" data-a="' + i + '" data-k="name" value="' + esc(a.name) + '" placeholder="' + esc(t('नाम', 'Name')) + '"><input name="attendees[' + i + '][post]" data-a="' + i + '" data-k="post" value="' + esc(a.post) + '" placeholder="' + esc(t('पद', 'Position')) + '"><button type="button" data-rma="' + i + '">×</button></div>').join('');
    $('agenda').innerHTML = agenda.map((a, i) => '<div class="item"><div><label>' + t('प्रस्ताव ', 'Proposal ') + (i + 1) + '</label><textarea name="agenda[' + i + '][proposal]" data-g="' + i + '" data-k="proposal" rows="2">' + esc(a.proposal) + '</textarea><label>' + t('निर्णय', 'Decision') + '</label><textarea name="agenda[' + i + '][decision]" data-g="' + i + '" data-k="decision" rows="2">' + esc(a.decision) + '</textarea></div><button type="button" data-rmg="' + i + '">×</button></div>').join('');
}
function paintForm() {
    if (!$('meetForm')) return;
    $('lTitle').textContent = t('बैठकको नाम *', 'Meeting name *'); $('title').placeholder = t('जस्तै: मासिक समिति बैठक', 'e.g. Monthly committee meeting');
    $('lNumber').textContent = t('निर्णय / बैठक नम्बर *', 'Decision / meeting number *'); $('lDate').textContent = t('मिति *', 'Date *');
    $('lOpening').textContent = t('प्रारम्भिक विवरण *', 'Opening statement *');
    $('hAttend').textContent = t('उपस्थिति', 'Attendance'); $('addAttendee').textContent = t('＋ सहभागी थप्नुहोस्', '＋ Add participant');
    $('hAgenda').textContent = t('प्रस्ताव, छलफल र निर्णय', 'Proposals, discussion and decisions'); $('addItem').textContent = t('＋ प्रस्ताव थप्नुहोस्', '＋ Add proposal');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + editing.number + ' · ' + editing.title : '';
    drawRows();
}
function fill(r) {
    $('title').value = r.title || ''; $('number').value = r.number || DATA.next; $('date').value = r.date || today(); $('date').oninput(); $('opening').value = r.opening || '';
    attendees = (r.attendees && r.attendees.length ? r.attendees : [{name: '', post: ''}, {name: '', post: ''}]).map(a => ({...a}));
    agenda = (r.agenda && r.agenda.length ? r.agenda : [{proposal: '', decision: ''}]).map(a => ({...a}));
    drawRows();
}
function openForm(open) { $('meetForm').hidden = !open; $('begin').setAttribute('aria-expanded', String(open)); }
function resetForm() { editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('meetForm').action = DATA.store; $('formMethod').value = 'POST'; fill({}); paintForm(); }
function startEdit(r) { editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('meetForm').action = r.update; $('formMethod').value = 'PUT'; fill(r); paintForm(); openForm(true); $('editBanner').scrollIntoView({behavior: 'smooth'}); }
if ($('meetForm')) {
    $('begin').onclick = () => { if (editing) resetForm(); openForm($('meetForm').hidden); };
    $('cancelEdit').onclick = () => { resetForm(); openForm(false); };
    $('date').oninput = () => { $('dateBs').textContent = bsOf($('date').value) ? t('वि.सं. ', 'BS ') + bsOf($('date').value) : ''; };
    $('attendees').oninput = e => { const i = e.target.dataset.a; if (i !== undefined) attendees[i][e.target.dataset.k] = e.target.value; };
    $('agenda').oninput = e => { const i = e.target.dataset.g; if (i !== undefined) agenda[i][e.target.dataset.k] = e.target.value; };
    $('attendees').onclick = e => { const b = e.target.closest('[data-rma]'); if (b) { attendees.splice(+b.dataset.rma, 1); drawRows(); } };
    $('agenda').onclick = e => { const b = e.target.closest('[data-rmg]'); if (b && agenda.length > 1) { agenda.splice(+b.dataset.rmg, 1); drawRows(); } };
    $('addAttendee').onclick = () => { attendees.push({name: '', post: ''}); drawRows(); };
    $('addItem').onclick = () => { agenda.push({proposal: '', decision: ''}); drawRows(); };
    $('meetForm').onsubmit = e => {
        const errors = [];
        if (!$('title').value.trim()) errors.push(t('बैठकको नाम राख्नुहोस्।', 'Enter the meeting name.'));
        if (!$('opening').value.trim()) errors.push(t('प्रारम्भिक विवरण राख्नुहोस्।', 'Enter the opening statement.'));
        if (!agenda.some(a => a.decision.trim())) errors.push(t('कम्तीमा एउटा निर्णय लेख्नुहोस्।', 'Write at least one decision.'));
        if (errors.length) { e.preventDefault(); $('formErrors').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); }
    };
}

/* ---------- Records ---------- */
const F = {q: '', state: '', from: '', to: ''};
function filtered() { return DATA.records.filter(r => NCSearch.match([r.number, r.title, r.opening, ...r.agenda.map(a => a.proposal + ' ' + a.decision), ...r.attendees.map(a => a.name)].join(' '), F.q) && (!F.state || r.status === F.state) && (!F.from || r.date >= F.from) && (!F.to || r.date <= F.to)); }
function paintRecords() {
    $('recordsTitle').textContent = t('बैठक / निर्णय अभिलेख', 'Meeting / decision records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम, नम्बर वा निर्णय', 'Name, number or decision'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    const v = $('fState').value; $('fState').innerHTML = [['', t('सबै', 'All')], ...Object.keys(STATE).map(k => [k, t(STATE[k][0], STATE[k][1])])].map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); $('fState').value = v;
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.number) + '</strong><small>' + esc(r.bs) + '</small></header>'
        + '<h4>' + esc(r.title) + '</h4><small>' + esc(t('निर्णय: ', 'Decisions: ') + r.agenda.filter(a => a.decision).length + ' · ' + t('उपस्थिति: ', 'Attendance: ') + r.attendees.length + (r.links ? ' · ' + t('जोडिएका कारोबार: ', 'Linked entries: ') + r.links : '')) + '</small>'
        + '<footer><span class="badge-pos ' + (r.status === 'approved' ? 'paid' : '') + '">' + esc(t(STATE[r.status][0], STATE[r.status][1])) + (r.signed ? ' · ' + t('हस्ताक्षरित', 'signed') : '') + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('निर्णय हेर्नुहोस्', 'View decision') + '</button> '
        + '<a href="' + esc(r.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a> '
        + (DATA.can.edit && r.status !== 'approved' ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> <button type="button" data-ev="' + r.id + '">' + t('हस्ताक्षरित प्रति', 'Signed copy') + '</button> <form method="POST" action="' + esc(r.approve) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('बैठक निर्णय स्वीकृत गर्ने? त्यसपछि सच्याउन मिल्दैन।', 'Approve these minutes? They cannot be changed afterwards.'))) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><button>' + t('स्वीकृत गर्नुहोस्', 'Approve') + '</button></form> ' : '')
        + (DATA.can.delete && r.status !== 'approved' ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
}
const find = id => DATA.records.find(r => String(r.id) === String(id));
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ed = e.target.closest('[data-edit]'), ev = e.target.closest('[data-ev]');
    if (v) view(find(v.dataset.view));
    if (ed) startEdit(find(ed.dataset.edit));
    if (ev && $('evidenceDialog')) { const r = find(ev.dataset.ev); $('evidenceForm').action = r.evidence; $('evTitle').textContent = t('हस्ताक्षरयुक्त फोटो / PDF जोड्ने', 'Attach signed image / PDF') + ' — ' + r.title; $('lEvFiles').textContent = t('फोटो / PDF — ५ वटासम्म, प्रति फाइल २ MB', 'Image / PDF — up to 5 files, 2 MB each'); $('lEvSigned').textContent = t('जोडेको प्रतिमा हस्ताक्षर छ', 'The attached copy contains signatures'); $('evClose').textContent = t('बन्द', 'Close'); $('evSave').textContent = t('जोड्नुहोस्', 'Attach'); $('evidenceDialog').showModal(); }
};
if ($('evClose')) $('evClose').onclick = () => $('evidenceDialog').close();
function view(r) {
    $('viewContent').innerHTML = '<h2>' + esc(r.title) + '</h2><p>' + esc(r.number + ' · ' + r.bs + ' · ' + t(STATE[r.status][0], STATE[r.status][1]) + (r.approvedBy ? ' · ' + r.approvedBy : '')) + '</p>'
        + (r.opening ? '<h3>' + t('प्रारम्भिक विवरण', 'Opening statement') + '</h3><p style="white-space:pre-wrap">' + esc(r.opening) + '</p>' : '')
        + '<h3>' + t('प्रस्ताव र निर्णय', 'Proposals and decisions') + '</h3>' + (r.agenda.map((a, i) => '<div class="item"><b>' + t('प्रस्ताव ', 'Proposal ') + (i + 1) + ':</b> ' + esc(a.proposal) + '<br><b>' + t('निर्णय', 'Decision') + ':</b> ' + esc(a.decision) + '</div>').join('') || '—')
        + '<h3>' + t('उपस्थिति', 'Attendance') + '</h3>' + (r.attendees.length ? '<table><tr><th>' + t('क्र.सं.', 'No.') + '</th><th>' + t('नाम', 'Name') + '</th><th>' + t('पद', 'Position') + '</th></tr>' + r.attendees.map((a, i) => '<tr><td>' + (i + 1) + '</td><td>' + esc(a.name) + '</td><td>' + esc(a.post) + '</td></tr>').join('') + '</table>' : '—')
        + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('');
    $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('viewDialog').showModal();
}
$('closeView').onclick = () => $('viewDialog').close();
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fState', 'state'], ['fFrom', 'from'], ['fTo', 'to']]) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState', 'fFrom', 'fTo'].forEach(id => $(id).value = ''); paintRecords(); };
$('csv').onclick = () => {
    const head = [t('नम्बर', 'Number'), t('मिति', 'Date'), t('बैठक', 'Meeting'), t('निर्णय', 'Decisions'), t('उपस्थिति', 'Attendance'), t('अवस्था', 'Status')];
    const rows = filtered().map(r => [r.number, r.date, r.title, r.agenda.map(a => a.decision).filter(Boolean).join(' | '), r.attendees.map(a => a.name).join(', '), t(STATE[r.status][0], STATE[r.status][1])]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'minutes-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
if ($('meetForm')) resetForm();
render();
if ($('meetForm') && DATA.old && DATA.old.full) {
    const r = DATA.old.editing ? find(DATA.old.editing) : null; if (r) startEdit(r);
    fill({...DATA.old, attendees: Object.values(DATA.old.attendees || {}), agenda: Object.values(DATA.old.agenda || {})}); openForm(true);
}
})();
</script>
@endpush
