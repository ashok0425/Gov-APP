@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ __('Income & Expense Report') }} <small class="text-white-50">— {{ $period->label() }}</small></h5>
            <div class="acc-noprint">
                <a href="{{ route('accounts.reports.export', request()->query() + ['group' => $groupBy]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> {{ __('Excel') }}</a>
                <button type="button" onclick="window.print()" class="btn btn-light btn-sm"><i class="fas fa-print"></i> {{ __('Print') }}</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row acc-filter mb-1 acc-noprint">
                @include('accounts.partials.period-fields')
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Show') }}</label>
                    <select name="group" class="form-control">
                        @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $key => $text)
                            <option value="{{ $key }}" @selected($groupBy === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-auto mb-2 d-flex align-items-end">
                    <button class="btn btn-primary">{{ __('Show report') }}</button>
                </div>
            </form>

            <div class="acc-figures">
                <div><small>{{ __('Income') }}</small><strong>{{ money($summary['income']) }}</strong></div>
                <div><small>{{ __('Expense') }}</small><strong>{{ money($summary['expense']) }}</strong></div>
                <div><small>{{ $summary['net'] >= 0 ? __('Net profit') : __('Net loss') }}</small><strong class="{{ $summary['net'] < 0 ? 'text-danger' : '' }}">{{ money($summary['net']) }}</strong></div>
                <div><small>{{ __('Received') }}</small><strong>{{ money($summary['received']) }}</strong></div>
                <div><small>{{ __('Paid out') }}</small><strong>{{ money($summary['paid_out']) }}</strong></div>
            </div>

            <h6>{{ __(ucfirst($groupBy)) }}</h6>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-hover">
                    <thead>
                        <tr>
                            <th>{{ __('Period') }}</th>
                            <th class="num">{{ __('Income') }}</th>
                            <th class="num">{{ __('Expense') }}</th>
                            <th class="num">{{ __('Net') }}</th>
                            <th class="num">{{ __('Received') }}</th>
                            <th class="num">{{ __('Paid out') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($timeline as $row)
                            @php $empty = ! $row['income'] && ! $row['expense'] && ! $row['received'] && ! $row['paid_out']; @endphp
                            <tr class="{{ $empty ? 'text-muted' : '' }}">
                                <td class="text-nowrap">{{ $row['label'] }}</td>
                                <td class="num">{{ $row['income'] ? money($row['income'], false) : '-' }}</td>
                                <td class="num">{{ $row['expense'] ? money($row['expense'], false) : '-' }}</td>
                                <td class="num {{ $row['net'] < 0 ? 'text-danger' : '' }}">{{ $empty ? '-' : money($row['net'], false) }}</td>
                                <td class="num">{{ $row['received'] ? money($row['received'], false) : '-' }}</td>
                                <td class="num">{{ $row['paid_out'] ? money($row['paid_out'], false) : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-weight-bold">
                            <td>{{ __('Total') }}</td>
                            <td class="num">{{ money($timeline->sum('income'), false) }}</td>
                            <td class="num">{{ money($timeline->sum('expense'), false) }}</td>
                            <td class="num {{ $timeline->sum('net') < 0 ? 'text-danger' : '' }}">{{ money($timeline->sum('net'), false) }}</td>
                            <td class="num">{{ money($timeline->sum('received'), false) }}</td>
                            <td class="num">{{ money($timeline->sum('paid_out'), false) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="row">
                @foreach (['income' => [$incomeCategories, $topIncomeItems], 'expense' => [$expenseCategories, $topExpenseItems]] as $side => [$rows, $items])
                    <div class="col-lg-6">
                        <h6>{{ $side === 'income' ? __('Income by category') : __('Expense by category') }}</h6>
                        @php $sum = max(1, $rows->sum('amount')); @endphp
                        <table class="table table-sm mb-3">
                            <thead><tr><th>{{ __('Category') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">%</th></tr></thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr><td>{{ $row['name'] }}</td><td class="num">{{ money($row['amount'], false) }}</td><td class="num">{{ round($row['amount'] / $sum * 100, 1) }}</td></tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted">{{ __('Nothing in this period.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        @if ($items->isNotEmpty())
                            <table class="table table-sm mb-4">
                                <thead><tr><th>{{ __('Top items') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($items as $item)
                                        <tr>
                                            <td>{{ $item->description }}</td>
                                            <td class="num">{{ rtrim(rtrim(number_format($item->quantity, 2), '0'), '.') }}</td>
                                            <td class="num">{{ money($item->amount, false) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endforeach
            </div>
            <small class="text-muted">{{ __('Category amounts are before invoice discount and tax.') }}</small>
        </div>
    </div>
</div>
@endsection
