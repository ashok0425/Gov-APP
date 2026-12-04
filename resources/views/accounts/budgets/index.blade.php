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
.ncbud .link-fold{border:1px dashed #dcc3cd;border-radius:10px;padding:10px 12px;margin:14px 0 4px}
.ncbud .link-fold summary{cursor:pointer;color:#641920;font-weight:700}
.ncbud .link-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncbud .revision{margin-top:18px;background:#fff;border:1px solid #eadde3;border-radius:14px;padding:12px 16px}
.ncbud .revision>summary{cursor:pointer;color:#741128;font-weight:700;font-size:17px}
.ncbud .revision .full{grid-column:1/-1}
.ncbud .rev-history div{border-top:1px solid #eadde3;padding:7px 0;font-size:14px}
.ncbud .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncbud .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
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
                    <details class="link-fold" id="linkFold">
                        <summary id="linkSummary"></summary>
                        @if (count($minutes))
                        <div style="margin-top:10px"><label for="refMinute" id="lRefMinute"></label>
                            <div class="link-row"><select id="refMinute" name="ref_minute_id"><option value=""></option>@foreach ($minutes as $m)<option value="{{ $m['id'] }}" data-print="{{ $m['print'] }}">{{ $m['label'] }}</option>@endforeach</select>
                            <button type="button" data-link-view="refMinute" class="link-view"></button></div></div>
                        @endif
                        @if (count($agreements))
                        <div style="margin-top:10px"><label for="refAgreement" id="lRefAgreement"></label>
                            <div class="link-row"><select id="refAgreement" name="ref_agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}" data-print="{{ $a['print'] }}">{{ $a['label'] }}</option>@endforeach</select>
                            <button type="button" data-link-view="refAgreement" class="link-view"></button></div></div>
                        @endif
                        <div style="margin-top:10px"><label for="refNote" id="lRefNote"></label><textarea id="refNote" name="ref_note" rows="2" maxlength="500"></textarea></div>
                        <p class="field-hint" id="linkHint"></p>
                    </details>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any() && ! old('_budget'))@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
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
                        <div><label id="lDecisionDate"></label><div class="rdate" data-date="decision"><input type="date" class="dp-ad" id="decisionDate" required aria-label="Decision date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="decision_date" class="dp-value"></div></div>
                        <div><label for="signedFile" id="lSigned"></label><input id="signedFile" name="signed" type="file" accept=".pdf,image/*" required></div>
                    </div>
                    <p class="field-hint" id="approveNote"></p>
                    <div class="cart-actions" style="grid-template-columns:1fr;padding:12px 0 0"><button type="submit" class="primary" id="approve"></button></div>
                </section>
            </form>
        </section>

        @if ($can['approve'])
        {{-- स्वीकृत बजेट संशोधन / रकमान्तर: by a signed meeting decision only; it changes the plan of the budget, not the cash. --}}
        <details class="revision" id="revision">
            <summary id="revTitle"></summary>
            <p class="field-hint" id="revHint"></p>
            <form id="revForm" method="POST">
                @csrf
                <div class="fields">
                    <div><label for="revBudget" id="lRevBudget"></label><select id="revBudget" name="_budget" required data-no-search></select></div>
                    <div><label for="revKind" id="lRevKind"></label><select id="revKind" name="kind" required data-no-search></select></div>
                    <div><label for="revSource" id="lRevSource"></label><select id="revSource" name="source_program" data-no-search></select></div>
                    <div><label for="revTarget" id="lRevTarget"></label><select id="revTarget" name="target_program" required data-no-search></select></div>
                    <div><label for="revAmount" id="lRevAmount"></label><input id="revAmount" name="amount" type="number" min="0.01" step="0.01" inputmode="decimal" required></div>
                    <div><label id="lRevDate"></label><div class="rdate" data-date="revision"><input type="date" class="dp-ad" required aria-label="Revision date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value"></div></div>
                    <div><label for="revDecision" id="lRevDecision"></label><select id="revDecision" name="minute_id" required><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}" data-date="{{ $d['date'] }}">{{ $d['label'] }}</option>@endforeach</select></div>
                    <div><label for="revFunding" id="lRevFunding"></label><input id="revFunding" name="funding_source" maxlength="255"></div>
                    <div class="full"><label for="revReason" id="lRevReason"></label><textarea id="revReason" name="reason" rows="2" maxlength="2000" required></textarea></div>
                </div>
                <div class="form-errors" id="revErrors" role="alert">@if (old('_budget') && $errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <div class="cart-actions" style="grid-template-columns:1fr;padding:12px 0 0"><button type="submit" class="primary" id="revSave"></button></div>
            </form>
            <div class="rev-history" id="revHistory"></div>
        </details>
        @endif

        <details class="draft-list" id="draftList">
            <summary><span id="draftTitle"></span><span id="draftCount"></span></summary>
            <div id="drafts"></div>
        </details>
        @include('accounts.partials.approval-requests', ['module' => 'budgets'])

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="false"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="panel bcard" id="records" style="position:relative" hidden>
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fYearLabel"></span><select id="fYear" data-no-search></select></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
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
    kinds: @json($kinds),
    can: @json($can),
    revise: @json(request()->boolean('revise')),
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
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
/* Dates: AD or BS, always posted as AD (the pattern of the office-records page). */
const dates = {};
document.querySelectorAll('#ncbud .rdate[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return value.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
    };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    dates[box.dataset.date] = api;
});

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
    // With more than one sector, ask which (as the reference does).
    let sector = 0;
    if (form.sectors.length > 1) {
        const chosen = prompt(t('कार्यक्रम कुन क्षेत्रमा थप्ने?', 'Which sector is the program for?') + '\n' + form.sectors.map((s, i) => (i + 1) + '. ' + (s.name || t('क्षेत्र ', 'Sector ') + (i + 1))).join('\n'), '1');
        if (chosen === null) return;
        sector = Number(window.NepaliFunctions ? NepaliFunctions.ConvertToNumber(String(chosen)) : chosen) - 1;
        if (!Number.isInteger(sector) || sector < 0 || sector >= form.sectors.length) { $('formErrors').textContent = t('सही क्षेत्र नम्बर छान्नुहोस्।', 'Choose a valid sector number.'); return; }
    }
    form.programs.push({name: '', amount: 0, sector}); drawRows();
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
    for (const [id, k] of [['refMinute', 'ref_minute_id'], ['refAgreement', 'ref_agreement_id'], ['refNote', 'ref_note']]) if ($(id)) { $(id).value = r ? (r[k] ?? '') : ''; $(id).disabled = locked(); }
    if (window.jQuery) jQuery('#refMinute, #refAgreement').trigger('change.select2');
    $('linkFold').open = !!(r && (r.ref_minute_id || r.ref_agreement_id || r.ref_note));
    if (dates.decision) dates.decision.set('');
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
$('linkedDecision').onchange = () => { const o = $('linkedDecision').selectedOptions[0]; if (o && o.value) { $('decision').value = o.dataset.number || $('decision').value; dates.decision.set(o.dataset.date || ''); } };
document.querySelectorAll('[data-link-view]').forEach(b => b.onclick = () => { const o = $(b.dataset.linkView).selectedOptions[0]; if (o && o.dataset.print) window.open(o.dataset.print, '_blank'); });
$('approveForm').onsubmit = e => {
    const f = $('signedFile').files[0];
    if (f && f.size > 3 * 1024 * 1024) { e.preventDefault(); alert(t('फाइल ३ MB भन्दा सानो राख्नुहोस्।', 'Keep the file under 3 MB.')); return; }
    if (!dates.decision.get()) { e.preventDefault(); alert(t('बैठक निर्णय मिति राख्नुहोस्।', 'Enter the meeting decision date.')); return; }
    if (!confirm(t('हस्ताक्षरित कागजात र बजेटको विवरण मिलेको पुष्टि गर्नुहुन्छ?', 'Do you confirm the signed document matches the budget?'))) e.preventDefault();
};

/* स्वीकृत बजेट संशोधन / रकमान्तर */
const approvedBudgets = () => DATA.records.filter(r => r.status === 'approved');
const KIND = k => DATA.kinds[k] ? t(DATA.kinds[k][0], DATA.kinds[k][1]) : k;
function revPrograms() {
    if (!$('revForm')) return;
    const b = DATA.records.find(r => String(r.id) === $('revBudget').value);
    for (const id of ['revSource', 'revTarget']) {
        const v = $(id).value;
        $(id).replaceChildren(new Option(t('— छान्नुहोस् —', '— Select —'), ''), ...(b ? b.programs.map((p, i) => new Option(p.name + ' · ' + cash(p.amount), i)) : []));
        $(id).value = v;
    }
    $('revForm').action = b ? b.revise : '';
    const name = i => b && b.programs[i] ? b.programs[i].name : '#' + i;
    $('revHistory').innerHTML = b && b.revisions.length ? '<h3 style="color:#741128;font-size:16px;margin:12px 0 4px">' + t('संशोधन इतिहास', 'Revision history') + '</h3>' + [...b.revisions].reverse().map(r => '<div><strong>' + esc(r.no) + '</strong> · ' + esc(r.bs || r.date) + ' · ' + esc(KIND(r.kind)) + ' · ' + cash(r.amount)
        + '<br><small>' + esc((r.source !== null ? name(r.source) + ' → ' : '') + name(r.target)) + (r.decision ? ' · ' + t('निर्णय: ', 'Decision: ') + esc(r.decision) : '') + (r.funding ? ' · ' + t('थप स्रोत: ', 'Extra source: ') + esc(r.funding) : '') + (r.by ? ' · ' + esc(r.by) : '') + '</small><br>' + esc(r.reason) + '</div>').join('') : '';
}
function revKind() { if (!$('revForm')) return; const tr = $('revKind').value === 'transfer'; $('revSource').disabled = !tr; $('revSource').required = tr; if (!tr) $('revSource').value = ''; }
function paintRevision() {
    if (!$('revForm')) return;
    const keep = $('revBudget').value, A = approvedBudgets();
    $('revision').hidden = !A.length;
    $('revBudget').replaceChildren(new Option(t('— छान्नुहोस् —', '— Select —'), ''), ...A.map(b => new Option((b.year || '—') + ' · ' + b.title, b.id)));
    $('revBudget').value = keep || (A.length === 1 ? A[0].id : '');
    const k = $('revKind').value;
    $('revKind').replaceChildren(...Object.keys(DATA.kinds).map(x => new Option(KIND(x), x)));
    $('revKind').value = k || 'transfer';
    $('revTitle').textContent = t('स्वीकृत बजेट संशोधन / रकमान्तर', 'Approved budget revision / transfer');
    $('revHint').textContent = t('हस्ताक्षरयुक्त बैठक निर्णयअनुसार मात्र। यसले बजेटको योजना बदल्छ; नगद कारोबार चढाउँदैन।', 'Only by a signed meeting decision. It changes the budget plan; it posts no cash entry.');
    $('lRevBudget').textContent = t('स्वीकृत वार्षिक बजेट *', 'Approved annual budget *'); $('lRevKind').textContent = t('संशोधन प्रकार *', 'Revision type *');
    $('lRevSource').textContent = t('रकमान्तर गर्ने स्रोत कार्यक्रम', 'Source program (transfer)'); $('lRevTarget').textContent = t('संशोधन गर्ने कार्यक्रम *', 'Program to revise *');
    $('lRevAmount').textContent = t('संशोधन रकम *', 'Revision amount *'); $('lRevDate').textContent = t('संशोधन मिति *', 'Revision date *');
    $('lRevDecision').textContent = t('हस्ताक्षरयुक्त बैठक निर्णय *', 'Signed meeting decision *'); $('revDecision').options[0].textContent = t('— छान्नुहोस् —', '— Select —');
    $('lRevFunding').textContent = t('थप अनुमानित स्रोत — आवश्यक भए', 'Additional estimated funding source — if needed'); $('lRevReason').textContent = t('संशोधनको कारण *', 'Reason for the revision *');
    $('revSave').textContent = t('संशोधन सुरक्षित गर्नुहोस्', 'Save revision');
    revPrograms(); revKind();
}
if ($('revForm')) {
    dates.revision.set(today());
    $('revBudget').onchange = revPrograms;
    $('revKind').onchange = revKind;
    $('revForm').onsubmit = e => {
        const err = m => { e.preventDefault(); $('revErrors').textContent = m; };
        if (!$('revBudget').value) return err(t('स्वीकृत बजेट छान्नुहोस्।', 'Choose the approved budget.'));
        if (!dates.revision.get()) return err(t('संशोधनको मिति मिलाउनुहोस्।', 'Check the revision date.'));
        const d = $('revDecision').selectedOptions[0];
        if (d && d.dataset.date && dates.revision.get() < d.dataset.date) return err(t('संशोधनको मिति बैठक निर्णयभन्दा अघि हुन मिल्दैन।', 'The revision date cannot be before the meeting decision.'));
        if ($('revKind').value === 'transfer' && $('revSource').value === $('revTarget').value) return err(t('स्रोत र लक्ष्य कार्यक्रम फरक हुनुपर्छ।', 'The source and target programs must differ.'));
        if (!confirm(t('बैठक निर्णयअनुसार यो संशोधन सुरक्षित गर्ने?', 'Save this revision as the meeting decided?'))) e.preventDefault();
    };
}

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
    $('lDecision').textContent = t('बैठक निर्णय नम्बर *', 'Meeting decision number *'); $('lDecisionDate').textContent = t('बैठक निर्णय मिति *', 'Meeting decision date *');
    $('linkSummary').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    if ($('lRefMinute')) { $('lRefMinute').textContent = t('बैठक / निर्णय खोज्नुहोस्', 'Find a meeting / decision'); $('refMinute').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —'); }
    if ($('lRefAgreement')) { $('lRefAgreement').textContent = t('सम्झौता खोज्नुहोस्', 'Find an agreement'); $('refAgreement').options[0].textContent = t('— नजोड्ने / खाली छोड्ने —', '— Do not link / leave empty —'); }
    document.querySelectorAll('#ncbud .link-view').forEach(b => b.textContent = t('हेर्नुहोस्', 'View'));
    $('lRefNote').textContent = t('यस सन्दर्भको विवरण — भएमा', 'Note on this reference — if any');
    $('refNote').placeholder = t('जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार।', 'E.g. Under clause 3 of agreement no. 12.');
    $('linkHint').textContent = t('निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।', 'You may write only the note, or leave all of this empty.');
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
        + (r.revisions.length ? '<br><small>' + t('संशोधन: ', 'Revisions: ') + r.revisions.length + ' · ' + t('पछिल्लो ', 'latest ') + esc(r.revisions[r.revisions.length - 1].bs) + '</small>' : '')
        + (r.status === 'approved' && r.programs.length ? '<div class="field-hint" style="margin-top:6px">' + r.programs.map((p, i) => { const a = r.actuals[i] || {income: 0, spent: 0}; return '<div>' + esc(p.name) + ': ' + t('बजेट ', 'Budget ') + cash(p.amount) + ' · ' + t('खर्च ', 'Spent ') + cash(a.spent) + ' · ' + t('खर्चपछि बाँकी बजेट ', 'Budget left after spending ') + cash(Number(p.amount || 0) - a.spent) + (a.income ? ' · ' + t('आम्दानी ', 'Income ') + cash(a.income) : '') + '</div>'; }).join('') + '</div>' : '')
        + '<footer><span class="badge-pos ' + (r.status === 'approved' ? 'paid' : r.status === 'incomplete' ? 'overdue' : '') + '">' + esc(statusLabel(r.status)) + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + '<button type="button" data-preview="' + esc(r.print) + '">' + t('प्रिभ्यु', 'Preview') + '</button> '
        + '<a href="' + esc(r.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a> '
        + (DATA.can.delete && r.status !== 'approved' ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + (r.year || '') + ' ' + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>';
}
const F = {q: '', year: '', state: ''};
const period = window.NCPeriod ? NCPeriod.bind('f', () => paintRecords()) : {test: () => true, reset() {}};
function filtered() { return DATA.records.filter(r => period.test(r.updated || '') && NCSearch.match([r.year, r.title, r.description, r.decision_no, r.minute, ...r.incomes.map(x => x.name), ...r.sectors.map(x => x.name), ...r.programs.map(x => x.name)].join(' '), F.q) && (!F.year || r.year === F.year) && (!F.state || r.status === F.state)); }
function paintRecords() {
    const drafts = DATA.records.filter(r => r.status === 'incomplete');
    $('draftTitle').textContent = t('मस्यौदा', 'Drafts'); $('draftCount').textContent = drafts.length;
    $('drafts').innerHTML = drafts.map(card).join('') || '<p class="field-hint" style="padding:8px 4px">' + t('मस्यौदा छैन।', 'No drafts.') + '</p>';
    $('recordsTitle').textContent = t('वार्षिक बजेट अभिलेख', 'Annual budget records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम वा कार्यक्रम खोज्नुहोस्', 'Search name or program'); $('fq').placeholder = t('नाम / कार्यक्रम / निर्णय खोज्नुहोस्', 'Name / program / decision');
    $('fYearLabel').textContent = t('आर्थिक वर्ष', 'Fiscal year'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = F.q || F.year || F.state || $('fPeriod').value ? t('फिल्टर अनुसार Preview / Print', 'Filtered preview / print') : t('सबै अभिलेख Preview / Print', 'Preview / print all');
    const opts = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    opts($('fYear'), [['', t('सबै आर्थिक वर्ष', 'All fiscal years')], ...[...new Set(DATA.records.map(r => r.year).filter(Boolean))].sort().reverse().map(y => [y, y])]);
    opts($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(STATUS).map(s => [s, statusLabel(s)])]);
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(card).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
document.addEventListener('click', e => { const p = e.target.closest('[data-preview]'); if (p) NCPreview.open(p.dataset.preview); });
document.addEventListener('click', e => { const b = e.target.closest('[data-view]'); if (!b) return; const r = DATA.records.find(x => String(x.id) === b.dataset.view); if (r) { load(r); openForm(true); $('budForm').scrollIntoView({behavior: 'smooth', block: 'start'}); } });
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fYear').onchange = () => { F.year = $('fYear').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.year = F.state = ''; $('fq').value = $('fYear').value = $('fState').value = ''; period.reset(); paintRecords(); };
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

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); drawRows(); paintRecords(); paintRevision(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

load(DATA.records.find(r => r.id === DATA.open) || null);
if (DATA.old && DATA.old.title !== undefined) {
    // Back with an error: the form as it was sent.
    const r = DATA.old.id ? DATA.records.find(x => String(x.id) === String(DATA.old.id)) : null;
    load(r || null);
    if (!r || r.status !== 'approved') {
        form = {incomes: DATA.old.incomes ? Object.values(DATA.old.incomes) : [], sectors: DATA.old.sectors ? Object.values(DATA.old.sectors) : [], programs: DATA.old.programs ? Object.values(DATA.old.programs).map(p => ({...p, sector: +p.sector || 0})) : []};
        $('year').value = DATA.old.fiscal_year || ''; $('budgetTitle').value = DATA.old.title || ''; $('opening').value = DATA.old.opening || 0; $('description').value = DATA.old.description || '';
        for (const [id, k] of [['refMinute', 'ref_minute_id'], ['refAgreement', 'ref_agreement_id'], ['refNote', 'ref_note']]) if ($(id)) $(id).value = DATA.old[k] || '';
    }
    openForm(true);
} else if (DATA.open || DATA.openNew) openForm(true);
render();
if ($('revForm') && DATA.old && DATA.old.reason !== undefined && DATA.old._budget) {
    // Back from a revision with an error: the revision as it was sent.
    $('revBudget').value = DATA.old._budget; $('revKind').value = DATA.old.kind || 'transfer'; revPrograms(); revKind();
    $('revSource').value = DATA.old.source_program ?? ''; $('revTarget').value = DATA.old.target_program ?? '';
    for (const [id, k] of [['revAmount', 'amount'], ['revDecision', 'minute_id'], ['revFunding', 'funding_source'], ['revReason', 'reason']]) $(id).value = DATA.old[k] ?? '';
    dates.revision.set(DATA.old.date || today());
    $('revision').open = true; $('revision').scrollIntoView({block: 'start'});
} else if ($('revForm') && DATA.revise) { $('revBudget').value = DATA.open || $('revBudget').value; revPrograms(); $('revision').open = true; }
})();
</script>
@endpush
