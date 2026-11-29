<!DOCTYPE html>
{{--
    A record printed. Document writing prints as a letter on the office's
    letterhead (name, address, contacts and logo from Organization setup);
    every other register prints its record as a clean sheet.
--}}
@php
    $logo = $settings->logo ? getImage($settings->logo) : null;
    $letter = $record->module === 'writing';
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
<div class="sheet">
    <div class="head">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="org">
            <h1>{{ $settings->business_name }}</h1>
            @if ($settings->address)<p>{{ $settings->address }}</p>@endif
            <p>{{ collect([$settings->phone, $settings->email])->filter()->implode(' · ') }}</p>
        </div>
        @if ($logo)<div style="width:78px"></div>@endif
    </div>

    @if ($letter)
        <div class="meta">
            <div>{{ $label($config['number']) }}: {{ $record->number }}<br>@if ($record->reference){{ $ne ? 'चलानी नं.' : 'Dispatch no.' }}: {{ $record->reference }}@endif</div>
            <div>{{ $ne ? 'मिति' : 'Date' }}: {{ bs_date($record->date) }}</div>
        </div>
        @if ($record->party)<div class="to">{{ $ne ? 'श्री' : 'To' }} {{ $record->party }}</div>@endif
        <div class="subject">{{ $ne ? 'विषय' : 'Subject' }}: {{ $record->title }}</div>
        <div class="body">{{ $record->body }}</div>
        <div class="sign"><b>{{ $record->responsible ?: '................................' }}@if ($record->data['signatory_post'] ?? null)<br><small>{{ $record->data['signatory_post'] }}</small>@endif</b></div>
    @else
        <h2 style="color:#741128;margin:0 0 12px">{{ $label([$config['ne'], $config['en']]) }}</h2>
        <table>
            @if ($record->number)<tr><th>{{ $label($config['number']) }}</th><td>{{ $record->number }}</td></tr>@endif
            @foreach ($config['fields'] as $field => [$fne, $fen, $type])
                @php
                    $value = $field === 'signatory_post' ? ($record->data[$field] ?? null) : $record->{$field};
                    if ($type === 'kind') { $value = isset($config['kinds'][$value]) ? $label($config['kinds'][$value]) : $value; }
                    elseif ($type === 'date' && $value) { $value = bs_date($value).' ('.$value->toDateString().')'; }
                    elseif ($type === 'money' && $value !== null) { $value = 'रु. '.number_format($value, 2); }
                    elseif ($type === 'percent' && $value !== null) { $value .= '%'; }
                @endphp
                @if (filled($value))<tr><th>{{ $ne ? $fne : $fen }}</th><td style="white-space:pre-wrap">{{ $value }}</td></tr>@endif
            @endforeach
            @if ($status)<tr><th>{{ $ne ? 'अवस्था' : 'Status' }}</th><td>{{ $label($status) }}</td></tr>@endif
        </table>
    @endif
</div>
</body>
</html>
