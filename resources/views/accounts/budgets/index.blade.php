@extends('layout.master')
{{--
    योजना तथा बजेट → वार्षिक बजेट, as in the Nepal Connect reference:
    figures, the Budget / Work plan tabs, "+ new" with the three steps
    (estimated income → sector allocation → programs), save / keep as draft /
    print, the meeting's approval with the signed copy, drafts, and records.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncbud .step{color:#741128;font-size:18px;margin:22px 0 8px}
.ncbud .rows{display:grid;gap:10px}
.ncbud .brow{position:relative;background:#fffbfc;border:1px solid #eadde3;border-radius:11px;padding:12px 44px 12px 12px}
.ncbud .brow .fields{margin:0}
.ncbud .brow .x{position:absolute;top:8px;right:8px;width:30px;height:30px;padding:0;border-radius:50%;color:#962938;font-size:18px;line-height:1}
.ncbud .add{margin-top:10px}
.ncbud .totals{background:#f7eff2;border-radius:10px;padding:10px 14px;margin:18px 0 8px;color:#581e2b;font-size:15px;line-height:1.9}
.ncbud .totals b{color:#741128}
.ncbud .totals .over{color:#962938}
.ncbud .three{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-top:12px}
.ncbud .three button{width:100%;min-width:0;padding:10px 3px;white-space:normal;line-height:1.45}
.ncbud .approval{margin-top:18px}
.ncbud .locked-note{background:#eaf8ef;color:#287650;border-radius:9px;padding:9px 13px;margin:0 0 12px}
.ncbud .draft-list{margin:0 0 14px}
.ncbud .draft-list summary{display:flex;justify-content:space-between;cursor:pointer;background:#fff;border:1px solid #eadde3;border-radius:11px;padding:11px 15px;color:#741128;font-weight:700}
.ncbud .draft-list .archive-card{margin-top:8px}
.ncbud .hint-line{color:#6c6068;font-size:14px;margin:0 0 12px}
@media(max-width:700px){.ncbud .brow{padding-right:40px}}
</style>

<div class="ncpos ncbill ncbud" id="ncbud">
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
        <div class="metrics">
            <div class="metric"><label id="mAll"></label><strong id="mAllV"></strong><small id="mAllHint"></small></div>
            <div class="metric received"><label id="mApproved"></label><strong id="mApprovedV"></strong><small id="mApprovedHint"></small></div>
            <div class="metric"><label id="mDraft"></label><strong id="mDraftV"></strong><small id="mDraftHint"></small></div>
        </div>

        @include('accounts.budgets.tabs', ['active' => 'budgets', 'budgetsUrl' => route('accounts.budgets.index'), 'plansUrl' => $plansUrl])
        <p class="hint-line" id="flowHint"></p>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false" aria-controls="budForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endif

        <section id="budForm" hidden>
            <form id="saveForm" method="POST" action="{{ route('accounts.budgets.store') }}">
                @csrf
                <input type="hidden" name="id" id="budgetId">
                <input type="hidden" name="draft" id="draftFlag" value="0">
                <section class="edit-banner" id="editBanner" hidden>
                    <div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div>
                </section>
                <section class="bcard customer-section">
                    <p class="locked-note" id="lockedNote" hidden></p>
                    <div class="fields">
                        <div><label for="year" id="lYear"></label><input id="year" name="fiscal_year" maxlength="20" placeholder="२०८३/८४"></div>
                        <div><label for="budgetTitle" id="lTitle"></label><input id="budgetTitle" name="title" maxlength="255"></div>
                        <div><label for="opening" id="lOpening"></label><input id="opening" name="opening" type="number" min="0" step="0.01" inputmode="decimal"></div>
                        <div><label for="description" id="lDesc"></label><input id="description" name="description" maxlength="255"></div>
                    </div>

                    <h2 class="step" id="hIncome"></h2>
                    <div class="rows" id="incomeRows"></div>
                    <button type="button" class="add" id="addIncome"></button>

                    <h2 class="step" id="hSector"></h2>
                    <p class="field-hint" id="sectorHint"></p>
                    <div class="rows" id="sectorRows"></div>
                    <button type="button" class="add" id="addSector"></button>

                    <h2 class="step" id="hProgram"></h2>
                    <div class="rows" id="programRows"></div>
                    <button type="button" class="add" id="addProgram"></button>

                    <div class="totals" id="totals"></div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="three">
                        <button type="submit" class="primary" id="save"></button>
                        <button type="submit" id="draftSave"></button>
                        <button type="button" id="printDraft"></button>
                    </div>
                </section>
            </form>

            <form id="approveForm" method="POST" enctype="multipart/form-data" hidden>
                @csrf
                <section class="bcard approval">
                    <div class="section-identity"><h2 id="hApprove"></h2><p id="approveHint"></p></div>
                    <div class="fields">
                        <div><label for="linkedDecision" id="lLinked"></label>
                            <select id="linkedDecision" name="minute_id"><option value=""></option>@foreach ($minutes as $m)<option value="{{ $m['id'] }}" data-number="{{ $m['number'] }}" data-date="{{ $m['date'] }}">{{ $m['label'] }}</option>@endforeach</select>
                        </div>
                        <div><label for="decision" id="lDecision"></label><input id="decision" name="decision_no" maxlength="100" required></div>
                        <div><label for="decisionDate" id="lDecisionDate"></label><input id="decisionDate" name="decision_date" type="date" required></div>
                        <div><label for="signedFile" id="lSigned"></label><input id="signedFile" name="signed" type="file" accept=".pdf,image/*" required></div>
                    </div>
                    <p class="field-hint" id="approveNote"></p>
                    <div class="cart-actions" style="grid-template-columns:1fr;padding:12px 0 0"><button type="submit" class="primary" id="approve"></button></div>
                </section>
            </form>
        </section>

        <details class="draft-list" id="draftList">
            <summary><span id="draftTitle"></span><span id="draftCount"></span></summary>
            <div id="drafts"></div>
        </details>

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bcard" id="records" style="position:relative" hidden>
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fYearLabel"></span><select id="fYear" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>
    </div>
</div>

<dialog id="previewDialog" class="ncpos-dlg">
    <div id="previewBody"></div>
    <div class="dialog-actions"><button type="button" id="previewPrint"></button><button type="button" id="previewClose"></button></div>
</dialog>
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
    open: @json($open),
    openNew: @json(request()->boolean('new')),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    csrf: @json(csrf_token()),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, current = null;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    num = v => Number(v) || 0,
    cash = v => t('रु. ', 'Rs. ') + num(v).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const STATUS = {incomplete: ['अधुरो मस्यौदा', 'Incomplete draft'], draft: ['तयारीमा', 'Preparing'], approved: ['स्वीकृत', 'Approved']};
const statusLabel = s => STATUS[s] ? t(STATUS[s][0], STATUS[s][1]) : s;
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }

/* The form's three lists, kept here and drawn as rows with their input names. */
const blank = () => ({incomes: [{name: 'वन पैदावार बिक्री', amount: 0}], sectors: [{name: 'वन संरक्षण', amount: 0}], programs: []});
let form = blank();
const locked = () => current && current.status === 'approved';
function available() { return num($('opening').value) + form.incomes.reduce((s, x) => s + num(x.amount), 0); }
function input(value, attrs, on) {
    const el = document.createElement('input');
    Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
    el.value = value ?? '';
    el.disabled = locked();
    el.oninput = () => on(el.value);
    return el;
}
function cell(label, el) { const d = document.createElement('div'), l = document.createElement('label'); l.textContent = label; d.append(l, el); return d; }
function drawRows() {
    const kinds = [['incomes', 'incomeRows'], ['sectors', 'sectorRows'], ['programs', 'programRows']];
    for (const [kind, host] of kinds) {
        const box = $(host);
        box.replaceChildren();
        form[kind].forEach((r, i) => {
            const row = document.createElement('div'), g = document.createElement('div');
            row.className = 'brow'; g.className = 'fields';
            const nameLabel = kind === 'incomes' ? t('आम्दानीको स्रोत', 'Income source') : kind === 'sectors' ? t('क्षेत्रको नाम', 'Sector name') : t('कार्यक्रमको नाम', 'Program name');
            g.append(cell(nameLabel, input(r.name, {name: kind + '[' + i + '][name]', maxlength: 255, placeholder: t('नाम', 'Name')}, v => { r.name = v; if (kind === 'sectors') syncSectorNames(); })));
            g.append(cell(t('रकम (रु.)', 'Amount (Rs.)'), input(r.amount, {name: kind + '[' + i + '][amount]', type: 'number', min: 0, step: '0.01', inputmode: 'decimal'}, v => { r.amount = Math.max(0, num(v)); totals(); })));
            if (kind === 'sectors') {
                const pct = input('', {type: 'number', min: 0, max: 100, step: '0.01', class: 'sector-percent', 'data-i': i}, v => { r.amount = Math.round(available() * num(v) / 100 * 100) / 100; row.querySelector('[name$="[amount]"]').value = r.amount; totals(); });
                g.append(cell(t('प्रतिशत (%)', 'Percent (%)'), pct));
            }
            if (kind === 'programs') {
                const sel = document.createElement('select');
                sel.name = 'programs[' + i + '][sector]'; sel.disabled = locked(); sel.setAttribute('data-no-search', '');
                form.sectors.forEach((s, j) => sel.add(new Option(s.name || t('क्षेत्र ', 'Sector ') + (j + 1), j)));
                sel.value = r.sector; sel.onchange = () => { r.sector = +sel.value; totals(); };
                g.append(cell(t('क्षेत्र', 'Sector'), sel));
            }
            row.append(g);
            if (!locked()) {
                const x = document.createElement('button');
                x.type = 'button'; x.className = 'x'; x.textContent = '×'; x.title = x.ariaLabel = t('हटाउनुहोस्', 'Remove');
                x.onclick = () => {
                    const what = kind === 'sectors' ? t('क्षेत्र र यसका कार्यक्रम', 'sector and its programs') : kind === 'programs' ? t('कार्यक्रम', 'program') : t('आम्दानी स्रोत', 'income source');
                    if (!confirm(t('यो ' + what + ' हटाउने हो?', 'Remove this ' + what + '?'))) return;
                    if (kind === 'sectors') form.programs = form.programs.filter(p => p.sector !== i).map(p => ({...p, sector: p.sector > i ? p.sector - 1 : p.sector}));
                    form[kind].splice(i, 1); drawRows();
                };
                row.append(x);
            }
            box.append(row);
        });
    }
    totals();
}
function syncSectorNames() { document.querySelectorAll('#programRows select').forEach(sel => { const v = sel.value; [...sel.options].forEach((o, j) => o.textContent = form.sectors[j]?.name || t('क्षेत्र ', 'Sector ') + (j + 1)); sel.value = v; }); }
function totals() {
    const total = available(), allocation = form.sectors.reduce((s, r) => s + num(r.amount), 0), planned = form.programs.reduce((s, r) => s + num(r.amount), 0);
    document.querySelectorAll('#sectorRows .sector-percent').forEach(el => { if (document.activeElement !== el) el.value = total ? Number((num(form.sectors[+el.dataset.i].amount) / total * 100).toFixed(2)) : 0; });
    const over = form.sectors.map((s, i) => [s, form.programs.filter(p => p.sector === i).reduce((n, p) => n + num(p.amount), 0)]).filter(([s, n]) => n > num(s.amount) + 0.004);
    $('totals').innerHTML = t('अनुमानित उपलब्ध स्रोत: ', 'Estimated resources available: ') + '<b>' + cash(total) + '</b> · '
        + t('क्षेत्रगत बाँडफाँट: ', 'Sector allocation: ') + '<b>' + cash(allocation) + '</b> · '
        + t('कार्यक्रमहरूको जम्मा: ', 'Programs total: ') + '<b>' + cash(planned) + '</b> · '
        + '<span class="' + (allocation > total + 0.004 ? 'over' : '') + '">' + t('बाँड्न बाँकी: ', 'Left to allocate: ') + '<b>' + cash(total - allocation) + '</b></span>'
        + over.map(([s]) => '<br><span class="over">' + esc((s.name || '') + t(' को कार्यक्रम बजेट क्षेत्रगत सीमाभन्दा बढी छ।', ': programs exceed the sector share.')) + '</span>').join('');
}
$('opening').oninput = totals;
$('addIncome').onclick = () => { form.incomes.push({name: '', amount: 0}); drawRows(); };
$('addSector').onclick = () => { form.sectors.push({name: '', amount: 0}); drawRows(); };
$('addProgram').onclick = () => {
    if (!form.sectors.length) { $('formErrors').textContent = t('पहिले क्षेत्र थप्नुहोस्।', 'Add a sector first.'); return; }
    form.programs.push({name: '', amount: 0, sector: form.sectors.length - 1}); drawRows();
    $('programRows').lastElementChild?.scrollIntoView({block: 'nearest', behavior: 'smooth'});
};

/* Open, new, cancel */
function openForm(open) { $('budForm').hidden = !open; $('begin')?.setAttribute('aria-expanded', String(open)); }
function load(r) {
    current = r;
    form = r ? {incomes: structuredClone(r.incomes), sectors: structuredClone(r.sectors), programs: structuredClone(r.programs)} : blank();
    $('budgetId').value = r ? r.id : '';
    $('year').value = r ? (r.year || '') : '';
    $('budgetTitle').value = r ? r.title : 'वार्षिक बजेट';
    $('opening').value = r ? r.opening : 0;
    $('description').value = r ? (r.description || '') : '';
    $('editBanner').hidden = !r;
    for (const id of ['year', 'budgetTitle', 'opening', 'description', 'addIncome', 'addSector', 'addProgram', 'save', 'draftSave']) $(id).disabled = locked() || (r ? !DATA.can.edit : !DATA.can.create);
    $('approveForm').hidden = !(r && r.status !== 'approved' && DATA.can.approve);
    if (r) $('approveForm').action = r.approve;
    drawRows(); paintForm();
}
$('begin') && ($('begin').onclick = () => { if (current) load(null); openForm($('budForm').hidden); });
$('cancelEdit').onclick = () => { load(null); openForm(false); };
$('save').onclick = () => { $('draftFlag').value = '0'; };
$('draftSave').onclick = () => { $('draftFlag').value = '1'; };
$('printDraft').onclick = () => { if (!current) { $('formErrors').textContent = t('पहिले बजेट सेभ गर्नुहोस्।', 'Save the budget first.'); return; } window.open(current.print, '_blank'); };
$('linkedDecision').onchange = () => { const o = $('linkedDecision').selectedOptions[0]; if (o && o.value) { $('decision').value = o.dataset.number || $('decision').value; $('decisionDate').value = o.dataset.date || ''; } };
$('approveForm').onsubmit = e => {
    const f = $('signedFile').files[0];
    if (f && f.size > 3 * 1024 * 1024) { e.preventDefault(); alert(t('फाइल ३ MB भन्दा सानो राख्नुहोस्।', 'Keep the file under 3 MB.')); return; }
    if (!confirm(t('हस्ताक्षरित कागजात र बजेटको विवरण मिलेको पुष्टि गर्नुहुन्छ?', 'Do you confirm the signed document matches the budget?'))) e.preventDefault();
};

function paintForm() {
    $('lYear').textContent = t('आर्थिक वर्ष *', 'Fiscal year *'); $('lTitle').textContent = t('बजेटको शीर्षक', 'Budget title');
    $('lOpening').textContent = t('सुरुमा प्रयोग गर्न मिल्ने मौज्दात (रु.)', 'Opening balance available (Rs.)'); $('lDesc').textContent = t('विवरण', 'Description');
    $('description').placeholder = t('आवश्यक भए', 'If needed');
    $('hIncome').textContent = t('१. अनुमानित आम्दानी', '1. Estimated income'); $('addIncome').textContent = t('+ आम्दानी स्रोत थप्नुहोस्', '+ Add income source');
    $('hSector').textContent = t('२. क्षेत्रगत बाँडफाँट', '2. Sector allocation'); $('addSector').textContent = t('+ क्षेत्र थप्नुहोस्', '+ Add sector');
    $('sectorHint').textContent = t('रकम वा प्रतिशत मिलाउनुहोस्। जम्मा बाँडफाँट उपलब्ध अनुमानित स्रोतभन्दा बढी हुन सक्दैन।', 'Set an amount or a percent. The total cannot exceed the resources available.');
    $('hProgram').textContent = t('३. क्षेत्रभित्र कार्यक्रमहरू', '3. Programs within sectors'); $('addProgram').textContent = t('+ कार्यक्रम थप्नुहोस्', '+ Add program');
    $('save').textContent = t('सेभ गर्नुहोस्', 'Save'); $('draftSave').textContent = t('मस्यौदामा राख्नुहोस्', 'Keep as draft'); $('printDraft').textContent = t('प्रिन्ट', 'Print');
    $('editTitle').textContent = current ? t('खोलिएको: ', 'Open: ') + (current.year || '—') + ' · ' + current.title + ' · ' + statusLabel(current.status) : '';
    $('cancelEdit').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('lockedNote').hidden = !locked();
    $('lockedNote').textContent = locked() ? t('स्वीकृत बजेट: हेर्न र प्रिन्ट गर्न मिल्छ। ', 'Approved budget: it can be viewed and printed. ') + t('निर्णय नं. ', 'Decision no. ') + (current.decision_no || '') + ' · ' + (current.decision_bs || '') + (current.minute ? ' · ' + current.minute : '') : '';
    if (locked() && current.signed) $('lockedNote').innerHTML += ' · <a href="' + esc(current.signed.url) + '" target="_blank">📎 ' + esc(current.signed.name) + '</a>';
    $('hApprove').textContent = t('बैठकबाट स्वीकृत बजेटको अभिलेख', 'Budget approved by the meeting');
    $('approveHint').textContent = t('बैठकबाट पारित र सहीछाप भएको अन्तिम प्रति मात्र अपलोड गर्नुहोस्।', 'Upload only the final copy passed by the meeting, signed and stamped.');
    $('lLinked').textContent = t('अभिलेखमा भएको स्वीकृत बैठक निर्णय — भए मात्र', 'Meeting decision in the minute book — optional');
    $('linkedDecision').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lDecision').textContent = t('बैठक निर्णय नम्बर *', 'Meeting decision number *'); $('lDecisionDate').textContent = t('बैठक निर्णय मिति (AD) *', 'Meeting decision date (AD) *');
    $('lSigned').textContent = t('सहीछाप भएको बजेट PDF वा फोटो *', 'Signed budget — PDF or photo *');
    $('approveNote').textContent = t('अपलोड गरेको कागजात र सफ्टवेयरको रकम मिलेको हुनुपर्छ। स्वीकृत भएपछि बजेट परिवर्तन गर्न मिल्दैन।', 'The uploaded copy must match the figures here. Once approved the budget cannot be changed.');
    $('approve').textContent = t('स्वीकृत बजेट सुरक्षित गर्नुहोस्', 'Save the approved budget');
}

/* Top, figures, drafts and records */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('योजना तथा बजेट', 'Planning & Budget');
    $('pageHint').textContent = t('बजेट र कार्ययोजना।', 'Budget and work plans.');
    $('flowHint').textContent = t('अनुमानित आम्दानी → क्षेत्रगत बाँडफाँट → कार्यक्रम → बैठकबाट स्वीकृत प्रति', 'Estimated income → sector allocation → programs → signed approval');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, approved = R.filter(r => r.status === 'approved'), preparing = R.filter(r => r.status !== 'approved');
    $('mAll').textContent = t('बजेट अभिलेख', 'Budget records'); $('mAllV').textContent = R.length; $('mAllHint').textContent = R[0] ? t('पछिल्लो: ', 'Latest: ') + (R[0].year || '—') : '';
    $('mApproved').textContent = t('स्वीकृत', 'Approved'); $('mApprovedV').textContent = approved.length; $('mApprovedHint').textContent = approved[0] ? cash(approved[0].available) : '';
    $('mDraft').textContent = t('तयारीमा', 'Preparing'); $('mDraftV').textContent = preparing.length; $('mDraftHint').textContent = t('अधुरो: ', 'Incomplete: ') + R.filter(r => r.status === 'incomplete').length;
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता', 'New budget');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };

function card(r) {
    return '<article class="archive-card"><header><strong>' + esc((r.year || '—') + ' · ' + r.title) + '</strong><small>' + esc(r.updated_bs) + '</small></header>'
        + '<div class="archive-metrics"><div><small>' + t('अनुमानित आम्दानी', 'Estimated income') + '</small><strong>' + cash(r.available) + '</strong></div><div><small>' + t('क्षेत्रगत बाँडफाँट', 'Allocated') + '</small><strong>' + cash(r.allocated) + '</strong></div><div><small>' + t('कार्यक्रम', 'Programs') + '</small><strong>' + r.programs.length + '</strong></div></div>'
        + (r.decision_no ? '<small>' + t('निर्णय नं. ', 'Decision no. ') + esc(r.decision_no) + ' · ' + esc(r.decision_bs || '') + '</small>' : '')
        + (r.status === 'approved' && r.programs.length ? '<div class="field-hint" style="margin-top:6px">' + r.programs.map((p, i) => { const a = r.actuals[i] || {income: 0, spent: 0}; return '<div>' + esc(p.name) + ': ' + t('बजेट ', 'Budget ') + cash(p.amount) + ' · ' + t('खर्च ', 'Spent ') + cash(a.spent) + ' · ' + t('खर्चपछि बाँकी बजेट ', 'Budget left after spending ') + cash(Number(p.amount || 0) - a.spent) + (a.income ? ' · ' + t('आम्दानी ', 'Income ') + cash(a.income) : '') + '</div>'; }).join('') + '</div>' : '')
        + '<footer><span class="badge-pos ' + (r.status === 'approved' ? 'paid' : r.status === 'incomplete' ? 'overdue' : '') + '">' + esc(statusLabel(r.status)) + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + '<a href="' + esc(r.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a> '
        + (DATA.can.delete && r.status !== 'approved' ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + (r.year || '') + ' ' + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>';
}
const F = {q: '', year: '', state: ''};
function filtered() { return DATA.records.filter(r => NCSearch.match([r.year, r.title, r.description, r.decision_no, r.minute, ...r.incomes.map(x => x.name), ...r.sectors.map(x => x.name), ...r.programs.map(x => x.name)].join(' '), F.q) && (!F.year || r.year === F.year) && (!F.state || r.status === F.state)); }
function paintRecords() {
    const drafts = DATA.records.filter(r => r.status === 'incomplete');
    $('draftTitle').textContent = t('मस्यौदा', 'Drafts'); $('draftCount').textContent = drafts.length;
    $('drafts').innerHTML = drafts.map(card).join('') || '<p class="field-hint" style="padding:8px 4px">' + t('मस्यौदा छैन।', 'No drafts.') + '</p>';
    $('recordsTitle').textContent = t('वार्षिक बजेट अभिलेख', 'Annual budget records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम वा कार्यक्रम खोज्नुहोस्', 'Search name or program'); $('fq').placeholder = t('नाम / कार्यक्रम / निर्णय खोज्नुहोस्', 'Name / program / decision');
    $('fYearLabel').textContent = t('आर्थिक वर्ष', 'Fiscal year'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = F.q || F.year || F.state ? t('फिल्टर अनुसार Preview / Print', 'Filtered preview / print') : t('सबै अभिलेख Preview / Print', 'Preview / print all');
    const opts = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    opts($('fYear'), [['', t('सबै आर्थिक वर्ष', 'All fiscal years')], ...[...new Set(DATA.records.map(r => r.year).filter(Boolean))].sort().reverse().map(y => [y, y])]);
    opts($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATUS).map(s => [s, statusLabel(s)])]);
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(card).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
document.addEventListener('click', e => { const b = e.target.closest('[data-view]'); if (!b) return; const r = DATA.records.find(x => String(x.id) === b.dataset.view); if (r) { load(r); openForm(true); $('budForm').scrollIntoView({behavior: 'smooth', block: 'start'}); } });
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fYear').onchange = () => { F.year = $('fYear').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.year = F.state = ''; $('fq').value = $('fYear').value = $('fState').value = ''; paintRecords(); };
$('csv').onclick = () => {
    const head = [t('आर्थिक वर्ष', 'Fiscal year'), t('शीर्षक', 'Title'), t('अवस्था', 'Status'), t('अनुमानित आम्दानी', 'Estimated income'), t('क्षेत्रगत बाँडफाँट', 'Allocated'), t('निर्णय नं.', 'Decision no.')];
    const rows = filtered().map(r => [r.year, r.title, statusLabel(r.status), r.available, r.allocated, r.decision_no || '']);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'budgets-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    $('previewBody').innerHTML = '<h2 style="color:#741128">' + t('वार्षिक बजेट अभिलेख', 'Annual budget records') + '</h2><table class="lines-table"><thead><tr><th>' + t('आर्थिक वर्ष', 'Fiscal year') + '</th><th>' + t('शीर्षक', 'Title') + '</th><th class="num">' + t('अनुमानित आम्दानी', 'Estimated income') + '</th><th>' + t('अवस्था', 'Status') + '</th></tr></thead><tbody>'
        + filtered().map(r => '<tr><td>' + esc(r.year) + '</td><td>' + esc(r.title) + '</td><td class="num">' + cash(r.available) + '</td><td>' + esc(statusLabel(r.status)) + '</td></tr>').join('') + '</tbody></table>';
    $('previewPrint').textContent = t('प्रिन्ट', 'Print'); $('previewClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('previewDialog').showModal();
};
$('previewClose').onclick = () => $('previewDialog').close();
$('previewPrint').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Budgets</title><style>body{font-family:Arial,sans-serif;padding:30px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:8px;text-align:left}</style>' + $('previewBody').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); drawRows(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

load(DATA.records.find(r => r.id === DATA.open) || null);
if (DATA.old && DATA.old.title !== undefined) {
    // Back with an error: the form as it was sent.
    const r = DATA.old.id ? DATA.records.find(x => String(x.id) === String(DATA.old.id)) : null;
    load(r || null);
    if (!r || r.status !== 'approved') {
        form = {incomes: DATA.old.incomes ? Object.values(DATA.old.incomes) : [], sectors: DATA.old.sectors ? Object.values(DATA.old.sectors) : [], programs: DATA.old.programs ? Object.values(DATA.old.programs).map(p => ({...p, sector: +p.sector || 0})) : []};
        $('year').value = DATA.old.fiscal_year || ''; $('budgetTitle').value = DATA.old.title || ''; $('opening').value = DATA.old.opening || 0; $('description').value = DATA.old.description || '';
    }
    openForm(true);
} else if (DATA.open || DATA.openNew) openForm(true);
render();
})();
</script>
@endpush
