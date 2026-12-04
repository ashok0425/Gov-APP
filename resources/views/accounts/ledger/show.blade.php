@extends('layout.master')
{{-- One account's ledger (खाता बही) for a period: opening, each entry with its running balance, closing. --}}
@php
    $t = fn ($ne, $en) => str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
    $types = ['asset' => ['सम्पत्ति', 'Asset'], 'liability' => ['दायित्व', 'Liability'], 'equity' => ['पूँजी / कोष', 'Capital / fund'], 'income' => ['आम्दानी', 'Income'], 'expense' => ['खर्च', 'Expense']];
    $drcr = fn ($n) => abs($n) < 0.005 ? '0.00' : money(abs($n), false).' '.($n > 0 ? $t('डे.', 'Dr') : $t('क्रे.', 'Cr'));
@endphp
@section('main-content')
@include('accounts.ledger.style')
<div class="ncpos ncbill nclg">
    <section class="pos-intro">
        <div>
            <h1>{{ $account->code }} — {{ __($account->name) }}</h1>
            <p>{{ $t(...($types[$account->type] ?? [$account->type, $account->type])) }} · {{ $t('खाता बही', 'General ledger') }} · {{ $period->label() }}</p>
        </div>
        <div class="top-actions">
            <a href="{{ route('accounts.ledger.index') }}">{{ $t('खाता सूची', 'Chart of accounts') }}</a>
            <button type="button" onclick="window.print()">{{ $t('प्रिन्ट', 'Print') }}</button>
        </div>
    </section>
    <div class="wrapb">
        <div class="metrics">
            <div class="metric"><label>{{ $t('सुरु मौज्दात', 'Opening balance') }}</label><strong>{{ $drcr($statement['opening']) }}</strong></div>
            <div class="metric"><label>{{ $t('यस अवधिमा डेबिट / क्रेडिट', 'Debit / credit this period') }}</label><strong>{{ money($statement['lines']->sum('debit'), false) }} / {{ money($statement['lines']->sum('credit'), false) }}</strong></div>
            <div class="metric received"><label>{{ $t('अन्तिम मौज्दात', 'Closing balance') }}</label><strong>{{ $drcr($statement['closing']) }}</strong></div>
        </div>
        <section class="bcard">
            <form method="GET" class="filters"><div class="row">@include('accounts.partials.period-fields')</div><button class="rowbtn" style="min-height:38px">{{ $t('हेर्नुहोस्', 'Show') }}</button></form>
            <div class="scroll">
                <table class="led">
                    <thead><tr><th>{{ $t('मिति', 'Date') }}</th><th>{{ $t('विवरण', 'Particulars') }}</th><th class="n">{{ $t('डेबिट', 'Debit') }}</th><th class="n">{{ $t('क्रेडिट', 'Credit') }}</th><th class="n">{{ $t('मौज्दात', 'Balance') }}</th></tr></thead>
                    <tbody>
                        <tr class="group"><th></th><th>{{ $t('सुरु मौज्दात', 'Opening balance') }}</th><th></th><th></th><th class="n">{{ $drcr($statement['opening']) }}</th></tr>
                        @forelse ($statement['lines'] as $line)
                            <tr>
                                <td>{{ $line['date'] ? bs_date($line['date']) : '—' }}</td>
                                <td>@if ($line['url'])<a href="{{ $line['url'] }}">{{ $line['label'] }}</a>@else{{ $line['label'] }}@endif <small class="muted">· {{ __($line['group']) }}</small></td>
                                <td class="n">{{ $line['debit'] > 0 ? money($line['debit'], false) : '' }}</td>
                                <td class="n">{{ $line['credit'] > 0 ? money($line['credit'], false) : '' }}</td>
                                <td class="n">{{ $drcr($line['balance']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="muted" style="text-align:center;padding:24px">{{ $t('यस अवधिमा केही चढेको छैन।', 'Nothing posted in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td></td><td>{{ $t('अन्तिम मौज्दात', 'Closing balance') }}</td><td class="n">{{ money($statement['lines']->sum('debit'), false) }}</td><td class="n">{{ money($statement['lines']->sum('credit'), false) }}</td><td class="n">{{ $drcr($statement['closing']) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
@push('scripts')<script>document.body.classList.add('ncpos-page');</script>@endpush
