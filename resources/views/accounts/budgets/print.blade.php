<!DOCTYPE html>
{{-- An annual budget printed for the meeting: income, sectors, programs, and the lines to sign. --}}
@php
    $logo = $settings->logo ? getImage($settings->logo) : null;
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $t = fn ($n, $e) => $ne ? $n : $e;
    $cash = fn ($v) => 'रु. '.number_format((float) $v, 2);
    $total = $budget->available;
    $sectors = $budget->sectors ?? [];
@endphp
<html lang="{{ $ne ? 'ne' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $budget->fiscal_year }} · {{ $budget->title }}</title>
    <style>
        @font-face{font-family:'NC Devanagari';font-weight:400;src:url({{ asset('admin/fonts/NotoSansDevanagari-Regular.ttf') }}) format('truetype')}
        @font-face{font-family:'NC Devanagari';font-weight:700;src:url({{ asset('admin/fonts/NotoSansDevanagari-Bold.ttf') }}) format('truetype')}
        @page{size:A4;margin:16mm 16mm}
        body{margin:0;background:#f2eff0;color:#222;font:14px/1.7 'NC Devanagari','Noto Sans Devanagari',Arial,sans-serif}
        .sheet{max-width:794px;margin:20px auto;background:#fff;padding:36px 44px;box-shadow:0 4px 18px #0002}
        .head{display:flex;align-items:center;gap:18px;border-bottom:3px double #741128;padding-bottom:12px;margin-bottom:16px}
        .head img{width:72px;height:72px;object-fit:contain}
        .head .org{flex:1;text-align:center}
        .head h1{margin:0;color:#741128;font-size:24px;line-height:1.4}
        .head p{margin:2px 0;color:#555;font-size:13px}
        h2{color:#741128;font-size:18px;text-align:center;margin:6px 0 2px}
        h3{color:#741128;font-size:15px;margin:18px 0 6px}
        .year{text-align:center;margin:0 0 10px}
        table{width:100%;border-collapse:collapse}
        th,td{border:1px solid #c9b8bf;padding:6px 9px;text-align:left}
        th{background:#f7eff2;color:#581e2b}
        td.n,th.n{text-align:right;white-space:nowrap}
        tr.total td{font-weight:700;background:#fbf6f8}
        .sign{display:flex;justify-content:space-between;gap:30px;margin-top:60px}
        .sign span{flex:1;border-top:1px solid #444;padding-top:6px;text-align:center}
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
        <div class="org">
            <h1>{{ $settings->business_name }}</h1>
            @if ($settings->address)<p>{{ $settings->address }}</p>@endif
        </div>
        @if ($logo)<div style="width:72px"></div>@endif
    </div>
    <h2>{{ $budget->title }}</h2>
    <p class="year">{{ $t('आर्थिक वर्ष', 'Fiscal year') }}: {{ $budget->fiscal_year ?: '—' }} · {{ $t(\App\Models\Budget::STATUSES[$budget->status][0], \App\Models\Budget::STATUSES[$budget->status][1]) }}</p>

    <h3>१. {{ $t('अनुमानित आम्दानी', 'Estimated income') }}</h3>
    <table>
        <tr><th>{{ $t('स्रोत', 'Source') }}</th><th class="n">{{ $t('रकम', 'Amount') }}</th></tr>
        <tr><td>{{ $t('सुरु मौज्दात', 'Opening balance') }}</td><td class="n">{{ $cash($budget->opening) }}</td></tr>
        @foreach ($budget->incomes ?? [] as $income)
            <tr><td>{{ $income['name'] }}</td><td class="n">{{ $cash($income['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td>{{ $t('जम्मा', 'Total') }}</td><td class="n">{{ $cash($total) }}</td></tr>
    </table>

    <h3>२. {{ $t('क्षेत्रगत बजेट', 'Sector budget') }}</h3>
    <table>
        <tr><th>{{ $t('क्षेत्र', 'Sector') }}</th><th class="n">{{ $t('रकम', 'Amount') }}</th><th class="n">{{ $t('प्रतिशत', 'Percent') }}</th></tr>
        @foreach ($sectors as $sector)
            <tr><td>{{ $sector['name'] }}</td><td class="n">{{ $cash($sector['amount']) }}</td><td class="n">{{ $total ? number_format($sector['amount'] / $total * 100, 2) : '0.00' }}%</td></tr>
        @endforeach
        <tr class="total"><td>{{ $t('जम्मा बाँडफाँट', 'Allocated') }}</td><td class="n">{{ $cash($budget->allocated) }}</td><td class="n">{{ $total ? number_format($budget->allocated / $total * 100, 2) : '0.00' }}%</td></tr>
    </table>

    <h3>३. {{ $t('कार्यक्रमहरू', 'Programs') }}</h3>
    <table>
        <tr><th>{{ $t('क्षेत्र', 'Sector') }}</th><th>{{ $t('कार्यक्रम', 'Program') }}</th><th class="n">{{ $t('बजेट', 'Budget') }}</th></tr>
        @forelse ($budget->programs ?? [] as $program)
            <tr><td>{{ $sectors[$program['sector']]['name'] ?? '' }}</td><td>{{ $program['name'] }}</td><td class="n">{{ $cash($program['amount']) }}</td></tr>
        @empty
            <tr><td colspan="3">—</td></tr>
        @endforelse
    </table>

    @if ($budget->description)<p>{{ $t('विवरण', 'Description') }}: {{ $budget->description }}</p>@endif
    <p>{{ $t('बैठक निर्णय नं.', 'Meeting decision no.') }}: {{ $budget->decision_no ?: '________________' }} &nbsp; {{ $t('मिति', 'Date') }}: {{ $budget->decision_date ? bs_date($budget->decision_date) : '________________' }}</p>
    <div class="sign"><span>{{ $t('तयार गर्नेको हस्ताक्षर', 'Prepared by') }}</span><span>{{ $t('अधिकारप्राप्त हस्ताक्षर / छाप', 'Authorised signature / stamp') }}</span></div>
</div>
</body>
</html>
