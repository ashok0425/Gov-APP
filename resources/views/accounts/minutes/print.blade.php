<!DOCTYPE html>
{{-- A meeting's minutes printed: opening, proposals and decisions, the attendance and signature table, chair and secretary. --}}
@php
    $logo = $settings->logo ? getImage($settings->logo) : null;
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $t = fn ($n, $e) => $ne ? $n : $e;
@endphp
<html lang="{{ $ne ? 'ne' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $minute->number }} · {{ $minute->title }}</title>
    <style>
        @font-face{font-family:'NC Devanagari';font-weight:400;src:url({{ asset('admin/fonts/NotoSansDevanagari-Regular.ttf') }}) format('truetype')}
        @font-face{font-family:'NC Devanagari';font-weight:700;src:url({{ asset('admin/fonts/NotoSansDevanagari-Bold.ttf') }}) format('truetype')}
        @page{size:A4;margin:16mm}
        body{margin:0;background:#f2eff0;color:#222;font:15px/1.8 'NC Devanagari','Noto Sans Devanagari',Arial,sans-serif}
        .sheet{max-width:794px;margin:20px auto;background:#fff;padding:36px 44px;box-shadow:0 4px 18px #0002}
        .head{display:flex;align-items:center;gap:18px;border-bottom:3px double #741128;padding-bottom:12px;margin-bottom:16px}
        .head img{width:72px;height:72px;object-fit:contain}.head .org{flex:1;text-align:center}
        .head h1{margin:0;color:#741128;font-size:24px}.head p{margin:2px 0;color:#555;font-size:13px}
        h2{color:#741128;text-align:center;font-size:19px;margin:6px 0}
        h3{color:#741128;font-size:16px;margin:18px 0 6px}
        .meta{text-align:center;margin-bottom:10px}
        .item{margin:8px 0;padding-left:8px;border-left:3px solid #eadde3}
        table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:1px solid #c9b8bf;padding:6px 8px;text-align:left;overflow-wrap:anywhere;font-size:13.5px}th{background:#f7eff2}
        .sign{display:flex;justify-content:space-between;margin-top:60px;gap:30px}.sign span{flex:1;border-top:1px solid #444;text-align:center;padding-top:6px}
        .actions{max-width:794px;margin:16px auto 0;display:flex;gap:8px;justify-content:flex-end}
        .actions button{font:inherit;border:1px solid #741128;background:#741128;color:#fff;border-radius:8px;padding:8px 16px;cursor:pointer}
        .actions button.ghost{background:#fff;color:#741128}
        @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.actions{display:none}}
    </style>
</head>
<body>
<div class="actions"><button class="ghost" onclick="history.back()">{{ $t('फर्कनुहोस्', 'Back') }}</button><button onclick="window.print()">{{ $t('प्रिन्ट', 'Print') }}</button></div>
<div class="sheet">
    <div class="head">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="org"><h1>{{ $settings->business_name }}</h1>@if ($settings->address)<p>{{ $settings->address }}</p>@endif</div>
        @if ($logo)<div style="width:72px"></div>@endif
    </div>
    <h2>{{ $minute->title }}</h2>
    <p class="meta">{{ $t('निर्णय नं.', 'Decision no.') }} {{ $minute->number }} · {{ $t('मिति', 'Date') }}: {{ bs_date($minute->date) }} ({{ $minute->date->toDateString() }})</p>

    @if ($minute->opening)
        <h3>{{ $t('प्रारम्भिक विवरण', 'Opening statement') }}</h3>
        <p style="white-space:pre-wrap">{{ $minute->opening }}</p>
    @endif

    <h3>{{ $t('प्रस्ताव, छलफल र निर्णय', 'Proposals, discussion and decisions') }}</h3>
    @forelse ($minute->agenda ?? [] as $i => $item)
        <div class="item">
            <b>{{ $t('प्रस्ताव', 'Proposal') }} {{ $i + 1 }}:</b> {{ $item['proposal'] }}<br>
            <b>{{ $t('निर्णय', 'Decision') }}:</b> <span style="white-space:pre-wrap">{{ $item['decision'] }}</span>
        </div>
    @empty
        <p style="white-space:pre-wrap">{{ $minute->summary ?: '—' }}</p>
    @endforelse

    <h3>{{ $t('उपस्थिति / हस्ताक्षर', 'Attendance / signatures') }}</h3>
    <table>
        <tr><th style="width:50px">{{ $t('क्र.सं.', 'No.') }}</th><th>{{ $t('नाम', 'Name') }}</th><th>{{ $t('पद / भूमिका', 'Post / role') }}</th><th>{{ $t('ठेगाना', 'Address') }}</th><th>{{ $t('सम्पर्क नम्बर', 'Contact number') }}</th><th style="width:22%">{{ $t('हस्ताक्षर', 'Signature') }}</th></tr>
        @forelse ($minute->attendees ?? [] as $i => $a)
            <tr><td>{{ $i + 1 }}</td><td>{{ $a['name'] }}</td><td>{{ $a['post'] ?? '' }}</td><td>{{ $a['address'] ?? '' }}</td><td>{{ $a['contact'] ?? '' }}</td><td></td></tr>
        @empty
            @for ($i = 1; $i <= 8; $i++)<tr><td>{{ $i }}</td><td></td><td></td><td></td><td></td><td></td></tr>@endfor
        @endforelse
    </table>
    <div class="sign"><span>{{ $t('अध्यक्षको हस्ताक्षर', 'Chair signature') }}</span><span>{{ $t('सचिवको हस्ताक्षर', 'Secretary signature') }}</span></div>
</div>
</body>
</html>
