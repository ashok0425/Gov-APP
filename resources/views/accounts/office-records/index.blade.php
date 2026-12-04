@extends('layout.master')
{{--
    One of the office registers of the Nepal Connect design ($module): letters
    in and out, documents & agreements, the work plan, or document writing.
    Figures, the new-record form (its fields from OfficeRecord::MODULES), and
    the records with search, filters, CSV, status, print and files.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />

<div class="ncpos ncbill" id="ncrec">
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
        @if ($budgetsUrl)
            @include('accounts.budgets.tabs', ['active' => 'plans', 'budgetsUrl' => $budgetsUrl, 'plansUrl' => route('accounts.plans.index')])
        @endif
        <div class="metrics">
            <div class="metric"><label id="mAll"></label><strong id="mAllV"></strong><small id="mAllHint"></small></div>
            <div class="metric received"><label id="mOpen"></label><strong id="mOpenV"></strong><small id="mOpenHint"></small></div>
            <div class="metric"><label id="mDone"></label><strong id="mDoneV"></strong><small id="mDoneHint"></small></div>
        </div>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false" aria-controls="recForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endif

        <form id="recForm" method="POST" action="{{ route('accounts.office-records.store', $module) }}" enctype="multipart/form-data" hidden>
            @csrf
            <input type="hidden" name="_method" id="formMethod" value="POST">
            <input type="hidden" name="editing" id="editing" value="">
            <input type="hidden" name="after" id="after" value="">
            <section class="edit-banner" id="editBanner" hidden>
                <div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div>
            </section>
            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="formTitle"></h2><p id="formSub"></p></div>
                <div class="fields">
                    @foreach ($config['fields'] as $field => [$ne, $en, $type, $required])
                        <div @if ($type === 'textarea') style="grid-column:1/-1" @endif>
                            <label for="f_{{ $field }}" data-ne="{{ $ne }}{{ $required ? ' *' : '' }}" data-en="{{ $en }}{{ $required ? ' *' : '' }}"></label>
                            @switch($type)
                                @case('kind')
                                    <select id="f_{{ $field }}" name="{{ $field }}" data-no-search @required($required)>
                                        @foreach ($config['kinds'] as $code => [$kn, $ke])<option value="{{ $code }}" data-ne="{{ $kn }}" data-en="{{ $ke }}">{{ $kn }}</option>@endforeach
                                    </select>
                                    @break
                                @case('date')
                                    <div class="datepair" data-datepair="{{ $field }}">
                                        <select data-no-search aria-label="Calendar"><option value="AD">ई.सं.</option><option value="BS">वि.सं.</option></select>
                                        <input type="date" class="dp-ad" id="f_{{ $field }}">
                                        <input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१३">
                                        <button type="button" class="date-clear" aria-label="Clear">×</button>
                                        <input type="hidden" name="{{ $field }}" class="dp-value">
                                    </div>
                                    @break
                                @case('program')
                                    <select id="f_{{ $field }}" name="{{ $field }}">
                                        <option value="" data-ne="— छान्नुहोस् —" data-en="— Select —"></option>
                                        @foreach ($programs as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                                    </select>
                                    @break
                                @case('textarea')
                                    <textarea id="f_{{ $field }}" name="{{ $field }}" rows="{{ $module === 'writing' ? 10 : 3 }}" @required($required)></textarea>
                                    @break
                                @case('money')
                                    <input id="f_{{ $field }}" name="{{ $field }}" type="number" step="0.01" min="0">
                                    @break
                                @case('percent')
                                    <input id="f_{{ $field }}" name="{{ $field }}" type="number" step="1" min="0" max="100">
                                    @break
                                @default
                                    <input id="f_{{ $field }}" name="{{ $field }}" maxlength="255" @required($required)>
                            @endswitch
                        </div>
                    @endforeach
                    <div style="grid-column:1/-1">
                        <label for="files" data-ne="प्रमाण / कागजात — ४ वटासम्म, प्रति फाइल ५ MB" data-en="Files / documents — up to 4, 5 MB each"></label>
                        <input type="file" id="files" name="files[]" multiple accept="image/*,application/pdf">
                        <div id="keptFiles" class="field-hint"></div>
                    </div>
                </div>
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <div class="cart-actions" style="grid-template-columns:repeat(2,1fr);padding:14px 0 0">
                    <button type="submit" class="primary" id="save"></button>
                    <button type="submit" id="saveNew"></button>
                </div>
            </section>
        </form>

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                @if (isset($config['kinds']))<label><span id="fKindLabel"></span><select id="fKind" data-no-search></select></label>@endif
                <label><span id="fFromLabel"></span><input type="date" id="fFrom"></label>
                <label><span id="fToLabel"></span><input type="date" id="fTo"></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
    <p id="notice" class="notice" hidden role="status"></p>
</div>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    module: @json($module),
    config: @json($config),
    records: @json($records),
    can: @json($can),
    programs: @json((object) $programs),
    old: @json($oldInput ?: null),
    openNew: @json(request()->boolean('new')),
    store: @json(route('accounts.office-records.store', $module)),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const C = DATA.config, NCSearch = window.NCSearch, $ = id => document.getElementById(id);
let lang = DATA.lang, editing = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    money = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const statusCodes = Object.keys(C.statuses), first = statusCodes[0], last = statusCodes[statusCodes.length - 1];
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');

/* Dates: AD or BS, posted as AD */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
document.querySelectorAll('[data-datepair]').forEach(box => {
    const sel = box.querySelector('select'), ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), value = box.querySelector('.dp-value');
    const api = {set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; }, mode(m) { sel.value = m; ad.hidden = m !== 'AD'; bs.hidden = m !== 'BS'; }};
    sel.onchange = () => api.mode(sel.value);
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    box.querySelector('.date-clear').onclick = () => api.set('');
    api.mode('AD');
    dates[box.dataset.datepair] = api;
});

/* Top and figures */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t(C.ne, C.en);
    $('pageHint').textContent = t(C.hint[0], C.hint[1]);
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const month = today().slice(0, 7), open = DATA.records.filter(r => r.status !== last), overdue = DATA.records.filter(r => r.overdue).length;
    $('mAll').textContent = t('जम्मा अभिलेख', 'All records'); $('mAllV').textContent = DATA.records.length;
    $('mAllHint').textContent = t('यो महिना: ', 'This month: ') + DATA.records.filter(r => (r.date || '').slice(0, 7) === month).length;
    $('mOpen').textContent = t('सक्रिय / खुला', 'Open'); $('mOpenV').textContent = open.length;
    $('mOpenHint').textContent = overdue ? t('म्याद नाघेका: ', 'Overdue: ') + overdue : t(C.statuses[first][0], C.statuses[first][1]) + ' · ' + DATA.records.filter(r => r.status === first).length;
    $('mDone').textContent = t(C.statuses[last][0], C.statuses[last][1]); $('mDoneV').textContent = DATA.records.length - open.length;
    $('mDoneHint').textContent = C.fields.amount ? t('जम्मा रकम: रु. ', 'Total amount: Rs. ') + money(DATA.records.reduce((n, r) => n + Number(r.amount || 0), 0)) : '';
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता', 'New record');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

/* The form */
function paintForm() {
    document.querySelectorAll('#recForm [data-ne]').forEach(el => el.textContent = t(el.dataset.ne, el.dataset.en));
    $('formTitle').textContent = editing ? t('अभिलेख सच्याउनुहोस्', 'Edit the record') : t(C.ne, C.en) + ' — ' + t('नयाँ दर्ता', 'new record');
    $('formSub').textContent = C.number ? t(C.number[0], C.number[1]) + ' ' + t('सुरक्षित गर्दा आफैँ दिइन्छ।', 'is given when saved.') : t(C.hint[0], C.hint[1]);
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('saveNew').textContent = t('सुरक्षित गरी अर्को', 'Save & new'); $('saveNew').hidden = !!editing;
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + (editing.number ? editing.number + ' · ' : '') + editing.title : '';
    $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('keptFiles').innerHTML = editing && editing.files.length ? editing.files.map(f => '<label style="display:inline-flex;gap:6px;margin-right:12px;font-weight:400"><input type="checkbox" name="remove_files[]" value="' + esc(f.path) + '" style="width:auto;min-height:0"> ' + t('हटाउने: ', 'Remove: ') + esc(f.name) + '</label>').join('') : '';
}
function fill(r) {
    for (const field of Object.keys(C.fields)) {
        const el = $('f_' + field), type = C.fields[field][2];
        if (type === 'date') dates[field].set(r[field] || (field === 'date' || field === 'start_date' ? (r.id ? '' : today()) : ''));
        else if (el) el.value = r[field] ?? (type === 'kind' ? Object.keys(C.kinds)[0] : '');
    }
}
function openForm(open) { $('recForm').hidden = !open; $('begin')?.setAttribute('aria-expanded', String(open)); }
function resetForm() { editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('recForm').action = DATA.store; $('formMethod').value = 'POST'; fill({}); paintForm(); }
function startEdit(r) { editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('recForm').action = r.update; $('formMethod').value = 'PUT'; fill(r); paintForm(); openForm(true); $('editBanner').scrollIntoView({behavior: 'smooth', block: 'start'}); }
$('begin') && ($('begin').onclick = () => { if (editing) resetForm(); openForm($('recForm').hidden); });
$('cancelEdit').onclick = () => { resetForm(); openForm(false); };
$('saveNew').onclick = () => { $('after').value = 'new'; };
$('save').onclick = () => { $('after').value = ''; };

/* Records */
const F = {q: '', state: '', kind: '', from: '', to: ''};
function statusLabel(s) { return C.statuses[s] ? t(C.statuses[s][0], C.statuses[s][1]) : s; }
function kindLabel(k) { return C.kinds && C.kinds[k] ? t(C.kinds[k][0], C.kinds[k][1]) : ''; }
function filtered() {
    return DATA.records.filter(r => NCSearch.match([r.number, r.title, r.party, r.second_party, r.reference, r.responsible, r.body].join(' '), F.q)
        && (!F.state || r.status === F.state) && (!F.kind || r.kind === F.kind) && (!F.from || (r.date || '') >= F.from) && (!F.to || (r.date || '') <= F.to));
}
function paintRecords() {
    $('recordsTitle').textContent = t(C.ne + ' अभिलेख', C.en + ' records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम, नम्बर वा पक्ष', 'Name, number or party'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fFromLabel').textContent = t('मिति देखि', 'From'); $('fToLabel').textContent = t('मिति सम्म', 'To');
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const fill = (el, opts) => { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    fill($('fState'), [['', t('सबै', 'All')], ...statusCodes.map(s => [s, statusLabel(s)])]);
    if ($('fKind')) { $('fKindLabel').textContent = t('प्रकार', 'Type'); fill($('fKind'), [['', t('सबै', 'All')], ...Object.keys(C.kinds).map(k => [k, kindLabel(k)])]); }
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => {
        const meta = [r.budget_program && DATA.programs[r.budget_program] ? t('बजेट: ', 'Budget: ') + DATA.programs[r.budget_program] : '', r.party, r.second_party, r.reference ? t('सन्दर्भ: ', 'Ref: ') + r.reference : '', r.responsible ? t('जिम्मेवार: ', 'By: ') + r.responsible : '', r.end_bs ? t('म्याद: ', 'Due: ') + r.end_bs : ''].filter(Boolean).join(' · ');
        const next = statusCodes.filter(s => s !== r.status);
        return '<article class="archive-card"><header><strong>' + esc((r.number ? r.number + ' · ' : '') + (r.kind ? kindLabel(r.kind) : '')) + '</strong><small>' + esc((r.date || '') + (r.bs ? ' · ' + r.bs : '')) + '</small></header>'
            + '<h4>' + esc(r.title) + '</h4><small>' + esc(meta) + '</small>'
            + (r.body ? '<p style="margin:6px 0 0;color:#5f4f57;font-size:14px;white-space:pre-wrap">' + esc(r.body.length > 220 ? r.body.slice(0, 220) + '…' : r.body) + '</p>' : '')
            + (C.fields.amount || C.fields.progress ? '<div class="archive-metrics">' + (C.fields.amount ? '<div><small>' + t(C.fields.amount[0], C.fields.amount[1]) + '</small><strong>' + money(r.amount) + '</strong></div>' : '') + (C.fields.progress ? '<div><small>' + t('प्रगति', 'Progress') + '</small><strong>' + (r.progress ?? 0) + '%</strong></div>' : '') + '</div>' : '')
            + (r.files.length ? '<small>' + r.files.map(f => '<a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join(' · ') + '</small>' : '')
            + '<footer><span class="badge-pos ' + (r.status === last ? 'paid' : r.overdue ? 'overdue' : '') + '">' + esc(statusLabel(r.status)) + (r.overdue ? ' · ' + t('म्याद नाघेको', 'Overdue') : '') + '</span><div>'
            + (DATA.can.edit && next.length ? '<form method="POST" action="' + esc(r.statusUrl) + '" style="display:inline"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><select name="status" onchange="this.form.submit()" style="width:auto;min-height:36px;padding:4px 8px;font-size:13px"><option value="">' + t('अवस्था बदल्नुहोस्…', 'Change status…') + '</option>' + next.map(s => '<option value="' + s + '">' + esc(statusLabel(s)) + '</option>').join('') + '</select></form> ' : '')
            + '<a href="' + esc(r.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a> '
            + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सच्याउनुहोस्', 'Edit') + '</button> ' : '')
            + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
            + '</div></footer></article>';
    }).join('') || '<p>' + t('मिल्ने अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => { const b = e.target.closest('[data-edit]'); if (b) startEdit(DATA.records.find(r => String(r.id) === b.dataset.edit)); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
for (const [id, k] of [['fState', 'state'], ['fKind', 'kind'], ['fFrom', 'from'], ['fTo', 'to']]) if ($(id)) $(id).onchange = () => { F[k] = $(id).value; paintRecords(); };
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState', 'fKind', 'fFrom', 'fTo'].forEach(id => $(id) && ($(id).value = '')); paintRecords(); };
$('csv').onclick = () => {
    const fields = Object.keys(C.fields), head = [t('नम्बर', 'Number'), ...fields.map(f => t(C.fields[f][0], C.fields[f][1])), t('अवस्था', 'Status')];
    const rows = filtered().map(r => [r.number || '', ...fields.map(f => f === 'kind' ? kindLabel(r.kind) : (r[f] ?? '')), statusLabel(r.status)]);
    const cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = DATA.module + '-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

resetForm();
if (DATA.old && DATA.old.title !== undefined) {
    // Came back with an error: the form as it was.
    const r = DATA.old.editing ? DATA.records.find(x => String(x.id) === String(DATA.old.editing)) : null;
    if (r) startEdit(r);
    fill(DATA.old); openForm(true);
} else if (DATA.openNew) openForm(true);
render();
})();
</script>
@endpush
