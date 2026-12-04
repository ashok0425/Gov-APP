<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Invoice;
use App\Models\Worker;
use App\Models\Office;
use App\Models\Party;
use App\Models\RegisterEntry;
use App\Models\StockProduct;
use App\Support\Accounts\Funds;
use App\Support\Accounts\Ledger;
use App\Support\Accounts\Stock;
use App\Support\Accounts\Period;
use App\Support\Accounts\Report;
use Illuminate\Http\Request;

/** The front page of the books: this period at a glance, and what is owed. */
class DashboardController extends Controller
{
    use GuardsAccounts;

    /** The dashboard lives at /dashboard now; the old address leads there. */
    public function index(Request $request)
    {
        $this->allow('view');

        return redirect()->route('dashboard', $request->query());
    }

    /** Everything the dashboard shows of the books. */
    public function data(Request $request)
    {
        $period = Period::fromRequest($request);
        $report = new Report($period);

        // The chart always shows the last twelve (BS) months, whatever the filter.
        $chart = (new Report(Period::make('custom', \App\Support\Bs::addMonths(today(), -11), \App\Support\Bs::endOfMonth(today()))))
            ->timeline('monthly');

        $topDues = Party::ofType('customer')->withBalance()->get()
            ->filter(fn ($party) => $party->balance > 0)
            ->sortByDesc('balance')->take(5);

        $overdue = Invoice::with('party')->withStatus('overdue')->orderBy('due_date')->limit(6)->get();

        return $this->today() + [
            'period' => $period,
            'summary' => $report->summary(),
            'outstanding' => Report::outstanding(),
            'chart' => $chart,
            'incomeCategories' => $report->byCategory('income')->take(5),
            'expenseCategories' => $report->byCategory('expense')->take(5),
            'recent' => Invoice::with('party')->latest('date')->latest('id')->limit(8)->get(),
            'topDues' => $topDues,
            'overdue' => $overdue,
            'watch' => $this->watch(),
            'funds' => Office::uses('funds') ? Funds::forPeriod($period) : null,
        ];
    }

    /** Today at a glance: sales, purchases, gross profit, credit out, and stock to watch. */
    protected function today()
    {
        $today = today()->toDateString();
        $stock = Office::uses('inventory') ? StockProduct::where('keep_stock', true)->orderBy('name')->get() : collect();

        return [
            'todaySales' => (float) Invoice::ofType('income')->ofKind('sale')->whereDate('date', $today)->sum('total'),
            'todayPurchase' => (float) Invoice::ofType('expense')->ofKind('purchase')->whereDate('date', $today)->sum('total'),
            'todayGross' => (new Ledger)->profitLoss(Period::make('today'))['gross'],
            // Low or out of stock first, then the rest as room allows.
            'stockAlerts' => $stock->sortBy(fn ($p) => [Stock::status($p) === 'ok' ? 1 : 0, $p->quantity])->take(5)->values(),
            'expiringCount' => Office::uses('inventory') ? Stock::expiring(30)->count() : 0,
        ];
    }

    /**
     * Money that is out of the cash book but not yet accounted for — the
     * places money slips away unnoticed. Only from registers the office keeps.
     */
    protected function watch()
    {
        $watch = [];

        if (Office::uses('advances')) {
            $watch['Advances outstanding'] = [(float) Advance::open()->where('kind', 'given')->sum('amount'), 'warning', 'advances'];
            $watch['Deposits held'] = [(float) Advance::open()->where('kind', 'deposit-held')->sum('amount'), 'primary', 'advances'];
        }
        if (Office::uses('labour')) {
            $watch['Wages due'] = [(float) Worker::unpaidTotals()->sum('amount'), 'danger', 'labour'];
        }
        if (Office::uses('registers')) {
            $watch['Irregularities to recover'] = [(float) RegisterEntry::open()->where('kind', 'irregularity')->sum('amount'), 'danger', 'registers'];
            $watch['Fixed assets'] = [(float) RegisterEntry::open()->where('kind', 'asset')->sum('amount'), 'success', 'registers'];
        }

        return $watch;
    }
}
