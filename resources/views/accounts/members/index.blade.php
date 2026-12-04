@extends('layout.master')
{{--
    सदस्य व्यवस्थापन (Member management), as in the Nepal Connect reference:
    total / active / inactive figures, registration and editing with a photo
    picked or taken and cropped, the records (select, edit, ID card), cards
    for the selected members, and the ID card design (super admin).
--}}
@php
    $oldInput = session()->getOldInput();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<link href="{{ asset('admin/css/members.css') }}?v=1" rel="stylesheet" />
<style>
.ncmem .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncmem .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
</style>

<div class="ncpos ncbill ncmem" id="ncmem">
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
            <div class="metric received"><label id="mActive"></label><strong id="mActiveV"></strong><small id="mActiveHint"></small></div>
            <div class="metric"><label id="mInactive"></label><strong id="mInactiveV"></strong><small id="mInactiveHint"></small></div>
        </div>

        @if ($can['create'] || $can['edit'])
            <button type="button" class="begin-bill" id="begin" aria-expanded="false" aria-controls="memForm">
                <span class="plus" aria-hidden="true">+</span><span class="label" id="beginLabel"></span><span class="chev" aria-hidden="true">⌄</span>
            </button>
        @endif

        <form id="memForm" method="POST" action="{{ route('accounts.members.store') }}" hidden>
            @csrf
            <input type="hidden" name="_method" id="formMethod" value="POST">
            <input type="hidden" name="editing" id="editing" value="">
            <input type="hidden" name="after" id="after" value="">
            <input type="hidden" name="photo" id="photoInput" value="">
            <input type="hidden" name="remove_photo" id="removePhoto" value="0">
            <section class="edit-banner" id="editBanner" hidden>
                <div class="edit-banner-top"><strong id="editTitle"></strong><button type="button" id="cancelEdit"></button></div>
            </section>
            <section class="bcard customer-section">
                <div class="section-identity"><h2 id="formTitle"></h2><p id="formSub"></p></div>
                <div class="fields">
                    <div><label for="f_name" id="lName"></label><input id="f_name" name="name" maxlength="255" required></div>
                    <div><label for="f_no" id="lNo"></label><input id="f_no" name="membership_no" maxlength="60" required></div>
                    <div><label for="f_joined" id="lJoined"></label><input id="f_joined" name="joined_on" type="date" required><small class="field-hint" data-bs-for="f_joined"></small></div>
                    <div><label for="f_phone" id="lPhone"></label><input id="f_phone" name="phone" type="tel" maxlength="40"></div>
                    <div style="grid-column:1/-1"><label for="f_address" id="lAddress"></label><textarea id="f_address" name="address" rows="2" maxlength="255"></textarea></div>
                    <div><label for="f_valid" id="lValid"></label><input id="f_valid" name="valid_until" type="date"><small class="field-hint" data-bs-for="f_valid"></small></div>
                    <div><label for="f_status" id="lStatus"></label><select id="f_status" name="status" data-no-search><option value="active"></option><option value="inactive"></option></select></div>
                    <div style="grid-column:1/-1"><label for="f_desc" id="lDesc"></label><textarea id="f_desc" name="description" rows="2"></textarea></div>
                </div>
                <details class="nc-reference-fields" id="refs" style="margin:14px 0 0">
                    <summary id="refsTitle"></summary>
                    <div class="nc-ref-grid">
                        @if ($decisions !== null)
                            <div class="nc-ref-field"><label for="f_minute" id="lMinute"></label><select id="f_minute" name="minute_id"><option value=""></option>@foreach ($decisions as $d)<option value="{{ $d['id'] }}">{{ $d['label'] }}</option>@endforeach</select></div>
                        @endif
                        @if ($agreements !== null)
                            <div class="nc-ref-field"><label for="f_agreement" id="lAgreement"></label><select id="f_agreement" name="agreement_id"><option value=""></option>@foreach ($agreements as $a)<option value="{{ $a['id'] }}">{{ $a['label'] }}</option>@endforeach</select></div>
                        @endif
                        <div class="nc-ref-field"><label for="f_refnote" id="lRefNote"></label><input id="f_refnote" name="ref_note" maxlength="255"></div>
                    </div>
                </details>
                <section class="member-extra">
                    <h3 id="hPhoto"></h3>
                    <div class="member-photo-tools">
                        <img id="photoThumb" alt="" hidden>
                        <button type="button" id="mGallery"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m3 17 5-5 4 4 4-6 5 7"/></svg></button>
                        <button type="button" id="mCamera"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h4l2-3h4l2 3h4v15H4z"/><circle cx="12" cy="13" r="4"/></svg></button>
                        <button type="button" id="mCropAgain"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2v16h16M2 6h16v16M9 2v4M2 9h4"/></svg></button>
                        <button type="button" id="mRemovePhoto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg></button>
                        <input id="galleryInput" type="file" accept="image/*" hidden>
                        <input id="cameraInput" type="file" accept="image/*" capture="user" hidden>
                    </div>
                    <div class="fields" id="extraFields"></div>
                </section>
                <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach @endif</div>
                <div class="cart-actions" style="grid-template-columns:repeat(4,1fr);padding:14px 0 0">
                    <button type="submit" class="primary" id="save"></button>
                    <button type="submit" id="saveNew"></button>
                    @include('accounts.partials.draft-button', ['module' => 'members'])
                    <button type="button" id="formPrint"></button>
                </div>
            </section>
        </form>

        {{-- Drafts (मस्यौदा): the shared drafts, kept for the signed-in user --}}
        @include('accounts.partials.drafts', ['module' => 'members'])
        @include('accounts.partials.approval-requests', ['module' => 'members'])

        <button type="button" class="nc-archive-toggle" id="recordsToggle" aria-expanded="true"><span class="nc-fold-label" id="recordsTitle"></span><span class="nc-fold-arrow" aria-hidden="true">👆</span></button>
        <section class="panel bcard" id="records" style="position:relative">
            <button type="button" class="archive-search-icon" id="filtersToggle" aria-expanded="false"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button>
            <div class="archive-filters" id="filters" hidden>
                <label><span id="fqLabel"></span><input type="search" id="fq" autocomplete="off"></label>
                <label><span id="fStateLabel"></span><select id="fState" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
                <button type="button" id="fClear"></button>
            </div>
            <div class="archive-actions"><button type="button" id="csv"></button><button type="button" id="previewAll"></button></div>
            <div class="member-archive-tools">
                <button type="button" id="selectAll"></button>
                <button type="button" id="printSelected"></button>
            </div>
            <div class="archive-count" id="count"></div>
            <div class="archive-results" id="results"></div>
        </section>

        @if ($can['settings'])
            <details class="bcard" id="superAdmin" style="margin-top:14px">
                <summary style="cursor:pointer;color:#741128;font-weight:700" id="superTitle"></summary>
                <div class="cart-actions" style="grid-template-columns:1fr;padding:12px 0 0"><button type="button" id="openSettings"></button></div>
            </details>
        @endif
    </div>
    <p id="notice" class="notice" hidden role="status"></p>
