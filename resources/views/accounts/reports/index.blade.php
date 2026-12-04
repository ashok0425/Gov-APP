@extends('layout.master')
@php
    $show = $filters['show'] ?? null;
    $sideOf = fn ($type) => $type === 'supplier' || $type === 'expense' ? 'expense' : 'income';
    // Which columns the filter leaves room for.
    $showsIncome = ! $show || $show === 'income';
    $showsOut = ! $show || $show !== 'income';
    $outKinds = $show && $show !== 'income' ? [$show] : \App\Models\Invoice::KINDS;
    $kindTitles = ['expense' => __('Expenses'), 'purchase' => __('Purchases'), 'salary' => __('Staff salary'), 'asset' => __('Asset purchases')];
@endphp
@section('main-content')
<div class="container-fluid p-0">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-dark" style="gap:6px">
            <h5 class="card-title text-white mb-0">{{ __('Sales & Expense Report') }} <small class="text-white-50">— {{ $period->label() }}</small></h5>
            <div class="acc-noprint">
                <a href="{{ route('accounts.reports.export', request()->query() + ['group' => $groupBy]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> {{ __('Excel') }}</a>
                <button type="button" onclick="window.print()" class="btn btn-light btn-sm"><i class="fas fa-print"></i> {{ __('Print') }}</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row acc-filter mb-1 acc-noprint" id="reportFilters">
                @include('accounts.partials.period-fields')
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Show') }}</label>
                    <select name="show" class="form-control" data-show>
                        <option value="">{{ __('Everything') }}</option>
                        <option value="income" @selected($show === 'income')>{{ __('Sales') }}</option>
                        @foreach ($kindTitles as $kind => $title)
                            <option value="{{ $kind }}" @selected($show === $kind)>{{ $title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Party') }}</label>
                    <select name="party" class="form-control" data-filter-side>
                        <option value="">{{ __('All') }}</option>
                        @foreach ($parties->groupBy('type') as $type => $group)
                            <optgroup label="{{ \App\Models\Party::label($type, true) }}">
                                @foreach ($group as $party)
                                    <option value="{{ $party->id }}" data-side="{{ $sideOf($type) }}" @selected(($filters['party'] ?? null) == $party->id)>{{ $party->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                @if ($categories->isNotEmpty())
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Category') }}</label>
                    <select name="category" class="form-control" data-filter-side>
                        <option value="">{{ __('All') }}</option>
                        @foreach ($categories->groupBy('type') as $type => $group)
                            <optgroup label="{{ $type === 'income' ? __('Sales') : __('Expense & Purchase') }}">
                                @foreach ($group as $category)
                                    <option value="{{ $category->id }}" data-side="{{ $sideOf($type) }}" @selected(($filters['category'] ?? null) == $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Item') }}</label>
                    <select name="item" class="form-control" data-filter-side>
                        <option value="">{{ __('All') }}</option>
                        @foreach ($items->groupBy(fn ($item) => $item->category?->type) as $type => $group)
                            <optgroup label="{{ $type === 'income' ? __('Sales items') : __('Purchase items') }}">
                                @foreach ($group as $item)
                                    <option value="{{ $item->id }}" data-side="{{ $sideOf($type) }}" @selected(($filters['item'] ?? null) == $item->id)>{{ $item->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-6 col-md-2 mb-2">
                    <label>{{ __('Group by') }}</label>
                    <select name="group" class="form-control">
                        @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $key => $text)
                            <option value="{{ $key }}" @selected($groupBy === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-auto mb-2 d-flex align-items-end" style="gap:6px">
                    <button class="btn btn-primary">{{ __('Show report') }}</button>
                    @if ($filters)
                        <a href="{{ route('accounts.reports.index', request()->only(['period', 'from', 'to', 'group'])) }}" class="btn btn-light">{{ __('Clear filters') }}</a>
                    @endif
                </div>
            </form>

            <div class="acc-figures">
                @if ($showsIncome)
                    <div><small>{{ __('Sales') }}</small><strong>{{ money($summary['income']) }}</strong></div>
                @endif
                @if ($showsOut)
                    @foreach ($outKinds as $kind)
                        <div><small>{{ $kindTitles[$kind] }}</small><strong>{{ money($summary['by_kind'][$kind]) }}</strong></div>
                    @endforeach
                @endif
                @if (! $show)
                    <div><small>{{ $summary['net'] >= 0 ? __('Net profit') : __('Net loss') }}</small><strong class="{{ $summary['net'] < 0 ? 'text-danger' : '' }}">{{ money($summary['net']) }}</strong></div>
                @endif
                @if ($showsIncome)
                    <div><small>{{ __('Received') }}</small><strong>{{ money($summary['received']) }}</strong></div>
                @endif
                @if ($showsOut)
                    <div><small>{{ __('Paid out') }}</small><strong>{{ money($summary['paid_out']) }}</strong></div>
                @endif
            </div>

            <h6>{{ __(ucfirst($groupBy)) }}</h6>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-hover">
                    <thead>
                        <tr>
                            <th>{{ __('Period') }}</th>
                            @if ($showsIncome)<th class="num">{{ __('Sales') }}</th>@endif
                            @if ($showsOut)
                                @foreach ($outKinds as $kind)<th class="num">{{ $kindTitles[$kind] }}</th>@endforeach
                            @endif
                            @if (! $show)<th class="num">{{ __('Net') }}</th>@endif
                            @if ($showsIncome)<th class="num">{{ __('Received') }}</th>@endif
                            @if ($showsOut)<th class="num">{{ __('Paid out') }}</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($timeline as $row)
                            @php $empty = ! $row['income'] && ! $row['expense'] && ! $row['received'] && ! $row['paid_out']; @endphp
                            <tr class="{{ $empty ? 'text-muted' : '' }}">
                                <td class="text-nowrap">{{ $row['label'] }}</td>
                                @if ($showsIncome)<td class="num">{{ $row['income'] ? money($row['income'], false) : '-' }}</td>@endif
                                @if ($showsOut)
                                    @foreach ($outKinds as $kind)<td class="num">{{ $row['out_'.$kind] ? money($row['out_'.$kind], false) : '-' }}</td>@endforeach
                                @endif
                                @if (! $show)<td class="num {{ $row['net'] < 0 ? 'text-danger' : '' }}">{{ $empty ? '-' : money($row['net'], false) }}</td>@endif
                                @if ($showsIncome)<td class="num">{{ $row['received'] ? money($row['received'], false) : '-' }}</td>@endif
                                @if ($showsOut)<td class="num">{{ $row['paid_out'] ? money($row['paid_out'], false) : '-' }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-weight-bold">
                            <td>{{ __('Total') }}</td>
                            @if ($showsIncome)<td class="num">{{ money($timeline->sum('income'), false) }}</td>@endif
                            @if ($showsOut)
                                @foreach ($outKinds as $kind)<td class="num">{{ money($timeline->sum('out_'.$kind), false) }}</td>@endforeach
                            @endif
                            @if (! $show)<td class="num {{ $timeline->sum('net') < 0 ? 'text-danger' : '' }}">{{ money($timeline->sum('net'), false) }}</td>@endif
                            @if ($showsIncome)<td class="num">{{ money($timeline->sum('received'), false) }}</td>@endif
                            @if ($showsOut)<td class="num">{{ money($timeline->sum('paid_out'), false) }}</td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="row">
                @foreach (['income' => [$incomeCategories, $topIncomeItems], 'expense' => [$expenseCategories, $topExpenseItems]] as $side => [$rows, $topItems])
                    @continue($side === 'income' ? ! $showsIncome : ! $showsOut)
                    <div class="col-lg-6">
                        <h6>{{ $side === 'income' ? __('Sales by category') : __('Money out by category') }}</h6>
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
                        @if ($topItems->isNotEmpty())
                            <table class="table table-sm mb-4">
                                <thead><tr><th>{{ __('Top items') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($topItems as $item)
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

            <h6 class="mt-2">{{ __('Entries') }} <small class="text-muted">({{ $moreEntries ? __('latest :count — Excel has them all', ['count' => $entries->count()]) : $entries->count() }})</small></h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-hover">
                    <thead>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Number') }}</th>
                            <th>{{ __('Party') }}</th>
                            <th class="num">{{ __('Total') }}</th>
                            <th class="num">{{ __('Paid') }}</th>
                            <th class="num">{{ __('Due') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($entries as $entry)
                            <tr>
                                <td class="text-nowrap">{{ bs_date($entry->date) }}</td>
                                <td><span class="badge {{ $entry->type === 'income' ? 'badge-success' : ($entry->kind === 'purchase' ? 'badge-info' : ($entry->kind === 'salary' ? 'badge-primary' : 'badge-secondary')) }}">{{ \App\Models\Invoice::kindLabel($entry->type, $entry->kind) }}</span></td>
                                <td><a href="{{ route('accounts.invoices.show', $entry) }}">{{ $entry->number }}</a></td>
                                <td>{{ $entry->party?->name ?? __('Walk-in') }}</td>
                                <td class="num">{{ money($entry->total, false) }}</td>
                                <td class="num">{{ money($entry->paid, false) }}</td>
                                <td class="num {{ $entry->due > 0 ? 'text-danger' : '' }}">{{ money($entry->due, false) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">{{ __('Nothing in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <small class="text-muted">{{ __('Category amounts are before invoice discount and tax. With a category or item picked, amounts count only those lines.') }}</small>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    // Picking "Income" or a kind of money out hides the parties, categories
    // and items of the other side.
    var form = document.getElementById('reportFilters');
    var show = form.querySelector('[data-show]');
    function sync() {
        var side = show.value === '' ? null : (show.value === 'income' ? 'income' : 'expense');
        form.querySelectorAll('[data-filter-side] option[data-side]').forEach(function (option) {
            var hide = side && option.dataset.side !== side;
            option.hidden = hide;
            option.disabled = hide;
            if (hide && option.selected) option.closest('select').value = '';
        });
    }
    show.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
@endsection
