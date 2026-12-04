@extends('layout.master')
{{-- One voucher on its own page (the ledger links here): its details, debit and credit lines, links and signature lines, ready to print. --}}
@php
    $t = fn ($ne, $en) => str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
    $types = ['receipt' => ['प्राप्ति', 'Receipt'], 'payment' => ['भुक्तानी', 'Payment'], 'journal' => ['जर्नल', 'Journal'], 'contra' => ['स्थानान्तरण', 'Transfer']];
    $states = ['posted' => ['सुरक्षित / लागू', 'Posted'], 'draft' => ['मस्यौदा', 'Draft'], 'reversed' => ['उल्ट्याइएको', 'Reversed'], 'cancelled' => ['रद्द गरिएको', 'Cancelled']];
    $agreement = $voucher->agreement ? trim(($voucher->agreement->reference ? $voucher->agreement->reference.' · ' : '').$voucher->agreement->title) : null;
    $info = array_filter([
        $t('कारोबार मिति', 'Transaction date') => $voucher->date ? bs_date($voucher->date).' ('.$voucher->date->toDateString().')' : null,
        $t('व्यक्ति / संस्था', 'Party') => $voucher->party?->name,
        $t('सन्दर्भ नम्बर', 'Reference') => $voucher->reference,
        $t('विवरण', 'Description') => $voucher->narration,
        $t('निर्णय', 'Decision') => $voucher->minute?->label,
        $t('सम्झौता', 'Agreement') => $agreement,
        $t('सन्दर्भको विवरण', 'Reference details') => $voucher->reference_note,
        $t('अवस्था', 'Status') => $t(...($states[$voucher->status] ?? [$voucher->status, $voucher->status])),
        $t('उल्ट्याउनुको कारण', 'Reversal reason') => $voucher->reversal_reason,
        $t('तयार गर्ने', 'Prepared by') => $voucher->creator?->name,
    ]);
@endphp
@section('main-content')
@include('accounts.ledger.style')
<div class="ncpos ncbill nclg">
    <section class="pos-intro">
        <div>
            <h1>{{ $t(...($types[$voucher->type] ?? [$voucher->type, $voucher->type])) }} {{ $t('भौचर', 'voucher') }} · {{ $voucher->number }}</h1>
        </div>
        <div class="top-actions">
            <a href="{{ route('accounts.vouchers.index') }}">{{ $t('भौचर', 'Vouchers') }}</a>
            <button type="button" onclick="window.print()">{{ $t('प्रिन्ट', 'Print') }}</button>
        </div>
    </section>
    <div class="wrapb">
        <section class="bcard">
            <dl class="info">@foreach ($info as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach</dl>
            <div class="scroll" style="margin-top:12px">
                <table class="led">
                    <thead><tr><th>{{ $t('खाता', 'Account') }}</th><th class="n">{{ $t('डेबिट', 'Debit') }}</th><th class="n">{{ $t('क्रेडिट', 'Credit') }}</th></tr></thead>
                    <tbody>
                    @foreach ($voucher->entries as $entry)
                        <tr>
                            <td>@if ($entry->account)<a href="{{ route('accounts.ledger.show', $entry->account) }}">{{ $entry->account->code }} · {{ __($entry->account->name) }}</a>@endif</td>
                            <td class="n">{{ $entry->debit > 0 ? money($entry->debit, false) : '' }}</td>
                            <td class="n">{{ $entry->credit > 0 ? money($entry->credit, false) : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td>{{ $t('जम्मा', 'Total') }}</td><td class="n">{{ money($voucher->entries->sum('debit'), false) }}</td><td class="n">{{ money($voucher->entries->sum('credit'), false) }}</td></tr></tfoot>
                </table>
            </div>
            @foreach ($voucher->files ?? [] as $file)<p><a href="{{ asset('storage/'.$file['path']) }}" target="_blank">📎 {{ $file['name'] }}</a></p>@endforeach
            <div class="signs"><span>{{ $t('तयार गर्ने', 'Prepared by') }}</span><span>{{ $t('जाँच्ने / स्वीकृत गर्ने', 'Checked / approved by') }}</span></div>
        </section>
    </div>
</div>
@endsection
@push('scripts')<script>document.body.classList.add('ncpos-page');</script>@endpush
