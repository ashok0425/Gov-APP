@extends('layout.master')
{{-- One report from the reports page as a table: the period, the rows and totals, print and CSV. --}}
@php
    $ne = str_starts_with(app()->getLocale(), 'ne');
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncrept table{width:100%;border-collapse:collapse;font-size:14px;background:#fff}
.ncrept th,.ncrept td{border-bottom:1px solid #eadde3;padding:7px 9px;text-align:left}
.ncrept th{color:#581e2b;background:#f7eff2}
.ncrept .n{text-align:right;white-space:nowrap}
.ncrept tfoot td{font-weight:700;background:#fbf6f8}
.ncrept .tools{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 10px}
.ncrept .scroll{overflow:auto}
@media print{#sidebar,.navbar,.ncrept .tools,.ncrept form,.pos-intro .top-actions{display:none!important}}
</style>
<div class="ncpos ncbill ncrept">
    <section class="pos-intro">
        <div>
            <h1>{{ $ne ? $report[1] : $report[2] }}</h1>
            <p>{{ $ne ? $report[3] : $report[2] }} · {{ $period->label() }}</p>
        </div>
        <div class="top-actions"><a href="{{ route('accounts.reports.hub') }}"><button type="button">{{ $ne ? '← प्रतिवेदन' : '← Reports' }}</button></a></div>
    </section>
    <div class="wrapb">
        <form method="GET" class="row acc-filter bcard" style="margin:0 0 12px;padding:12px">
            @include('accounts.partials.period-fields')
            <div class="col-auto mb-2 align-self-end"><button class="primary">{{ $ne ? 'हेर्नुहोस्' : 'Show' }}</button></div>
        </form>
        <div class="tools">
            <button type="button" onclick="window.print()">{{ $ne ? 'प्रिन्ट' : 'Print' }}</button>
            <button type="button" id="csv">{{ $ne ? 'CSV निकाल्नुहोस्' : 'Export CSV' }}</button>
            <span class="field-hint" style="align-self:center">{{ $ne ? 'अभिलेख' : 'Records' }}: {{ $rows->count() }}</span>
        </div>
        @if ($note)<p class="field-hint">{{ $note }}</p>@endif
        <div class="scroll bcard" style="padding:0">
            <table id="reportTable">
                <thead><tr>@foreach ($heads as $i => $h)<th class="{{ in_array($i, $money, true) ? 'n' : '' }}">{{ $ne ? $h[0] : $h[1] }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>@foreach ($row as $i => $cell)<td class="{{ in_array($i, $money, true) ? 'n' : '' }}">{{ in_array($i, $money, true) ? money($cell, false) : $cell }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($heads) }}" style="text-align:center;color:#85727a">{{ $ne ? 'यो अवधिमा अभिलेख छैन।' : 'Nothing in this period.' }}</td></tr>
                    @endforelse
                </tbody>
                @if ($money && $rows->isNotEmpty())
                    <tfoot><tr>@foreach ($heads as $i => $h)<td class="{{ in_array($i, $money, true) ? 'n' : '' }}">{{ $i === 0 ? ($ne ? 'जम्मा' : 'Total') : (in_array($i, $money, true) ? money($rows->sum(fn ($r) => (float) $r[$i]), false) : '') }}</td>@endforeach</tr></tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.body.classList.add('ncpos-page');
document.getElementById('csv').onclick = function () {
    const rows = [...document.querySelectorAll('#reportTable tr')].map(tr => [...tr.children].map(td => td.textContent.trim()));
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(v) ? "'" + v : v).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + rows.map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = @json($key) + '-report.csv'; a.click();
};
</script>
@endpush
