@extends('layout.master')
{{--
    कार्यालय अभिलेख (Office Records), as in the Nepal Connect reference: one
    page with three tabs — बैठक / निर्णय पुस्तिका, पत्र दर्ता / चलानी,
    सम्झौता / कागजात. Today's date (BS / AD), three figures, the tabs and the
    tab's hint; "＋ नयाँ दर्ता" (a new record, or an action on a saved one:
    attach the signed copy, approve, complete, cancel, review, close, edit);
    मस्यौदा (the user's own drafts); अभिलेख (the records, with search,
    status and period filters, CSV and a printable list); each record viewed
    as its A4 print, edited, or acted on.
    Data: App\Support\Accounts\OfficeRecordsHub::view().
--}}
@php
    $oldInput = session()->getOldInput();
    $isMinutes = $tab === 'minutes';
    $fields = $isMinutes ? [] : $config['fields'];
    $ph = $config['placeholders'] ?? [];
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncor .rec-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:4px 0 12px}
.ncor .rec-tabs a{display:flex;align-items:center;justify-content:center;text-align:center;min-height:62px;padding:8px 6px;border:1px solid #e3cfd7;border-radius:10px;background:#fff8fb;color:#741128;font-weight:700;font-size:14px;line-height:1.35;text-decoration:none}
.ncor .rec-tabs a.selected{background:#8d0f2f;border-color:#8d0f2f;color:#fff!important;box-shadow:0 3px 10px #64192030}
.ncor .tab-hint{color:#796b73;font-size:14px;line-height:1.85;margin:0 0 16px}
.ncor .rec-notice{background:#eaf6ee;border-left:4px solid #2f8051;border-radius:8px;padding:12px 14px;color:#244a33;margin:0 0 14px}
.ncor details.rec-fold{border:1px solid #eadde3;border-radius:14px;background:#fff;margin:0 0 16px;overflow:hidden}
.ncor details.rec-fold>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:10px;min-height:62px;padding:14px 20px;font-weight:800;font-size:18px}
.ncor details.rec-fold>summary::-webkit-details-marker{display:none}
.ncor details.new-fold>summary{background:linear-gradient(110deg,#730b22,#a10030);color:#fff}
.ncor details.new-fold>summary::before{content:'▶';font-size:14px}
.ncor details.new-fold[open]>summary::before{content:'▼'}
.ncor details.new-fold .inner{padding:18px 14px 16px}
.ncor .archive-fold .cnt{display:inline-flex;align-items:center;justify-content:center;min-width:30px;height:30px;padding:0 8px;border-radius:15px;background:#ecd9e0;color:#641920;font-size:14px}
.ncor .rec-field{margin:0 0 14px}
.ncor .rec-field>label{display:block;font-weight:700;margin:0 0 6px;color:#33262d}
.ncor .rec-field small.help{display:block;font-size:12px;color:#807078;line-height:1.65;margin-top:5px}
.ncor .rec-field input:not([type=checkbox]),.ncor .rec-field select,.ncor .rec-field textarea{width:100%}
.ncor .rdate{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncor .rdate .dp-mode{min-width:46px;border:1px solid #e3cfd7;background:#fff;border-radius:8px;color:#641920}
.ncor .box{border:1px solid #eadde3;border-radius:10px;padding:12px;margin:0 0 12px;background:#fff}
.ncor .att-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.ncor .att-row .rm,.ncor .ag-item .rm{grid-column:1/-1;justify-self:end}
.ncor .ag-item label{font-weight:700;display:block;margin:6px 0 4px}
.ncor .add-btn{border:1px solid #e3cfd7;background:#fff;border-radius:8px;padding:8px 14px;color:#641920;margin:0 0 14px}
.ncor .rm{border:1px solid #e3cfd7;background:#fff;border-radius:8px;padding:8px 12px;color:#641920}
.ncor .act-bar{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px;margin:0 0 6px}
.ncor .act-bar select{width:100%}.ncor .act-bar #record[hidden]{display:none}.ncor .act-bar:has(#record[hidden]){grid-template-columns:1fr}
.ncor .act-head{background:#fbf2f5;border-radius:10px;padding:10px 12px;margin:0 0 12px}
.ncor .act-head p{margin:2px 0 0;color:#796b73;font-size:13px}
.ncor .link-fold{border:1px dashed #dcc3cd;border-radius:10px;padding:10px 12px;margin:4px 0 14px}
.ncor .link-fold summary{cursor:pointer;color:#641920;font-weight:700}
.ncor .link-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.ncor .form-buttons{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:12px}
.ncor .form-buttons button{min-height:48px;border-radius:9px;border:1px solid #e3cfd7;background:#fff8fb;color:#641920;font-weight:700}
.ncor .form-buttons button.primary{background:#7d0d29;border-color:#7d0d29;color:#fff}
.ncor .form-buttons button:disabled{opacity:.5}
.ncor .archive-fold{margin:0 0 12px}
.ncor .mode-nav{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 14px}
.ncor .mode-nav button{min-height:48px;border:1px solid #e3cfd7;border-radius:9px;background:#fff8fb;color:#641920;font-weight:700}
.ncor .mode-nav button.selected{background:#8d0f2f;border-color:#8d0f2f;color:#fff}
.ncor .lh-choice{display:flex;gap:8px;align-items:center;margin:0 0 14px;font-weight:700}
.ncor .lh-choice input{width:18px;min-height:18px}
.ncor .live-paper{border:1px solid #eadde3;border-radius:8px;background:#fff;padding:22px 26px;margin-top:10px;max-height:520px;overflow:auto;font-size:14px;line-height:1.8}
.ncor .live-paper .doc-header-image,.agp .doc-header-image{display:block;width:100%;max-height:45mm;object-fit:contain}
.agp .writer-letterhead{border-bottom:1px solid #555;margin-bottom:16px;padding-bottom:10px}.agp .doc-header{display:flex;align-items:center;gap:14px}.agp .doc-header>div{flex:1;text-align:center}.agp .doc-header img{width:60px;height:60px;object-fit:contain}.agp .doc-header h1{margin:0;color:#741128;font-size:22px}.agp .doc-header p{margin:2px 0;color:#555;font-size:13px}
.agp .doc-agreement-title{text-align:center;font-size:20px;margin:8px 0 12px}.agp .doc-metadata{display:flex;justify-content:space-between;gap:12px;margin:0 0 10px}.agp .doc-parties,.agp .doc-signatures{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:12px 0}.agp .doc-parties p{margin:0}.agp .doc-body{white-space:pre-wrap;text-align:justify}.agp .doc-subject{text-align:center;font-weight:700;font-size:16px;margin:14px 0 6px}.agp .doc-clauses{padding-left:22px}.agp .doc-sign-space{height:48px;border-bottom:1px solid #444;margin-bottom:6px}.agp .doc-footer{border-top:1px solid #aaa;margin-top:18px;padding-top:4px;font-size:11px;text-align:center}
.ncor .archive-fold .cnt{background:#ffffff30;color:#fff;margin-left:auto;margin-right:10px}
.ncor .archive-panel{border:1px solid #eadde3;border-top:3px solid #741128;border-radius:14px;background:#fff;padding:16px 14px}
.ncor .archive-panel .ahead{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #eadde3;padding-bottom:12px;margin-bottom:14px}
.ncor .archive-panel h2{font-size:17px;color:#33262d;margin:0}
.ncor .archive-panel .sbtn{width:40px;height:40px;border:1px solid #e3cfd7;border-radius:8px;background:#fff8fb;color:#641920}
.ncor .afilters{display:grid;gap:10px;margin:0 0 12px}
.ncor .afilters[hidden]{display:none}
.ncor .afilters label{display:grid;gap:4px;font-weight:700;font-size:13px}
.ncor .abuttons{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 12px}
.ncor .abuttons button{min-height:46px;border:1px solid #e3cfd7;border-radius:9px;background:#fff8fb;color:#641920;font-weight:700}
.ncor .acount{background:#f6eaef;border-radius:8px;padding:12px 14px;font-weight:700;margin:0 0 14px}
.ncor .archive-card footer .pill{background:#f6eaef;border-radius:20px;padding:4px 12px;color:#641920;min-width:110px}
.ncor .archive-card footer .pill.done{background:#e4f3e9;color:#24603d}
.ncor .archive-card footer .pill.off{background:#eee;color:#666}
.ncor .archive-card footer .btns{display:flex;gap:6px;flex-wrap:wrap}
.rec-dlg{border:0;border-radius:14px;padding:18px;width:min(94vw,460px)}
.rec-dlg h2{font-size:17px;color:#641920;margin:0 0 12px}
.rec-dlg .list{display:grid;gap:8px}
.rec-dlg .list button{min-height:46px;border:1px solid #e3cfd7;border-radius:9px;background:#fff8fb;color:#641920;font-weight:700;width:100%}
.rec-dlg .list button.danger{color:#a3192b}
.rec-dlg .list button.close{background:#fff}
@media (min-width:768px){.ncor .fields2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px}.ncor .fields2 .wide{grid-column:1/-1}.ncor .afilters{grid-template-columns:2fr 1fr 1fr auto;align-items:end}.ncor .att-row{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (max-width:420px){.ncor .rec-tabs a{font-size:12.5px;min-height:56px}.ncor .form-buttons button{font-size:13px}}
</style>

<div class="ncpos ncbill ncor" id="ncor">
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
            @foreach ($metrics as $i => [$mne, $men, $value, $isMoney])
                <div class="metric"><label data-ne="{{ $mne }}" data-en="{{ $men }}">{{ $mne }}</label><strong>{{ $isMoney ? number_format($value, 2) : $value }}</strong></div>
            @endforeach
        </div>

        @if ($saved)
            <p class="rec-notice" role="status"><span data-ne="सुरक्षित भयो।" data-en="Saved.">सुरक्षित भयो।</span> · {{ $saved['label'] }}</p>
        @endif

        <nav class="rec-tabs" aria-label="कार्यालय अभिलेख / Office Records">
            @foreach ($tabs as $t)
                <a href="{{ $t['url'] }}" @class(['selected' => $t['key'] === $tab]) aria-current="{{ $t['key'] === $tab ? 'page' : 'false' }}" data-ne="{{ $t['ne'] }}" data-en="{{ $t['en'] }}">{{ $t['ne'] }}</a>
            @endforeach
        </nav>
        <p class="tab-hint" data-ne="{{ $config['hint'][0] }}" data-en="{{ $config['hint'][1] }}">{{ $config['hint'][0] }}</p>

        {{-- ＋ नयाँ दर्ता: a new record, or an action on a saved one --}}
        @if ($can['create'] || $can['edit'])
        <details class="rec-fold new-fold" id="newFold">
            <summary id="newTitle"></summary>
            <div class="inner">
                <form id="recForm" method="POST" action="{{ $urls['store'] }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_method" id="formMethod" value="POST">
                    <input type="hidden" name="draft_id" id="draftId" value="">
                    <input type="hidden" name="draft_module" value="{{ $tab }}">
                    <input type="hidden" name="editing" id="editing" value="">
                    @if ($isMinutes)<input type="hidden" name="full" value="1">@endif

                    @if ($tab === 'agreements')
                        {{-- सम्झौता तयार गर्ने / भइसकेको सम्झौता अपलोड, as in the reference --}}
                        <div class="mode-nav" id="modeNav" data-no-dirty><button type="button" data-mode="compose" data-ne="सम्झौता तयार गर्ने" data-en="Prepare agreement"></button><button type="button" data-mode="upload" data-ne="भइसकेको सम्झौता अपलोड" data-en="Upload existing agreement"></button></div>
                        <input type="hidden" name="document_mode" id="f_document_mode" value="upload">
                    @endif
                    <div class="act-head" id="actHead" hidden><strong id="actHeadTitle"></strong><p id="actHeadSub"></p></div>
                    <div class="act-bar" data-no-dirty>
                        <select id="action" name="rec_action" aria-label="Action" data-no-search></select>
                        <select id="record" name="rec_record" aria-label="Record" data-no-search></select>
                    </div>
                    <p class="field-hint" id="actionHint" style="margin:0 0 14px"></p>

                    {{-- The record itself: new, or edited --}}
                    <section id="secMain">
                        @if ($isMinutes)
                            <div class="rec-field"><label for="f_title" data-ne="बैठकको नाम *" data-en="Meeting name *"></label>
                                <input id="f_title" name="title" maxlength="255" required data-ph-ne="बैठकको छोटो नाम लेख्नुहोस्। जस्तै: मासिक समिति बैठक।" data-ph-en="Short meeting name. E.g. Monthly committee meeting."></div>
                            <div class="rec-field"><label data-ne="मिति *" data-en="Date *"></label>
                                <div class="rdate" data-date="date"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="BS date"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value"></div>
                                <small class="help" data-ne="यो दर्ता वा कारबाही भएको मिति राख्नुहोस्। AD/BS बाट पात्रो बदल्न सकिन्छ।" data-en="The date of this record or action. Switch calendars with AD/BS."></small></div>
                            <div class="rec-field"><label for="f_opening" data-ne="बैठकको प्रारम्भिक विवरण *" data-en="Opening statement *"></label>
                                <textarea id="f_opening" name="opening" rows="3" required data-ph-ne="आज मिति … का दिन … को अध्यक्षतामा … स्थानमा तपसिलका व्यक्तिहरूको उपस्थितिमा बैठक बसी निम्न प्रस्तावहरूमाथि छलफल गरी निर्णय गरियो।" data-ph-en="Today, on …, chaired by …, at …, the meeting held in the presence of the people below discussed and decided the following proposals."></textarea></div>
                            <div class="rec-field"><label data-ne="तपसिल — उपस्थिति" data-en="Attendance"></label>
                                <div id="attendees"></div>
                                <button type="button" class="add-btn" id="addAttendee" data-ne="＋ उपस्थित व्यक्ति" data-en="＋ Attendee"></button></div>
                            <div id="agenda"></div>
                            <button type="button" class="add-btn" id="addItem" data-ne="＋ अर्को प्रस्ताव / निर्णय" data-en="＋ Another proposal / decision"></button>
                        @else
                            <div class="fields2">
                            @foreach ($fields as $field => [$ne, $en, $type, $required])
                                <div class="rec-field {{ $type === 'textarea' ? 'wide' : '' }}">
                                    <label for="f_{{ $field }}" data-ne="{{ $ne }}{{ $required ? ' *' : '' }}" data-en="{{ $en }}{{ $required ? ' *' : '' }}"></label>
                                    @switch($type)
                                        @case('kind')
                                            <select id="f_{{ $field }}" name="{{ $field }}" data-no-search @required($required)>
                                                <option value="" data-ne="— छान्नुहोस् —" data-en="— Select —"></option>
                                                @foreach ($config['kinds'] as $code => [$kn, $ke])<option value="{{ $code }}" data-ne="{{ $kn }}" data-en="{{ $ke }}">{{ $kn }}</option>@endforeach
                                            </select>
                                            @break
                                        @case('date')
                                            <div class="rdate" data-date="{{ $field }}"><input type="date" class="dp-ad" id="f_{{ $field }}"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="{{ $field }}" class="dp-value"></div>
                                            @break
                                        @case('party')
                                            <input id="f_{{ $field }}" name="{{ $field }}" list="partyList" maxlength="255" autocomplete="off" data-ph-ne="— छान्नुहोस् वा लेख्नुहोस् —" data-ph-en="— Pick or type —">
                                            <datalist id="partyList">@foreach ($options['parties'] as $p)<option value="{{ $p }}">@endforeach</datalist>
                                            @break
                                        @case('program')
                                            <select id="f_{{ $field }}" name="{{ $field }}" data-no-search>
                                                <option value="" data-ne="— छान्नुहोस् —" data-en="— Select —"></option>
                                                @foreach ($options['programs'] as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                                            </select>
                                            @break
                                        @case('textarea')
                                            <textarea id="f_{{ $field }}" name="{{ $field }}" rows="3" @required($required)></textarea>
                                            @break
                                        @case('money')
                                            <input id="f_{{ $field }}" name="{{ $field }}" type="number" step="0.01" min="0">
                                            @break
                                        @default
                                            <input id="f_{{ $field }}" name="{{ $field }}" maxlength="255" @required($required)>
                                    @endswitch
                                    @if (isset($ph[$field]) && $type === 'kind')<small class="help" data-ne="{{ $ph[$field][0] }}" data-en="{{ $ph[$field][1] }}"></small>@endif
                                    @if ($type === 'date' && $field === 'date')<small class="help" data-ne="यो दर्ता वा कारबाही भएको मिति राख्नुहोस्। AD/BS बाट पात्रो बदल्न सकिन्छ।" data-en="The date of this record or action. Switch calendars with AD/BS."></small>@endif
                                </div>
                            @endforeach
                            </div>
                            @if ($tab === 'agreements')
                                <div id="composeBox" hidden>
                                    <div class="lh-choice"><input type="hidden" name="show_letterhead" value="0"><input type="checkbox" id="f_show_letterhead" name="show_letterhead" value="1" checked><label for="f_show_letterhead" data-ne="लेटरहेडसहित प्रिन्ट गर्ने — बन्द गर्दा लेटरहेडबिना" data-en="Print with letterhead — uncheck for plain paper"></label></div>
                                    <div class="fields2">
                                    @foreach (\App\Models\OfficeRecord::AGREEMENT_COMPOSE as $key => [$cne, $cen, $area, $creq])
                                        <div class="rec-field {{ $key === 'terms' || $key === 'payment_terms' ? 'wide' : '' }}"><label for="f_{{ $key }}" data-ne="{{ $cne }}{{ $creq ? ' *' : '' }}" data-en="{{ $cen }}{{ $creq ? ' *' : '' }}"></label>
                                            @if ($area)<textarea id="f_{{ $key }}" name="{{ $key }}" rows="{{ $key === 'terms' ? 5 : 2 }}" data-compose @required($creq)></textarea>@else<input id="f_{{ $key }}" name="{{ $key }}" maxlength="255" data-compose @required($creq)>@endif
                                        </div>
                                    @endforeach
                                    </div>
                                </div>
                                <details class="link-fold" id="liveFold" hidden><summary data-ne="प्रत्यक्ष प्रिभ्यु" data-en="Live preview"></summary><div id="liveView" class="live-paper agp"></div></details>
                            @endif
                            <div class="rec-field" id="reasonMainBox" hidden><label for="f_reason_main" data-ne="सच्याउनुपरेको कारण{{ ($config['actions']['update'][3] ?? false) ? ' *' : '' }}" data-en="Reason for the change{{ ($config['actions']['update'][3] ?? false) ? ' *' : '' }}"></label>
                                <textarea id="f_reason_main" name="reason" rows="2" @required($config['actions']['update'][3] ?? false) data-ph-ne="किन सच्याउन वा कारबाही गर्नुपरेको हो, स्पष्ट कारण लेख्नुहोस्।" data-ph-en="State clearly why this is being changed."></textarea></div>
                        @endif
                        <div class="rec-field" id="mainFiles">
                            <label for="files" data-ne="{{ $isMinutes ? 'हस्ताक्षरयुक्त फोटो / PDF' : 'प्रमाण / कागजात' }}{{ ! empty($config['files_required']) ? ' *' : '' }} — ५ वटासम्म, प्रति फाइल २ MB" data-en="{{ $isMinutes ? 'Signed image / PDF' : 'Evidence / documents' }}{{ ! empty($config['files_required']) ? ' *' : '' }} — up to 5, 2 MB each"></label>
                            <input type="file" id="files" name="files[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf">
                            <div id="keptFiles" class="field-hint"></div>
                        </div>
                        @unless ($isMinutes)
                            <details class="link-fold" id="linkFold">
                                <summary data-ne="आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्।" data-en="Link a decision or agreement if needed."></summary>
                                @if (count($options['minutes']))
                                <div class="rec-field" style="margin-top:10px"><label for="f_minute_id" data-ne="बैठक / निर्णय खोज्नुहोस्" data-en="Find a meeting / decision"></label>
                                    <div class="link-row"><select id="f_minute_id" name="minute_id"><option value="" data-ne="— नजोड्ने / खाली छोड्ने —" data-en="— Do not link / leave empty —"></option>@foreach ($options['minutes'] as $o)<option value="{{ $o['id'] }}" data-print="{{ $o['print'] }}">{{ $o['label'] }}</option>@endforeach</select>
                                    <button type="button" class="rm" data-link-view="f_minute_id" data-ne="हेर्नुहोस्" data-en="View"></button></div></div>
                                @endif
                                @if (count($options['agreements']))
                                <div class="rec-field"><label for="f_agreement_id" data-ne="सम्झौता खोज्नुहोस्" data-en="Find an agreement"></label>
                                    <div class="link-row"><select id="f_agreement_id" name="agreement_id"><option value="" data-ne="— नजोड्ने / खाली छोड्ने —" data-en="— Do not link / leave empty —"></option>@foreach ($options['agreements'] as $o)<option value="{{ $o['id'] }}" data-print="{{ $o['print'] }}">{{ $o['label'] }}</option>@endforeach</select>
                                    <button type="button" class="rm" data-link-view="f_agreement_id" data-ne="हेर्नुहोस्" data-en="View"></button></div></div>
                                @endif
                                <div class="rec-field"><label for="f_ref_note" data-ne="यस सन्दर्भको विवरण — भएमा" data-en="Note on this reference — if any"></label>
                                    <textarea id="f_ref_note" name="ref_note" rows="2" data-ph-ne="जस्तै: सम्झौता नं. १२ को बुँदा ३ अनुसार सामग्री खरिद गरिएको।" data-ph-en="E.g. Materials bought under clause 3 of agreement no. 12."></textarea></div>
                                <p class="field-hint" data-ne="निर्णय वा सम्झौता नछानी विवरण मात्रै लेख्न वा सबै खाली छोड्न पनि मिल्छ।" data-en="You may write only the note, or leave all of this empty."></p>
                            </details>
                        @endunless
                    </section>

                    {{-- An action on a saved record: its date, the reason, evidence --}}
                    <section id="secAction" hidden>
                        <div class="rec-field"><label data-ne="मिति *" data-en="Date *"></label>
                            <div class="rdate" data-date="act_date"><input type="date" class="dp-ad" aria-label="Date"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७"><button type="button" class="dp-mode">AD</button><input type="hidden" name="date" class="dp-value"></div>
                            <small class="help" data-ne="यो दर्ता वा कारबाही भएको मिति राख्नुहोस्। AD/BS बाट पात्रो बदल्न सकिन्छ।" data-en="The date of this record or action. Switch calendars with AD/BS."></small></div>
                        <div class="rec-field" id="reasonBox"><label for="f_reason" id="reasonLabel"></label>
                            <textarea id="f_reason" name="reason" rows="3" data-ph-ne="किन सच्याउन वा कारबाही गर्नुपरेको हो, स्पष्ट कारण लेख्नुहोस्।" data-ph-en="State clearly why this action is taken."></textarea></div>
                        <div class="rec-field" id="actFiles"><label for="actFilesInput" id="actFilesLabel"></label>
                            <input type="file" id="actFilesInput" name="files[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf"></div>
                        @if ($isMinutes)<input type="hidden" name="signed" value="1">@endif
                    </section>

                    <div class="form-errors" id="formErrors" role="alert">@if ($errors->any())@foreach ($errors->all() as $error)<div>• {{ $error }}</div>@endforeach @endif</div>
                    <div class="form-buttons">
                        <button type="submit" class="primary" id="save" data-ne="सुरक्षित गर्नुहोस्" data-en="Save"></button>
                        <button type="submit" id="saveDraft" formaction="{{ $urls['draft'] }}" formnovalidate data-ne="मस्यौदामा राख्नुहोस्" data-en="Keep as draft"></button>
                        <button type="button" id="formPrint" data-ne="प्रिन्ट" data-en="Print"></button>
                        @if ($tab === 'agreements')<button type="button" id="composePreview" hidden data-ne="प्रिभ्यु हेर्नुहोस्" data-en="Preview"></button>@endif
                    </div>
                </form>
            </div>
        </details>

        @if ($tab === 'agreements')@include('accounts.partials.letterhead-settings')@endif

        {{-- मस्यौदा: the user's own unfinished forms (shared partial; NCDrafts below) --}}
        @include('accounts.partials.drafts', ['module' => $tab, 'drafts' => $drafts])
        @endif

        {{-- स्वीकृति अनुरोध: this tab's approval requests, as in the reference --}}
        @include('accounts.partials.approval-requests', ['module' => $tab])

        {{-- अभिलेख: the records --}}
        <button type="button" class="nc-archive-toggle archive-fold" id="archiveToggle" aria-expanded="false"><span class="nc-fold-label" data-ne="अभिलेख" data-en="Records">अभिलेख</span><span class="cnt">{{ count($records) }}</span><span class="nc-fold-arrow" aria-hidden="true">👇</span></button>
        <section class="archive-panel" id="archive" hidden>
            <div class="ahead"><h2 data-ne="{{ $isMinutes ? 'बैठक / निर्णय' : $config['ne'] }} अभिलेख" data-en="{{ $isMinutes ? 'Meeting / decision' : $config['en'] }} records"></h2>
                <button type="button" class="sbtn" id="filtersToggle" aria-expanded="false" aria-label="Search"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/></svg></button></div>
            <div class="afilters" id="filters" hidden>
                <label><span data-ne="{{ $search[0] }}" data-en="{{ $search[1] }}"></span><input type="search" id="fq" autocomplete="off" data-ph-ne="{{ $search[0] }}" data-ph-en="{{ $search[1] }}"></label>
                <label><span data-ne="अवस्था" data-en="Status"></span><select id="fState" data-no-search></select></label>
                @include('accounts.partials.archive-period', ['id' => 'f'])
                <button type="button" class="rm" id="fClear" data-ne="फिल्टर हटाउनुहोस्" data-en="Clear filters"></button>
            </div>
            <div class="abuttons"><button type="button" id="csv" data-ne="CSV निकाल्नुहोस्" data-en="Export CSV"></button><button type="button" id="listPreview" data-ne="प्रिभ्यु" data-en="Preview"></button></div>
            <div class="acount"><span data-ne="अभिलेख:" data-en="Records:"></span> <strong id="count"></strong></div>
            <div id="results"></div>
        </section>
    </div>
</div>

<dialog id="actDialog" class="rec-dlg"><h2 id="actDialogTitle"></h2><div class="list" id="actDialogList"></div></dialog>
@include('accounts.partials.print-preview')
@if ($can['delete'])
<form id="deleteForm" method="POST" hidden>@csrf<input type="hidden" name="_method" value="DELETE"></form>
@endif
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const DATA = {
    tab: @json($tab),
    config: @json($config),
    records: @json($records),
    drafts: @json($drafts),
    can: @json($can),
    urls: @json($urls),
    saved: @json($saved),
    old: @json($oldInput ?: null),
    openNew: @json(request()->boolean('new')),
    hasErrors: @json($errors->any()),
    lang: @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'),
    localeUrl: @json(url('locale')),
    letterhead: @json($letterhead ?? null),
};
const C = DATA.config, MIN = DATA.tab === 'minutes', $ = id => document.getElementById(id), NCSearch = window.NCSearch;
let lang = DATA.lang, current = 'new', editing = null, attendees = [], agenda = [], mode = 'upload';
const AG = DATA.tab === 'agreements';
const t = (n, e) => lang === 'en' ? e : n,
    esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c])),
    today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit'}).format(new Date()),
    addDays = (d, n) => { const x = new Date(d + 'T00:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
document.body.classList.add('ncpos-page');
if (window.matchMedia('(min-width: 992px)').matches) $('sidebar')?.classList.add('collapsed');
const statusLabel = s => C.statuses[s] ? t(C.statuses[s][0], C.statuses[s][1]) : s;
const actionLabel = a => C.actions[a] ? t(C.actions[a][0], C.actions[a][1]) : a;
const find = id => DATA.records.find(r => String(r.id) === String(id));

/* ---------- Dates: AD or BS, always posted as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const dates = {};
document.querySelectorAll('[data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const api = {
        set(v) { value.value = v || ''; ad.value = v || ''; bs.value = v ? bsOf(v) : ''; },
        get() { return value.value; },
        mode(x) { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; },
        input: value,
    };
    ad.oninput = ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; } };
    bs.onchange = bs.onblur = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { bs.NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: 'nepali', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => api.mode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    api.mode('AD');
    dates[box.dataset.date] = api;
});

/* ---------- Top: title, today, words in the chosen language ---------- */
let showBS = true;
function paintWords() {
    document.querySelectorAll('#ncor [data-ne], dialog [data-ne]').forEach(el => { el.textContent = t(el.dataset.ne, el.dataset.en); });
    document.querySelectorAll('#ncor [data-ph-ne]').forEach(el => el.placeholder = t(el.dataset.phNe, el.dataset.phEn));
}
function paintTop() {
    const en = lang === 'en', bd = showBS ? bsOf(today()) : '', parts = new Intl.DateTimeFormat(en ? 'en-US' : 'ne-NP', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: '2-digit', day: '2-digit', weekday: 'long'}).formatToParts(new Date()), get = k => parts.find(x => x.type === k)?.value || '';
    $('pageTitle').textContent = t('कार्यालय अभिलेख', 'Office Records');
    $('pageHint').textContent = t('निर्णय, पत्र र सम्झौता।', 'Decisions, letters and agreements.');
    $('todayChip').textContent = (en ? 'Today · ' : 'आज · ') + (bd || today()) + ' · ' + get('weekday');
    $('todayCalendar').textContent = bd ? 'BS' : 'AD';
    $('language').value = lang;
}
$('todayCalendar').onclick = () => { showBS = !showBS; paintTop(); paintRecords(); };

/* ---------- The form: which action, on which record ---------- */
const form = $('recForm');
function section(el, on) { if (!el) return; el.hidden = !on; el.querySelectorAll('input,select,textarea').forEach(i => { if (!i.closest('[data-keep]')) i.disabled = !on; }); }
function eligible(action) { return DATA.records.filter(r => r.actions.includes(action)); }
function paintActionBar() {
    if (!form) return;
    const sel = $('action'), rec = $('record');
    sel.innerHTML = '<option value="new">' + esc(t('नयाँ दर्ता', 'New record')) + '</option>'
        + (DATA.can.edit ? Object.keys(C.actions).map(a => '<option value="' + a + '">' + esc(actionLabel(a)) + '</option>').join('') : '');
    sel.value = current;
    const list = current === 'new' ? [] : eligible(current);
    rec.innerHTML = '<option value="">' + esc(t('— अभिलेख छान्नुहोस् —', '— Select a record —')) + '</option>'
        + list.map(r => '<option value="' + r.id + '">' + esc((r.number ? r.number + ' · ' : '') + r.title) + '</option>').join('');
    rec.value = editing ? editing.id : '';
    rec.hidden = current === 'new';
    $('actionHint').textContent = current === 'new' ? '' : (list.length ? t('स्वीकृति चाहिने कारबाही अनुरोधका रूपमा सुरक्षित हुन्छ। अनुमति भएको खाताले छुट्टै समीक्षा गर्छ।', 'Actions that need approval are saved as requests and reviewed separately.') : t('यो कारबाहीका लागि मिल्ने अभिलेख छैन।', 'No record is open for this action.'));
}
function setAction(action, record, refill = true) {
    current = action; editing = record || null;
    const isNew = action === 'new', isUpdate = action === 'update';
    $('newTitle').textContent = isNew ? t('＋ नयाँ दर्ता', '＋ New record') : actionLabel(action);
    $('actHead').hidden = isNew;
    $('actHeadTitle').textContent = isNew ? '' : actionLabel(action);
    $('actHeadSub').textContent = editing ? (editing.number ? editing.number + ' · ' : '') + editing.title : '';
    section($('secMain'), isNew || isUpdate);
    section($('secAction'), !isNew && !isUpdate);
    // Minutes are edited without files; their signed copy comes by its own action.
    section($('mainFiles'), isNew || (isUpdate && !MIN));
    section($('reasonMainBox'), isUpdate && !MIN);
    if (!isNew && !isUpdate) {
        const needsReason = !!C.actions[action][3], approve = action === 'approve';
        section($('reasonBox'), !approve && !(MIN && action === 'attach'));
        $('f_reason').required = needsReason;
        $('reasonLabel').textContent = t('कारण / निर्णय', 'Reason / decision') + (needsReason ? ' *' : '');
        section($('actFiles'), !approve);
        $('actFilesInput').required = MIN && action === 'attach';
        $('actFilesLabel').textContent = (MIN ? t('हस्ताक्षरयुक्त फोटो / PDF', 'Signed image / PDF') + (action === 'attach' ? ' *' : '') : t('प्रमाण / कागजात', 'Evidence / documents')) + ' — ' + t('५ वटासम्म, प्रति फाइल २ MB', 'up to 5, 2 MB each');
        if (refill) dates.act_date.set(today());
    }
    // Where the form goes.
    let url = DATA.urls.store, method = 'POST';
    if (editing && isUpdate) { url = editing.urls.update; method = 'PUT'; }
    else if (editing && !isNew) url = editing.urls[action];
    form.setAttribute('action', url); $('formMethod').value = method;
    $('editing').value = editing && isUpdate ? editing.id : '';
    $('save').disabled = !isNew && !editing;
    $('saveDraft').hidden = !(isNew || isUpdate);
    $('keptFiles').innerHTML = editing && isUpdate && !MIN && editing.files.length ? editing.files.map(f => '<label style="display:inline-flex;gap:6px;margin-right:12px;font-weight:400"><input type="checkbox" name="remove_files[]" value="' + esc(f.path) + '" style="width:auto;min-height:0"> ' + t('हटाउने: ', 'Remove: ') + esc(f.name) + '</label>').join('') : '';
    if ($('files')) $('files').required = isNew && !!C.files_required && !(AG && mode === 'compose');
    if (isUpdate && editing && refill) fill(editing.fill);
    if (AG) { $('modeNav').hidden = !isNew; if (!isNew && !isUpdate) { $('composeBox').hidden = true; $('liveFold').hidden = true; $('composePreview').hidden = true; } else setMode(mode); }
    paintActionBar();
}
function blank() {
    if (MIN) return {title: '', date: today(), opening: '', attendees: [{}], agenda: [{}]};
    const r = {date: today()};
    return r;
}
function fill(r) {
    if (MIN) {
        $('f_title').value = r.title || ''; dates.date.set(r.date || today()); $('f_opening').value = r.opening || '';
        attendees = (r.attendees && r.attendees.length ? r.attendees : [{}]).map(a => ({name: a.name || '', post: a.post || '', address: a.address || '', contact: a.contact || ''}));
        agenda = (r.agenda && r.agenda.length ? r.agenda : [{}]).map(a => ({proposal: a.proposal || '', decision: a.decision || ''}));
        drawRows(); return;
    }
    for (const f of Object.keys(C.fields)) {
        const type = C.fields[f][2], el = $('f_' + f);
        if (type === 'date') dates[f].set(r[f] || '');
        else if (el) { el.value = r[f] ?? ''; if (window.jQuery && el.tagName === 'SELECT') jQuery(el).trigger('change.select2'); }
    }
    for (const f of ['minute_id', 'agreement_id', 'ref_note']) if ($('f_' + f)) { $('f_' + f).value = r[f] ?? ''; if (window.jQuery) jQuery($('f_' + f)).trigger('change.select2'); }
    if ($('f_reason_main')) $('f_reason_main').value = r.reason || '';
    if (AG) {
        document.querySelectorAll('[data-compose]').forEach(el => el.value = r[el.name] ?? '');
        $('f_show_letterhead').checked = r.show_letterhead === undefined ? true : !!r.show_letterhead && r.show_letterhead !== '0';
        setMode(r.document_mode === 'compose' ? 'compose' : 'upload');
    }
    if ($('linkFold') && (r.minute_id || r.agreement_id || r.ref_note)) $('linkFold').open = true;
}
function drawRows() {
    if (!MIN) return;
    $('attendees').innerHTML = attendees.map((a, i) => '<div class="box att-row">'
        + '<input name="attendees[' + i + '][name]" data-a="' + i + '" data-k="name" value="' + esc(a.name) + '" placeholder="' + esc(t('पूरा नाम *', 'Full name *')) + '" maxlength="255">'
        + '<input name="attendees[' + i + '][post]" data-a="' + i + '" data-k="post" value="' + esc(a.post) + '" placeholder="' + esc(t('पद / भूमिका', 'Post / role')) + '" maxlength="255">'
        + '<input name="attendees[' + i + '][address]" data-a="' + i + '" data-k="address" value="' + esc(a.address) + '" placeholder="' + esc(t('ठेगाना', 'Address')) + '" maxlength="255">'
        + '<input type="tel" name="attendees[' + i + '][contact]" data-a="' + i + '" data-k="contact" value="' + esc(a.contact) + '" placeholder="' + esc(t('सम्पर्क नम्बर', 'Contact number')) + '" maxlength="50">'
        + '<button type="button" class="rm" data-rma="' + i + '">' + t('हटाउनुहोस्', 'Remove') + '</button></div>').join('');
    $('agenda').innerHTML = agenda.map((a, i) => '<div class="box ag-item">'
        + '<label>' + t('प्रस्ताव', 'Proposal') + (agenda.length > 1 ? ' ' + (i + 1) : '') + ' *</label><textarea name="agenda[' + i + '][proposal]" data-g="' + i + '" data-k="proposal" rows="2" placeholder="' + esc(t('बैठकमा राखिएको प्रस्ताव लेख्नुहोस्।', 'Write the proposal put to the meeting.')) + '">' + esc(a.proposal) + '</textarea>'
        + '<label>' + t('निर्णय', 'Decision') + ' *</label><textarea name="agenda[' + i + '][decision]" data-g="' + i + '" data-k="decision" rows="2" placeholder="' + esc(t('यस प्रस्तावमा भएको निर्णय लेख्नुहोस्। आवश्यक छलफलको सार पनि यहीँ लेख्न सकिन्छ।', 'Write the decision on this proposal, with a summary of the discussion if needed.')) + '">' + esc(a.decision) + '</textarea>'
        + '<button type="button" class="rm" data-rmg="' + i + '" style="margin-top:8px">' + t('यो प्रस्ताव हटाउनुहोस्', 'Remove this proposal') + '</button></div>').join('');
}
function openForm(open) { if ($('newFold')) $('newFold').open = open; }
function startNew() { $('draftId').value = ''; setAction('new'); fill(blank()); if (form) form.querySelectorAll('input[type=file]').forEach(i => i.value = ''); }
function startAction(action, r) { $('draftId').value = ''; setAction(action, r); openForm(true); $('newFold').scrollIntoView({behavior: 'smooth', block: 'start'}); }

if (form) {
    $('action').onchange = () => { const a = $('action').value; if (a === 'new') startNew(); else setAction(a, null); };
    $('record').onchange = () => { const r = find($('record').value); setAction(current, r || null); };
    if (MIN) {
        $('attendees').oninput = e => { const i = e.target.dataset.a; if (i !== undefined) attendees[i][e.target.dataset.k] = e.target.value; };
        $('agenda').oninput = e => { const i = e.target.dataset.g; if (i !== undefined) agenda[i][e.target.dataset.k] = e.target.value; };
        $('attendees').onclick = e => { const b = e.target.closest('[data-rma]'); if (b) { attendees.splice(+b.dataset.rma, 1); if (!attendees.length) attendees.push({name: '', post: '', address: '', contact: ''}); drawRows(); } };
        $('agenda').onclick = e => { const b = e.target.closest('[data-rmg]'); if (b) { agenda.splice(+b.dataset.rmg, 1); if (!agenda.length) agenda.push({proposal: '', decision: ''}); drawRows(); } };
        $('addAttendee').onclick = () => { attendees.push({name: '', post: '', address: '', contact: ''}); drawRows(); };
        $('addItem').onclick = () => { agenda.push({proposal: '', decision: ''}); drawRows(); };
    }
    document.querySelectorAll('[data-link-view]').forEach(b => b.onclick = () => { const o = $(b.dataset.linkView).selectedOptions[0]; if (o && o.dataset.print) preview(o.dataset.print); });
    $('saveDraft').onclick = () => { $('formMethod').value = 'POST'; };
    $('save').onclick = () => { if (!editing || current === 'new') $('formMethod').value = 'POST'; if (editing && current === 'update') $('formMethod').value = 'PUT'; };
    form.onsubmit = e => {
        if (e.submitter && e.submitter.id === 'saveDraft') return;
        const errors = [];
        if (current !== 'new' && !editing) errors.push(t('सम्बन्धित अभिलेख छान्नुहोस्।', 'Select the record.'));
        if (MIN && (current === 'new' || current === 'update')) {
            if (attendees.some(a => !a.name.trim() && (a.post || a.address || a.contact).trim())) errors.push(t('उपस्थित व्यक्तिको पूरा नाम लेख्नुहोस्।', 'Write the full name of each attendee.'));
            if (!agenda.some(a => a.proposal.trim() && a.decision.trim())) errors.push(t('कम्तीमा एउटा प्रस्ताव र निर्णय लेख्नुहोस्।', 'Write at least one proposal and its decision.'));
        }
        if ((current === 'new' || current === 'update') && !(dates.date && dates.date.get())) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
        if (current !== 'new' && current !== 'update' && !dates.act_date.get()) errors.push(t('मिति राख्नुहोस्।', 'Enter the date.'));
        if (current === 'approve' && !confirm(t('बैठक निर्णय स्वीकृत गर्ने? त्यसपछि सच्याउन मिल्दैन।', 'Approve these minutes? They cannot be changed afterwards.'))) { e.preventDefault(); return; }
        if (errors.length) { e.preventDefault(); $('formErrors').innerHTML = errors.map(x => '<div>• ' + esc(x) + '</div>').join(''); $('formErrors').scrollIntoView({block: 'center'}); }
    };
    $('formPrint').onclick = () => {
        const url = DATA.saved ? DATA.saved.print : (editing ? editing.print : null);
        if (url) preview(url); else alert(t('पहिले सुरक्षित गर्नुहोस्, अनि प्रिन्ट गर्नुहोस्।', 'Save first, then print.'));
    };
}

/* ---------- सम्झौता तयार गर्ने: the agreement written here, its live preview ---------- */
function setMode(m) {
    if (!AG) return;
    mode = m; $('f_document_mode').value = m;
    const compose = m === 'compose', open = current === 'new' || current === 'update';
    $('modeNav').querySelectorAll('[data-mode]').forEach(b => b.classList.toggle('selected', b.dataset.mode === m));
    section($('composeBox'), compose && open);
    // Written here: the parties stand for "person / organization"; the period and purpose are needed.
    const partyBox = $('f_party') && $('f_party').closest('.rec-field');
    if (partyBox) section(partyBox, !compose && open);
    ['start_date', 'end_date'].forEach(f => { const box = document.querySelector('[data-date="' + f + '"]'); if (box) box.querySelector('.dp-ad').required = compose; });
    if ($('f_body')) $('f_body').required = compose;
    if ($('files')) $('files').required = current === 'new' && !!C.files_required && !compose;
    $('liveFold').hidden = $('composePreview').hidden = !(compose && open);
    paintLive();
}
const dayText = v => v ? (lang === 'en' ? v : (bsOf(v) || v)) : '................';
function agreementHTML(r) {
    const cfg = DATA.letterhead || {}, present = v => String(v ?? '').trim() !== '';
    const party = p => '<div><strong>' + t(p === 'first' ? 'प्रथम पक्ष' : 'द्वितीय पक्ष', p === 'first' ? 'First party' : 'Second party') + '</strong><p>' + esc(r[p + '_party_name'] || '................') + '</p>'
        + (present(r[p + '_party_address']) ? '<p>' + esc(r[p + '_party_address']) + '</p>' : '')
        + (present(r[p + '_party_representative']) ? '<p>' + esc(r[p + '_party_representative']) + (present(r[p + '_party_position']) ? ' · ' + esc(r[p + '_party_position']) : '') + '</p>' : '') + '</div>';
    let head = '';
    if (r.show_letterhead) {
        head = cfg.headerImage ? '<img class="doc-header-image" src="' + esc(cfg.headerImage) + '" alt="">'
            : present(cfg.organization) ? '<header class="doc-header">' + (cfg.logo ? '<img src="' + esc(cfg.logo) + '" alt="">' : '') + '<div><h1>' + esc(cfg.organization) + '</h1>' + [cfg.address, [cfg.phone, cfg.email].filter(present).join(' · ')].filter(present).map(v => '<p>' + esc(v) + '</p>').join('') + '</div>' + (cfg.logo ? '<span style="width:60px"></span>' : '') + '</header>'
            : '<p style="text-align:center;color:#999">' + t('संस्थाको लेटरहेड', 'Institution letterhead') + '</p>';
        head = '<div class="writer-letterhead">' + head + '</div>';
    }
    const terms = String(r.terms || '').split(/\r?\n/).map(x => x.trim()).filter(Boolean);
    return head + '<h1 class="doc-agreement-title">' + esc(r.title || t('सम्झौतापत्र', 'Agreement')) + '</h1>'
        + '<div class="doc-metadata"><div>' + (present(r.reference) ? t('सम्झौता नं.: ', 'Agreement No.: ') + esc(r.reference) : '') + '</div><div>' + t('मिति: ', 'Date: ') + esc(dayText(r.date)) + '</div></div>'
        + '<div class="doc-parties">' + party('first') + party('second') + '</div><div class="doc-body">' + esc(r.body || '................') + '</div>'
        + '<p><strong>' + t('सम्झौताको अवधि: ', 'Agreement period: ') + '</strong>' + esc(dayText(r.start_date)) + ' — ' + esc(dayText(r.end_date)) + '</p>'
        + '<h2 class="doc-subject">' + t('सर्तहरू', 'Terms') + '</h2><ol class="doc-clauses">' + terms.map(x => '<li>' + esc(x) + '</li>').join('') + '</ol>'
        + (Number(r.amount) > 0 ? '<p><strong>' + t('सम्झौता रकम: ', 'Agreement amount: ') + '</strong>' + t('रु. ', 'Rs. ') + Number(r.amount).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</p>' : '')
        + (present(r.payment_terms) ? '<p><strong>' + t('भुक्तानीका सर्त:', 'Payment terms:') + '</strong><br><span style="white-space:pre-wrap">' + esc(r.payment_terms) + '</span></p>' : '')
        + '<div class="doc-signatures"><div><div class="doc-sign-space"></div>' + party('first') + '</div><div><div class="doc-sign-space"></div>' + party('second') + '</div></div>'
        + (present(r.witness_one) || present(r.witness_two) ? '<div class="doc-parties"><div>' + t('साक्षी / रोहबर: ', 'Witness: ') + esc(r.witness_one || '') + '<div class="doc-sign-space"></div></div><div>' + t('साक्षी / रोहबर: ', 'Witness: ') + esc(r.witness_two || '') + '<div class="doc-sign-space"></div></div></div>' : '')
        + (r.show_letterhead && present(cfg.footer) ? '<footer class="doc-footer">' + esc(cfg.footer) + '</footer>' : '');
}
function readCompose() {
    const r = {show_letterhead: $('f_show_letterhead').checked};
    ['title', 'reference', 'amount', 'body'].forEach(f => r[f] = $('f_' + f) ? $('f_' + f).value : '');
    ['date', 'start_date', 'end_date'].forEach(f => r[f] = dates[f] ? dates[f].get() : '');
    document.querySelectorAll('[data-compose]').forEach(el => r[el.name] = el.value);
    return r;
}
let liveTimer = null;
function paintLive() { if (AG && !$('liveFold').hidden && $('liveFold').open) $('liveView').innerHTML = agreementHTML(readCompose()); }
if (AG && form) {
    $('modeNav').onclick = e => { const b = e.target.closest('[data-mode]'); if (b && b.dataset.mode !== mode) setMode(b.dataset.mode); };
    form.addEventListener('input', () => { clearTimeout(liveTimer); liveTimer = setTimeout(paintLive, 120); });
    form.addEventListener('change', () => { clearTimeout(liveTimer); liveTimer = setTimeout(paintLive, 120); });
    $('liveFold').addEventListener('toggle', paintLive);
    $('composePreview').onclick = () => preview(null, '<!doctype html><html lang="' + lang + '"><head><meta charset="utf-8"><style>@page{size:A4;margin:15mm}body{margin:0;padding:15mm 16mm;color:#111;font:15px/1.8 "NC Devanagari","Noto Sans Devanagari",Arial,sans-serif}'
        + [...document.styleSheets].flatMap(s => { try { return [...s.cssRules].map(x => x.cssText).filter(x => x.startsWith('.agp')); } catch (e) { return []; } }).join('')
        + '</style></head><body class="agp"><p style="color:#a3192b;font-size:12px">' + esc(t('प्रिन्ट गर्न पहिले सुरक्षित गर्नुहोस्।', 'Save before printing.')) + '</p>' + agreementHTML(readCompose()) + '</body></html>');
}

/* ---------- मस्यौदा: drafts (shared fold, NCDrafts) ---------- */
const drafts = form ? NCDrafts.init({
    root: '#draftFold', drafts: DATA.drafts,
    onNew: () => { startNew(); openForm(true); $('newFold').scrollIntoView({behavior: 'smooth'}); },
    onOpen: d => {
        const r = d.data.editing ? find(d.data.editing) : null;
        if (r && r.actions.includes('update')) setAction('update', r); else setAction('new');
        fill({...d.data, attendees: d.data.attendees || [], agenda: d.data.agenda || []});
        $('draftId').value = d.id; openForm(true); $('newFold').scrollIntoView({behavior: 'smooth'});
    },
}) : null;
const paintDrafts = () => drafts && drafts.paint();

/* ---------- अभिलेख: the records ---------- */
const F = {q: '', state: ''};
// The period filter: the shared partial and NCPeriod (BS months, weeks from Sunday).
const period = NCPeriod.bind('f', () => paintRecords());
function filtered() { return DATA.records.filter(r => NCSearch.match(r.search, F.q) && (!F.state || r.status === F.state) && period.test(r.date)); }
function shownDate(r) { return showBS && r.bs ? r.bs : (r.date || ''); }
function paintRecords() {
    const keep = (el, opts) => { const v = el.value; el.innerHTML = opts.map(([k, n]) => '<option value="' + esc(k) + '">' + esc(n) + '</option>').join(''); el.value = v; };
    keep($('fState'), [['', t('सबै अवस्था', 'All statuses')], ...Object.keys(C.statuses).map(s => [s, statusLabel(s)])]);
    period.paint();
    const list = filtered();
    $('count').textContent = list.length;
    $('results').innerHTML = list.map(r => {
        const closed = (C.closed || []).includes(r.status), off = r.status === 'cancelled';
        const sub = lang === 'en' && r.subtitle_en !== undefined ? r.subtitle_en : r.subtitle;
        return '<article class="archive-card"><header><strong>' + esc(r.number || '—') + '</strong><small>' + esc(shownDate(r)) + '</small></header>'
            + '<h4>' + esc(r.title) + '</h4>' + (sub ? '<small>' + esc(sub) + '</small>' : '')
            + (r.files.length ? '<small>' + r.files.map(f => '<a href="' + esc(f.url) + '" target="_blank" rel="noopener">📎 ' + esc(f.name) + '</a>').join(' · ') + '</small>' : '')
            + '<footer><span class="pill ' + (off ? 'off' : closed ? 'done' : '') + '">' + esc(statusLabel(r.status)) + '</span><div class="btns">'
            + '<button type="button" data-view="' + r.id + '">' + t('हेर्नुहोस्', 'View') + '</button>'
            + (DATA.can.edit && r.actions.includes('update') ? '<button type="button" data-edit="' + r.id + '">' + t('सम्पादन', 'Edit') + '</button>' : '')
            + ((DATA.can.edit && r.actions.length) || (DATA.can.delete && r.deletable) ? '<button type="button" data-act="' + r.id + '">' + t('कारबाही', 'Actions') + '</button>' : '')
            + '</div></footer></article>';
    }).join('') || '<p class="field-hint">' + t('अभिलेख भेटिएन। नयाँ दर्ताबाट सुरु गर्नुहोस्।', 'No records found. Start with a new record.') + '</p>';
}
$('results').onclick = e => {
    const v = e.target.closest('[data-view]'), ed = e.target.closest('[data-edit]'), a = e.target.closest('[data-act]');
    if (v) preview(find(v.dataset.view).print);
    if (ed) startAction('update', find(ed.dataset.edit));
    if (a) actions(find(a.dataset.act));
};
$('archiveToggle').onclick = () => { const open = $('archive').hidden; $('archive').hidden = !open; $('archiveToggle').setAttribute('aria-expanded', String(open)); $('archiveToggle').querySelector('.nc-fold-arrow').textContent = open ? '👆' : '👇'; };
$('filtersToggle').onclick = () => { $('filters').hidden = !$('filters').hidden; $('filtersToggle').setAttribute('aria-expanded', String(!$('filters').hidden)); };
$('fq').oninput = () => { F.q = $('fq').value; paintRecords(); };
$('fState').onchange = () => { F.state = $('fState').value; paintRecords(); };
$('fClear').onclick = () => { F.q = F.state = ''; $('fq').value = $('fState').value = ''; period.reset(); paintRecords(); };
const cell = v => '"' + String(/^[=+@\-\t\r]/.test(String(v ?? '')) ? "'" + v : (v ?? '')).replace(/"/g, '""') + '"';
$('csv').onclick = () => {
    const head = [t('नम्बर', 'Number'), t('मिति', 'Date'), t('वि.सं.', 'BS'), t('नाम / विषय', 'Name / subject'), t('विवरण', 'Details'), t('अवस्था', 'Status')];
    const rows = filtered().map(r => [r.number, r.date, r.bs, r.title, r.subtitle, statusLabel(r.status)]);
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + [head, ...rows].map(r => r.map(cell).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = DATA.tab + '-' + today() + '.csv'; a.click();
};
$('listPreview').onclick = () => {
    const list = filtered(), title = t(C.ne, C.en) + ' — ' + t('अभिलेख', 'records');
    const html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{size:A4;margin:14mm}body{font:13px/1.6 "NC Devanagari","Noto Sans Devanagari",Arial,sans-serif;color:#222;margin:0;padding:28px 32px}h1{font-size:17px;color:#741128;margin:0 0 4px}p{margin:0 0 12px;color:#666}table{width:100%;border-collapse:collapse}th,td{border:1px solid #c9b8bf;padding:5px 7px;text-align:left;vertical-align:top}th{background:#f7eff2}</style></head><body>'
        + '<h1>' + esc(title) + '</h1><p>' + esc(t('मिति: ', 'Date: ') + (bsOf(today()) || today()) + ' · ' + t('अभिलेख: ', 'Records: ') + list.length) + '</p>'
        + '<table><tr><th>' + t('क्र.सं.', 'No.') + '</th><th>' + t('नम्बर', 'Number') + '</th><th>' + t('मिति', 'Date') + '</th><th>' + t('नाम / विषय', 'Name / subject') + '</th><th>' + t('विवरण', 'Details') + '</th><th>' + t('अवस्था', 'Status') + '</th></tr>'
        + list.map((r, i) => '<tr><td>' + (i + 1) + '</td><td>' + esc(r.number) + '</td><td>' + esc(shownDate(r)) + '</td><td>' + esc(r.title) + '</td><td>' + esc(lang === 'en' && r.subtitle_en !== undefined ? r.subtitle_en : r.subtitle) + '</td><td>' + esc(statusLabel(r.status)) + '</td></tr>').join('')
        + '</table></body></html>';
    preview(null, html);
};

/* ---------- कारबाही: what can be done to a record ---------- */
function actions(r) {
    $('actDialogTitle').textContent = t('कारबाही — ', 'Actions — ') + r.title;
    $('actDialogList').innerHTML = (DATA.can.edit ? r.actions.map(a => '<button type="button" data-pick="' + a + '">' + esc(actionLabel(a)) + '</button>').join('') : '')
        + (DATA.can.delete && r.deletable ? '<button type="button" class="danger" data-delete="1">' + t('अभिलेख हटाउनुहोस्', 'Delete the record') + '</button>' : '')
        + '<button type="button" class="close" data-close="1">' + t('बन्द गर्नुहोस्', 'Close') + '</button>';
    $('actDialogList').onclick = e => {
        const p = e.target.closest('[data-pick]'), d = e.target.closest('[data-delete]');
        if (p) { $('actDialog').close(); startAction(p.dataset.pick, r); }
        if (d && confirm(t('यो अभिलेख हटाउने? ', 'Delete this record? ') + r.title)) { $('deleteForm').action = r.urls.destroy; $('deleteForm').submit(); }
        if (e.target.closest('[data-close]')) $('actDialog').close();
    };
    $('actDialog').showModal();
}

/* ---------- A4 preview: the record's print, or the list (shared dialog, NCPreview) ---------- */
function preview(url, html) { NCPreview.open(url, html); }

/* ---------- Language, and the page as it opens ---------- */
function render() { document.documentElement.lang = lang; paintWords(); paintTop(); if (form) { setAction(current, editing, false); drawRows(); } paintDrafts(); paintRecords(); }
$('language').onchange = () => { lang = $('language').value; render(); fetch(DATA.localeUrl + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };

if (form) startNew();
render();
if (form && DATA.old && (DATA.old.title !== undefined || DATA.old.date !== undefined)) {
    // Back with an error: the form as it was sent.
    const o = DATA.old, r = o.rec_record ? find(o.rec_record) : (o.editing ? find(o.editing) : null), act = o.rec_action && (o.rec_action === 'new' || C.actions[o.rec_action]) ? o.rec_action : 'new';
    setAction(act, r);
    if (act === 'new' || act === 'update') fill({...o, attendees: Object.values(o.attendees || {}), agenda: Object.values(o.agenda || {})});
    else { dates.act_date.set(o.date || today()); $('f_reason').value = o.reason || ''; }
    $('draftId').value = o.draft_id || '';
    openForm(true);
} else if (form && (DATA.openNew || DATA.hasErrors)) openForm(true);
if (new URLSearchParams(location.search).get('q')) { $('archive').hidden = false; $('filters').hidden = false; $('fq').value = F.q = new URLSearchParams(location.search).get('q'); paintRecords(); }
})();
</script>
@endpush
