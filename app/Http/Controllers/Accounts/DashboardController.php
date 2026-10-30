<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Invoice;
use App\Models\LabourEntry;
use App\Models\Office;
use App\Models\Party;
use App\Models\RegisterEntry;
use App\Support\Accounts\Funds;
use App\Support\Accounts\Period;
use App\Support\Accounts\Report;
use Illuminate\Http\Request;

/** The front page of the books: this period at a glance, and what is owed. */
class DashboardController extends Controller
{
    use GuardsAccounts;

    public function index(Request $request)
    {
        $this->allow('view');

        $period = Period::fromRequest($request);
        $report = new Report($period);

        // The chart always shows the last twelve months, whatever the filter.
        $chart = (new Report(Period::make('custom', today()->subMonthsNoOverflow(11)->startOfMonth(), today()->endOfMonth())))
            ->timeline('monthly');

        $topDues = Party::ofType('customer')->withBalance()->get()
            ->filter(fn ($party) => $party->balance > 0)
            ->sortByDesc('balance')->take(5);

        $overdue = Invoice::with('party')->withStatus('overdue')->orderBy('due_date')->limit(6)->get();

        return view('accounts.dashboard', [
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
        ]);
    }

    /**
     * Money that is out of the cash book but not yet accounted for — the
     * places money slips away unnoticed. Only from registers the office keeps.
     */
    protected function watch()
    {
        $watch = [];

        if (Office::uses('advances')) {
            $watch['Advances outstanding'] = [(float) Advance::open()->where('kind', 'advance')->sum('amount'), 'warning', 'advances'];
            $watch['Deposits held'] = [(float) Advance::open()->where('kind', 'deposit')->sum('amount'), 'primary', 'advances'];
        }
        if (Office::uses('labour')) {
            $watch['Wages due'] = [(float) LabourEntry::whereNull('invoice_id')->sum('amount'), 'danger', 'labour'];
        }
        if (Office::uses('registers')) {
            $watch['Irregularities to recover'] = [(float) RegisterEntry::open()->where('kind', 'irregularity')->sum('amount'), 'danger', 'registers'];
            $watch['Fixed assets'] = [(float) RegisterEntry::open()->where('kind', 'asset')->sum('amount'), 'success', 'registers'];
        }

        return $watch;
    }
}
