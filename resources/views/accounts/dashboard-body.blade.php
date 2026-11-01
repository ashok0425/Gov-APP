{{-- The books' part of the dashboard: the period's figures, charts and lists.
     Included by the dashboard under the day's summary. --}}
@php
    // Only the parts of the books this office uses.
    $uses = fn ($module) => \App\Models\Office::uses($module);
@endphp
<div class="container-fluid p-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:8px">
        <h3 class="mb-0 h5">{{ __('This period') }} <small class="text-muted">— {{ $period->label() }}</small></h3>
        <form method="GET" class="d-flex flex-wrap align-items-center acc-filter" style="gap:6px">
            <select name="period" class="form-control form-control-sm" style="width:auto" onchange="this.form.submit()">
                @foreach (\App\Support\Accounts\Period::presetLabels() as $key => $label)
                    <option value="{{ $key }}" @selected($period->preset === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
            @canany(['income:create', 'expense:create'])
                @if ($uses('income') && auth()->user()->can('income:create'))
                    <a href="{{ route('accounts.invoices.create', ['type' => 'income']) }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> {{ __('Sales') }}</a>
                @endif
                @if ($uses('expense') && auth()->user()->can('expense:create'))
                    <a href="{{ route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'expense']) }}" class="btn btn-danger btn-sm"><i class="fas fa-plus"></i> {{ __('Expense') }}</a>
                    <a href="{{ route('accounts.invoices.create', ['type' => 'expense', 'kind' => 'purchase']) }}" class="btn btn-warning btn-sm"><i class="fas fa-plus"></i> {{ __('Purchase') }}</a>
                @endif
            @endcanany
        </form>
    </div>

    <div class="row">
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0">
                <a href="{{ route('accounts.invoices.index', ['type' => 'income', 'period' => $period->preset]) }}" class="card-body text-dark text-decoration-none d-block">
                    <small class="text-muted">{{ __('Sales') }}</small>
                    <h4 class="mb-0 mt-1">{{ money($summary['income']) }}</h4>
                    <small class="text-muted">{{ __('Received') }}: {{ money($summary['received']) }}</small>
                </a>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0">
                <a href="{{ route('accounts.invoices.index', ['type' => 'expense', 'period' => $period->preset]) }}" class="card-body text-dark text-decoration-none d-block">
                    <small class="text-muted">{{ __('Expense') }}</small>
                    <h4 class="mb-0 mt-1">{{ money($summary['expense']) }}</h4>
                    <small class="text-muted">{{ __('Paid out') }}: {{ money($summary['paid_out']) }}</small>
                </a>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <small class="text-muted">{{ $summary['net'] >= 0 ? __('Net profit') : __('Net loss') }}</small>
                    <h4 class="mb-0 mt-1 {{ $summary['net'] < 0 ? 'text-danger' : '' }}">{{ money($summary['net']) }}</h4>
                    <small class="text-muted">{{ __('Cash flow') }}: {{ money($summary['cash_flow']) }}</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0">
                <a href="{{ $uses('income') && $uses('customers') ? route('accounts.parties.index', ['type' => 'customer', 'due' => 'due']) : '#' }}" class="card-body text-dark text-decoration-none d-block">
                    <small class="text-muted">{{ __('To receive') }}</small>
                    <h4 class="mb-0 mt-1">{{ money($outstanding['receivable']) }}</h4>
                    <small class="text-muted">{{ __('To pay') }}: {{ money($outstanding['payable']) }}</small>
                </a>
            </div>
        </div>
    </div>

    @if ($watch || $funds)
    <div class="row">
        @if ($watch)
        <div class="{{ $funds ? 'col-xl-7' : 'col-12' }}">
            <div class="card">
                <div class="card-header"><i class="fas fa-shield-alt"></i> {{ __('Watch list') }} <small class="text-muted">— {{ __('money out of the cash book, not yet accounted for') }}</small></div>
                <div class="card-body">
                    <div class="row">
                        @foreach ($watch as $label => [$amount, $tone, $path])
                            <div class="col-6 col-md-4 mb-2">
                                <a href="{{ route("accounts.{$path}.index") }}" class="d-block border rounded p-2 text-decoration-none text-dark">
                                    <small class="text-muted">{{ __($label) }}</small>
                                    <div class="h5 mb-0 text-{{ $tone }}">{{ money($amount) }}</div>
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        @endif
        @if ($funds)
        <div class="{{ $watch ? 'col-xl-5' : 'col-12' }}">
            <div class="card">
                <div class="card-header d-flex justify-content-between">
                    <span><i class="fas fa-percentage"></i> {{ __('Fund split') }}</span>
                    <a href="{{ route('accounts.funds.index', ['period' => $period->preset]) }}" class="small">{{ __('View all') }}</a>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($funds['funds'] as $fund)
                            <tr><td>{{ $fund['name'] }} <small class="text-muted">{{ $fund['percent'] + 0 }}%</small></td><td class="num">{{ money($fund['amount']) }}</td></tr>
                        @empty
                            <tr><td class="text-muted text-center">{{ __('No funds set up yet.') }}</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif

    <div class="row">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>{{ __('Sales vs expense') }} — {{ __('Last 12 months') }}</span>
                </div>
                <div class="card-body">
                    <div style="position:relative;height:280px"><canvas id="accChart" role="img" aria-label="{{ __('Sales vs expense') }}"></canvas></div>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            @if ($uses('categories'))
            <div class="card">
                <div class="card-header">{{ __('Sales by category') }}</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($incomeCategories as $row)
                            <tr><td>{{ $row['name'] }}</td><td class="num">{{ money($row['amount']) }}</td></tr>
                        @empty
                            <tr><td class="text-muted text-center">{{ __('Nothing in this period.') }}</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header">{{ __('Expense by category') }}</div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($expenseCategories as $row)
                            <tr><td>{{ $row['name'] }}</td><td class="num">{{ money($row['amount']) }}</td></tr>
                        @empty
                            <tr><td class="text-muted text-center">{{ __('Nothing in this period.') }}</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
            @endif
        </div>
    </div>

    <div class="row">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-header">{{ __('Recent transactions') }}</div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Name') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                        <tbody>
                            @forelse ($recent as $invoice)
                                <tr>
                                    <td><a href="{{ route('accounts.invoices.show', $invoice) }}" class="{{ $invoice->type === 'income' ? 'text-income' : 'text-expense' }}">{{ $invoice->number }}</a></td>
                                    <td>{{ bs_date($invoice->date) }}</td>
                                    <td>{{ $invoice->party?->name ?? __('Walk-in') }}</td>
                                    <td class="num">{{ money($invoice->total, false) }}</td>
                                    <td>@include('accounts.partials.status')</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">{{ __('No transactions yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>{{ __('Highest dues') }}</span>
                    @if ($uses('income') && $uses('customers'))
                        <a href="{{ route('accounts.parties.index', ['type' => 'customer', 'due' => 'due']) }}" class="small">{{ __('View all') }}</a>
                    @endif
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-sm">
                        @forelse ($topDues as $party)
                            <tr>
                                <td><a href="{{ route('accounts.parties.show', $party) }}">{{ $party->name }}</a> <small class="text-muted">{{ $party->code }}</small></td>
                                <td class="num text-danger">{{ money($party->balance) }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-center text-muted">{{ __('Nobody owes anything.') }}</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>

            @if ($overdue->isNotEmpty())
                <div class="card">
                    <div class="card-header text-danger">{{ __('Overdue') }}</div>
                    <div class="card-body table-responsive">
                        <table class="table table-sm">
                            @foreach ($overdue as $invoice)
                                <tr>
                                    <td><a href="{{ route('accounts.invoices.show', $invoice) }}">{{ $invoice->number }}</a><br><small class="text-muted">{{ $invoice->party?->name ?? __('Walk-in') }}</small></td>
                                    <td><small>{{ __('Due') }} {{ bs_date($invoice->due_date) }}</small></td>
                                    <td class="num">{{ money($invoice->due) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
    (function () {
        var el = document.getElementById('accChart');
        if (!el || typeof Chart === 'undefined') return;

        var currency = @json(\App\Models\InvoiceSetting::current()->currency);
        var rows = @json($chart->values());

        new Chart(el, {
            type: 'bar',
            data: {
                labels: rows.map(function (r) { return r.label; }),
                datasets: [
                    { label: @json(__('Sales')), data: rows.map(function (r) { return r.income; }), backgroundColor: '#2f7de1', borderRadius: 3, maxBarThickness: 20 },
                    { label: @json(__('Expense')), data: rows.map(function (r) { return r.expense; }), backgroundColor: '#e0474c', borderRadius: 3, maxBarThickness: 20 }
                ]
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12 } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + ctx.dataset.label + ': ' + currency + ' ' + Number(ctx.parsed.y).toLocaleString(undefined, { minimumFractionDigits: 2 });
                            }
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                    y: { beginAtZero: true, grid: { color: '#eee' } }
                }
            }
        });
    })();
</script>
@endpush
