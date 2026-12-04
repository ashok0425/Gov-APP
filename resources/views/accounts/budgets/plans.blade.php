@extends('layout.master')
{{--
    योजना तथा बजेट → कार्ययोजना, as in the Nepal Connect reference: the same
    header as the annual budget (title, hint, date, figures, the two tabs),
    then "+ नयाँ दर्ता": fiscal year (approved budgets only) → program →
    its six figures and the plan's fields, "कार्ययोजना सेभ" / "कार्ययोजना
    प्रिन्ट"; the records list the approved budgets ("View" opens that year).
    The free-form work-plan records of before stay readable in a fold.
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncplan .hint-line{color:#6c6068;font-size:14px;margin:0 0 12px}
.ncplan .plan-figs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0 16px}
.ncplan .plan-figs div{background:#f7eff2;border-radius:10px;padding:9px 11px;color:#581e2b;font-size:13px}
.ncplan .plan-figs strong{display:block;color:#741128;font-size:17px;margin-top:3px}
.ncplan .plan-figs .neg strong{color:#962938}
.ncplan .plan-head h2{color:#741128;font-size:20px;margin:0}
.ncplan .plan-head p{color:#6c6068;margin:2px 0 0}
.ncplan .full{grid-column:1/-1}
.ncplan .two{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin-top:12px}
.ncplan .two button{width:100%}
.ncplan .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncplan .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncplan .old-list{margin:14px 0}
.ncplan .old-list summary{display:flex;justify-content:space-between;cursor:pointer;background:#fff;border:1px solid #eadde3;border-radius:11px;padding:11px 15px;color:#741128;font-weight:700}
.ncplan .old-list .archive-card{margin-top:8px}
.ncplan .prog-list{font-size:14px;margin-top:6px}
.ncplan .prog-list div{border-top:1px dashed #eadde3;padding:4px 0}
@media(max-width:700px){.ncplan .plan-figs{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>

<div class="ncpos ncbill ncplan" id="ncplan">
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
            <div class="metric"><label id="mBudgets"></label><strong id="mBudgetsV"></strong><small id="mBudgetsHint"></small></div>
            <div class="metric received"><label id="mPrograms"></label><strong id="mProgramsV"></strong><small id="mProgramsHint"></small></div>
            <div class="metric"><label id="mPlans"></label><strong id="mPlansV"></strong><small id="mPlansHint"></small></div>
        </div>

        @include('accounts.budgets.tabs', ['active' => 'plans', 'budgetsUrl' => $budgetsUrl, 'plansUrl' => route('accounts.plans.index')])
        <p class="hint-line" id="flowHint"></p>

        <button type="button" class="begin-bill" id="begin" aria-expanded="false" aria-controls="planForm">
            <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
        </button>

        @if ($can['create'] || $can['edit'])
            @include('accounts.partials.drafts', ['module' => 'plans'])
        @endif
        <section id="planForm" hidden>
            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="hPrograms"></h2><p id="programsHint"></p></div>
                <div class="fields">
                    <div><label for="planYear" id="lYear"></label><select id="planYear" data-no-search></select></div>
                    <div><label for="planProgram" id="lProgram"></label><select id="planProgram" data-no-search></select></div>
                </div>
                <p class="field-hint" id="pickFirst"></p>

                <form id="saveForm" method="POST" hidden>
                    @csrf
                    <input type="hidden" name="_budget" id="budgetField"><input type="hidden" name="_program" id="programField">
                    <div class="plan-head" style="margin-top:14px"><h2 id="progName"></h2><p id="progSub"></p></div>
                    <div class="plan-figs">
                        <div><span id="fApproved"></span><strong id="vApproved"></strong></div>
                        <div><span id="fEstimate"></span><strong id="vEstimate"></strong></div>
                        <div id="diffBox"><span id="fDiff"></span><strong id="vDiff"></strong></div>
                        <div><span id="fIncome"></span><strong id="vIncome"></strong></div>
                        <div><span id="fSpent"></span><strong id="vSpent"></strong></div>
                        <div id="leftBox"><span id="fLeft"></span><strong id="vLeft"></strong></div>
                    </div>
                    <div class="fields">
                        <div><label for="estimate" id="lEstimate"></label><input id="estimate" name="estimate" type="number" min="0" step="0.01" inputmode="decimal" required></div>
                        <div><label for="reason" id="lReason"></label><input id="reason" name="reason" maxlength="1000"></div>
                        <div><label for="location" id="lLocation"></label><input id="location" name="location" maxlength="255"></div>
                        <div><label for="responsible" id="lResponsible"></label><input id="responsible" name="responsible" maxlength="255"></div>
                        <div><label for="minuteId" id="lDecision"></label><select id="minuteId" name="minute_id"><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}">{{ $d['label'] }}</option>@endforeach</select></div>
                        <div><label for="agreementId" id="lAgreement"></label><select id="agreementId" name="agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></div>
                        <div><label id="lStart"></label><div class="rdate" data-date="start"><input type="date" class="dp-ad" aria-label="Start date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="start" class="dp-value"></div></div>
                        <div><label id="lEnd"></label><div class="rdate" data-date="end"><input type="date" class="dp-ad" aria-label="End date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="end" class="dp-value"></div></div>
                        <div><label for="progress" id="lProgress"></label><select id="progress" name="progress" data-no-search>@foreach ($statuses as $k => $s)<option value="{{ $k }}">{{ $s[0] }}</option>@endforeach</select></div>
                        <div><label for="percent" id="lPercent"></label><input id="percent" name="percent" type="number" min="0" max="100" step="0.01"></div>
                        <div class="full"><label for="target" id="lTarget"></label><textarea id="target" name="target" rows="3" maxlength="5000"></textarea></div>
                    </div>
                    <p class="field-hint" id="actualHint"></p>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="two">
                        @if ($can['create'] || $can['edit'])<button type="submit" class="primary" id="savePlan"></button>@endif
                        @if ($can['create'] || $can['edit'])@include('accounts.partials.draft-button', ['module' => 'plans', 'class' => 'secondary'])@endif
                        <button type="button" id="printPlan"></button>
                    </div>
                </form>
            </section>
        </section>

        @include('accounts.partials.approval-requests', ['module' => 'plans'])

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

        @if (count($old))
            <details class="old-list" id="oldList">
                <summary><span id="oldTitle"></span><span>{{ count($old) }}</span></summary>
                <div id="oldRecords"></div>
            </details>
        @endif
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
    old: @json($old),
    statuses: @json($statuses),
    can: @json($can),
    open: @json($open),
    openProgram: @json($openProgram),
    oldInput: @json($oldInput ?: null),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang;
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    num = v => Number(v) || 0,
    cash = v => t('रु. ', 'Rs. ') + num(v).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
const statusLabel = s => DATA.statuses[s] ? t(DATA.statuses[s][0], DATA.statuses[s][1]) : s;
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');

/* ---------- Dates: AD or BS, always posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
document.querySelectorAll('.rdate[data-date]').forEach(box => {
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

/* ---------- Year → program → the plan ---------- */
const budget = () => DATA.records.find(r => String(r.id) === $('planYear').value);
const program = () => { const b = budget(); return b && $('planProgram').value !== '' ? b.programs[+$('planProgram').value] : null; };
function fillYears() {
    const v = $('planYear').value;
    $('planYear').replaceChildren(new Option(t('आर्थिक वर्ष छान्नुहोस्', 'Choose fiscal year'), ''), ...DATA.records.map(r => new Option(r.year || '—', r.id)));
    $('planYear').value = v;
}
function fillPrograms() {
    const b = budget(), v = $('planProgram').value;
    $('planProgram').replaceChildren(new Option(t('कार्यक्रम छान्नुहोस्', 'Choose program'), ''), ...(b ? b.programs.map(p => new Option((p.sector ? p.sector + ' / ' : '') + p.name, p.index)) : []));
    $('planProgram').value = b && b.programs[v] ? v : '';
}
function figures() {
    const p = program(); if (!p) return;
    const est = num($('estimate').value), diff = num(p.amount) - est, left = num(p.amount) - num(p.spent);
    $('vApproved').textContent = cash(p.amount); $('vEstimate').textContent = cash(est); $('vDiff').textContent = cash(diff);
    $('vIncome').textContent = cash(p.income); $('vSpent').textContent = cash(p.spent); $('vLeft').textContent = cash(left);
    $('diffBox').classList.toggle('neg', diff < 0); $('leftBox').classList.toggle('neg', left < 0);
    $('lReason').textContent = t('फरक पर्नुको कारण', 'Reason for difference') + (Math.abs(diff) > 0.004 ? ' *' : '');
    $('reason').required = Math.abs(diff) > 0.004;
}
function loadPlan(keepInput) {
    const b = budget(), p = program();
    $('saveForm').hidden = !p; $('pickFirst').hidden = !!p;
    if (!p) return;
    $('saveForm').action = b.store.replace('__PROGRAM__', p.index);
    $('budgetField').value = b.id; $('programField').value = p.index;
    const d = keepInput || p.plan || {};
    $('estimate').value = d.estimate ?? p.amount;
    for (const k of ['reason', 'location', 'responsible', 'target']) $(k).value = d[k] ?? '';
    $('minuteId').value = d.minute_id ?? ''; $('agreementId').value = d.agreement_id ?? '';
    $('progress').value = d.progress || 'not-started'; $('percent').value = num(d.percent);
    dates.start.set(d.start || ''); dates.end.set(d.end || '');
    if (window.jQuery) jQuery('#minuteId, #agreementId').trigger('change.select2');
    for (const id of ['estimate', 'reason', 'location', 'responsible', 'minuteId', 'agreementId', 'progress', 'percent', 'target']) $(id).disabled = !(p.plan ? DATA.can.edit : DATA.can.create);
    paintPlan(); figures();
}
$('planYear').onchange = () => { $('planProgram').value = ''; fillPrograms(); loadPlan(); };
$('planProgram').onchange = () => { $('formErrors').textContent = ''; loadPlan(); };
$('estimate').oninput = figures;
$('saveForm').onsubmit = e => {
    const p = program(), est = num($('estimate').value), pc = num($('percent').value);
    if (est < 0 || pc < 0 || pc > 100) { e.preventDefault(); $('formErrors').textContent = t('रकम र प्रगति जाँच्नुहोस्।', 'Check the amount and progress.'); return; }
    if (Math.abs(est - num(p.amount)) > 0.004 && !$('reason').value.trim()) { e.preventDefault(); $('formErrors').textContent = t('लागत फरक भए कारण लेख्नुहोस्।', 'Write the reason when the cost differs.'); $('reason').focus(); }
};
$('printPlan').onclick = () => {
    const b = budget(), p = program(); if (!p) return;
    const sel = el => el.value ? el.selectedOptions[0].textContent : '';
    const rows = [[t('स्वीकृत बजेट', 'Approved budget'), cash(p.amount)], [t('लागत अनुमान', 'Cost estimate'), cash($('estimate').value)], [t('फरकको कारण', 'Reason for difference'), $('reason').value],
        [t('स्थान', 'Site'), $('location').value], [t('जिम्मेवार', 'Responsible'), $('responsible').value], [t('बैठक निर्णय', 'Meeting decision'), sel($('minuteId'))], [t('सम्झौता', 'Agreement'), sel($('agreementId'))],
        [t('सुरु मिति', 'Start date'), dates.start.get() ? bsOf(dates.start.get()) + ' (' + dates.start.get() + ')' : ''], [t('समाप्ति', 'End'), dates.end.get() ? bsOf(dates.end.get()) + ' (' + dates.end.get() + ')' : ''],
        [t('कामको अवस्था', 'Work status'), statusLabel($('progress').value)], [t('लक्ष्य', 'Target'), $('target').value], [t('प्रगति', 'Progress'), num($('percent').value) + '%'],
        [t('वास्तविक खर्च', 'Actual spending'), cash(p.spent)], [t('खर्चपछि बाँकी बजेट', 'Budget left after spending'), cash(num(p.amount) - num(p.spent))]];
    printHTML(t('कार्ययोजना', 'Work plan'), '<h1>' + t('कार्ययोजना', 'Work plan') + '</h1><p>' + t('आर्थिक वर्ष: ', 'Fiscal year: ') + esc(b.year) + ' · ' + t('कार्यक्रम: ', 'Program: ') + esc((p.sector ? p.sector + ' / ' : '') + p.name) + '</p><table>'
        + rows.map(z => '<tr><th>' + esc(z[0]) + '</th><td>' + esc(z[1]) + '</td></tr>').join('') + '</table><div class="sign"><span>' + t('तयार गर्ने', 'Prepared by') + '</span><span>' + t('स्वीकृत गर्ने', 'Approved by') + '</span></div>');
};
function printHTML(title, content) {
    const w = window.open('', '_blank'); if (!w) { alert(t('प्रिन्ट पपअप अनुमति दिनुहोस्', 'Allow print popups')); return; }
    w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px;color:#222}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:8px;text-align:left}h1{text-align:center}.sign{display:flex;justify-content:space-between;margin-top:65px}</style></head><body>' + content + '</body></html>');
    w.document.close(); w.focus(); setTimeout(() => w.print(), 350);
}

function paintPlan() {
    const b = budget(), p = program();
    $('lYear').textContent = t('आर्थिक वर्ष', 'Fiscal year'); $('lProgram').textContent = t('कार्यक्रम छान्नुहोस्', 'Choose program');
    $('hPrograms').textContent = t('स्वीकृत वार्षिक बजेटका कार्यक्रमहरू', 'Programs of the approved annual budget');
    $('programsHint').textContent = t('कार्यक्रम र स्वीकृत रकम बजेटबाट आउँछन्। कार्ययोजनामा फरक लागत अनुमान राख्दा मूल बजेट परिवर्तन हुँदैन।', 'Programs and approved amounts come from the budget. A different cost estimate in the plan does not change the budget.');
    $('pickFirst').textContent = DATA.records.length ? t('पहिले स्वीकृत आर्थिक वर्ष र कार्यक्रम छान्नुहोस्।', 'First choose an approved fiscal year and a program.') : t('स्वीकृत वार्षिक बजेट छैन। पहिले वार्षिक बजेट स्वीकृत गर्नुहोस्।', 'There is no approved annual budget yet. Approve the annual budget first.');
    $('fApproved').textContent = t('स्वीकृत बजेट', 'Approved budget'); $('fEstimate').textContent = t('कार्ययोजना लागत अनुमान', 'Plan cost estimate'); $('fDiff').textContent = t('लागत फरक', 'Cost difference');
    $('fIncome').textContent = t('वास्तविक आम्दानी', 'Actual income'); $('fSpent').textContent = t('वास्तविक खर्च', 'Actual spending'); $('fLeft').textContent = t('खर्चपछि बाँकी बजेट', 'Budget left after spending');
    $('lEstimate').textContent = t('कार्ययोजनाको लागत अनुमान (रु.) *', 'Plan cost estimate (Rs.) *');
    $('lLocation').textContent = t('कार्यस्थल', 'Work site'); $('lResponsible').textContent = t('जिम्मेवार व्यक्ति/समिति', 'Responsible person / committee');
    $('lDecision').textContent = t('सम्बन्धित स्वीकृत बैठक निर्णय — भए मात्र', 'Related approved meeting decision — optional');
    $('lAgreement').textContent = t('सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional');
    $('minuteId').options[0].textContent = $('agreementId').options[0].textContent = t('— अभिलेखबाट छान्ने भए मात्र —', '— Pick from the records, if any —');
    $('lStart').textContent = t('सुरु मिति', 'Start date'); $('lEnd').textContent = t('समाप्ति मिति', 'End date');
    $('lProgress').textContent = t('कामको अवस्था', 'Work status'); [...$('progress').options].forEach(o => o.textContent = statusLabel(o.value));
    $('lPercent').textContent = t('कामको प्रगति (%)', 'Work progress (%)'); $('lTarget').textContent = t('लक्ष्य र कामको विवरण', 'Target and description of the work');
    $('actualHint').textContent = t('वास्तविक आम्दानी र खर्च दैनिक कारोबारमा यही कार्यक्रम छानेका कारोबारबाट आउँछ। बाँकी बजेट स्वीकृत रकमबाट खर्च घटाएर देखाइन्छ। यस फाराममा छुट्टै खर्च लेखिँदैन।', 'Actual income and spending come from the daily entries that chose this program. The budget left is the approved amount less spending. No spending is entered on this form.');
    if ($('savePlan')) $('savePlan').textContent = t('कार्ययोजना सेभ', 'Save work plan');
    $('printPlan').textContent = t('कार्ययोजना प्रिन्ट', 'Print work plan');
    if (p) { $('progName').textContent = p.name; $('progSub').textContent = [p.sector, b.year, p.plan ? t('कार्ययोजना बनेको', 'Plan made') : t('कार्ययोजना बाँकी', 'No plan yet')].filter(Boolean).join(' · '); }
    figures();
}

/* ---------- Top, figures, records ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('योजना तथा बजेट', 'Planning & Budget');
    $('pageHint').textContent = t('बजेट र कार्ययोजना।', 'Budget and work plans.');
    $('flowHint').textContent = t('स्वीकृत वार्षिक बजेटबाट कार्यक्रम छानेर लागत, जिम्मेवारी र प्रगति राख्नुहोस्।', 'Select approved programs to plan costs and track progress.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, programs = R.reduce((n, r) => n + r.programs.length, 0), plans = R.reduce((n, r) => n + r.programs.filter(p => p.plan).length, 0);
    $('mBudgets').textContent = t('स्वीकृत बजेट', 'Approved budgets'); $('mBudgetsV').textContent = R.length; $('mBudgetsHint').textContent = R[0] ? t('पछिल्लो: ', 'Latest: ') + (R[0].year || '—') : '';
    $('mPrograms').textContent = t('कुल कार्यक्रम', 'Total programs'); $('mProgramsV').textContent = programs; $('mProgramsHint').textContent = t('बाँकी: ', 'Without a plan: ') + (programs - plans);
    $('mPlans').textContent = t('कार्ययोजना बनेका', 'Plans made'); $('mPlansV').textContent = plans; $('mPlansHint').textContent = t('सम्पन्न: ', 'Completed: ') + R.reduce((n, r) => n + r.programs.filter(p => p.plan && p.plan.progress === 'completed').length, 0);
    $('beginLabel').textContent = t('नयाँ दर्ता', 'New entry');
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
function openForm(open) { $('planForm').hidden = !open; $('begin').setAttribute('aria-expanded', String(open)); }
$('begin').onclick = () => openForm($('planForm').hidden);

const F = {q: '', year: '', state: ''};
const period = window.NCPeriod ? NCPeriod.bind('f', () => paintRecords()) : {test: () => true, reset() {}};
function filtered() { return DATA.records.filter(r => period.test(r.updated || '') && NCSearch.match([r.year, r.title, ...r.programs.flatMap(p => [p.name, p.sector, p.plan?.responsible, p.plan?.location, p.plan?.target])].join(' '), F.q) && (!F.year || r.year === F.year) && (!F.state || F.state === 'approved')); }
function card(r) {
    const made = r.programs.filter(p => p.plan).length;
    return '<article class="archive-card"><header><strong>' + esc((r.year || '—') + ' · ' + (r.title || t('वार्षिक बजेट', 'Annual budget'))) + '</strong><small>' + t('स्वीकृत', 'Approved') + ' · ' + cash(r.available) + '</small></header>'
        + '<div class="archive-metrics"><div><small>' + t('कार्यक्रम', 'Programs') + '</small><strong>' + r.programs.length + '</strong></div><div><small>' + t('कार्ययोजना बनेका', 'Plans made') + '</small><strong>' + made + '</strong></div><div><small>' + t('कार्ययोजना लागत', 'Plan cost') + '</small><strong>' + cash(r.programs.reduce((n, p) => n + num(p.plan ? p.plan.estimate : p.amount), 0)) + '</strong></div></div>'
        + '<div class="prog-list">' + r.programs.map(p => '<div>' + esc((p.sector ? p.sector + ' / ' : '') + p.name) + ' · ' + (p.plan ? esc(statusLabel(p.plan.progress)) + ' · ' + num(p.plan.percent) + '% · ' + cash(p.plan.estimate) : '<span class="field-hint">' + t('कार्ययोजना बाँकी', 'No plan yet') + '</span>') + '</div>').join('') + '</div>'
        + '<footer><span class="badge-pos paid">' + t('स्वीकृत', 'Approved') + '</span><div><button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> <button type="button" data-preview="' + r.id + '">' + t('प्रिभ्यु', 'Preview') + '</button></div></footer></article>';
}
function paintRecords() {
    $('recordsTitle').textContent = t('अभिलेख', 'Records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम वा कार्यक्रम खोज्नुहोस्', 'Search name or program'); $('fq').placeholder = t('नाम / कार्यक्रम / निर्णय खोज्नुहोस्', 'Name / program / decision');
    $('fYearLabel').textContent = t('आर्थिक वर्ष', 'Fiscal year'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    $('fClear').textContent = t('रिसेट', 'Reset'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = F.q || F.year || F.state || $('fPeriod').value ? t('फिल्टर अनुसार Preview / Print', 'Filtered preview / print') : t('सबै अभिलेख Preview / Print', 'Preview / print all');
    const opts = (el, list) => { const v = el.value; el.innerHTML = list.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    opts($('fYear'), [['', t('सबै आर्थिक वर्ष', 'All fiscal years')], ...[...new Set(DATA.records.map(r => r.year).filter(Boolean))].sort().reverse().map(y => [y, y])]);
    opts($('fState'), [['', t('सबै अवस्था', 'All statuses')], ['draft', t('तयारीमा', 'Preparing')], ['approved', t('स्वीकृत', 'Approved')]]);
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(card).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No matching records.') + '</p>';
    if ($('oldTitle')) {
        $('oldTitle').textContent = t('पुराना कार्ययोजना अभिलेख', 'Earlier work-plan records');
        $('oldRecords').innerHTML = '<p class="field-hint" style="padding:6px 4px">' + t('पहिले दर्ता भएका कार्ययोजना — हेर्न र प्रिन्ट गर्न मात्र।', 'Work plans recorded before — to view and print only.') + '</p>'
            + DATA.old.map(o => '<article class="archive-card"><header><strong>' + esc(o.title) + '</strong><small>' + esc([o.start, o.end].filter(Boolean).join(' → ')) + '</small></header>'
            + '<small>' + esc([o.responsible, o.amount ? cash(o.amount) : '', o.progress !== null ? o.progress + '%' : ''].filter(Boolean).join(' · ')) + '</small>' + (o.body ? '<p class="field-hint">' + esc(o.body) + '</p>' : '')
            + '<footer><span class="badge-pos">' + esc(t(o.status[0], o.status[1])) + '</span><div><a href="' + esc(o.print) + '" target="_blank"><button type="button">' + t('प्रिन्ट', 'Print') + '</button></a></div></footer></article>').join('');
    }
}
function previewRows() { return filtered().flatMap(r => r.programs.map(p => [r.year, (p.sector ? p.sector + ' / ' : '') + p.name, p.plan ? p.plan.estimate : p.amount, p.plan ? statusLabel(p.plan.progress) : t('कार्ययोजना बाँकी', 'No plan yet'), p.plan ? num(p.plan.percent) + '%' : ''])); }
/* One budget's work plan on an A4 sheet (NCPreview). */
function previewPlan(r) {
    const rows = r.programs.map(p => '<tr><td>' + esc((p.sector ? p.sector + ' / ' : '') + p.name) + '</td><td class="n">' + cash(p.amount) + '</td><td class="n">' + (p.plan ? cash(p.plan.estimate) : '') + '</td><td>' + esc(p.plan ? [p.plan.start, p.plan.end].filter(Boolean).join(' → ') : '') + '</td><td>' + esc(p.plan ? p.plan.responsible || '' : '') + '</td><td>' + (p.plan ? esc(statusLabel(p.plan.progress)) + ' · ' + num(p.plan.percent) + '%' : esc(t('कार्ययोजना बाँकी', 'No plan yet'))) + '</td></tr>').join('');
    NCPreview.open(null, '<!doctype html><meta charset="utf-8"><style>body{font-family:Arial,sans-serif;margin:0;padding:18mm 14mm;font-size:12px;color:#222}h2{color:#741128;margin:0 0 4px}table{border-collapse:collapse;width:100%;margin-top:12px}th,td{border:1px solid #bbb;padding:6px;text-align:left;vertical-align:top}th{background:#fbf2f5}.n{text-align:right}</style>'
        + '<h2>' + esc(t('कार्ययोजना', 'Work plan')) + ' · ' + esc(r.year || '') + '</h2><div>' + esc(r.title || '') + ' · ' + esc(t('स्वीकृत बजेट ', 'Approved budget ')) + cash(r.available) + '</div>'
        + '<table><thead><tr><th>' + t('कार्यक्रम', 'Program') + '</th><th class="n">' + t('बजेट', 'Budget') + '</th><th class="n">' + t('कार्ययोजना लागत', 'Plan cost') + '</th><th>' + t('अवधि', 'Period') + '</th><th>' + t('जिम्मेवार', 'Responsible') + '</th><th>' + t('प्रगति', 'Progress') + '</th></tr></thead><tbody>' + rows + '</tbody></table>');
}
$('results').onclick = e => {
    const pv = e.target.closest('[data-preview]'); if (pv) { const r = DATA.records.find(x => String(x.id) === pv.dataset.preview); if (r) previewPlan(r); return; }
    const b = e.target.closest('[data-view]'); if (!b) return;
    $('planYear').value = b.dataset.view; $('planProgram').value = ''; fillPrograms(); loadPlan(); openForm(true);
    $('planForm').scrollIntoView({behavior: 'smooth', block: 'start'});
};
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').setAttribute('aria-expanded', String(!$('records').hidden)); $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fYear').onchange = () => { F.year = $('fYear').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.year = F.state = ''; $('fq').value = $('fYear').value = $('fState').value = ''; period.reset(); paintRecords(); };
$('csv').onclick = () => {
    const head = [t('आर्थिक वर्ष', 'Fiscal year'), t('कार्यक्रम', 'Program'), t('कार्ययोजना लागत', 'Plan cost'), t('अवस्था', 'Status'), t('प्रगति', 'Progress')];
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...previewRows()].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'work-plans-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    $('previewBody').innerHTML = '<h2 style="color:#741128">' + t('कार्ययोजना अभिलेख', 'Work plan records') + '</h2><table class="lines-table"><thead><tr><th>' + t('आर्थिक वर्ष', 'Fiscal year') + '</th><th>' + t('कार्यक्रम', 'Program') + '</th><th class="num">' + t('कार्ययोजना लागत', 'Plan cost') + '</th><th>' + t('अवस्था', 'Status') + '</th></tr></thead><tbody>'
        + previewRows().map(r => '<tr><td>' + esc(r[0]) + '</td><td>' + esc(r[1]) + '</td><td class="num">' + cash(r[2]) + '</td><td>' + esc(r[3]) + (r[4] ? ' · ' + esc(r[4]) : '') + '</td></tr>').join('') + '</tbody></table>';
    $('previewPrint').textContent = t('प्रिन्ट', 'Print'); $('previewClose').textContent = t('बन्द गर्नुहोस्', 'Close');
    $('previewDialog').showModal();
};
$('previewClose').onclick = () => $('previewDialog').close();
$('previewPrint').onclick = () => printHTML(t('कार्ययोजना अभिलेख', 'Work plan records'), $('previewBody').innerHTML);

function render() { document.documentElement.lang = lang; paintTop(); fillYears(); fillPrograms(); paintPlan(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

render();
const back = DATA.oldInput && DATA.oldInput._budget ? DATA.oldInput : null;
if (back) { DATA.open = +back._budget; DATA.openProgram = back._program; }
if (DATA.open && DATA.records.some(r => r.id === DATA.open)) {
    $('planYear').value = DATA.open; fillPrograms();
    if (DATA.openProgram !== null && DATA.openProgram !== '') { $('planProgram').value = DATA.openProgram; }
    // Back with an error: the plan as it was sent.
    loadPlan(back);
    openForm(true);
} else loadPlan();
/* मस्यौदा: a plan kept half-done reopens on its budget and program, with what was typed. */
if (window.NCDrafts && $('draftFold')) NCDrafts.init({
    form: $('saveForm'),
    name: d => { const r = DATA.records.find(x => String(x.id) === String(d.data._budget)), p = r && r.programs.find(x => String(x.index) === String(d.data._program)); return [r ? r.year : '', p ? p.name : t('कार्ययोजना', 'Work plan')].filter(Boolean).join(' · '); },
    onNew: () => { $('planYear').value = ''; fillPrograms(); loadPlan(); openForm(true); },
    onOpen: d => {
        if (!DATA.records.some(r => String(r.id) === String(d.data._budget))) return;
        $('planYear').value = d.data._budget; fillPrograms(); $('planProgram').value = d.data._program; loadPlan(d.data); openForm(true);
        $('saveForm').querySelector('input[name=draft_id]').value = d.id;
        $('planForm').scrollIntoView({behavior: 'smooth', block: 'start'});
    },
});
})();
</script>
@endpush
