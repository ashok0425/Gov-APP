@extends('layout.master')
{{--
    कागजात लेखन / प्रिन्ट (Document Writing / Print), as in the Nepal Connect
    reference: write on a simple page — every part optional ("लेखेको पाठ मात्र
    प्रिन्ट हुन्छ। खाली छोडेको भाग देखिँदैन।"): letterhead on or off, letter and
    dispatch numbers, a free-text date, the recipient, subject, salutation,
    body, signatory, enclosures and copies. "प्रिभ्यु" shows the A4 page from
    what is typed, before saving; the archive previews one document or all
    those filtered in one print. Figures: all, with and without letterhead.
    The letterhead (logo, designed header image, footer) is set by the super
    admin on the client form.
--}}
@php
    $oldInput = session()->getOldInput();
    $F = $config['fields'];
    $P = $config['placeholders'];
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncwri .hint-box{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:14px;color:#581e2b;margin:0 0 10px}
.ncwri .lh-choice{display:flex;align-items:center;gap:10px;padding:6px 0;grid-column:1/-1}
.ncwri .lh-choice input{width:auto;min-height:0}
.ncwri .fields ::placeholder{color:#93858a;opacity:1}
.ncwri .form-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;padding:14px 0 0}
.ncwri .form-actions button{min-width:0;white-space:normal}
.ncwri .archive-filters .nc-period-custom{grid-column:1/-1}
</style>

<div class="ncpos ncbill ncwri" id="ncwri">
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
            <form id="docForm" method="POST" action="{{ route('accounts.office-records.store', 'writing') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="editing" id="editing">
                <section class="edit-banner" id="editBanner" hidden><div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div></section>
                <section class="bcard customer-section">
                    <p class="hint-box" id="formHint"></p>
                    <div class="fields" id="docFields">
                        <div class="lh-choice"><input type="hidden" name="show_letterhead" value="0"><input type="checkbox" id="f_show_letterhead" name="show_letterhead" value="1" checked><label for="f_show_letterhead" data-ne="{{ $F['show_letterhead'][0] }}" data-en="{{ $F['show_letterhead'][1] }}"></label></div>
                        @foreach ($F as $field => [$ne, $en, $type])
                            @continue($type === 'bool')
                            <div @if (in_array($field, ['body', 'subject', 'enclosures', 'copies'], true)) style="grid-column:1/-1" @endif>
                                <label for="f_{{ $field }}" data-ne="{{ $ne }}" data-en="{{ $en }}"></label>
                                @if ($type === 'textarea')
                                    <textarea id="f_{{ $field }}" name="{{ $field }}" rows="{{ $field === 'body' ? 10 : 3 }}" data-ph-ne="{{ $P[$field][0] ?? '' }}" data-ph-en="{{ $P[$field][1] ?? '' }}"></textarea>
                                @else
                                    <input id="f_{{ $field }}" name="{{ $field }}" maxlength="255" data-ph-ne="{{ $P[$field][0] ?? '' }}" data-ph-en="{{ $P[$field][1] ?? '' }}">
                                @endif
                            </div>
                        @endforeach
                        <div style="grid-column:1/-1"><label for="f_files" data-ne="संलग्न फाइल — ५ वटासम्म, प्रति फाइल २ MB (फोटो वा PDF)" data-en="Attachments — up to 5 files, 2 MB each (image or PDF)"></label><input type="file" id="f_files" name="files[]" multiple accept="image/*,application/pdf"><div id="keptFiles"></div></div>
                        <div style="grid-column:1/-1" id="reasonWrap" hidden><label for="f_reason" data-ne="सम्पादनको टिप्पणी — भएमा" data-en="Edit note — optional"></label><textarea id="f_reason" name="reason" rows="2" maxlength="2000" disabled></textarea></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="form-actions"><button type="submit" class="primary" id="save"></button>@include('accounts.partials.draft-button', ['module' => 'writing'])<button type="button" id="writerPreview"></button></div>
                </section>
            </form>
        @endif

        @include('accounts.partials.letterhead-settings')
        @include('accounts.partials.drafts', ['module' => 'writing'])
        @include('accounts.partials.approval-requests', ['module' => 'writing'])

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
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
@include('accounts.partials.print-preview')
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    records: @json($records),
    head: @json($letterhead),
    can: @json($can),
    old: @json($oldInput ?: null),
    saved: @json(session('saved')),
    store: @json(route('accounts.office-records.store', 'writing')),
    csrf: @json(csrf_token()),
    font: @json(asset('admin/fonts/NotoSansDevanagari-Regular.ttf')),
    fontBold: @json(asset('admin/fonts/NotoSansDevanagari-Bold.ttf')),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const KEYS = ['letter_number', 'reference', 'date_text', 'party', 'recipient_office', 'recipient_address', 'subject', 'salutation', 'body', 'responsible', 'signatory_post', 'enclosures', 'copies'];
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, editing = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const find = id => DATA.records.find(r => String(r.id) === String(id));
const present = v => String(v ?? '').trim().length > 0;

/* ---------- The A4 page: only what was written, in order ---------- */
function paper(doc, header) {
    const cfg = Object.assign({}, DATA.head, header || {});
    let head = '';
    if (doc.show_letterhead) {
        if (cfg.headerImage) head = '<img class="doc-header-image" src="' + esc(cfg.headerImage) + '" alt="">';
        else if (cfg.organization) head = '<header class="doc-header">' + (cfg.logo ? '<img src="' + esc(cfg.logo) + '" alt="">' : '') + '<div><h1>' + esc(cfg.organization) + '</h1>' + [cfg.address, [cfg.phone, cfg.email].filter(present).join(' · ')].filter(present).map(v => '<p>' + esc(v) + '</p>').join('') + '</div>' + (cfg.logo ? '<span style="width:64px"></span>' : '') + '</header>';
        head = '<div class="writer-letterhead">' + head + '</div>';
    }
    const block = (v, cls) => present(v) ? '<div class="doc-text ' + (cls || '') + '">' + esc(v) + '</div>' : '';
    const nums = [doc.letter_number, doc.reference].filter(present);
    const meta = nums.length || present(doc.date_text) ? '<div class="doc-metadata">' + (nums.length ? '<div>' + nums.map(v => block(v)).join('') + '</div>' : '<div></div>') + (present(doc.date_text) ? '<div class="doc-text doc-date">' + esc(doc.date_text) + '</div>' : '') + '</div>' : '';
    const recipient = [doc.party, doc.recipient_office, doc.recipient_address].filter(present).join('\n');
    const signer = [doc.responsible, doc.signatory_post].filter(present).join('\n');
    return '<article class="office-doc-paper">' + head + meta + block(recipient, 'doc-recipient') + block(doc.subject, 'doc-subject') + block(doc.salutation) + block(doc.body, 'doc-body') + block(signer, 'doc-signer') + block(doc.enclosures) + block(doc.copies)
        + (doc.show_letterhead && present(cfg.footer) ? '<footer class="doc-footer">' + esc(cfg.footer) + '</footer>' : '') + '</article>';
}
function sheet(pages) {
    return '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8"><title>' + esc(t('कागजात', 'Document')) + '</title><style>'
        + "@font-face{font-family:'NC Devanagari';font-weight:400;src:url(" + DATA.font + ")}@font-face{font-family:'NC Devanagari';font-weight:700;src:url(" + DATA.fontBold + ")}"
        + "@page{size:A4;margin:15mm}body{margin:0;color:#111;font:15px/1.8 'NC Devanagari','Noto Sans Devanagari',Arial,sans-serif}.office-doc-paper{padding:15mm 16mm}"
        + '.writer-letterhead{border-bottom:1px solid #555;margin-bottom:20px;padding-bottom:12px}.doc-header{display:flex;align-items:center;gap:16px}.doc-header>div{flex:1;text-align:center}.doc-header img{width:64px;height:64px;object-fit:contain}.doc-header h1{margin:0;color:#741128;font-size:24px;line-height:1.4}.doc-header p{margin:2px 0;color:#555;font-size:13px}.doc-header-image{display:block;width:100%;max-height:45mm;object-fit:contain}'
        + '.doc-text{white-space:pre-wrap;margin:0 0 12px}.doc-metadata{display:flex;justify-content:space-between;gap:16px;margin-bottom:8mm}.doc-metadata .doc-text{margin:0}.doc-recipient{margin-bottom:8mm}.doc-subject{text-align:center;font-weight:700;margin:16px 0}.doc-body{text-align:justify}.doc-signer{text-align:right;margin:24px 0 16px auto}.doc-footer{border-top:1px solid #aaa;margin-top:22px;padding-top:5px;font-size:11px;text-align:center}'
        + '.writer-saved-page+.writer-saved-page{break-before:page}@media print{.office-doc-paper{padding:0}}</style></head><body>' + pages.map(p => '<section class="writer-saved-page">' + p + '</section>').join('') + '</body></html>';
}
function readForm() {
    const d = {show_letterhead: $('f_show_letterhead').checked};
    KEYS.forEach(k => d[k] = $('f_' + k).value);
    return d;
}

/* ---------- Top ---------- */
let showBS = true;
function paintWords(root) {
    (root || document).querySelectorAll('#ncwri [data-ne]').forEach(el => { el.textContent = t(el.dataset.ne, el.dataset.en); });
    (root || document).querySelectorAll('#ncwri [data-ph-ne]').forEach(el => { el.placeholder = t(el.dataset.phNe, el.dataset.phEn); });
}
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('कागजात लेखन / प्रिन्ट', 'Document Writing / Print');
    $('pageHint').textContent = t('लेखेको पाठ मात्र प्रिन्ट हुन्छ। खाली छोडेको भाग देखिँदैन।', 'Only entered text is printed. Empty sections are omitted.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? 'BS' : 'AD';
    $('language').value = lang;
    const R = DATA.records;
    $('metrics').innerHTML = [[t('जम्मा कागजात', 'Total documents'), R.length], [t('लेटरहेडसहित', 'With letterhead'), R.filter(r => r.doc.show_letterhead).length], [t('लेटरहेडबिना', 'Without letterhead'), R.filter(r => !r.doc.show_letterhead).length]]
        .map(([l, v], i) => '<div class="metric ' + (i === 1 ? 'received' : '') + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ कागजात', 'New document');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); paintRecords(); };

/* ---------- The writer ---------- */
function paintForm() {
    if (!$('docForm')) return;
    paintWords($('docForm'));
    $('formHint').textContent = t('लेखेको पाठ मात्र प्रिन्ट हुन्छ। खाली छोडेको भाग देखिँदैन। लेटरहेड (लोगो, तयार लेटरहेड, फुटर) सुपर एडमिनले तोक्छ।', 'Only entered text is printed. Empty sections are omitted. The letterhead (logo, designed header, footer) is set by the super admin.');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('writerPreview').textContent = t('प्रिभ्यु', 'Preview');
    $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('editTitle').textContent = editing ? t('खोल्नुहोस् / सम्पादन: ', 'Open / Edit: ') + editing.code + ' · ' + editing.title : '';
}
function fill(r) {
    const doc = r ? r.doc : {show_letterhead: true};
    $('f_show_letterhead').checked = doc.show_letterhead !== false;
    KEYS.forEach(k => $('f_' + k).value = doc[k] || '');
    $('f_reason').value = '';
    $('keptFiles').innerHTML = r ? r.files.map(f => '<label style="display:block;font-weight:400"><input type="checkbox" name="remove_files[]" value="' + esc(f.path) + '"> ' + esc(t('हटाउने: ', 'Remove: ')) + '<a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></label>').join('') : '';
}
function openNew() {
    if (!$('docForm')) return;
    editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('reasonWrap').hidden = true; $('f_reason').disabled = true;
    $('docForm').action = DATA.store; $('formMethod').value = 'POST'; $('docForm').reset(); fill(null); paintForm();
    $('docForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true');
}
function startEdit(r) {
    editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('reasonWrap').hidden = false; $('f_reason').disabled = false;
    $('docForm').action = r.update; $('formMethod').value = 'PUT'; fill(r); paintForm();
    $('docForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('docForm').scrollIntoView({behavior: 'smooth'});
}
if ($('docForm')) {
    $('begin').onclick = () => { if (editing || $('docForm').hidden) openNew(); else { $('docForm').hidden = true; $('begin').setAttribute('aria-expanded', 'false'); } };
    $('cancelEdit').onclick = () => { editing = null; $('docForm').hidden = true; $('editBanner').hidden = true; };
    // Preview before saving: the A4 page from what is typed now.
    $('writerPreview').onclick = () => NCPreview.open(null, sheet([paper(readForm(), editing ? editing.header : null)]));
    $('docForm').onsubmit = e => {
        if (e.submitter && e.submitter.hasAttribute('data-draft-save')) return;
        const d = readForm();
        if (!KEYS.some(k => present(d[k]))) { e.preventDefault(); NC.issues($('docForm'), [{el: $('f_body'), msg: t('कम्तीमा विषय वा व्यहोरा लेख्नुहोस्।', 'Write at least a subject or the body.')}]); }
    };
}

/* ---------- Saved documents ---------- */
const F = {q: ''};
const period = window.NCPeriod ? NCPeriod.bind('f', () => paintRecords()) : {test: () => true, reset() {}};
function filtered() { return DATA.records.filter(r => NCSearch.match([r.code, r.title, ...KEYS.map(k => r.doc[k])].join(' '), F.q) && period.test(r.date)); }
function paintRecords() {
    $('recordsTitle').textContent = t('कागजात अभिलेख', 'Saved documents') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम / विषय', 'Name / subject'); $('fq').placeholder = t('विषय / पत्र संख्या / प्राप्तकर्ता', 'Subject / letter no. / recipient');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); $('fState').innerHTML = '<option value="">' + esc(t('सबै अवस्था', 'All statuses')) + '</option>';
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('listPreview').textContent = list.length === DATA.records.length ? t('प्रिभ्यु', 'Preview') : t('फिल्टर अनुसार प्रिभ्यु', 'Preview filtered');
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><strong>' + esc(r.code) + '</strong><small>' + esc(showBS ? r.bs : r.date) + '</small></header><h4>' + esc(r.title) + '</h4>'
        + '<small>' + esc(r.doc.show_letterhead ? t('लेटरहेडसहित', 'With letterhead') : t('लेटरहेडबिना', 'Without letterhead')) + (r.files.length ? ' · 📎 ' + r.files.length : '') + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('पत्र संख्या', 'Letter number') + '</small><strong>' + esc(r.doc.letter_number || '—') + '</strong></div><div><small>' + t('चलानी नं.', 'Dispatch number') + '</small><strong>' + esc(r.doc.reference || '—') + '</strong></div></div>'
        + '<footer><span></span><div><button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button> ' : '')
        + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ कागजातबाट सुरु गर्नुहोस्।', 'No records found. Start with a new document.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ed = e.target.closest('[data-edit]');
    if (v) NCPreview.open(find(v.dataset.view).print);
    if (ed) startEdit(find(ed.dataset.edit));
};
$('listPreview').onclick = () => { const list = filtered(); if (list.length === 1) return NCPreview.open(list[0].print); NCPreview.open(null, sheet(list.map(r => paper(r.doc, r.header)))); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fClear').onclick = () => { F.q = ''; $('fq').value = ''; period.reset(); paintRecords(); };
$('csv').onclick = () => {
    const head = [t('अभिलेख नम्बर', 'Record ID'), t('विषय', 'Subject'), t('मिति', 'Date'), t('पत्र संख्या', 'Letter number'), t('चलानी नं.', 'Dispatch number'), t('प्राप्त गर्ने', 'Recipient'), t('लेटरहेड', 'Letterhead')];
    const rows = filtered().map(r => [r.code, r.title, r.date, r.doc.letter_number, r.doc.reference, [r.doc.party, r.doc.recipient_office].filter(present).join(' / '), r.doc.show_letterhead ? t('सहित', 'Yes') : t('बिना', 'No')]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'documents-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
if (window.NCDrafts && $('docForm')) NCDrafts.init({form: $('docForm'), name: d => (d.data.subject || (d.data.body || '').split('\n')[0] || t('कागजात', 'Document')).slice(0, 80),
    onOpen: d => { const r = d.data.editing ? find(d.data.editing) : null; if (r) startEdit(r); else openNew(); NCDrafts.fill($('docForm'), d.data); $('f_show_letterhead').checked = d.data.show_letterhead !== '0' && d.data.show_letterhead !== false; $('docForm').querySelector('input[name=draft_id]').value = d.id; $('docForm').scrollIntoView({behavior: 'smooth'}); },
    onNew: openNew});
if ($('docForm') && DATA.old && (DATA.old._token || DATA.old.body !== undefined)) {
    const r = DATA.old.editing ? find(DATA.old.editing) : null;
    if (r) startEdit(r); else openNew();
    KEYS.concat(['reason']).forEach(k => { if (typeof DATA.old[k] === 'string') $('f_' + k).value = DATA.old[k]; });
    $('f_show_letterhead').checked = DATA.old.show_letterhead === '1';
}
})();
</script>
@endpush
