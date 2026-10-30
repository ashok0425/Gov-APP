<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Wage payment voucher') }} — {{ $settings->business_name }}</title>
    <link href="{{ asset('admin/css/app.css') }}" rel="stylesheet">
    <style>
        body { background: #e9ecef; }
        .sheet { max-width: 900px; margin: 20px auto; background: #fff; padding: 32px; border: 1px solid #dee2e6; }
        .toolbar { max-width: 900px; margin: 16px auto 0; text-align: right; }
        .voucher th, .voucher td { border: 1px solid #333 !important; padding: 6px 8px; }
        .voucher .sign { width: 170px; height: 42px; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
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
        <button onclick="window.close()" class="btn btn-secondary btn-sm">{{ __('Close') }}</button>
        <button onclick="window.print()" class="btn btn-primary btn-sm">{{ __('Print') }}</button>
    </div>
    <div class="sheet">
        <h3 class="text-center mb-1">{{ $settings->business_name }}</h3>
        @if ($settings->address)<p class="text-center mb-1">{{ $settings->address }}</p>@endif
        <h4 class="text-center mb-4">{{ __('Labour attendance and wage payment voucher') }}</h4>

        <table class="table voucher">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Worker') }}</th>
                    <th>{{ __('Work') }}</th>
                    <th class="num">{{ __('Rate') }}</th>
                    <th class="num">{{ __('Days') }}</th>
                    <th class="num">{{ __('Wage') }}</th>
                    <th>{{ __('Signature / thumbprint') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td class="text-nowrap">{{ $entry->date->format('Y-m-d') }}</td>
                        <td>{{ $entry->worker }}</td>
                        <td>{{ $entry->work }}</td>
                        <td class="num">{{ money($entry->rate, false) }}</td>
                        <td class="num">{{ $entry->days + 0 }}</td>
                        <td class="num">{{ money($entry->amount, false) }}</td>
                        <td class="sign"></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center">{{ __('No attendance yet.') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="6" class="num">{{ __('Total') }}</th>
                    <th class="num">{{ money($entries->sum('amount'), false) }}</th>
                    <th></th>
                </tr>
            </tfoot>
        </table>

        <div class="row text-center" style="margin-top:70px">
            <div class="col-4"><div class="border-top pt-1">{{ __('Prepared by') }}</div></div>
            <div class="col-4"><div class="border-top pt-1">{{ __('Treasurer') }}</div></div>
            <div class="col-4"><div class="border-top pt-1">{{ __('Chairperson') }}</div></div>
        </div>
    </div>
    <script>
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    </script>
</body>
</html>
