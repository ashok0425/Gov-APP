{{--
    An income or expense entry on paper, as the reference prints it: the same
    details as its view (source or heading, who paid / was paid, the amounts,
    account, reference, status) and the signatures picked on the page
    ($signs: prepared, checked, paid, received). Not an invoice: no lines.
--}}
@php
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $t = fn ($n, $e) => $ne ? $n : $e;
    $income = $invoice->type === 'income';
    $pos = $invoice->pos ?? [];
    $line = $invoice->lines->first();
    $payment = $invoice->payments->first(fn ($p) => ! in_array($p->method, \App\Models\Payment::TAX_METHODS, true));
    $logo = $settings->logo ? getImage($settings->logo) : (cms('logo') ? getImage(cms('logo')) : null);
    $status = $invoice->due <= 0 ? $t($income ? 'सम्पूर्ण रकम प्राप्त' : 'सम्पूर्ण रकम भुक्तानी', $income ? 'Received in full' : 'Paid in full')
        : ($invoice->paid > 0 ? $t($income ? 'आंशिक रकम प्राप्त' : 'आंशिक रकम भुक्तानी', $income ? 'Part received' : 'Part paid')
        : $t($income ? 'रकम प्राप्त हुन बाँकी' : 'रकम तिर्न बाँकी', $income ? 'Not yet received' : 'Not yet paid'));
    $signLabels = [
        'prepared' => $t('तयार गर्ने', 'Prepared by'),
        'checked' => $t('जाँच्ने / स्वीकृत गर्ने', 'Checked / approved by'),
        'paid' => $t('रकम बुझाउने', 'Paid by'),
        'received' => $t('रकम बुझिलिने', 'Received by'),
    ];
    $rows = [
        [$t('मिति', 'Date'), bs_date($invoice->date).' ('.$invoice->date->toDateString().')'],
        [$income ? $t('आम्दानीको स्रोत', 'Income source') : $t('खर्चको शीर्षक', 'Expense heading'), $line?->item?->name ?? $line?->description],
        [$income ? $t('भुक्तानी दिने व्यक्ति/संस्था', 'Paid by') : $t('भुक्तानी पाउने व्यक्ति/संस्था', 'Paid to'), $invoice->party?->name ?? '—'],
        [$t('विवरण', 'Description'), $line && $line->description !== ($line->item?->name) ? $line->description : null],
        [$income ? $t('जम्मा आम्दानी', 'Total income') : $t('जम्मा खर्च', 'Total expense'), $settings->currency.' '.money($invoice->total, false)],
        [$income ? $t('प्राप्त रकम', 'Received') : $t('भुक्तानी रकम', 'Paid'), $settings->currency.' '.money($invoice->paid, false)],
        [$income ? $t('प्राप्त हुन बाँकी', 'Still to receive') : $t('तिर्न बाँकी', 'Still to pay'), $settings->currency.' '.money($invoice->due, false)],
        [$t('खाता', 'Account'), $pos['account'] ?? $payment?->moneyAccount?->label],
        [$t('सन्दर्भ / बैंक कारोबार नम्बर', 'Reference / bank transaction no.'), $invoice->bill_number ?: ($pos['reference'] ?? null)],
        [$t('अवस्था', 'Status'), $status],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $ne ? 'ne' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->number }} — {{ $settings->business_name }}</title>
    <link href="{{ asset('admin/css/app.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/accounts.css') }}?v=3" rel="stylesheet">
    <style>
        body { background: #e9ecef; }
        .sheet { max-width: 760px; margin: 20px auto; background: #fff; padding: 32px; border: 1px solid #dee2e6; }
        .toolbar { max-width: 760px; margin: 16px auto 0; text-align: right; }
        .rc-title { color: #641920; font-weight: 700; margin: 0 0 4px; font-size: 20px; }
        .rc-table th { width: 42%; color: #5f4b52; font-weight: 600; }
        @media print {
            @page { margin: 12mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { border: 0; margin: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar px-2">
        <button onclick="window.close()" class="btn btn-secondary btn-sm">{{ $t('बन्द गर्नुहोस्', 'Close') }}</button>
        <button onclick="window.print()" class="btn btn-primary btn-sm">{{ $t('प्रिन्ट', 'Print') }}</button>
    </div>
    <div class="sheet acc-doc">
        <div class="doc-head">
            <div class="d-flex" style="gap:12px">
                @if ($logo)<img src="{{ $logo }}" alt="" style="width:60px;height:60px;object-fit:contain">@endif
                <div>
                    <strong style="font-size:17px">{{ $settings->business_name }}</strong><br>
                    @if ($settings->address){{ $settings->address }}<br>@endif
                    @if ($settings->phone){{ $settings->phone }}@endif
                    @if ($settings->tax_number)<br>{{ $t('प्यान नं.', 'PAN') }}: {{ $settings->tax_number }}@endif
                </div>
            </div>
            <div class="text-right">
                <p class="rc-title">{{ $income ? $t('आम्दानी विवरण', 'Income details') : $t('खर्च विवरण', 'Expense details') }}</p>
                <div>{{ $income ? $t('आम्दानी कारोबार नम्बर', 'Income transaction no.') : $t('खर्च कारोबार नम्बर', 'Expense transaction no.') }}: <strong>{{ $invoice->number }}</strong></div>
            </div>
        </div>

        <table class="table table-sm table-bordered rc-table">
            <tbody>
                @foreach ($rows as [$label, $value])
                    @continue($value === null || $value === '')
                    <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
                @endforeach
                @if (($pos['withheld'] ?? 0) > 0)
                    <tr><th>{{ $income ? $t('भुक्तानी दिनेले काटेको कर', 'Tax withheld by the payer') : $t('काटेको कर (TDS)', 'Tax deducted (TDS)') }}</th><td>{{ $settings->currency }} {{ money($pos['withheld'], false) }}</td></tr>
                @endif
                @if ($invoice->tax_amount > 0)
                    <tr><th>{{ $t('थपिएको कर', 'Tax added') }}</th><td>{{ $settings->currency }} {{ money($invoice->tax_amount, false) }}</td></tr>
                @endif
            </tbody>
        </table>

        @if ($invoice->note)
            <p class="mb-2"><span class="text-muted">{{ $t('कैफियत', 'Note') }}:</span> {!! nl2br(e($invoice->note)) !!}</p>
        @endif

        @if ($signs)
            <div class="sign" style="gap:14px">
                @foreach ($signs as $sign)
                    <div>{{ $signLabels[$sign] }}</div>
                @endforeach
            </div>
        @endif

        @if ($settings->footer_note)
            <p class="text-center text-muted small mt-4 mb-0">{{ $settings->footer_note }}</p>
        @endif
    </div>
    <script>
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    </script>
</body>
</html>
