@extends('layout.master')
{{--
    लेखापरीक्षण / बेरुजु / असुली (Audit / findings / recoveries), as in the
    Nepal Connect reference: three tabs (लेखापरीक्षण, बेरुजु अभिलेख, असुली
    अभिलेख), each with its own figures, hint, "+ new" form and records;
    evidence / response, resolution (findings and recoveries, not while a
    recovery is owed), edit with a reason, "create finding" / "create
    recovery" from the record above it, and a decided recovery booked as a
    receivable (collected in Receivables). Assets are kept on a fourth tab
    where the assets & supplies module is off.
--}}
@php
    $oldInput = session()->getOldInput();
    $dateBox = fn ($name, $id) => '<div class="rdate" data-date="'.$id.'"><input type="date" class="dp-ad" id="'.$id.'"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="'.$name.'" class="dp-value"></div>';
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncaud .tabs{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 14px}
.ncaud .tabs button{border:0;font-weight:700;white-space:nowrap;font-size:clamp(11px,2.8vw,15px)}
.ncaud .tabs button[aria-pressed=true]{background:#741128;color:#fff}
.ncaud .hint-box{background:#f7eff2;border-radius:9px;padding:8px 12px;font-size:14px;color:#581e2b;margin:0 0 10px}
.ncaud .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncaud .rdate .dp-mode,.ncaud-dlg .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncaud-dlg .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncaud-dlg{width:min(96vw,680px)}
.ncaud-dlg h2{color:#741128}.ncaud-dlg h3{color:#741128;font-size:16px;margin:12px 0 6px}
.ncaud-dlg dl{display:grid;grid-template-columns:36% 1fr;gap:4px 12px}.ncaud-dlg dt{color:#741128;font-weight:600}.ncaud-dlg dd{margin:0;white-space:pre-wrap}
.ncaud-dlg .hist{border-top:1px solid #eadde3;padding:6px 0;font-size:14px}
.ncaud-dlg .fields{display:grid;grid-template-columns:1fr 1fr;gap:10px 12px}
.ncaud .archive-filters .nc-period-custom{grid-column:1/-1}
.ncaud .form-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:14px 0 0}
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
        <p class="hint-box" id="tabHint"></p>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false"><span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span></button>
            <form id="entryForm" method="POST" action="{{ route('accounts.registers.store') }}" enctype="multipart/form-data" hidden novalidate>
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">
                <input type="hidden" name="kind" id="kindField" value="irregularity">
                <input type="hidden" name="full" value="1">
                <input type="hidden" name="record_type" id="recordType" value="audit">
                <input type="hidden" name="editing" id="editing">
                <section class="edit-banner" id="editBanner" hidden><div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div></section>
                <section class="bcard customer-section">
                    <div class="fields">
                        <div data-for="audit finding recovery asset"><label for="f-title" id="lTitle"></label><input id="f-title" name="title" maxlength="255"></div>
                        <div data-for="audit finding recovery asset" id="dateWrap"><label id="lDate"></label>{!! $dateBox('date', 'f-date') !!}<small class="field-hint" id="dateBs"></small></div>
                        <div data-for="finding recovery"><label for="f-parent" id="lParent"></label><select id="f-parent" name="parent_id"></select></div>
                        <div data-for="audit"><label for="f-fy" id="lFy"></label><input id="f-fy" name="fiscal_year" maxlength="20" placeholder="२०८२/८३"></div>
                        <div data-for="audit"><label for="f-atype" id="lAtype"></label><select id="f-atype" name="audit_type" data-no-search></select></div>
                        <div data-for="audit"><label for="f-auditor" id="lAuditor"></label><input id="f-auditor" name="auditor" maxlength="255"></div>
                        <div data-for="audit"><label id="lRdate"></label>{!! $dateBox('report_date', 'f-rdate') !!}</div>
                        <div data-for="finding"><label for="f-amount-f" id="lAmountF"></label><input type="number" id="f-amount-f" name="amount" min="0" step="0.01" inputmode="decimal"></div>
                        <div data-for="finding recovery asset"><label for="f-resp" id="lResp"></label><input id="f-resp" name="responsible" maxlength="255"></div>
                        <div data-for="recovery"><label for="f-pcode" id="lPcode"></label><input id="f-pcode" name="person_code" maxlength="100"></div>
                        <div data-for="recovery"><label for="f-decref" id="lDecref"></label><input id="f-decref" name="decision_reference" maxlength="100"></div>
                        <div data-for="recovery"><label id="lDecdate"></label>{!! $dateBox('decision_date', 'f-decdate') !!}</div>
                        <div data-for="recovery asset"><label for="f-amount" id="lAmount"></label><input type="number" id="f-amount" name="amount" min="0" step="0.01" inputmode="decimal"></div>
                        <div data-for="finding recovery"><label id="lDeadline"></label>{!! $dateBox('deadline', 'f-deadline') !!}</div>
                        <div data-for="finding"><label for="f-ref" id="lRef"></label><input id="f-ref" name="reference" maxlength="100"></div>
                        <div data-for="audit" style="grid-column:1/-1"><label for="f-findings" id="lFindings"></label><textarea id="f-findings" name="findings" rows="3"></textarea></div>
                        <div data-for="audit" style="grid-column:1/-1"><label for="f-recs" id="lRecs"></label><textarea id="f-recs" name="recommendations" rows="2"></textarea></div>
                        <div data-for="audit finding recovery asset" style="grid-column:1/-1"><label for="f-note" id="lNote"></label><textarea id="f-note" name="note" rows="2" maxlength="5000"></textarea></div>
                        <div data-for="audit finding recovery" id="reasonWrap" style="grid-column:1/-1"><label for="f-reason" id="lReason"></label><textarea id="f-reason" name="reason" rows="2" maxlength="1000"></textarea></div>
                        <div data-for="audit finding recovery" id="filesWrap" style="grid-column:1/-1"><label for="f-files" id="lFiles"></label><input type="file" id="f-files" name="files[]" multiple accept="image/*,.pdf,.doc,.docx,.xlsx"></div>
                    </div>
                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                    <div class="form-actions"><button type="submit" class="primary" id="save"></button>@include('accounts.partials.draft-button', ['module' => 'registers'])</div>
                </section>
            </form>
        @endif

        @include('accounts.partials.drafts', ['module' => 'registers'])
        @include('accounts.partials.approval-requests', ['module' => 'registers'])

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

<dialog id="viewDialog" class="ncpos-dlg ncaud-dlg"><div id="viewContent"></div><div class="dialog-actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div></dialog>
@if ($can['edit'])
<dialog id="eventDialog" class="ncpos-dlg ncaud-dlg">
    <form method="POST" id="eventForm" enctype="multipart/form-data" novalidate>
        @csrf
        <input type="hidden" name="action" id="evAction">
        <h2 id="evTitle"></h2>
        <div class="fields">
            <div><label id="lEvDate"></label>{!! $dateBox('date', 'ev-date') !!}</div>
            <div id="evRefWrap"><label for="ev-ref" id="lEvRef"></label><input id="ev-ref" name="reference" maxlength="100"></div>
            <div style="grid-column:1/-1"><label for="ev-desc" id="lEvDesc"></label><textarea id="ev-desc" name="description" rows="3"></textarea></div>
            <div style="grid-column:1/-1" id="evFilesWrap"><label for="ev-files" id="lEvFiles"></label><input type="file" id="ev-files" name="files[]" multiple accept="image/*,application/pdf"></div>
        </div>
        <p class="field-hint" id="evHint"></p>
        <div class="dialog-actions"><button type="button" id="evClose"></button><button class="primary" id="evSave"></button></div>
    </form>
</dialog>
<dialog id="assessDialog" class="ncpos-dlg ncaud-dlg">
    <form method="POST" id="assessForm" novalidate>
        @csrf
        <h2 id="asTitle"></h2>
        <p class="field-hint" id="asHint"></p>
        <div class="fields">
            <div><label id="lAsDate"></label>{!! $dateBox('date', 'as-date') !!}</div>
            <div><label id="lAsDue"></label>{!! $dateBox('due_date', 'as-due') !!}</div>
            <div style="grid-column:1/-1"><label for="as-party" id="lAsParty"></label><select id="as-party" name="party_id"><option value=""></option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->code ? ' · '.$p->code : '' }}</option>@endforeach</select></div>
            <div style="grid-column:1/-1"><label for="as-account" id="lAsAccount"></label><select id="as-account" name="account_id"><option value=""></option>@foreach ($creditAccounts as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></div>
            <div><label for="as-ref" id="lAsRef"></label><input id="as-ref" name="reference" maxlength="100"></div>
            <div><label for="as-amount" id="lAsAmount"></label><input id="as-amount" readonly></div>
            <div style="grid-column:1/-1"><label for="as-desc" id="lAsDesc"></label><textarea id="as-desc" name="description" rows="2" maxlength="255"></textarea></div>
        </div>
        <div class="dialog-actions"><button type="button" id="asClose"></button><button class="primary" id="asSave"></button></div>
    </form>
</dialog>
@endif
@include('accounts.partials.print-preview')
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
    receivablesUrl: @json($receivablesUrl),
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
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const TYPES = {audit: ['लेखापरीक्षण', 'Audit'], finding: ['बेरुजु अभिलेख', 'Findings'], recovery: ['असुली अभिलेख', 'Recoveries']};
const HINTS = {
    audit: ['जाँचको प्रतिवेदन, भेटिएका विषय र सुझाव।', 'Audit reports, findings and recommendations.'],
    finding: ['बेरुजु, प्रमाण, जवाफ र फर्छ्योटको अनुगमन।', 'Track findings, evidence, responses and resolution.'],
    recovery: ['निर्णयअनुसार उठाउनुपर्ने रकम र जोडिएको असुलीको अवस्था। रकम लिन बाँकी (Receivables) बाट बुझिन्छ।', 'Decision-based recovery records and linked collection status. Receive money in Receivables.'],
    asset: ['कार्यालयको सम्पत्ति (सम्पत्ति / सामग्री मोड्युल बन्द भएकाले यहाँ)।', "The office's assets (kept here while the assets & supplies module is off)."],
};
const ATYPES = {internal: ['आन्तरिक', 'Internal'], external: ['बाह्य', 'External'], other: ['अन्य', 'Other']};
const SHOWN = {open: ['खुला', 'Open'], evidence: ['प्रमाण / जवाफ बुझाएको', 'Evidence / response submitted'], resolved: ['फर्छ्योट', 'Resolved'], recoverable: ['असुल गर्न बाँकी', 'Recovery outstanding'], recovered: ['पूर्ण असुल', 'Fully recovered']};
const EVENTS = {evidence: ['प्रमाण / जवाफ बुझाउने', 'Submit evidence / response'], collection: ['असुली रकम प्राप्त (पुरानो)', 'Collection received (earlier)'], resolution: ['फर्छ्योट विवरण राख्ने', 'Record resolution']};
const st = r => t(SHOWN[r.shown][0], SHOWN[r.shown][1]);
const find = id => DATA.records.find(r => String(r.id) === String(id));
const scoped = () => DATA.records.filter(r => r.type === tab);

/* ---------- Dates: AD or BS, always posted as AD ---------- */
const dates = {};
document.querySelectorAll('[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; api.changed(); },
        get() { return value.value; }, changed() {}, el: ad,
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
        disable(on) { [ad, bs, mode].forEach(i => i.disabled = on); value.disabled = on; },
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
    $('pageTitle').textContent = t('लेखापरीक्षण / बेरुजु', 'Audit / Findings');
    $('pageHint').textContent = t('जाँच, बेरुजु र असुली।', 'Audit, findings and recovery.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? 'BS' : 'AD';
    $('language').value = lang;
    $('tabHint').textContent = t(...HINTS[tab]);
    let figures;
    if (tab === 'asset') figures = [[t('जम्मा अभिलेख', 'Total records'), DATA.assets.length], [t('राखिएको', 'Held'), DATA.assets.filter(a => !a.cleared).length], [t('मूल्य', 'Value'), money(DATA.assets.filter(a => !a.cleared).reduce((n, a) => n + a.amount, 0))]];
    else {
        const S = scoped(), ids = S.map(r => r.id);
        const third = tab === 'recovery' ? [t('असुल गर्न बाँकी', 'Outstanding'), money(S.reduce((n, r) => n + r.recovery.outstanding, 0))]
            : [tab === 'audit' ? t('सम्बन्धित बेरुजु', 'Linked findings') : t('सम्बन्धित असुली', 'Linked recoveries'), DATA.records.filter(r => r.type === (tab === 'audit' ? 'finding' : 'recovery') && ids.includes(r.parent)).length];
        figures = [[t('जम्मा अभिलेख', 'Total records'), S.length], [t('खुला / बाँकी', 'Open / outstanding'), S.filter(r => !['resolved', 'recovered'].includes(r.shown)).length], third];
    }
    $('metrics').innerHTML = figures.map(([l, v], i) => '<div class="metric ' + (i === 2 ? 'received' : '') + '"><label>' + esc(l) + '</label><strong>' + esc(v) + '</strong></div>').join('');
    const tabs = [...Object.entries(TYPES), ...(DATA.assetsMoved ? [] : [['asset', ['सम्पत्ति', 'Assets']]])];
    $('tabs').innerHTML = tabs.map(([k, [ne, en2]]) => '<button type="button" data-tab="' + k + '" aria-pressed="' + (k === tab) + '">' + esc(t(ne, en2)) + '</button>').join('');
    if ($('begin')) $('beginLabel').textContent = ({audit: t('नयाँ लेखापरीक्षण', 'New audit'), finding: t('नयाँ बेरुजु', 'New finding'), recovery: t('नयाँ असुली अभिलेख', 'New recovery'), asset: t('नयाँ सम्पत्ति', 'New asset')})[tab];
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); paintRecords(); };
function unsaved() { return $('entryForm') && !$('entryForm').hidden && [...$('entryForm').querySelectorAll('#fields input:not([type=hidden]):not([type=file]):not(.dp-ad):not(.dp-bs),textarea,select')].some(e => !e.disabled && e.value && e.id !== 'f-atype'); }
$('tabs').onclick = e => {
    const b = e.target.closest('[data-tab]');
    if (!b || b.dataset.tab === tab) return;
    if (unsaved() && !confirm(t('अधुरो विवरण मस्यौदामा नराखेको भए छुट्न सक्छ। अर्को उपट्याब खोल्ने?', 'Unsaved changes may be lost. Open the other tab?'))) return;
    tab = b.dataset.tab; editing = null; F.q = F.state = ''; $('fq').value = ''; period.reset();
    if ($('entryForm')) { $('entryForm').hidden = true; $('entryForm').reset(); Object.values(dates).forEach(d => d.set('')); }
    render();
};

/* ---------- The form ---------- */
function paintForm() {
    if (!$('entryForm')) return;
    const type = editing ? (editing.type || 'asset') : tab;
    $('recordType').value = type === 'asset' ? 'finding' : type; $('kindField').value = type === 'asset' ? 'asset' : 'irregularity';
    $('entryForm').querySelectorAll('[data-for]').forEach(el => { el.hidden = !el.dataset.for.split(' ').includes(type); el.querySelectorAll('input,select,textarea,button').forEach(i => i.disabled = el.hidden); });
    $('reasonWrap').hidden = !editing; $('f-reason').disabled = !editing;
    $('filesWrap').hidden = !!editing || type === 'asset'; $('f-files').disabled = !!editing || type === 'asset';
    dates['f-date'].disable(!!editing || $('dateWrap').hidden);
    const parents = type === 'finding' ? DATA.records.filter(r => r.type === 'audit') : DATA.records.filter(r => r.type === 'finding');
    const pv = $('f-parent').value; $('f-parent').innerHTML = '<option value="">' + esc(t('— छान्नुहोस् —', '— Select —')) + '</option>' + parents.map(r => '<option value="' + r.id + '">' + esc(r.code + ' · ' + r.title) + '</option>').join(''); $('f-parent').value = pv;
    const av = $('f-atype').value; $('f-atype').innerHTML = '<option value="">' + esc(t('— छान्नुहोस् —', '— Select —')) + '</option>' + Object.entries(ATYPES).map(([k, v]) => '<option value="' + k + '">' + esc(t(v[0], v[1])) + '</option>').join(''); $('f-atype').value = av;
    $('lParent').textContent = type === 'finding' ? t('सम्बन्धित लेखापरीक्षण — भएमा', 'Source audit — optional') : t('सम्बन्धित बेरुजु — भएमा', 'Source finding — optional');
    $('lTitle').textContent = t('नाम / विषय *', 'Name / subject *'); $('lDate').textContent = t('मिति *', 'Date *');
    $('lFy').textContent = t('आर्थिक वर्ष *', 'Fiscal year *'); $('lAtype').textContent = t('जाँचको प्रकार *', 'Audit type *'); $('lAuditor').textContent = t('लेखापरीक्षक / संस्था *', 'Auditor / organization *'); $('lRdate').textContent = t('प्रतिवेदन मिति *', 'Report date *');
    $('lResp').textContent = type === 'recovery' ? t('जिम्मेवार व्यक्ति *', 'Responsible person *') : type === 'asset' ? t('स्थान / जिम्मेवार व्यक्ति', 'Location / custodian') : t('जिम्मेवार व्यक्ति', 'Responsible person');
    $('lPcode').textContent = t('व्यक्ति / संस्था कोड — भएमा', 'Party code — optional'); $('lDecref').textContent = t('निर्णय / पत्र नम्बर *', 'Decision / letter number *'); $('lDecdate').textContent = t('निर्णयको मिति *', 'Decision date *');
    $('lAmount').textContent = type === 'asset' ? t('मूल्य (रु.) *', 'Value (Rs.) *') : t('रकम (रु.) *', 'Amount (Rs.) *'); $('lAmountF').textContent = t('रकम (रु.)', 'Amount (Rs.)');
    $('lDeadline').textContent = t('प्रक्रिया पूरा गर्ने म्याद', 'Deadline'); $('lRef').textContent = t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number');
    $('lFindings').textContent = t('भेटिएका विषय *', 'Findings *'); $('lRecs').textContent = t('सुझाव', 'Recommendations');
    $('lNote').textContent = type === 'finding' || type === 'recovery' ? t('विवरण *', 'Description *') : t('विवरण', 'Description');
    $('lReason').textContent = t('सम्पादनको कारण *', 'Reason for the edit *');
    $('lFiles').textContent = t('प्रतिवेदन / प्रमाण — ५ वटासम्म, प्रति फाइल २ MB', 'Report / evidence — up to 5 files, 2 MB each');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('editTitle').textContent = editing ? t('सम्पादन: ', 'Editing: ') + (editing.code || '') + ' ' + editing.title : '';
    // A recovery booked as a receivable keeps its decision.
    const locked = editing && editing.type === 'recovery' && editing.linked;
    ['f-resp', 'f-pcode', 'f-decref', 'f-amount', 'f-parent'].forEach(id => { $(id).readOnly = !!locked; if ($(id).tagName === 'SELECT') $(id).style.pointerEvents = locked ? 'none' : ''; });
    dates['f-decdate'].disable(!!locked || type !== 'recovery');
}
function fill(r) {
    $('f-parent').value = r.parent || ''; $('f-title').value = r.title || ''; dates['f-date'].set(r.date || today());
    $('f-fy').value = r.fiscalYear || ''; $('f-atype').value = r.auditType || ''; $('f-auditor').value = r.auditor || ''; dates['f-rdate'].set(r.reportDate || '');
    $('f-resp').value = r.responsible || ''; $('f-amount').value = r.amount || ''; $('f-amount-f').value = r.amount || ''; dates['f-deadline'].set(r.deadline || '');
    $('f-pcode').value = r.personCode || ''; $('f-decref').value = r.decisionReference || ''; dates['f-decdate'].set(r.decisionDate || ''); $('f-ref').value = r.reference || '';
    $('f-findings').value = r.findings || ''; $('f-recs').value = r.recommendations || ''; $('f-note').value = r.description || r.note || ''; $('f-reason').value = '';
}
function openNew(type, parent) {
    if (!$('entryForm')) return;
    editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('entryForm').action = DATA.store; $('formMethod').value = 'POST';
    if (type) tab = type; render();
    fill(parent ? {parent: parent.id, title: parent.title, responsible: parent.responsible, amount: parent.amount || '', description: parent.findings || parent.description || ''} : {});
    $('entryForm').hidden = false; $('begin').setAttribute('aria-expanded', 'true'); $('entryForm').scrollIntoView({behavior: 'smooth'});
}
function startEdit(r) { editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('entryForm').action = r.update; $('formMethod').value = 'PUT'; paintForm(); fill(r); $('entryForm').hidden = false; $('entryForm').scrollIntoView({behavior: 'smooth'}); }
if ($('entryForm')) {
    $('begin').onclick = () => { if (editing || $('entryForm').hidden) openNew(); else { $('entryForm').hidden = true; $('begin').setAttribute('aria-expanded', 'false'); } };
    $('cancelEdit').onclick = () => { editing = null; $('editBanner').hidden = true; $('entryForm').hidden = true; paintForm(); };
    dates['f-date'].changed = () => { $('dateBs').textContent = bsOf(dates['f-date'].get()) ? t('वि.सं. ', 'BS ') + bsOf(dates['f-date'].get()) : ''; };
    $('entryForm').onsubmit = e => {
        if (e.submitter && e.submitter.hasAttribute('data-draft-save')) return;
        const type = editing ? (editing.type || 'asset') : tab, reg = editing ? editing.date : dates['f-date'].get(), issues = [], need = (ok, el, ne, en) => { if (!ok) issues.push({el, msg: t(ne, en)}); };
        need($('f-title').value.trim(), $('f-title'), 'नाम / विषय राख्नुहोस्।', 'Enter the name / subject.');
        need(reg, dates['f-date'].el, 'मिति राख्नुहोस्।', 'Enter the date.');
        if (type === 'audit') {
            need($('f-fy').value.trim() && $('f-atype').value && $('f-auditor').value.trim() && $('f-findings').value.trim(), !$('f-fy').value.trim() ? $('f-fy') : !$('f-atype').value ? $('f-atype') : !$('f-auditor').value.trim() ? $('f-auditor') : $('f-findings'), 'आर्थिक वर्ष, जाँचको प्रकार, लेखापरीक्षक र भेटिएका विषय भर्नुहोस्।', 'Enter fiscal year, audit type, auditor and findings.');
            need(dates['f-rdate'].get(), dates['f-rdate'].el, 'प्रतिवेदन मिति राख्नुहोस्।', 'Enter the report date.');
            need(!dates['f-rdate'].get() || !reg || dates['f-rdate'].get() <= reg, dates['f-rdate'].el, 'प्रतिवेदन मिति दर्ता मितिभन्दा पछाडि छ।', 'Report date is after registration.');
        }
        if (type === 'finding') need($('f-note').value.trim(), $('f-note'), 'बेरुजुको विवरण लेख्नुहोस्।', 'Enter finding details.');
        if (type === 'recovery') {
            need($('f-resp').value.trim() && $('f-decref').value.trim() && $('f-note').value.trim(), !$('f-resp').value.trim() ? $('f-resp') : !$('f-decref').value.trim() ? $('f-decref') : $('f-note'), 'सम्बन्धित व्यक्ति, निर्णय नम्बर र विवरण भर्नुहोस्।', 'Enter responsible party, decision reference and details.');
            need(dates['f-decdate'].get(), dates['f-decdate'].el, 'निर्णयको मिति राख्नुहोस्।', 'Enter the decision date.');
            need(!dates['f-decdate'].get() || !reg || dates['f-decdate'].get() <= reg, dates['f-decdate'].el, 'निर्णय मिति दर्ताभन्दा पछाडि छ।', 'Decision date is after registration.');
            need(Number($('f-amount').value) > 0, $('f-amount'), 'रकम राख्नुहोस्।', 'Enter the amount.');
        }
        if (type === 'asset') need(Number($('f-amount').value) >= 0 && $('f-amount').value !== '', $('f-amount'), 'मूल्य राख्नुहोस्।', 'Enter the value.');
        if (type === 'finding' || type === 'recovery') need(!dates['f-deadline'].get() || !reg || dates['f-deadline'].get() >= reg, dates['f-deadline'].el, 'म्याद दर्ताभन्दा अगाडि छ।', 'Deadline precedes registration.');
        if (editing) need($('f-reason').value.trim(), $('f-reason'), 'सम्पादनको कारण लेख्नुहोस्।', 'Enter the reason for the edit.');
        if (issues.length) { e.preventDefault(); NC.issues($('entryForm'), issues); }
    };
}

/* ---------- Records ---------- */
const F = {q: '', state: ''};
const period = window.NCPeriod ? NCPeriod.bind('f', () => paintRecords()) : {test: () => true, reset() {}};
function filtered() {
    if (tab === 'asset') return DATA.assets.filter(a => NCSearch.match([a.title, a.responsible, a.note].join(' '), F.q));
    return scoped().filter(r => NCSearch.match([r.code, r.title, r.auditor, r.findings, r.responsible, r.personCode, r.decisionReference, r.reference, r.description, r.fiscalYear, st(r)].join(' '), F.q) && (!F.state || r.shown === F.state) && period.test(r.date));
}
function values(r) {
    if (r.type === 'audit') return [[t('आर्थिक वर्ष', 'Fiscal year'), r.fiscalYear || '—'], [t('लेखापरीक्षक', 'Auditor'), r.auditor || '—'], [t('प्रतिवेदन मिति', 'Report date'), r.reportDate ? (showBS ? bsOf(r.reportDate) || r.reportDate : r.reportDate) : '—']];
    if (r.type === 'finding') return [[t('जिम्मेवार व्यक्ति', 'Responsible party'), r.responsible || '—'], [t('सम्बन्धित रकम', 'Related amount'), money(r.amount)], [t('म्याद', 'Deadline'), r.deadline ? (showBS ? r.deadlineBs : r.deadline) : '—']];
    const a = r.recovery;
    return [[t('निर्णयको रकम', 'Decision amount'), money(a.registered)], [t('असुल भएको', 'Collected'), money(a.collected)], [t('असुल गर्न बाँकी', 'Outstanding'), money(a.outstanding)]];
}
function paintRecords() {
    $('recordsTitle').textContent = (tab === 'asset' ? t('सम्पत्ति', 'Assets') : t(...TYPES[tab]));
    $('fqLabel').textContent = t('नाम / विषय', 'Name / subject'); $('fq').placeholder = t('विषय / कोड / आर्थिक वर्ष / जिम्मेवार व्यक्ति / सन्दर्भ', 'Subject / code / fiscal year / responsible person / reference'); $('fStateLabel').textContent = t('अवस्था', 'Status');
    const codes = tab === 'recovery' ? ['recoverable', 'recovered', 'resolved'] : ['open', 'evidence', 'resolved'];
    const v = $('fState').value; $('fState').innerHTML = [['', t('सबै अवस्था', 'All statuses')], ...codes.map(k => [k, t(SHOWN[k][0], SHOWN[k][1])])].map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); $('fState').value = codes.includes(v) ? v : '';
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    const list = filtered();
    $('listPreview').textContent = F.q || F.state ? t('फिल्टर अनुसार प्रिभ्यु', 'Preview filtered') : t('प्रिभ्यु', 'Preview'); $('listPreview').hidden = tab === 'asset';
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    if (tab === 'asset') {
        $('results').innerHTML = list.map(a => '<article class="archive-card"><header><strong>' + esc(a.title) + '</strong><small>' + esc(a.bs) + '</small></header><small>' + esc([a.responsible, a.note].filter(Boolean).join(' · ')) + '</small><div class="archive-metrics"><div><small>' + t('मूल्य', 'Value') + '</small><strong>' + money(a.amount) + '</strong></div></div><footer><span class="badge-pos ' + (a.cleared ? 'overdue' : 'paid') + '">' + esc(a.cleared ? t('हटाइएको ', 'Written off ') + a.cleared : t('राखिएको', 'Held')) + '</span><div>'
            + (DATA.can.edit && !a.cleared ? '<form method="POST" action="' + esc(a.clear) + '" style="display:inline"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><button>' + t('हटाउनुहोस्', 'Write off') + '</button></form> ' : '')
            + (DATA.can.delete ? '<form method="POST" action="' + esc(a.destroy) + '" style="display:inline" onsubmit="return confirm(\'?\')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '') + '</div></footer></article>').join('') || '<p>' + t('अभिलेख छैन।', 'No records.') + '</p>';
        return;
    }
    $('results').innerHTML = list.map(r => {
        const open = !['resolved'].includes(r.shown);
        return '<article class="archive-card"><header><strong>' + esc(r.code) + '</strong><small>' + esc(showBS ? r.bs : r.date) + '</small></header><h4>' + esc(r.title) + '</h4><small>' + esc(r.responsible || r.auditor || r.reference || '') + '</small>'
            + '<div class="archive-metrics">' + values(r).map(([k, x]) => '<div><small>' + esc(k) + '</small><strong>' + esc(x) + '</strong></div>').join('') + '</div>'
            + '<footer><span class="badge-pos ' + (['resolved', 'recovered'].includes(r.shown) ? 'paid' : r.overdue ? 'overdue' : '') + '">' + esc(st(r)) + (r.overdue ? ' · ' + t('म्याद नाघेको', 'overdue') : '') + '</span><div>'
            + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
            + (DATA.can.edit && open ? '<button type="button" data-ev="evidence" data-id="' + r.id + '">' + t('प्रमाण / जवाफ', 'Evidence / response') + '</button> ' : '')
            + (DATA.can.edit && open && r.type !== 'audit' ? '<button type="button" data-ev="resolution" data-id="' + r.id + '">' + t('फर्छ्योट', 'Resolve') + '</button> ' : '')
            + (DATA.can.edit && r.type === 'recovery' && !r.linked && r.recovery.collected <= 0 && open ? '<button type="button" data-assess="' + r.id + '">' + t('लिन बाँकीमा कायम गर्ने', 'Book as receivable') + '</button> ' : '')
            + (DATA.can.create && r.type === 'audit' ? '<button type="button" data-child="finding" data-id="' + r.id + '">' + t('बेरुजु बनाउनुहोस्', 'Create finding') + '</button> ' : '')
            + (DATA.can.create && r.type === 'finding' ? '<button type="button" data-child="recovery" data-id="' + r.id + '">' + t('असुली अभिलेख बनाउनुहोस्', 'Create recovery') + '</button> ' : '')
            + (DATA.can.edit && open ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button> ' : '')
            + (DATA.can.delete && !r.linked ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.title)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
            + '</div></footer></article>';
    }).join('') || '<p>' + t('अभिलेख भेटिएन।', 'No matching records.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ev = e.target.closest('[data-ev]'), ch = e.target.closest('[data-child]'), ed = e.target.closest('[data-edit]'), as = e.target.closest('[data-assess]');
    if (v) view(find(v.dataset.view));
    if (ev) openEvent(find(ev.dataset.id), ev.dataset.ev);
    if (ch) { if (unsaved() && !confirm(t('अधुरो विवरण मस्यौदामा नराखेको भए छुट्न सक्छ। अर्को उपट्याब खोल्ने?', 'Unsaved changes may be lost. Open the other tab?'))) return; openNew(ch.dataset.child, find(ch.dataset.id)); }
    if (ed) startEdit(find(ed.dataset.edit));
    if (as) openAssess(find(as.dataset.assess));
};
function openEvent(r, action) {
    if (!$('eventForm')) return;
    $('eventForm').reset(); NC.issues($('eventForm'), []); $('eventForm').action = r.event; $('evAction').value = action; dates['ev-date'].set(today()); $('eventForm').dataset.reg = r.date;
    const resolve = action === 'resolution';
    $('evTitle').textContent = t(EVENTS[action][0], EVENTS[action][1]) + ' — ' + r.code + ' · ' + r.title;
    $('lEvDate').textContent = t('मिति *', 'Date *'); $('lEvRef').textContent = t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number');
    $('evRefWrap').hidden = resolve; $('ev-ref').disabled = resolve; $('evFilesWrap').hidden = resolve; $('ev-files').disabled = resolve;
    $('lEvDesc').textContent = resolve ? t('कारण / निर्णय *', 'Reason / decision *') : t('विवरण', 'Description');
    $('lEvFiles').textContent = t('प्रमाण (फोटो वा PDF) * — ५ वटासम्म, प्रति फाइल २ MB', 'Evidence (image or PDF) * — up to 5 files, 2 MB each');
    $('evHint').textContent = resolve ? (r.type === 'recovery' ? t('असुली बाँकी हुँदा फर्छ्योट गर्न मिल्दैन। बाँकी: रु. ', 'Cannot resolve while recovery is outstanding. Outstanding: Rs. ') + money(r.recovery.outstanding) : '') + (DATA.can.approve ? '' : ' ' + t('फर्छ्योट स्वीकृतिका लागि पठाइन्छ।', 'The resolution is sent for approval.')) : '';
    $('evClose').textContent = t('बन्द', 'Close'); $('evSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    $('eventDialog').showModal();
}
if ($('eventForm')) {
    $('evClose').onclick = () => $('eventDialog').close();
    $('eventForm').onsubmit = e => {
        const resolve = $('evAction').value === 'resolution', issues = [], d = dates['ev-date'].get(), need = (ok, el, ne, en) => { if (!ok) issues.push({el, msg: t(ne, en)}); };
        need(d, dates['ev-date'].el, 'मिति राख्नुहोस्।', 'Enter the date.');
        need(!d || d >= $('eventForm').dataset.reg, dates['ev-date'].el, 'मिति दर्ता मितिभन्दा अगाडि भयो।', 'Date precedes registration.');
        if (resolve) need($('ev-desc').value.trim(), $('ev-desc'), 'फर्छ्योटको कारण / निर्णय लेख्नुहोस्।', 'Enter the resolution reason / decision.');
        else need($('ev-files').files.length, $('ev-files'), 'प्रमाणको फोटो वा PDF राख्नुहोस्।', 'Attach the evidence as an image or PDF.');
        if (issues.length) { e.preventDefault(); NC.issues($('eventForm'), issues); }
    };
}
function openAssess(r) {
    if (!$('assessForm')) return;
    $('assessForm').reset(); NC.issues($('assessForm'), []); $('assessForm').action = r.assess; $('assessForm').dataset.min = [r.date, r.decisionDate].filter(Boolean).sort().pop();
    dates['as-date'].set(today()); dates['as-due'].set(r.deadline || '');
    $('asTitle').textContent = t('असुलीलाई लिन बाँकीमा कायम गर्ने', 'Book the recovery as a receivable') + ' — ' + r.code;
    $('asHint').textContent = t('निर्णयको पूरै रकम एकपटक लिन बाँकी (Receivables) मा कायम हुन्छ; रकम त्यहीँबाट बुझिन्छ।', 'The full decided amount is booked once in Receivables; collect it there.') + (DATA.can.approve ? '' : ' ' + t('स्वीकृतिका लागि पठाइन्छ।', 'Sent for approval.'));
    $('lAsDate').textContent = t('मिति *', 'Date *'); $('lAsDue').textContent = t('तिर्ने म्याद', 'Due date');
    $('lAsParty').textContent = t('रकम बुझाउने व्यक्ति / संस्था (नछाने जिम्मेवार व्यक्ति: ', 'Party who pays (if none: responsible person: ') + (r.responsible || '') + ')';
    $('as-party').options[0].textContent = t('— जिम्मेवार व्यक्तिबाट —', '— From the responsible person —');
    $('lAsAccount').textContent = t('क्रेडिट खाता', 'Credit account'); $('as-account').options[0].textContent = t('— अन्य आम्दानी (स्वतः) —', '— Other income (default) —'); $('as-account').value = '';
    if (window.jQuery) jQuery('#as-account').trigger('change.select2');
    $('lAsRef').textContent = t('निर्णय / सन्दर्भ *', 'Decision / reference *'); $('as-ref').value = r.decisionReference || '';
    $('lAsAmount').textContent = t('रकम (रु.)', 'Amount (Rs.)'); $('as-amount').value = money(r.amount);
    $('lAsDesc').textContent = t('विवरण *', 'Details *'); $('as-desc').value = r.title;
    $('asClose').textContent = t('बन्द', 'Close'); $('asSave').textContent = t('सुरक्षित गर्नुहोस्', 'Save');
    $('assessDialog').showModal();
}
if ($('assessForm')) {
    $('asClose').onclick = () => $('assessDialog').close();
    $('assessForm').onsubmit = e => {
        const issues = [], d = dates['as-date'].get(), need = (ok, el, ne, en) => { if (!ok) issues.push({el, msg: t(ne, en)}); };
        need(d && d >= $('assessForm').dataset.min, dates['as-date'].el, 'कारोबारको मिति मूल अभिलेख/निर्णयभन्दा अगाडि छ।', 'Transaction precedes the record or decision.');
        need(!dates['as-due'].get() || dates['as-due'].get() >= d, dates['as-due'].el, 'तिर्ने म्याद कारोबारभन्दा अगाडि छ।', 'Due date precedes recognition.');
        need($('as-ref').value.trim() && $('as-desc').value.trim(), $('as-ref').value.trim() ? $('as-desc') : $('as-ref'), 'विवरण र बिल/रसिद/निर्णयको सन्दर्भ लेख्नुहोस्।', 'Enter details and a document reference.');
        if (issues.length) { e.preventDefault(); NC.issues($('assessForm'), issues); }
    };
}
function viewHtml(r) {
    const d = v => v ? (bsOf(v) || v) + ' (' + v + ')' : '';
    const rows = r.type === 'audit'
        ? [[t('आर्थिक वर्ष', 'Fiscal year'), r.fiscalYear], [t('जाँचको प्रकार', 'Audit type'), ATYPES[r.auditType] ? t(...ATYPES[r.auditType]) : ''], [t('लेखापरीक्षक / संस्था', 'Auditor / organization'), r.auditor], [t('प्रतिवेदन मिति', 'Report date'), d(r.reportDate)], [t('भेटिएका विषय', 'Findings'), r.findings], [t('सुझाव', 'Recommendations'), r.recommendations]]
        : r.type === 'finding'
        ? [[t('सम्बन्धित लेखापरीक्षण', 'Source audit'), r.parentTitle], [t('सन्दर्भ / पत्र नम्बर', 'Reference / letter number'), r.reference], [t('जिम्मेवार व्यक्ति', 'Responsible person'), r.responsible], [t('सम्बन्धित रकम', 'Related amount'), money(r.amount)], [t('प्रक्रिया पूरा गर्ने म्याद', 'Deadline'), d(r.deadline)]]
        : [[t('सम्बन्धित बेरुजु', 'Source finding'), r.parentTitle], [t('जिम्मेवार व्यक्ति', 'Responsible person'), r.responsible], [t('व्यक्ति / संस्था कोड', 'Party code'), r.personCode], [t('निर्णय / पत्र नम्बर', 'Decision / letter number'), r.decisionReference], [t('निर्णयको मिति', 'Decision date'), d(r.decisionDate)], [t('प्रक्रिया पूरा गर्ने म्याद', 'Deadline'), d(r.deadline)], ...values(r), [t('लिन बाँकी बिल', 'Receivable invoice'), r.recovery.invoice]];
    return '<h2>' + esc(r.title) + '</h2><p>' + esc(r.code + ' · ' + r.bs + ' · ' + st(r)) + '</p><dl>' + [...rows, [t('विवरण', 'Description'), r.description], [t('निर्णय', 'Decision'), r.minute]].filter(([, x]) => x).map(([k, x]) => '<dt>' + esc(k) + '</dt><dd>' + esc(x) + '</dd>').join('') + '</dl>'
        + (r.type === 'recovery' ? '<p class="field-hint">' + t('रकम लिन बाँकी (Receivables) बाट बुझेर यही अभिलेखसँग जोडिन्छ।', 'Receive money through Receivables; it is linked to this record.') + (r.invoiceUrl ? ' <a href="' + esc(r.invoiceUrl) + '" target="_blank">↗</a>' : '') + '</p>' : '')
        + r.files.map(f => '<p><a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a></p>').join('')
        + '<h3>' + t('प्रमाण, जवाफ, फर्छ्योट र इतिहास', 'Evidence, responses, resolution and history') + '</h3>'
        + (r.events.map(e => '<div class="hist"><b>' + esc(t(...(EVENTS[e.action] || [e.action, e.action]))) + '</b> · ' + esc(e.bs) + (e.amount ? ' · ' + money(e.amount) : '') + (e.reference ? ' · ' + esc(e.reference) : '') + (e.by ? ' · ' + esc(e.by) : '') + (e.description ? '<br>' + esc(e.description) : '') + e.files.map(f => ' <a href="' + esc(f.url) + '" target="_blank">📎 ' + esc(f.name) + '</a>').join('') + '</div>').join(''))
        + (r.history.map(h => '<div class="hist"><b>' + t('विवरण सम्पादन', 'Edit details') + '</b> · ' + esc(bsOf(h.date) || h.date) + ' · ' + esc(h.reason || '') + (h.by ? ' · ' + esc(h.by) : '') + '</div>').join(''))
        + (!r.events.length && !r.history.length ? '<p class="field-hint">' + t('अहिलेसम्म छैन।', 'None yet.') + '</p>' : '');
}
function sheet(body) { return '<!doctype html><html><head><meta charset="utf-8"><title>' + esc(t('लेखापरीक्षण / बेरुजु / असुली', 'Audit / Findings / Recoveries')) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:28px;color:#222;font-size:13px}h2{color:#741128;margin:0 0 6px}h3{color:#741128;font-size:14px;margin:12px 0 4px}dl{display:grid;grid-template-columns:32% 1fr;gap:4px}dt{font-weight:700}dd{margin:0;white-space:pre-wrap}.hist{border-top:1px solid #ddd;padding:5px 0}a{display:none}section+section{border-top:2px solid #741128;margin-top:18px;padding-top:12px;break-before:page}</style></head><body>' + body + '</body></html>'; }
let viewing = null;
function view(r) { viewing = r; $('viewContent').innerHTML = viewHtml(r); $('printView').textContent = t('प्रिन्ट', 'Print'); $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('viewDialog').showModal(); }
$('closeView').onclick = () => $('viewDialog').close();
$('printView').onclick = () => { if (!viewing) return; $('viewDialog').close(); NCPreview.open(null, sheet('<section>' + viewHtml(viewing) + '</section>')); };
$('listPreview').onclick = () => { const list = filtered(); NCPreview.open(null, sheet(list.map(r => '<section>' + viewHtml(r) + '</section>').join('') || '<p>' + t('अभिलेख भेटिएन।', 'No matching records.') + '</p>')); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.state = ''; $('fq').value = $('fState').value = ''; period.reset(); paintRecords(); };
$('csv').onclick = () => {
    const head = [t('अभिलेख नम्बर', 'Record ID'), t('नाम / विषय', 'Subject'), t('मिति', 'Date'), t('अवस्था', 'Status'), ...values({type: tab, recovery: {}}).map(([k]) => k), t('विवरण', 'Details')];
    const rows = tab === 'asset' ? [] : filtered().map(r => [r.code, r.title, r.date, st(r), ...values(r).map(([, x]) => x), r.description || r.findings || '']);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'audit-' + tab + '-' + today() + '.csv'; a.click();
};

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
if (window.NCDrafts && $('entryForm')) NCDrafts.init({form: $('entryForm'), name: d => (d.data.title || t('(नाम नभएको)', '(untitled)')) + ' · ' + t(...(TYPES[d.data.record_type] || TYPES.audit)),
    onOpen: d => { const r = d.data.editing ? find(d.data.editing) : null; if (r) { tab = r.type; startEdit(r); } else openNew(d.data.kind === 'asset' ? 'asset' : (d.data.record_type || 'audit')); NCDrafts.fill($('entryForm'), d.data); ['date', 'report_date', 'decision_date', 'deadline'].forEach((k, i) => { if (d.data[k]) dates[['f-date', 'f-rdate', 'f-decdate', 'f-deadline'][i]].set(d.data[k]); }); $('entryForm').querySelector('input[name=draft_id]').value = d.id; },
    onNew: () => openNew()});
if ($('entryForm') && DATA.old && DATA.old.full) {
    const r = DATA.old.editing ? find(DATA.old.editing) : null;
    if (r) { tab = r.type; startEdit(r); } else openNew(DATA.old.kind === 'asset' ? 'asset' : (DATA.old.record_type || 'audit'));
    for (const [k, v] of Object.entries(DATA.old)) { const el = $('entryForm').elements.namedItem(k); if (el && !(el instanceof RadioNodeList) && el.type !== 'hidden' && el.type !== 'file' && typeof v === 'string') el.value = v; }
    [['date', 'f-date'], ['report_date', 'f-rdate'], ['decision_date', 'f-decdate'], ['deadline', 'f-deadline']].forEach(([k, id]) => { if (DATA.old[k]) dates[id].set(DATA.old[k]); });
    if (DATA.old.amount) { $('f-amount').value = DATA.old.amount; $('f-amount-f').value = DATA.old.amount; }
}
})();
</script>
@endpush
