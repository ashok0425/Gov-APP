@extends('layout.master')
{{-- ट्रायल ब्यालेन्स: every account with a balance or movement — opening, this period, closing — in debit and credit columns that must agree. --}}
@php
    $t = fn ($ne, $en) => str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
    $dr = fn ($n) => $n > 0.004 ? money($n, false) : '';
    $cr = fn ($n) => $n < -0.004 ? money(-$n, false) : '';
    $sum = ['od' => $rows->sum(fn ($r) => max(0, $r['opening'])), 'oc' => $rows->sum(fn ($r) => max(0, -$r['opening'])), 'd' => $rows->sum('debit'), 'c' => $rows->sum('credit'), 'cd' => $rows->sum(fn ($r) => max(0, $r['closing'])), 'cc' => $rows->sum(fn ($r) => max(0, -$r['closing']))];
    $agrees = abs($sum['cd'] - $sum['cc']) < 0.01;
@endphp
@section('main-content')
@include('accounts.ledger.style')
<div class="ncpos ncbill nclg">
    <section class="pos-intro">
        <div>
            <h1>{{ $t('ट्रायल ब्यालेन्स', 'Trial balance') }}</h1>
            <p>{{ $period->label() }}</p>
        </div>
        <div class="top-actions">
            <a href="{{ route('accounts.ledger.index') }}">{{ $t('खाता सूची', 'Chart of accounts') }}</a>
            <button type="button" onclick="window.print()">{{ $t('प्रिन्ट / PDF', 'Print / PDF') }}</button>
        </div>
    </section>
    <div class="wrapb">
        <div class="metrics">
            <div class="metric"><label>{{ $t('जम्मा डेबिट', 'Total debit') }}</label><strong>{{ money($sum['cd'], false) }}</strong></div>
            <div class="metric"><label>{{ $t('जम्मा क्रेडिट', 'Total credit') }}</label><strong>{{ money($sum['cc'], false) }}</strong></div>
            <div class="metric {{ $agrees ? 'received' : '' }}"><label>{{ $t('अवस्था', 'Status') }}</label><strong>{{ $agrees ? $t('मिलेको ✓', 'Agrees ✓') : $t('फरक छ', 'Differs') }}</strong></div>
        </div>
        <section class="bcard">
            <form method="GET" class="filters"><div class="row">@include('accounts.partials.period-fields')</div><button class="rowbtn" style="min-height:38px">{{ $t('हेर्नुहोस्', 'Show') }}</button></form>
            <div class="scroll">
                <table class="led">
                    <thead>
                        <tr><th rowspan="2">{{ $t('खाता', 'Account') }}</th><th colspan="2" style="text-align:center">{{ $t('सुरु मौज्दात', 'Opening') }}</th><th colspan="2" style="text-align:center">{{ $t('यस अवधि', 'This period') }}</th><th colspan="2" style="text-align:center">{{ $t('अन्तिम मौज्दात', 'Closing') }}</th></tr>
                        <tr><th class="n">{{ $t('डेबिट', 'Debit') }}</th><th class="n">{{ $t('क्रेडिट', 'Credit') }}</th><th class="n">{{ $t('डेबिट', 'Debit') }}</th><th class="n">{{ $t('क्रेडिट', 'Credit') }}</th><th class="n">{{ $t('डेबिट', 'Debit') }}</th><th class="n">{{ $t('क्रेडिट', 'Credit') }}</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a href="{{ route('accounts.ledger.show', $row['account']) }}">{{ $row['account']->code }} — {{ __($row['account']->name) }}</a></td>
                            <td class="n">{{ $dr($row['opening']) }}</td><td class="n">{{ $cr($row['opening']) }}</td>
                            <td class="n">{{ $row['debit'] > 0 ? money($row['debit'], false) : '' }}</td><td class="n">{{ $row['credit'] > 0 ? money($row['credit'], false) : '' }}</td>
                            <td class="n">{{ $dr($row['closing']) }}</td><td class="n">{{ $cr($row['closing']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">{{ $t('यस अवधिमा केही चढेको छैन।', 'Nothing posted in this period.') }}</td></tr>
                    @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>{{ $t('जम्मा', 'Total') }}</td>
                            <td class="n">{{ money($sum['od'], false) }}</td><td class="n">{{ money($sum['oc'], false) }}</td>
                            <td class="n">{{ money($sum['d'], false) }}</td><td class="n">{{ money($sum['c'], false) }}</td>
                            <td class="n">{{ money($sum['cd'], false) }}</td><td class="n">{{ money($sum['cc'], false) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
@push('scripts')<script>document.body.classList.add('ncpos-page');</script>@endpush
