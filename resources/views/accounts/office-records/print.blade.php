<!DOCTYPE html>
{{--
    A record printed. Document writing prints only what was written, in
    order — letterhead (when ticked: the designed header image, else the
    office's name, address, contacts and logo; the footer), letter and
    dispatch numbers with the date line, recipient, subject, salutation,
    body, signatory, enclosures, copies — an empty part is left out. Every
    other register prints its record as a clean sheet under the letterhead.
--}}
@php
    $logo = $settings->logo ? getImage($settings->logo) : null;
    $letter = $record->module === 'writing';
    // An agreement written here prints as the agreement itself, on the letterhead when ticked.
    $agreement = $record->isComposed();
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $label = fn ($pair) => $ne ? $pair[0] : $pair[1];
    $status = $config['statuses'][$record->status] ?? null;
@endphp
<html lang="{{ $ne ? 'ne' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $record->number ? $record->number.' · ' : '' }}{{ $record->title }}</title>
    <style>
        @font-face{font-family:'NC Devanagari';font-weight:400;src:url({{ asset('admin/fonts/NotoSansDevanagari-Regular.ttf') }}) format('truetype')}
        @font-face{font-family:'NC Devanagari';font-weight:700;src:url({{ asset('admin/fonts/NotoSansDevanagari-Bold.ttf') }}) format('truetype')}
        @page{size:A4;margin:16mm 18mm}
        body{margin:0;background:#f2eff0;color:#222;font:15px/1.8 'NC Devanagari','Noto Sans Devanagari',Arial,sans-serif}
        .sheet{max-width:794px;margin:20px auto;background:#fff;padding:40px 48px;box-shadow:0 4px 18px #0002;min-height:1000px}
        .head{display:flex;align-items:center;gap:18px;border-bottom:3px double #741128;padding-bottom:14px;margin-bottom:18px}
        .head img{width:78px;height:78px;object-fit:contain}
        .head .org{flex:1;text-align:center}
        .head h1{margin:0;color:#741128;font-size:26px;line-height:1.4}
        .head p{margin:2px 0;color:#555;font-size:13px}
        .meta{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:14px;margin-bottom:18px}
        .to{margin:14px 0}
        .subject{text-align:center;font-weight:700;text-decoration:underline;margin:18px 0}
        .body{white-space:pre-wrap;text-align:justify}
        .sign{margin-top:70px;text-align:right}
        .sign b{display:block;border-top:1px solid #444;display:inline-block;padding-top:6px;min-width:200px;text-align:center}
        .doc .doc-header-image{display:block;width:100%;max-height:45mm;object-fit:contain}
        .doc .writer-letterhead{border-bottom:1px solid #555;margin-bottom:20px;padding-bottom:12px}
        .doc .writer-letterhead .head{border:0;margin:0;padding:0}
        .doc .doc-text{white-space:pre-wrap;margin:0 0 12px}
        .doc .doc-metadata{display:flex;justify-content:space-between;gap:16px;margin-bottom:8mm}
        .doc .doc-metadata .doc-text{margin:0}
        .doc .doc-recipient{margin-bottom:8mm}
        .doc .doc-subject{text-align:center;font-weight:700;margin:16px 0}
        .doc .doc-body{text-align:justify}
        .doc .doc-signer{text-align:right;margin:24px 0 16px auto}
        .doc .doc-agreement-title{text-align:center;color:#111;font-size:22px;margin:10px 0 14px}
        .doc .doc-parties,.doc .doc-signatures{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin:14px 0}
        .doc .doc-parties p{margin:0}
        .doc .doc-clauses{padding-left:22px}
        .doc .doc-sign-space{height:56px;border-bottom:1px solid #444;margin-bottom:6px}
        .doc .doc-footer{border-top:1px solid #aaa;margin-top:22px;padding-top:5px;font-size:11px;text-align:center}
        table{width:100%;border-collapse:collapse;font-size:14px}
        th,td{text-align:left;padding:8px 10px;border-bottom:1px solid #e5d8dd;vertical-align:top}
        th{width:34%;color:#741128}
        .actions{max-width:794px;margin:16px auto 0;display:flex;gap:8px;justify-content:flex-end}
        .actions button{font:inherit;border:1px solid #741128;background:#741128;color:#fff;border-radius:8px;padding:8px 16px;cursor:pointer}
        .actions button.ghost{background:#fff;color:#741128}
        @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;min-height:0;max-width:none}.actions{display:none}}
    </style>
</head>
<body>
<div class="actions"><button class="ghost" onclick="history.back()">{{ $ne ? 'फर्कनुहोस्' : 'Back' }}</button><button onclick="window.print()">{{ $ne ? 'प्रिन्ट' : 'Print' }}</button></div>
<div class="sheet{{ $letter || $agreement ? ' doc' : '' }}">
    @if ($agreement)
        @include('accounts.office-records.agreement-paper', ['record' => $record, 'letterhead' => $letterhead, 'ne' => $ne])
    @elseif ($letter)
        @php
            $present = fn ($v) => trim((string) $v) !== '';
            $nums = array_values(array_filter([$doc['letter_number'], $doc['reference']], $present));
            $recipient = implode("\n", array_filter([$doc['party'], $doc['recipient_office'], $doc['recipient_address']], $present));
            $signer = implode("\n", array_filter([$doc['responsible'], $doc['signatory_post']], $present));
        @endphp
        @if ($doc['show_letterhead'])
            <div class="writer-letterhead">
                @if ($letterhead['headerImage'] ?? null)
                    <img class="doc-header-image" src="{{ $letterhead['headerImage'] }}" alt="">
                @elseif ($letterhead['organization'] ?? null)
                    <div class="head">
                        @if ($letterhead['logo'] ?? null)<img src="{{ $letterhead['logo'] }}" alt="">@endif
                        <div class="org">
                            <h1>{{ $letterhead['organization'] }}</h1>
                            @if ($letterhead['address'])<p>{{ $letterhead['address'] }}</p>@endif
                            @if ($letterhead['phone'] || $letterhead['email'])<p>{{ collect([$letterhead['phone'], $letterhead['email']])->filter()->implode(' · ') }}</p>@endif
                        </div>
                        @if ($letterhead['logo'] ?? null)<div style="width:78px"></div>@endif
                    </div>
                @endif
            </div>
        @endif
        @if ($nums || $present($doc['date_text']))
            <div class="doc-metadata"><div>@foreach ($nums as $n)<div class="doc-text">{{ $n }}</div>@endforeach</div>@if ($present($doc['date_text']))<div class="doc-text">{{ $doc['date_text'] }}</div>@endif</div>
        @endif
        @if ($present($recipient))<div class="doc-text doc-recipient">{{ $recipient }}</div>@endif
        @if ($present($doc['subject']))<div class="doc-text doc-subject">{{ $doc['subject'] }}</div>@endif
        @if ($present($doc['salutation']))<div class="doc-text">{{ $doc['salutation'] }}</div>@endif
        @if ($present($doc['body']))<div class="doc-text doc-body">{{ $doc['body'] }}</div>@endif
        @if ($present($signer))<div class="doc-text doc-signer">{{ $signer }}</div>@endif
        @if ($present($doc['enclosures']))<div class="doc-text">{{ $doc['enclosures'] }}</div>@endif
        @if ($present($doc['copies']))<div class="doc-text">{{ $doc['copies'] }}</div>@endif
        @if ($doc['show_letterhead'] && ($letterhead['footer'] ?? null))<footer class="doc-footer">{{ $letterhead['footer'] }}</footer>@endif
    @else
    <div class="head">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="org">
            <h1>{{ $settings->business_name }}</h1>
            @if ($settings->address)<p>{{ $settings->address }}</p>@endif
            <p>{{ collect([$settings->phone, $settings->email])->filter()->implode(' · ') }}</p>
        </div>
        @if ($logo)<div style="width:78px"></div>@endif
    </div>

        <h2 style="color:#741128;margin:0 0 12px">{{ $label([$config['ne'], $config['en']]) }}</h2>
        <table>
            @if ($record->number)<tr><th>{{ $label($config['number']) }}</th><td>{{ $record->number }}</td></tr>@endif
            @foreach ($config['fields'] as $field => [$fne, $fen, $type])
                @php
                    $value = in_array($field, ['signatory_post', 'budget_program'], true) ? ($record->data[$field] ?? null) : $record->{$field};
                    if ($type === 'program' && $value) { $value = (\App\Models\Budget::programOptions()[$value] ?? $value); }
                    if ($type === 'kind') { $value = isset($config['kinds'][$value]) ? $label($config['kinds'][$value]) : $value; }
                    elseif ($type === 'date' && $value) { $value = bs_date($value).' ('.$value->toDateString().')'; }
                    elseif ($type === 'money' && $value !== null) { $value = 'रु. '.number_format($value, 2); }
                    elseif ($type === 'percent' && $value !== null) { $value .= '%'; }
                @endphp
                @if (filled($value))<tr><th>{{ $ne ? $fne : $fen }}</th><td style="white-space:pre-wrap">{{ $value }}</td></tr>@endif
            @endforeach
            @if ($status)<tr><th>{{ $ne ? 'अवस्था' : 'Status' }}</th><td>{{ $label($status) }}</td></tr>@endif
            @php
                $linkedMinute = ($record->data['minute_id'] ?? null) ? \App\Models\Minute::find($record->data['minute_id']) : null;
                $linkedAgreement = ($record->data['agreement_id'] ?? null) ? \App\Models\OfficeRecord::find($record->data['agreement_id']) : null;
            @endphp
            @if ($linkedMinute)<tr><th>{{ $ne ? 'सम्बन्धित बैठक / निर्णय' : 'Related meeting / decision' }}</th><td>{{ $linkedMinute->number }} · {{ $linkedMinute->title }}</td></tr>@endif
            @if ($linkedAgreement)<tr><th>{{ $ne ? 'सम्बन्धित सम्झौता' : 'Related agreement' }}</th><td>{{ $linkedAgreement->title }}</td></tr>@endif
            @if ($record->data['ref_note'] ?? null)<tr><th>{{ $ne ? 'सन्दर्भको विवरण' : 'Reference note' }}</th><td style="white-space:pre-wrap">{{ $record->data['ref_note'] }}</td></tr>@endif
            @if (count($record->data['files'] ?? []))<tr><th>{{ $ne ? 'संलग्न कागजात' : 'Attached documents' }}</th><td>{{ collect($record->data['files'])->pluck('name')->implode(', ') }}</td></tr>@endif
        </table>
        @if (count($record->data['events'] ?? []))
            <h3 style="color:#741128;margin:22px 0 8px;font-size:16px">{{ $ne ? 'कारबाही इतिहास' : 'Action history' }}</h3>
            <table>
                @foreach ($record->data['events'] as $event)
                    @php $act = $config['actions'][$event['action']] ?? [$event['action'], $event['action']]; @endphp
                    <tr><th>{{ $event['date'] ? bs_date(\Illuminate\Support\Carbon::parse($event['date'])) : '' }} · {{ $ne ? $act[0] : $act[1] }}</th><td style="white-space:pre-wrap">{{ $event['reason'] }}@if ($event['by'] ?? null)<br><small style="color:#777">{{ $event['by'] }} · {{ $event['at'] ?? '' }}</small>@endif</td></tr>
                @endforeach
            </table>
        @endif
    @endif
</div>
</body>
</html>
