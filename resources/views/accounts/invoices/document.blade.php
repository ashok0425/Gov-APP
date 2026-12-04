{{-- The invoice as it is handed over: on the invoice page, the print copy
     and the previews alike. Needs $invoice and $settings; $logoUrl, when
     given, stands in for the saved logo (a settings preview's upload). --}}
@php
    $isIncome = $invoice->type === 'income';
    $logo = ($logoUrl ?? null) ?: ($settings->logo ? getImage($settings->logo) : null);
    $logo = $logo ?: (cms('logo') ? getImage(cms('logo')) : null);
    $partyLabel = \App\Models\Party::label($isIncome ? 'customer' : 'supplier');
    // Which page the bill belongs to: its signature lines and wording follow the reference's.
    $billSide = \App\Http\Controllers\Accounts\BillController::isBill($invoice) ? \App\Http\Controllers\Accounts\BillController::sideOf($invoice) : null;
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $signLines = [
        'sales' => $ne ? ['तयार गर्ने', 'स्वीकृत गर्ने', 'सामान बुझ्ने', 'रकम बुझ्ने', 'रकम बुझाउने'] : ['Prepared by', 'Approved by', 'Goods received by', 'Amount received by', 'Amount paid by'],
        'purchases' => $ne ? ['तयार गर्ने', 'स्वीकृत गर्ने', 'सामान बुझ्ने', 'भुक्तानी गर्ने', 'रकम बुझ्ने'] : ['Prepared by', 'Approved by', 'Goods received by', 'Paid by', 'Payment received by'],
    ][$billSide] ?? [__('Received by'), __('Authorised signature')];
@endphp
<div class="acc-doc">
    @if ($invoice->exists && $invoice->is_saved)
        <div class="acc-preview-mark">{{ $ne ? 'जारी गर्न बाँकी — यो बिल अझै जारी भएको छैन।' : 'Awaiting issue — this bill has not been issued yet.' }}</div>
    @endif
    <div class="doc-head">
        <div class="d-flex" style="gap:12px">
            @if ($logo)
                <img src="{{ $logo }}" alt="" style="width:60px;height:60px;object-fit:contain">
            @endif
            <div>
                <strong style="font-size:17px">{{ $settings->business_name }}</strong><br>
                @if ($settings->address){{ $settings->address }}<br>@endif
                @if ($settings->phone){{ __('Phone') }}: {{ $settings->phone }}@endif
                @if ($settings->email)&nbsp; {{ $settings->email }}@endif
                @if ($settings->tax_number)<br>{{ __('PAN / VAT') }}: {{ $settings->tax_number }}@endif
            </div>
        </div>
        <div class="text-right">
            <h2>{{ $isIncome ? ($settings->bill_title ? mb_strtoupper(__($settings->bill_title)) : __('INVOICE')) : __('BILL / PURCHASE') }}</h2>
            <table class="table table-sm table-borderless mb-0 ml-auto" style="width:auto">
                <tr><td class="py-0 text-muted">{{ __('Number') }}</td><td class="py-0"><strong>{{ $invoice->number }}</strong></td></tr>
                @if ($invoice->bill_number)
                    <tr><td class="py-0 text-muted">{{ $billSide === 'sales' ? ($ne ? 'अर्डर/सन्दर्भ नं.' : 'Order / reference no.') : __('Supplier bill no.') }}</td><td class="py-0">{{ $invoice->bill_number }}</td></tr>
                @endif
                <tr><td class="py-0 text-muted">{{ __('Date') }}</td><td class="py-0">{{ bs_date($invoice->date) }}</td></tr>
                @if ($invoice->due_date)
                    <tr><td class="py-0 text-muted">{{ __('Due date') }}</td><td class="py-0">{{ bs_date($invoice->due_date) }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    <div class="mb-3">
        <span class="text-muted">{{ $isIncome ? __('Bill to') : __('From') }}:</span>
        @if ($invoice->party)
            <strong>{{ $invoice->party->name }}</strong>
            @if ($invoice->party->code) ({{ $invoice->party->code }})@endif
            @if ($invoice->party->address)<br>{{ $invoice->party->address }}@endif
            @if ($invoice->party->phone)<br>{{ $invoice->party->phone }}@endif
            @if ($invoice->party->tax_number)<br>{{ __('PAN / VAT') }}: {{ $invoice->party->tax_number }}@endif
        @else
            {{ __('Walk-in') }}
        @endif
    </div>

    <table class="table table-sm table-bordered">
        <thead class="thead-light">
            <tr>
                <th style="width:40px">{{ __('S.N.') }}</th>
                <th>{{ __('Description') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                <th class="num">{{ __('Rate') }}</th>
                <th class="num">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoice->lines as $line)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format($line->quantity, 2), '0'), '.') }}</td>
                    <td class="num">{{ money($line->rate, false) }}</td>
                    <td class="num">{{ money($line->amount, false) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted">—</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><td colspan="4" class="text-right">{{ __('Subtotal') }}</td><td class="num">{{ money($invoice->subtotal, false) }}</td></tr>
            @if ($invoice->discount > 0)
                <tr><td colspan="4" class="text-right">{{ __('Discount') }}</td><td class="num">-{{ money($invoice->discount, false) }}</td></tr>
            @endif
            @if ($invoice->tax_amount > 0)
                {{-- A VAT bill shows what the tax was charged on, as the reference's bill does. --}}
                <tr><td colspan="4" class="text-right">{{ __('Taxable amount') }}</td><td class="num">{{ money(round($invoice->total - $invoice->tax_amount, 2), false) }}</td></tr>
                <tr><td colspan="4" class="text-right">{{ is_string($invoice->pos['tax'] ?? null) && $invoice->pos['tax'] !== '' ? $invoice->pos['tax'] : __('Tax / VAT').' ('.rtrim(rtrim(number_format($invoice->tax_percent, 2), '0'), '.').'%)' }}</td><td class="num">{{ money($invoice->tax_amount, false) }}</td></tr>
            @endif
            <tr class="font-weight-bold"><td colspan="4" class="text-right">{{ __('Total') }} ({{ $settings->currency }})</td><td class="num">{{ money($invoice->total, false) }}</td></tr>
            <tr><td colspan="4" class="text-right">{{ __('Paid') }}</td><td class="num">{{ money($invoice->paid, false) }}</td></tr>
            <tr class="font-weight-bold"><td colspan="4" class="text-right">{{ __('Balance due') }}</td><td class="num">{{ money($invoice->due, false) }}</td></tr>
        </tfoot>
    </table>

    {{-- Each instalment, on paper too. The invoice page shows its own,
         fuller history and passes withHistory = false. --}}
    @if (($withHistory ?? true) && $invoice->relationLoaded('payments') && $invoice->payments->isNotEmpty())
        <p class="mb-1"><strong>{{ __('Payment history') }}</strong></p>
        <table class="table table-sm table-bordered mb-3">
            <thead class="thead-light">
                <tr><th>{{ __('Date') }}</th><th>{{ __('Method') }}</th><th>{{ __('Reference') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Balance due') }}</th></tr>
            </thead>
            <tbody>
                @php $runningPaid = 0; @endphp
                @foreach ($invoice->payments as $payment)
                    @php $runningPaid += $payment->amount; @endphp
                    <tr>
                        <td>{{ bs_date($payment->date) }}</td>
                        <td>{{ __(ucfirst($payment->method)) }}</td>
                        <td>{{ $payment->reference }}</td>
                        <td class="num">{{ money($payment->amount, false) }}</td>
                        <td class="num">{{ money(max(0, $invoice->total - $runningPaid), false) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($invoice->note)
        <p class="mb-2"><span class="text-muted">{{ __('Note') }}:</span> {!! nl2br(e($invoice->note)) !!}</p>
    @endif
    @if ($settings->terms)
        <p class="mb-2 small"><span class="text-muted">{{ __('Terms & conditions') }}:</span><br>{!! nl2br(e($settings->terms)) !!}</p>
    @endif

    @if ($settings->show_signature)
        <div class="sign" @if (count($signLines) > 2) style="gap:14px" @endif>
            @foreach ($signLines as $sign)
                <div>{{ $sign }}</div>
            @endforeach
        </div>
    @endif

    @if ($settings->footer_note)
        <p class="text-center text-muted small mt-4 mb-0">{{ $settings->footer_note }}</p>
    @endif
</div>