</div>

<dialog class="member-dialog" id="viewDialog"><div id="viewContent"></div><div class="actions"><button type="button" id="printView"></button><button type="button" id="closeView"></button></div></dialog>
<dialog class="member-dialog" id="memberCropDialog">
    <h2 id="cropTitle"></h2>
    <canvas id="memberCropCanvas" width="360" height="440"></canvas>
    <label>Zoom<input id="cropZoom" type="range" min="1" max="4" step="0.01" value="1"></label>
    <label>↔<input id="cropX" type="range" min="-220" max="220" value="0"></label>
    <label>↕<input id="cropY" type="range" min="-220" max="220" value="0"></label>
    <div class="actions"><button type="button" id="cropRotate">↻ 90°</button><button type="button" class="primary" id="cropSave"></button><button type="button" id="cropCancel"></button></div>
</dialog>
<dialog class="member-dialog" id="memberCardDialog">
    <div class="actions member-no-print"><button type="button" class="primary" id="cardPrint"></button><button type="button" id="cardEdit" hidden></button><button type="button" id="cardClose"></button></div>
    <div id="memberCards" class="member-card-grid"></div>
</dialog>
@if ($can['settings'])
<dialog class="member-dialog" id="settingsDialog">
    <form method="POST" action="{{ route('accounts.members.card') }}" enctype="multipart/form-data" id="settingsForm">
        @csrf
        <input type="hidden" name="settings" id="settingsJson">
        <h2 id="settingsTitle"></h2>
        <div class="member-settings-layout">
            <div class="member-live-preview">
                <div class="member-live-preview-title"><strong id="previewTitle"></strong><small>53.98 × 85.60 mm</small></div>
                <div id="memberTemplatePreview"></div>
                <div class="member-adjust" id="adjust"></div>
                <small class="field-hint" id="adjustHint"></small>
            </div>
            <div>
                <div class="member-settings-grid" id="settingsFields"></div>
                <div class="member-pictures">
                    <label><span id="lBackground"></span><input type="file" name="background" id="bgFile" accept="image/png,image/jpeg,image/webp"><span class="keep"><input type="checkbox" name="remove_background" value="1" id="bgRemove"><span id="lBgRemove"></span></span></label>
                    <label><span id="lSignature"></span><input type="file" name="signature" id="signFile" accept="image/png,image/jpeg,image/webp"><span class="keep"><input type="checkbox" name="remove_signature" value="1" id="signRemove"><span id="lSignRemove"></span></span></label>
                </div>
                <h3 id="hCardFields"></h3>
                <p class="field-hint" id="cardFieldsHint"></p>
                <div id="templateRows"></div>
                <button type="button" id="addTemplateField"></button>
            </div>
        </div>
        <div class="actions"><button type="submit" class="primary" id="settingsSave"></button><button type="button" id="settingsClose"></button></div>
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
    card: @json($card),
    can: @json($can),
    old: @json($oldInput ?: null),
    openNew: @json(request()->boolean('new')),
    store: @json(route('accounts.members.store')),
    csrf: @json(csrf_token()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
};
const $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, editing = null, photo = '', selected = new Set();
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date());
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) document.getElementById('sidebar')?.classList.add('collapsed');
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
const both = (bs, ad) => bs ? bs + (ad ? ' (' + ad + ')' : '') : (ad || '');
function note(message) { $('notice').textContent = message; $('notice').hidden = false; setTimeout(() => $('notice').hidden = true, 6500); }
document.querySelectorAll('[data-bs-for]').forEach(n => { const el = $(n.dataset.bsFor), paint = () => { const b = bsOf(el.value); n.textContent = b ? t('वि.सं. ', 'BS ') + b : ''; }; el.addEventListener('input', paint); el.addEventListener('change', paint); n.paint = paint; });
const paintBs = () => document.querySelectorAll('[data-bs-for]').forEach(n => n.paint && n.paint());
/* AD / BS beside each date, as in the reference: the AD input keeps its name and is what is sent; in BS the date is typed or picked in BS. */
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
document.querySelectorAll('[data-bs-for]').forEach(n => {
    const ad = $(n.dataset.bsFor), box = document.createElement('div'), bs = document.createElement('input'), mode = document.createElement('button'), required = ad.required;
    box.className = 'rdate'; bs.type = 'text'; bs.hidden = true; bs.autocomplete = 'off'; bs.placeholder = '२०८३-०८-१७'; bs.setAttribute('aria-label', 'BS');
    mode.type = 'button'; mode.className = 'dp-mode'; mode.textContent = 'AD';
    ad.before(box); box.append(ad, bs, mode);
    const fromBs = () => { if (bs.readOnly) return; const v = adOf(bs.value); if (v || !bs.value.trim()) { ad.value = v; ad.dispatchEvent(new Event('change')); } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { jQuery(bs).NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => { const toBs = mode.textContent === 'AD' && !!window.NepaliFunctions; bs.value = bsOf(ad.value); ad.hidden = toBs; bs.hidden = !toBs; ad.required = required && !toBs; mode.textContent = toBs ? 'BS' : 'AD'; };
    // The page sets the AD value (a record opened, a new form): the BS box follows.
    const paint = n.paint; n.paint = () => { paint(); bs.readOnly = ad.readOnly; if (document.activeElement !== bs) bs.value = bsOf(ad.value); };
});

/* ---------- The ID card (ported from the reference's cardHTML) ---------- */
let settings = JSON.parse(JSON.stringify(DATA.card));
const DEFAULTS = JSON.parse(JSON.stringify(DATA.card));
function face(style) {
    return {family: String(style || '').startsWith('serif') ? "Georgia,'Times New Roman','NC Devanagari',serif" : "'NC Devanagari',Arial,sans-serif", weight: String(style || '').endsWith('bold') ? 700 : 400};
}
function cardHTML(r, cfg = settings) {
    const n = (k, min = 0, max = 100) => { const v = Number(cfg[k]); return Math.max(min, Math.min(max, Number.isFinite(v) ? v : Number(DEFAULTS[k]) || 0)); };
    const body = face(cfg.fontStyle), name = face(cfg.nameFontStyle), shape = cfg.shape,
        round = shape === 'round' || shape === 'oval' ? '50%' : shape === 'rounded' ? '12%' : '0',
        h = n('photoW') * 53.98 / 85.60 * (shape === 'round' || shape === 'square' ? 1 : 1.23),
        values = {membershipNo: r.membershipNo, address: r.address, phone: r.phone, endDate: r.endDate, joined: r.joined};
    return '<article class="member-id-card" style="font-family:' + body.family + ';font-weight:' + body.weight + '">'
        + (cfg.background ? '<img class="member-card-bg" src="' + esc(cfg.background) + '" alt="">' : '<header class="member-card-default">' + esc(cfg.organization || 'सदस्य परिचयपत्र') + '</header>')
        + (r.photo ? '<img class="member-card-photo" src="' + esc(r.photo) + '" alt="" style="left:' + n('photoX') + '%;top:' + n('photoY') + '%;width:' + n('photoW') + '%;height:' + h + '%;border-radius:' + round + '">' : '')
        + '<div class="member-card-name" style="top:' + n('nameY', -100) + '%;left:' + n('nameX', -100) + '%;width:' + n('nameW') + '%;font-size:' + n('nameFont', 1, 28) + 'px;font-family:' + name.family + ';font-weight:' + name.weight + '">' + esc(r.name || '') + '</div>'
        + '<dl class="member-card-details" style="font-size:' + n('font', 1, 20) + 'px;top:' + n('detailsY', -100) + '%;left:' + n('detailsX', -100) + '%;width:' + n('detailsW') + '%;--member-label-width:' + n('labelW', 15, 70) + '%;--member-label-gap:' + n('labelGap', 0, 30) + 'px;--member-row-gap:' + n('detailGap', 0, 12) + 'px;--member-line-height:' + n('lineHeight', 1, 2) + '">'
        + (cfg.fields || []).map(f => { const v = String(f.key).startsWith('custom_') ? (r.extra || {})[f.key] : values[f.key]; return v ? (f.showLabel === false ? '<div class="member-value-only"><dd>' + esc(v) + '</dd></div>' : '<div><dt>' + esc(f.label) + '</dt><dd>' + esc(v) + '</dd></div>') : ''; }).join('') + '</dl>'
        + '<div class="member-card-footer" style="left:' + n('footerX', -100) + '%;top:' + n('footerY', -100) + '%;font-size:' + n('footerFont', 1, 20) + 'px">' + esc(cfg.footer || '') + '</div>'
        + '<div class="member-card-sign" style="top:' + n('signatureY') + '%;left:' + n('signatureX') + '%;width:' + n('signatureW') + '%">' + (cfg.signature ? '<img src="' + esc(cfg.signature) + '" alt="" style="height:' + n('signatureH', 5, 50) + 'px">' : '') + (cfg.signatureLine === 'on' ? '<i class="member-sign-line" style="width:' + n('signatureLineW', 10, 100) + '%"></i>' : '') + '</div>'
        + (cfg.signatureLabel ? '<div class="member-card-issuer" style="left:' + n('issuerX', -100) + '%;top:' + n('issuerY', -100) + '%;width:' + n('issuerW') + '%;font-size:' + n('issuerFont', 1, 20) + 'px">' + esc(cfg.signatureLabel) + '</div>' : '')
        + '</article>';
}
function showCards(rows) {
    $('memberCards').innerHTML = rows.map(r => cardHTML(r)).join('');
    $('cardEdit').hidden = rows.length !== 1 || !DATA.can.edit;
    $('cardEdit').onclick = () => { $('memberCardDialog').close(); startEdit(rows[0]); };
    $('cardPrint').textContent = t('प्रिन्ट', 'Print'); $('cardEdit').textContent = t('सम्पादन', 'Edit'); $('cardClose').textContent = t('बन्द', 'Close');
    $('memberCardDialog').showModal();
}
$('cardClose').onclick = () => $('memberCardDialog').close();
$('cardPrint').onclick = async () => { await Promise.all([...$('memberCards').querySelectorAll('img')].map(i => i.decode().catch(() => {}))); await document.fonts.ready; window.print(); };

/* ---------- Photo: pick or take, then crop ---------- */
let cropImage = null, rot = 0, zoom = 1, sx = 0, sy = 0, drag = null;
function fillPhoto(v) { photo = v || ''; $('photoThumb').hidden = !photo; if (photo) $('photoThumb').src = photo; else $('photoThumb').removeAttribute('src'); }
function paintCrop() {
    if (!cropImage) return;
    const c = $('memberCropCanvas'), ctx = c.getContext('2d'), turned = rot % 180 !== 0, w = turned ? cropImage.height : cropImage.width, h = turned ? cropImage.width : cropImage.height, scale = Math.max(c.width / w, c.height / h) * zoom;
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.save(); ctx.translate(c.width / 2 + sx, c.height / 2 + sy); ctx.rotate(rot * Math.PI / 180); ctx.scale(scale, scale); ctx.drawImage(cropImage, -cropImage.width / 2, -cropImage.height / 2); ctx.restore();
}
function cropSource(src) {
    const img = new Image(); img.crossOrigin = 'anonymous';
    img.onload = () => { cropImage = img; rot = 0; zoom = 1; sx = sy = 0; $('cropZoom').value = 1; $('cropX').value = $('cropY').value = 0; paintCrop(); $('memberCropDialog').showModal(); };
    img.onerror = () => note(t('फोटो खोल्न सकिएन। JPG/PNG प्रयोग गर्नुहोस्।', 'Could not open image. Use JPG/PNG.'));
    img.src = src;
}
function readImage(file) {
    return new Promise((resolve, reject) => {
        if (!file) return resolve('');
        if (!file.type.startsWith('image/')) return reject(Error(t('फोटो फाइल छान्नुहोस्।', 'Choose an image file.')));
        if (file.size > 15 * 1024 * 1024) return reject(Error(t('१५ MB भन्दा सानो फोटो छान्नुहोस्।', 'Choose an image under 15 MB.')));
        const reader = new FileReader();
        reader.onerror = () => reject(Error('File read failed'));
        reader.onload = () => { const img = new Image(); img.onerror = () => reject(Error(t('फोटोको ढाँचा मिलेन।', 'Image format not supported'))); img.onload = () => { const c = document.createElement('canvas'), ratio = Math.min(1, 1600 / Math.max(img.width, img.height)); c.width = Math.round(img.width * ratio); c.height = Math.round(img.height * ratio); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); resolve(c.toDataURL('image/png')); }; img.src = reader.result; };
        reader.readAsDataURL(file);
    });
}
for (const [b, i] of [['mGallery', 'galleryInput'], ['mCamera', 'cameraInput']]) {
    $(b).onclick = () => $(i).click();
    $(i).onchange = async () => { try { const d = await readImage($(i).files[0]); if (d) cropSource(d); } catch (e) { note(e.message); } $(i).value = ''; };
}
$('mCropAgain').onclick = () => photo ? cropSource(photo) : $('galleryInput').click();
$('mRemovePhoto').onclick = () => { fillPhoto(''); $('photoInput').value = ''; $('removePhoto').value = '1'; };
$('cropZoom').oninput = e => { zoom = +e.target.value; paintCrop(); };
$('cropX').oninput = e => { sx = +e.target.value; paintCrop(); };
$('cropY').oninput = e => { sy = +e.target.value; paintCrop(); };
$('cropRotate').onclick = () => { rot = (rot + 90) % 360; paintCrop(); };
$('cropCancel').onclick = () => $('memberCropDialog').close();
$('cropSave').onclick = () => { const d = $('memberCropCanvas').toDataURL('image/jpeg', .88); fillPhoto(d); $('photoInput').value = d; $('removePhoto').value = '0'; $('memberCropDialog').close(); };
const canvas = $('memberCropCanvas');
canvas.onpointerdown = e => { drag = {x: e.clientX, y: e.clientY, sx, sy}; canvas.setPointerCapture(e.pointerId); };
canvas.onpointermove = e => { if (!drag) return; sx = Math.max(-220, Math.min(220, drag.sx + (e.clientX - drag.x) * canvas.width / canvas.clientWidth)); sy = Math.max(-220, Math.min(220, drag.sy + (e.clientY - drag.y) * canvas.height / canvas.clientHeight)); $('cropX').value = sx; $('cropY').value = sy; paintCrop(); };
canvas.onpointerup = () => drag = null;

/* ---------- The form ---------- */
function extraFields(values) {
    const host = $('extraFields'); host.replaceChildren();
    for (const f of (settings.fields || []).filter(f => String(f.key).startsWith('custom_'))) {
        const d = document.createElement('div'), l = document.createElement('label'), i = document.createElement('input');
        l.textContent = f.label; i.name = 'extra[' + f.key + ']'; i.maxLength = 120; i.value = (values || {})[f.key] || '';
        d.append(l, i); host.append(d);
    }
}
function paintForm() {
    $('lName').textContent = t('नाम / विषय *', 'Name *'); $('lNo').textContent = t('सदस्यता नम्बर *', 'Membership number *');
    $('lJoined').textContent = t('दर्ता मिति *', 'Registration date *'); $('lPhone').textContent = t('फोन', 'Phone'); $('lAddress').textContent = t('ठेगाना', 'Address');
    $('lValid').textContent = t('नवीकरण / मान्य मिति', 'Renewal / valid until'); $('lStatus').textContent = t('सदस्यको अवस्था', 'Membership status'); $('lDesc').textContent = t('विवरण', 'Notes');
    $('f_status').options[0].textContent = t('सक्रिय', 'Active'); $('f_status').options[1].textContent = t('निष्क्रिय', 'Inactive');
    $('hPhoto').textContent = t('सदस्यको फोटो', 'Member photo');
    $('refsTitle').textContent = t('आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।', 'Link a decision or agreement if needed.');
    if ($('lMinute')) { $('lMinute').textContent = t('बैठक / निर्णय — भए मात्र', 'Meeting / decision — optional'); $('f_minute').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    if ($('lAgreement')) { $('lAgreement').textContent = t('सम्बन्धित हस्ताक्षरयुक्त सम्झौता — भए मात्र', 'Related signed agreement — optional'); $('f_agreement').options[0].textContent = t('— छान्नुहोस् —', '— Choose —'); }
    $('lRefNote').textContent = t('सन्दर्भ टिप्पणी', 'Reference note'); $('f_refnote').placeholder = t('सम्बन्धित पत्र, बिल, निर्णय वा सम्झौताको नम्बर भए राख्नुहोस्।', 'The related letter, decision or agreement number, if any.');
    // A new registration is dated today (the reference: "नयाँ दर्ता वा कारोबारको मिति आजकै राख्नुहोस्").
    $('f_joined').readOnly = !editing; if (!editing) $('f_joined').value = today();
    for (const [id, ne, en] of [['mGallery', 'ग्यालरीबाट फोटो', 'Choose photo'], ['mCamera', 'क्यामेराबाट खिच्नुहोस्', 'Take photo'], ['mCropAgain', 'फोटो मिलाउनुहोस्', 'Adjust photo'], ['mRemovePhoto', 'फोटो हटाउनुहोस्', 'Remove photo']]) { $(id).title = t(ne, en); $(id).setAttribute('aria-label', t(ne, en)); }
    $('formTitle').textContent = editing ? t('सदस्य विवरण सच्याउने', 'Edit member details') : t('नयाँ सदस्य दर्ता', 'New member registration');
    $('formSub').textContent = t('सदस्यता नम्बर संस्थाले दिएको अनुसार भर्नुहोस्। दर्ता र परिचयपत्रले लेजरमा आर्थिक प्रविष्टि गर्दैन।', 'Enter the membership number the office gives. Registration and ID cards post nothing to the books.');
    $('save').textContent = t('सुरक्षित गर्नुहोस्', 'Save'); $('formPrint').textContent = t('प्रिन्ट', 'Print'); $('saveNew').textContent = t('सुरक्षित गरी अर्को', 'Save & new'); $('saveNew').hidden = !!editing;
    $('editTitle').textContent = editing ? t('सच्याउँदै: ', 'Editing: ') + editing.membershipNo + ' · ' + editing.name : '';
    $('cancelEdit').textContent = t('रद्द गर्नुहोस्', 'Cancel');
    $('cropTitle').textContent = t('फोटो मिलाउनुहोस्', 'Adjust photo'); $('cropSave').textContent = t('ठीक छ', 'Apply'); $('cropCancel').textContent = t('रद्द', 'Cancel');
}
function fill(r) {
    $('f_name').value = r.name || ''; $('f_no').value = r.membershipNo ?? r.membership_no ?? '';
    $('f_joined').value = r.date ?? r.joined_on ?? today(); $('f_phone').value = r.phone || ''; $('f_address').value = r.address || '';
    $('f_valid').value = r.valid_until || ''; $('f_status').value = r.status || 'active'; $('f_desc').value = r.description || '';
    if ($('f_minute')) $('f_minute').value = r.minute_id || ''; if ($('f_agreement')) $('f_agreement').value = r.agreement_id || ''; $('f_refnote').value = r.ref_note || '';
    fillPhoto(r.photo || ''); $('photoInput').value = ''; $('removePhoto').value = '0';
    extraFields(r.extra); paintBs();
}
function openForm(open) { $('memForm').hidden = !open; $('begin')?.setAttribute('aria-expanded', String(open)); }
function resetForm() { editing = null; $('editing').value = ''; $('editBanner').hidden = true; $('memForm').action = DATA.store; $('formMethod').value = 'POST'; fill({}); paintForm(); }
function startEdit(r) { editing = r; $('editing').value = r.id; $('editBanner').hidden = false; $('memForm').action = r.update; $('formMethod').value = 'PUT'; fill(r); paintForm(); openForm(true); $('editBanner').scrollIntoView({behavior: 'smooth', block: 'start'}); }
$('begin') && ($('begin').onclick = () => { if (editing) resetForm(); openForm($('memForm').hidden); });
$('cancelEdit').onclick = () => { resetForm(); openForm(false); };
$('saveNew').onclick = () => { $('after').value = 'new'; };
$('save').onclick = () => { $('after').value = ''; };

/* ---------- Top, figures, records ---------- */
let showBS = false;
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('सदस्य व्यवस्थापन', 'Member Management');
    $('pageHint').textContent = t('सदस्य दर्ता, नवीकरण, फोटो र परिचयपत्र।', 'Member registration, renewal, photos and ID cards.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || (get('year') + ' – ' + get('month') + ' – ' + get('day'))) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? (en ? 'BS' : 'वि.सं.') : (en ? 'AD' : 'ई.सं.');
    $('language').value = lang;
    const R = DATA.records, inactive = R.filter(r => r.status === 'inactive').length, expired = R.filter(r => r.status !== 'inactive' && r.expired).length;
    $('mAll').textContent = t('जम्मा सदस्य', 'Total members'); $('mAllV').textContent = R.length; $('mAllHint').textContent = t('यो महिना: ', 'This month: ') + R.filter(r => (r.date || '').slice(0, 7) === today().slice(0, 7)).length;
    $('mActive').textContent = t('सक्रिय सदस्य', 'Active members'); $('mActiveV').textContent = R.length - inactive; $('mActiveHint').textContent = expired ? t('म्याद सकिएका: ', 'Renewal due: ') + expired : '';
    $('mInactive').textContent = t('निष्क्रिय सदस्य', 'Inactive members'); $('mInactiveV').textContent = inactive; $('mInactiveHint').textContent = '';
    if ($('beginLabel')) $('beginLabel').textContent = t('नयाँ दर्ता', 'New registration');
    if ($('superTitle')) { $('superTitle').textContent = t('सुपर एडमिन', 'Super Admin'); $('openSettings').textContent = t('परिचयपत्र सेटिङ', 'ID card settings'); }
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); };
const F = {q: '', state: ''};
let period = null;
const statusLabel = s => s === 'inactive' ? t('निष्क्रिय', 'Inactive') : t('सक्रिय', 'Active');
function filtered() { return DATA.records.filter(r => NCSearch.match([r.membershipNo, r.name, r.phone, r.address, r.description, ...Object.values(r.extra || {})].join(' '), F.q) && (!F.state || r.status === F.state) && (!period || period.test(r.date || ''))); }
function paintRecords() {
    $('recordsTitle').textContent = t('सदस्य अभिलेख', 'Member records') + ' · ' + DATA.records.length;
    $('fqLabel').textContent = t('नाम / सदस्यता नम्बर / फोन', 'Name / membership number / phone'); $('fq').placeholder = t('खोज्नुहोस्', 'Search');
    $('fStateLabel').textContent = t('अवस्था', 'Status'); 
    $('fClear').textContent = t('फिल्टर हटाउनुहोस्', 'Clear filters'); $('csv').textContent = t('CSV निकाल्नुहोस्', 'Export CSV');
    $('previewAll').textContent = (Object.values(F).some(Boolean) || ($('fPeriod') && $('fPeriod').value)) ? t('फिल्टर अनुसार प्रिभ्यु', 'Filtered preview') : t('प्रिभ्यु', 'Preview');
    $('selectAll').textContent = t('देखिएका सबै छान्नुहोस्', 'Select visible'); $('printSelected').textContent = t('छानिएकाको परिचयपत्र', 'Selected ID cards') + (selected.size ? ' · ' + selected.size : '');
    const v = $('fState').value; $('fState').innerHTML = [['', t('सबै', 'All')], ['active', statusLabel('active')], ['inactive', statusLabel('inactive')]].map(([k, n]) => '<option value="' + k + '">' + esc(n) + '</option>').join(''); $('fState').value = v;
    const list = filtered();
    $('count').textContent = t('अभिलेख: ', 'Records: ') + list.length;
    $('results').innerHTML = list.map(r => '<article class="archive-card"><header><span class="member-head"><input type="checkbox" class="member-select" data-select="' + r.id + '"' + (selected.has(r.id) ? ' checked' : '') + ' aria-label="' + esc(t('सदस्य छान्नुहोस्: ', 'Select member: ') + r.name) + '"><strong>' + esc(r.membershipNo) + '</strong></span><small>' + esc(both(r.joined, r.date)) + '</small></header>'
        + (r.photo ? '<img class="member-card-photo-thumb" src="' + esc(r.photo) + '" alt="">' : '')
        + '<h4>' + esc(r.name) + '</h4><small>' + esc([r.phone, r.address].filter(Boolean).join(' · ')) + '</small>'
        + '<div class="archive-metrics"><div><small>' + t('सदस्यता नम्बर', 'Membership number') + '</small><strong>' + esc(r.membershipNo) + '</strong></div><div><small>' + t('नवीकरण / मान्य मिति', 'Renewal / valid until') + '</small><strong class="' + (r.expired ? 'member-badge-expired' : '') + '">' + esc(both(r.endDate, r.valid_until) || '—') + '</strong></div></div>'
        + '<footer><span class="badge-pos ' + (r.status === 'inactive' ? 'overdue' : 'paid') + '">' + esc(statusLabel(r.status)) + '</span><div>'
        + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button> '
        + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button> ' : '')
        + '<button type="button" data-card="' + r.id + '">' + t('परिचयपत्र', 'ID card') + '</button> '
        + (DATA.can.delete ? '<form method="POST" action="' + esc(r.destroy) + '" style="display:inline" onsubmit="return confirm(' + esc(JSON.stringify(t('हटाउने? ', 'Delete? ') + r.name)) + ')"><input type="hidden" name="_token" value="' + esc(DATA.csrf) + '"><input type="hidden" name="_method" value="DELETE"><button>×</button></form>' : '')
        + '</div></footer></article>').join('') || '<p>' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new registration.') + '</p>';
}
const find = id => DATA.records.find(r => String(r.id) === String(id));
function view(r) {
    $('viewContent').innerHTML = (r.photo ? '<img src="' + esc(r.photo) + '" alt="" style="max-width:120px;border-radius:8px;float:right">' : '') + '<h2>' + esc(r.name) + '</h2>'
        + [[t('सदस्यता नम्बर', 'Membership number'), r.membershipNo], [t('फोन', 'Phone'), r.phone], [t('ठेगाना', 'Address'), r.address], [t('दर्ता मिति', 'Registration date'), both(r.joined, r.date)], [t('नवीकरण / मान्य मिति', 'Renewal / valid until'), both(r.endDate, r.valid_until)], [t('अवस्था', 'Status'), statusLabel(r.status)], [t('विवरण', 'Notes'), r.description],
            [t('निर्णय', 'Decision'), r.decision], [t('सम्झौता', 'Agreement'), r.agreement], [t('सन्दर्भ टिप्पणी', 'Reference note'), r.ref_note],
            ...(settings.fields || []).filter(f => String(f.key).startsWith('custom_')).map(f => [f.label, (r.extra || {})[f.key]])].map(([k, v]) => '<p><strong>' + esc(k) + ':</strong> ' + esc(v || '—') + '</p>').join('')
        + '<div class="actions">' + (DATA.can.edit ? '<button type="button" data-edit="' + r.id + '">' + t('विवरण / फोटो सम्पादन', 'Edit details / photo') + '</button>' : '') + '<button type="button" data-card="' + r.id + '">' + t('परिचयपत्र', 'ID card') + '</button></div>';
    $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('printView').textContent = t('प्रिन्ट', 'Print');
    $('viewDialog').showModal();
}
document.addEventListener('click', e => {
    const v = e.target.closest('[data-view]'), ed = e.target.closest('[data-edit]'), c = e.target.closest('[data-card]');
    if (v) view(find(v.dataset.view));
    if (ed) { $('viewDialog').open && $('viewDialog').close(); startEdit(find(ed.dataset.edit)); }
    if (c) { $('viewDialog').open && $('viewDialog').close(); showCards([find(c.dataset.card)]); }
});
$('results').addEventListener('change', e => { const s = e.target.closest('[data-select]'); if (!s) return; const id = +s.dataset.select; s.checked ? selected.add(id) : selected.delete(id); paintRecords(); });
$('selectAll').onclick = () => { const ids = filtered().map(r => r.id), all = ids.every(id => selected.has(id)); ids.forEach(id => all ? selected.delete(id) : selected.add(id)); paintRecords(); };
$('printSelected').onclick = () => { const rows = DATA.records.filter(r => selected.has(r.id)); if (!rows.length) { note(t('पहिले सदस्य छान्नुहोस्।', 'Select members first.')); return; } showCards(rows); };
$('closeView').onclick = () => $('viewDialog').close();
$('formPrint').onclick = () => {
    // The form as filled so far, on paper (the reference's प्रिन्ट beside सुरक्षित गर्नुहोस्).
    const rows = [...$('memForm').querySelectorAll('label[for]')].map(l => { const el = $(l.htmlFor); const v = !el || el.type === 'file' ? '' : el.tagName === 'SELECT' ? (el.value ? el.selectedOptions[0].textContent : '') : el.type === 'date' ? both(bsOf(el.value), el.value) : el.value; return [l.textContent, v]; }).filter(([, v]) => v);
    const photo = $('photoThumb').hidden ? null : $('photoThumb');
    const w = window.open('', '_blank'); if (!w) return;
    w.document.write('<!doctype html><meta charset="utf-8"><title>' + esc(t('सदस्य विवरण', 'Member details')) + '</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:8px;text-align:left}img{max-width:120px;margin-bottom:12px}</style><h2>' + esc(t('सदस्य विवरण', 'Member details')) + '</h2>'
        + (photo && photo.src ? '<img src="' + esc(photo.src) + '">' : '') + '<table>' + rows.map(([k, v]) => '<tr><th>' + esc(k) + '</th><td>' + esc(v) + '</td></tr>').join('') + '</table>');
    w.document.close(); setTimeout(() => w.print(), 300);
};
$('printView').onclick = () => { const w = window.open('', '_blank'); if (!w) return; w.document.write('<!doctype html><meta charset="utf-8"><title>Members</title><style>body{font-family:"Noto Sans Devanagari",Arial,sans-serif;padding:30px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px;text-align:left}.actions,button{display:none}img{max-width:120px}</style>' + $('viewContent').innerHTML); w.document.close(); setTimeout(() => w.print(), 300); };
$('recordsToggle').onclick = () => { $('records').hidden = !$('records').hidden; $('recordsToggle').querySelector('.nc-fold-arrow').textContent = $('records').hidden ? '👇' : '👆'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
period = window.NCPeriod ? NCPeriod.bind('f', paintRecords) : null;
$('fClear').onclick = () => { Object.keys(F).forEach(k => F[k] = ''); ['fq', 'fState'].forEach(id => $(id).value = ''); period?.reset(); paintRecords(); };
// The shared drafts: open one to finish it in the form.
const memberDrafts = window.NCDrafts ? NCDrafts.init({
    root: '#draftFold',
    name: d => [d.data.name, d.data.membership_no].filter(Boolean).join(' · ') || t('नाम नभएको', 'No name'),
    onNew: () => { resetForm(); openForm(true); },
    onOpen: d => { resetForm(); fill({...d.data, photo: d.data.photo || ''}); if (d.data.photo) $('photoInput').value = d.data.photo; $('memForm').querySelector('[name=draft_id]').value = d.id; openForm(true); },
}) : null;
$('csv').onclick = () => {
    const custom = (settings.fields || []).filter(f => String(f.key).startsWith('custom_'));
    const head = ['Membership no.', 'Name', 'Phone', 'Address', 'Registered (BS)', 'Registered (AD)', 'Valid until (BS)', 'Status', 'Notes', ...custom.map(f => f.label)];
    const rows = filtered().map(r => [r.membershipNo, r.name, r.phone, r.address, r.joined, r.date, r.endDate, statusLabel(r.status), r.description, ...custom.map(f => (r.extra || {})[f.key] || '')]);
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = 'members-' + today() + '.csv'; a.click();
};
$('previewAll').onclick = () => {
    $('viewContent').innerHTML = '<h2>' + t('सदस्य अभिलेख', 'Member records') + '</h2><table class="lines-table" style="width:100%"><thead><tr><th>' + t('सदस्यता नं.', 'No.') + '</th><th>' + t('नाम', 'Name') + '</th><th>' + t('फोन', 'Phone') + '</th><th>' + t('मान्य मिति', 'Valid until') + '</th><th>' + t('अवस्था', 'Status') + '</th></tr></thead><tbody>'
        + filtered().map(r => '<tr><td>' + esc(r.membershipNo) + '</td><td>' + esc(r.name) + '</td><td>' + esc(r.phone || '') + '</td><td>' + esc(r.endDate || '') + '</td><td>' + esc(statusLabel(r.status)) + '</td></tr>').join('') + '</tbody></table>'
        ;
    $('closeView').textContent = t('बन्द गर्नुहोस्', 'Close'); $('printView').textContent = t('प्रिन्ट', 'Print');
    $('viewDialog').showModal();
};

/* ---------- ID card design ---------- */
if (DATA.can.settings) {
    let working = null;
    const sample = () => DATA.records[0] || {name: t('सदस्यको नाम', 'Member name'), membershipNo: '001', address: t('ठेगाना', 'Address'), phone: '98XXXXXXXX', endDate: '२०८४-०३-३१', joined: '२०८३-०४-०१', extra: {}};
    const preview = () => { $('memberTemplatePreview').innerHTML = cardHTML(sample(), working); };
    const TEXTS = [['organization', 'संस्थाको नाम (ब्याकग्राउन्डमा नभए)', 'Organization (if not on the background)'], ['footer', 'तलको विवरण', 'Footer'], ['signatureLabel', 'हस्ताक्षरको शीर्षक', 'Signature label']];
    const CHOICES = {
        shape: ['फोटोको आकार', 'Photo shape', [['rectangle', 'आयत', 'Rectangle'], ['rounded', 'गोलो कुना', 'Rounded'], ['square', 'वर्ग', 'Square'], ['round', 'गोलो', 'Round'], ['oval', 'अण्डाकार', 'Oval']]],
        nameFontStyle: ['नामको फन्ट', 'Name typeface', [['serif-bold', 'Serif — बाक्लो', 'Serif bold'], ['serif', 'Serif', 'Serif'], ['sans-bold', 'Sans — बाक्लो', 'Sans bold'], ['sans', 'Sans', 'Sans']]],
        fontStyle: ['विवरणको फन्ट', 'Details typeface', [['sans-bold', 'Sans — बाक्लो', 'Sans bold'], ['sans', 'Sans', 'Sans'], ['serif-bold', 'Serif — बाक्लो', 'Serif bold'], ['serif', 'Serif', 'Serif']]],
        signatureLine: ['हस्ताक्षरको धर्को', 'Signature line', [['off', 'छैन', 'Off'], ['on', 'छ', 'On']]],
    };
    const MEMBER_FIELDS = [['membershipNo', 'सदस्यता नम्बर', 'Membership number'], ['address', 'ठेगाना', 'Address'], ['phone', 'फोन', 'Phone'], ['endDate', 'मान्य मिति', 'Valid until'], ['joined', 'दर्ता मिति', 'Registered']];
    const GROUPS = [['photo', 'फोटो', 'Photo', 'photoX', 'photoY', 'photoW', 10, 80, 1], ['name', 'नाम', 'Name', 'nameX', 'nameY', 'nameFont', 1, 28, .5], ['details', 'विवरण', 'Details', 'detailsX', 'detailsY', 'font', 1, 20, .5],
        ['issuer', 'जारी गर्ने', 'Issuer', 'issuerX', 'issuerY', 'issuerFont', 1, 20, .5], ['footer', 'फुटर', 'Footer', 'footerX', 'footerY', 'footerFont', 1, 20, .5], ['signature', 'हस्ताक्षर', 'Signature', 'signatureX', 'signatureY', 'signatureW', 10, 60, 1]];
    function drawSettings() {
        const host = $('settingsFields'); host.replaceChildren();
        for (const [key, ne, en] of TEXTS) { const l = document.createElement('label'), i = document.createElement('input'); l.textContent = t(ne, en); i.value = working[key] || ''; i.maxLength = 120; i.oninput = () => { working[key] = i.value; preview(); }; l.append(i); host.append(l); }
        for (const [key, [ne, en, opts]] of Object.entries(CHOICES)) { const l = document.createElement('label'), s = document.createElement('select'); l.textContent = t(ne, en); opts.forEach(([v, n, e]) => s.add(new Option(t(n, e), v))); s.value = working[key]; s.onchange = () => { working[key] = s.value; preview(); }; l.append(s); host.append(l); }
        const adj = $('adjust'); adj.replaceChildren();
        for (const [id, ne, en, x, y, size, min, max, step] of GROUPS) {
            const row = document.createElement('div'); row.className = 'member-adjust-row';
            const label = document.createElement('span'); label.textContent = t(ne, en); row.append(label);
            for (const [sym, key, delta] of [['←', x, -.5], ['→', x, .5], ['↑', y, -.5], ['↓', y, .5], ['−', size, -step], ['+', size, step]]) {
                const b = document.createElement('button'); b.type = 'button'; b.textContent = sym; b.title = t(ne, en);
                b.onclick = () => {
                    const sizing = key === size, lo = sizing ? min : (['name', 'details', 'issuer', 'footer'].includes(id) ? -100 : 0), hi = sizing ? max : 100;
                    const before = Number(working[key] ?? DEFAULTS[key]) || 0, value = Math.max(lo, Math.min(hi, before + delta));
                    if (id === 'signature' && sizing && before) working.signatureH = Math.max(5, Math.min(50, (Number(working.signatureH) || 20) * value / before));
                    working[key] = Math.round(value * 100) / 100; preview();
                };
                row.append(b);
            }
            adj.append(row);
        }
        $('adjustHint').textContent = t('एरो: सार्ने · − / +: आकार', 'Arrows: move · − / +: size');
        const rows = $('templateRows'); rows.replaceChildren();
        (working.fields || []).forEach((f, i) => {
            const row = document.createElement('div'); row.className = 'member-template-row';
            const key = document.createElement('select');
            MEMBER_FIELDS.forEach(([v, n, e]) => key.add(new Option(t(n, e), v)));
            key.add(new Option(t('संस्थाको आफ्नै विवरण', "Office's own field"), String(f.key).startsWith('custom_') ? f.key : 'custom_new'));
            key.value = f.key;
            key.onchange = () => { f.key = key.value === 'custom_new' || key.value.startsWith('custom_') ? (String(f.key).startsWith('custom_') ? f.key : 'custom_' + Math.random().toString(36).slice(2, 8)) : key.value; preview(); };
            const label = document.createElement('input'); label.value = f.label || ''; label.maxLength = 40; label.placeholder = t('शीर्षक', 'Label'); label.oninput = () => { f.label = label.value; preview(); };
            const show = document.createElement('label'); show.className = 'show'; const c = document.createElement('input'); c.type = 'checkbox'; c.checked = f.showLabel !== false; c.onchange = () => { f.showLabel = c.checked; preview(); }; show.append(c, t('शीर्षक देखाउने', 'Show label'));
            const btn = (txt, on) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = txt; b.onclick = on; return b; };
            row.append(key, label, show,
                btn('↑', () => { if (i) { [working.fields[i - 1], working.fields[i]] = [working.fields[i], working.fields[i - 1]]; drawSettings(); } }),
                btn('↓', () => { if (i < working.fields.length - 1) { [working.fields[i + 1], working.fields[i]] = [working.fields[i], working.fields[i + 1]]; drawSettings(); } }),
                btn('×', () => { working.fields.splice(i, 1); drawSettings(); }));
            rows.append(row);
        });
        preview();
    }
    function paintSettings() {
        $('settingsTitle').textContent = t('परिचयपत्र सेटिङ', 'ID card settings'); $('previewTitle').textContent = t('प्रत्यक्ष नमुना', 'Live preview');
        $('lBackground').textContent = t('ब्याकग्राउन्ड फोटो (कार्डको पूरा डिजाइन)', 'Background picture (the full card design)'); $('lBgRemove').textContent = t('हटाउने', 'Remove');
        $('lSignature').textContent = t('हस्ताक्षर फोटो', 'Signature picture'); $('lSignRemove').textContent = t('हटाउने', 'Remove');
        $('hCardFields').textContent = t('कार्डका शीर्षक र विवरण', 'Card fields'); $('cardFieldsHint').textContent = t('शीर्षक जे लेख्नुहुन्छ, कार्डमा त्यही आउँछ।', 'Labels print exactly as entered.');
        $('addTemplateField').textContent = t('＋ शीर्षक थप्नुहोस्', '＋ Add field'); $('settingsSave').textContent = t('सेभ', 'Save'); $('settingsClose').textContent = t('बन्द', 'Close');
    }
    $('openSettings').onclick = () => { working = JSON.parse(JSON.stringify(settings)); $('bgFile').value = $('signFile').value = ''; $('bgRemove').checked = $('signRemove').checked = false; paintSettings(); drawSettings(); $('settingsDialog').showModal(); };
    $('settingsClose').onclick = () => $('settingsDialog').close();
    $('addTemplateField').onclick = () => { working.fields.push({key: 'custom_' + Math.random().toString(36).slice(2, 8), label: ''}); drawSettings(); };
    const pictured = (input, key, remove) => { input.onchange = () => { const f = input.files[0]; if (f) { working[key] = URL.createObjectURL(f); $(remove).checked = false; } preview(); }; $(remove).onchange = () => { working[key] = $(remove).checked ? '' : settings[key]; preview(); }; };
    pictured($('bgFile'), 'background', 'bgRemove'); pictured($('signFile'), 'signature', 'signRemove');
    $('settingsForm').onsubmit = () => { const s = {...working}; delete s.background; delete s.signature; s.fields = (s.fields || []).filter(f => f.key && (f.label || f.showLabel === false)); $('settingsJson').value = JSON.stringify(s); };
}

function render() { document.documentElement.lang = lang; paintTop(); paintForm(); paintRecords(); paintBs(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

resetForm();
if (DATA.old && DATA.old.name !== undefined) {
    // Back with an error: the form as it was (a new photo must be picked again).
    const r = DATA.old.editing ? find(DATA.old.editing) : null;
    if (r) startEdit(r);
    fill({...(r || {}), ...DATA.old, photo: r ? r.photo : ''});
    openForm(true);
} else if (DATA.openNew) openForm(true);
render();
})();
</script>
@endpush
