<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->number }} — {{ $settings->business_name }}</title>
    <link href="{{ asset('admin/css/app.css') }}" rel="stylesheet">
    <link href="{{ asset('admin/css/accounts.css') }}?v=2" rel="stylesheet">
    <style>
        body { background: #e9ecef; }
        .sheet { max-width: 820px; margin: 20px auto; background: #fff; padding: 32px; border: 1px solid #dee2e6; }
        .toolbar { max-width: 820px; margin: 16px auto 0; text-align: right; }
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
        @if (! empty($preview))
            <div class="acc-preview-mark">{{ is_string($preview) ? $preview : __('Preview — not saved yet. Close this tab and save the form to keep it.') }}</div>
        @endif
        @include('accounts.invoices.document')
    </div>
    @if (empty($preview))
        <script>
            window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
        </script>
    @endif
</body>
</html>
