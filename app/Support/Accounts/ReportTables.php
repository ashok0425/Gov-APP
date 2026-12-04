<?php

namespace App\Support\Accounts;

use App\Models\Advance;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\Attendance;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\LabourEntry;
use App\Models\Member;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\Payroll;
use App\Models\RegisterEntry;
use App\Models\StaffLeave;
use App\Models\StockProduct;
use App\Models\Voucher;
use App\Support\Bs;
use Carbon\Carbon;

/**
 * The reports of the Nepal Connect design that are a table: one per card on
 * the reports page that has no statement of its own. Each says its title,
 * group, the module it needs, its columns (with which are amounts), its
 * rows between two dates, and what to note about it. A cell may be a
 * [ne, en] pair (a status, a type): the page shows it in its language.
 *
 * As in the reference, the "Status" filter (बाँकी भएको / चुक्ता / आंशिक)
 * works on the report's outstanding column ('due') and, for "partial",
 * its received / paid column ('paid'); 'status' says whether the report
 * offers the filter at all and 'partial' whether "partial" is a choice.
 */
class ReportTables
{
    /** key => [group, ne, en, note ne, module (null: always), permission group, note en] */
    public const REPORTS = [
        'sales' => ['business', 'बिक्री प्रतिवेदन', 'Sales Report', 'बिक्री तथा प्राप्त रकम', 'income', 'income', 'Sales and money received'],
        'purchases' => ['business', 'खरिद प्रतिवेदन', 'Purchase Report', 'खरिद तथा भुक्तानी', 'expense', 'expense', 'Purchases and payments'],
        'stock' => ['business', 'स्टक प्रतिवेदन', 'Stock Report', 'मौज्दात र स्टक गतिविधि', 'inventory', 'stock', 'Stock on hand and its value'],
        'income' => ['transactions', 'आम्दानी प्रतिवेदन', 'Income Report', 'अन्य आम्दानीको विवरण', 'income', 'income', 'Other income'],
        'expense' => ['transactions', 'खर्च प्रतिवेदन', 'Expense Report', 'खर्च शीर्षक र भुक्तानी', 'expense', 'expense', 'Expenses and payments'],
        'cash' => ['transactions', 'नगद तथा बैंक', 'Cash & Bank', 'खाता र स्थानान्तरण', 'cash_bank', 'cash', 'Accounts and transfers'],
        'dues' => ['transactions', 'लिन–तिर्न बाँकी', 'Receivables & Payables', 'बाँकी रकम र पक्षहरू', 'receivables', 'receivables', 'What is owed, by party'],
        'ledger' => ['financial', 'खाता विवरण', 'General Ledger', 'खाताअनुसार कारोबार', 'ledger', 'ledger', 'Entries by account'],
        'members' => ['office', 'सदस्य विवरण', 'Member Report', 'दर्ता, नवीकरण र अवस्था', 'members', 'members', 'Registration, renewal and status'],
        'attendance' => ['office', 'हाजिरी विवरण', 'Attendance Report', 'कर्मचारीअनुसार हाजिरी र ओभरटाइम', 'labour', 'labour', 'Attendance and overtime by staff'],
        'payroll' => ['office', 'तलब विवरण', 'Payroll Report', 'स्वीकृत तलब, भुक्तानी र बाँकी', 'labour', 'labour', 'Approved pay, payments and balances'],
        'meetings' => ['office', 'बैठक तथा निर्णय', 'Meetings & Decisions', 'बैठक, प्रस्ताव र निर्णय', 'minutes', 'minutes', 'Meetings, proposals and decisions'],
        'letters' => ['office', 'दर्ता–चलानी विवरण', 'Correspondence Report', 'प्राप्त र पठाइएका पत्र', 'letters', 'letters', 'Letters received and sent'],
        'agreements' => ['office', 'सम्झौता विवरण', 'Agreement Report', 'सम्झौताको अवधि र अवस्था', 'agreements', 'agreements', 'Agreements, terms and status'],
        'budgets' => ['office', 'योजना तथा बजेट', 'Planning & Budget Report', 'बजेट, बाँडफाँट र वास्तविक खर्च', 'budgets', 'budgets', 'Budget, allocation and actual spending'],
        'assets' => ['office', 'सम्पत्ति / जिन्सी', 'Assets & Inventory Report', 'सम्पत्ति र हालको अवस्था', 'assets', 'assets', 'Assets and their state'],
        'advances' => ['office', 'पेश्की / धरौटी', 'Advances & Deposits Report', 'रकम, फर्छ्योट, फिर्ता र बाँकी', 'advances', 'advances', 'Amounts, settlements, refunds and balances'],
        'audit' => ['office', 'लेखापरीक्षण / बेरुजु', 'Audit & Observations Report', 'बेरुजु, असुली र बाँकी', 'registers', 'registers', 'Findings, recoveries and balances'],
    ];

    /** Reports with the status filter (the reference: business, transactions, ledger, payroll, advances, audit). */
    public const WITH_STATUS = ['sales', 'purchases', 'stock', 'income', 'expense', 'cash', 'dues', 'ledger', 'payroll', 'advances', 'audit'];

    /** The status filter without "partial" (आंशिक). */
    public const NO_PARTIAL = ['advances', 'audit'];

    /** @return array{heads: array, money: array, rows: array, note: ?array, due: ?int, paid: ?int} */
    public static function build($key, ?Carbon $from, ?Carbon $to)
    {
        $in = fn ($q, $column = 'date') => $q->when($from, fn ($q) => $q->whereDate($column, '>=', $from))->when($to, fn ($q) => $q->whereDate($column, '<=', $to));
        $within = fn ($date) => $date && (! $from || $date->gte($from->copy()->startOfDay())) && (! $to || $date->lte($to->copy()->endOfDay()));
        $d = fn ($date) => $date ? bs_date($date) : '';
        $bills = fn ($q) => $in($q)->with('party:id,name')->orderBy('date')->orderBy('id')->get()
            ->map(fn ($b) => [bs_date($b->date), $b->number, $b->party?->name ?? '—', $b->total, $b->paid, $b->due]);
        $billHeads = [['मिति', 'Date'], ['बिल नं.', 'Bill no.'], ['पक्ष', 'Party'], ['कुल', 'Total'], ['प्राप्त / भुक्तानी', 'Received / paid'], ['बाँकी', 'Outstanding']];
        $entryHeads = [['मिति', 'Date'], ['कारोबार नं.', 'Transaction no.'], ['विवरण', 'Description'], ['रकम', 'Amount']];
        $lineHeads = [['मिति', 'Date'], ['कारोबार नं.', 'Transaction no.'], ['खाता', 'Account'], ['डेबिट', 'Debit'], ['क्रेडिट', 'Credit']];
        $entries = fn ($q) => $in($q)->with(['party:id,name', 'lines:id,invoice_id,description'])->orderBy('date')->orderBy('id')->get()
            ->map(fn ($b) => [bs_date($b->date), $b->number, trim(($b->party?->name ? $b->party->name.' — ' : '').($b->note ?: $b->lines->pluck('description')->filter()->implode(', ')), ' —'), $b->total]);
        // Ledger lines in the period, dated ones only (opening balances are not transactions).
        $lines = function ($onlyMoney) use ($from, $to) {
            $ledger = new Ledger;
            $money = collect(\App\Models\LedgerAccount::MONEY)->map(fn ($k) => $ledger->id($k))->filter()->all();

            return $ledger->postings($to ? $to->copy()->endOfDay() : null)
                ->filter(fn ($p) => $p['date'] && (! $from || $p['date']->gte($from->copy()->startOfDay())))
                ->filter(fn ($p) => ! $onlyMoney || in_array($p['account_id'], $money, true) || $ledger->accounts->get($p['account_id'])?->is_cash_equivalent)
                ->map(fn ($p) => [bs_date($p['date']), $p['label'], __($ledger->accounts->get($p['account_id'])?->name ?? ''), $p['debit'], $p['credit']])
                ->values();
        };
        $pair = fn (array $labels, $value) => $labels[$value] ?? $value;
        $base = ['note' => null, 'due' => null, 'paid' => null];

        return match ($key) {
            'sales' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'due' => 5, 'paid' => 4, 'rows' => $bills(Invoice::ofType('income')->whereNull('kind'))],
            'purchases' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'due' => 5, 'paid' => 4, 'rows' => $bills(Invoice::ofType('expense')->where('kind', 'purchase'))],
            'income' => ['heads' => $entryHeads, 'money' => [3], 'rows' => $entries(Invoice::ofType('income')->where('kind', 'other'))],
            'expense' => ['heads' => $entryHeads, 'money' => [3], 'rows' => $entries(Invoice::ofType('expense')->whereIn('kind', ['expense', 'salary']))],
            'stock' => (function () {
                $costs = (new Ledger)->averageCosts();

                return ['heads' => [['कोड', 'Code'], ['सामान', 'Product'], ['एकाइ', 'Unit'], ['हालको स्टक', 'Stock now'], ['बिग्रेको', 'Damaged'], ['लागत दर', 'Cost'], ['अनुमानित लागत', 'Estimated value']], 'money' => [5, 6],
                    'rows' => StockProduct::where('keep_stock', true)->orderBy('name')->get()->map(fn ($p) => [$p->sku, $p->name, $p->unit, $p->quantity + 0, $p->damaged + 0, round($costs[$p->id] ?? 0, 2), round(max(0, $p->quantity) * ($costs[$p->id] ?? 0), 2)]),
                    'note' => ['यो हालको स्टक हो; मिति अनुसार ऐतिहासिक स्टक होइन।', 'This is the stock now, not as on a past date.']];
            })(),
            'cash' => ['heads' => $lineHeads, 'money' => [3, 4], 'rows' => $lines(true)],
            'ledger' => ['heads' => $lineHeads, 'money' => [3, 4], 'rows' => $lines(false)],
            'dues' => ['heads' => [['मिति', 'Date'], ['बिल नं.', 'Bill no.'], ['पक्ष', 'Party'], ['प्रकार', 'Side'], ['म्याद', 'Due date'], ['कुल', 'Total'], ['बाँकी', 'Outstanding']], 'money' => [5, 6], 'due' => 6,
                'rows' => $in(Invoice::whereColumn('paid', '<', 'total'))->with('party:id,name')->orderBy('date')->get()->map(fn ($i) => [bs_date($i->date), $i->number, $i->party?->name ?? '—', $i->type === 'income' ? ['लिन बाँकी', 'Receivable'] : ['तिर्न बाँकी', 'Payable'], $d($i->due_date), $i->total, $i->due]),
                'note' => ['यो साझा लेजरका बिलहरूको विवरण हो। बिक्री/खरिदका सबै बाँकी रकमसँग पूर्ण मिलान पुष्टि गर्नुपर्छ।', 'These are the bills in the shared ledger. Confirm they reconcile fully with all sales/purchase balances.']],
            'members' => ['heads' => [['दर्ता मिति', 'Registration date'], ['कोड', 'Code'], ['सदस्यता नं.', 'Membership no.'], ['नाम', 'Name'], ['नवीकरण मिति', 'Renewal date'], ['अवस्था', 'Status']], 'money' => [],
                'rows' => $in(Member::query(), 'joined_on')->orderBy('joined_on')->orderBy('id')->get()->map(fn ($m) => [$d($m->joined_on), $m->id, $m->membership_no, $m->name, $d($m->valid_until), $pair(Member::STATUSES, $m->status)])],
            'attendance' => self::attendance($in, $within),
            'payroll' => ['heads' => [['स्वीकृत मिति', 'Approval date'], ['कर्मचारी', 'Staff'], ['अवधि सुरु', 'Period start'], ['अवधि अन्त्य', 'Period end'], ['कुल तलब', 'Gross pay'], ['कट्टी', 'Deduction'], ['खुद तलब', 'Net pay'], ['भुक्तानी', 'Paid'], ['बाँकी', 'Balance']],
                'money' => [4, 5, 6, 7, 8], 'due' => 8, 'paid' => 7,
                'rows' => self::payroll($in, $d)],
            'meetings' => ['heads' => [['मिति', 'Date'], ['नं.', 'Number'], ['बैठक', 'Meeting'], ['प्रस्ताव', 'Proposal'], ['निर्णय', 'Decision'], ['अवस्था', 'Status']], 'money' => [],
                'rows' => $in(Minute::query())->orderBy('date')->orderBy('id')->get()->flatMap(fn ($m) => collect($m->agenda ?: [[]])->map(fn ($a) => [
                    $d($m->date), $m->number, $m->title, $a['proposal'] ?? '', $a['decision'] ?? '', self::status('minutes', $m->status),
                ]))->values()],
            'letters' => ['heads' => [['मिति', 'Date'], ['नं.', 'Number'], ['विषय / नाम', 'Subject / name'], ['प्रकार', 'Type'], ['विवरण', 'Description'], ['अवस्था', 'Status']], 'money' => [],
                'rows' => $in(OfficeRecord::ofModule('letters'))->orderBy('date')->orderBy('id')->get()->map(fn ($r) => [
                    $d($r->date), $r->number, $r->title, OfficeRecord::MODULES['letters']['kinds'][$r->kind] ?? ($r->kind ?? ''), (string) $r->body, self::status('letters', $r->status),
                ])],
            'agreements' => self::agreements($in, $to, $d),
            'budgets' => self::budgets($in),
            'assets' => ['heads' => [['दर्ता मिति', 'Registration date'], ['नं.', 'Number'], ['सम्पत्ति / सामान', 'Asset / item'], ['प्रकार', 'Type'], ['परिमाण', 'Quantity'], ['लागत', 'Cost'], ['किताबी मूल्य', 'Book value'], ['अवस्था', 'Status']], 'money' => [5, 6],
                'rows' => $in(Asset::with('events'))->orderBy('date')->orderBy('code')->get()->map(fn ($a) => [$d($a->date), $a->code, $a->name, $pair(Asset::KINDS, $a->kind), $a->quantity + 0, $a->cost, $a->acquisition() ? $a->bookValue() : 0, $pair(Asset::STATUSES, $a->status)])],
            'advances' => ['heads' => [['दर्ता मिति', 'Registration date'], ['नं.', 'Number'], ['नाम', 'Name'], ['प्रकार', 'Type'], ['दर्ता रकम', 'Registered amount'], ['कारोबार चढेको', 'Posted amount'], ['खर्च फर्छ्योट', 'Settled expense'], ['फिर्ता', 'Refunded'], ['बाँकी', 'Balance']],
                'money' => [4, 5, 6, 7, 8], 'due' => 8,
                'rows' => $in(Advance::with('vouchers.entries'))->orderBy('date')->orderBy('id')->get()->map(function ($a) use ($d) {
                    // The advance's own report: money paid out / received through its vouchers, settled, refunded, balance.
                    $r = $a->report();
                    $kind = Advance::OLD_KINDS[$a->kind] ?? $a->kind;

                    return [$d($a->date), $a->reference ?: $a->id, $a->name, Advance::KINDS[$kind] ?? $kind, $r['registered'], $r['original'], $r['settled'], $r['refunded'], $r['balance']];
                }),
                'note' => ['मिति फिल्टर दर्ता मितिमा लागू हुन्छ। फर्छ्योट, फिर्ता र बाँकी हालसम्मको कारोबारबाट आउँछ।', 'Dates filter registration dates. Settlement, refund and balance reflect transactions to date.']],
            'audit' => ['heads' => [['मिति', 'Date'], ['नं.', 'Number'], ['विषय', 'Subject'], ['प्रकार', 'Type'], ['दर्ता रकम', 'Registered amount'], ['असुली', 'Recovered'], ['बाँकी', 'Balance'], ['अवस्था', 'Status']],
                'money' => [4, 5, 6], 'due' => 6,
                'rows' => $in(RegisterEntry::where('kind', 'irregularity')->with('events'))->orderBy('date')->orderBy('id')->get()->map(fn ($e) => [
                    $d($e->date), $e->id, $e->title, $pair(RegisterEntry::RECORD_TYPES, $e->record_type), (float) $e->amount, $e->collected(), round(max(0, $e->amount - $e->collected()), 2), $pair(RegisterEntry::STATUSES, $e->status),
                ]),
                'note' => ['मिति फिल्टर दर्ता मितिमा लागू हुन्छ। असुली र बाँकी हालसम्मको हो।', 'Dates filter registration dates; recovery and balances are current.']],
        } + $base;
    }

    /** One row per day marked (and per leave taken): हाजिरी and overtime hours. */
    protected static function attendance($in, $within)
    {
        $rows = $in(Attendance::with('worker:id,name'))->orderBy('date')->orderBy('id')->get()->map(fn ($a) => [
            'sort' => $a->date->toDateString(), 'row' => [bs_date($a->date), $a->worker_id, $a->worker?->name ?? '', [Attendance::label($a->status, 'ne'), Attendance::label($a->status, 'en')], (float) ($a->overtime_hours ?? 0)],
        ]);
        $leave = StaffLeave::with('worker:id,name')->get()->filter(fn ($l) => $within($l->from_date))->map(fn ($l) => [
            'sort' => $l->from_date->toDateString(), 'row' => [bs_date($l->from_date).($l->to_date && ! $l->to_date->eq($l->from_date) ? ' – '.bs_date($l->to_date) : ''), $l->worker_id, $l->worker?->name ?? '', $l->paid ? ['तलबी बिदा', 'Paid leave'] : ['बिदा', 'Leave'], 0.0],
        ]);

        return [
            'heads' => [['मिति', 'Date'], ['कर्मचारी कोड', 'Staff code'], ['नाम', 'Name'], ['हाजिरी', 'Attendance'], ['ओभरटाइम घण्टा', 'Overtime hours']],
            'money' => [],
            'rows' => $rows->concat($leave)->sortBy('sort')->pluck('row')->values(),
        ];
    }

    /**
     * What is linked to each agreement up to a date: [agreement id => bills keyed by id] (bills and POS sales
     * with pos.agreement_id, and bills for assets bought under it) and [agreement id => voucher cost]
     * (posted payment / journal vouchers made under it; advance vouchers count through the advance instead).
     */
    public static function agreementLinks(?Carbon $to = null): array
    {
        $upTo = fn ($q) => $q->when($to, fn ($q) => $q->whereDate('date', '<=', $to));
        $assetBills = AssetEvent::whereNotNull('agreement_id')->whereNotNull('invoice_id')->get(['agreement_id', 'invoice_id']);
        $linked = $upTo(Invoice::query())->where(fn ($q) => $q->whereNotNull('pos->agreement_id')->orWhereIn('id', $assetBills->pluck('invoice_id')))->get();
        $bills = $linked->filter(fn ($i) => ! empty($i->pos['agreement_id']))->groupBy(fn ($i) => (int) $i->pos['agreement_id'])->map->keyBy('id');
        foreach ($assetBills as $e) {
            if ($i = $linked->firstWhere('id', $e->invoice_id)) {
                $bills[(int) $e->agreement_id] = ($bills[(int) $e->agreement_id] ?? collect())->put($i->id, $i);
            }
        }
        $vouchers = $upTo(Voucher::where('status', 'posted')->whereNotNull('agreement_id')->whereIn('type', ['payment', 'journal']))
            ->whereNull('advance_action')->get(['agreement_id', 'amount'])->groupBy('agreement_id')->map(fn ($v) => round($v->sum('amount'), 2));

        return [$bills, $vouchers];
    }

    /** What has been billed (or spent by voucher) under each agreement: [agreement id => amount]. */
    public static function agreementBilled(?Carbon $to = null): array
    {
        [$bills, $vouchers] = self::agreementLinks($to);
        $out = [];
        foreach ($bills as $id => $own) {
            $out[$id] = round($own->sum('total'), 2);
        }
        foreach ($vouchers as $id => $sum) {
            $out[$id] = round(($out[$id] ?? 0) + $sum, 2);
        }

        return $out;
    }

    /**
     * Each agreement with what is billed under it (the reference's contractReport): bills and POS sales
     * linked to it (pos.agreement_id), bills for assets bought under it, payment / journal vouchers made
     * under it (cost, no bill), and the advances given on it.
     */
    protected static function agreements($in, $to, $d)
    {
        [$bills, $vouchers] = self::agreementLinks($to);
        $advances = Advance::with('vouchers.entries')->whereNotNull('agreement_id')->get()->groupBy('agreement_id');

        return [
            'heads' => [['मिति', 'Date'], ['नं.', 'Number'], ['सम्झौता', 'Agreement'], ['अन्तिम मिति', 'End date'], ['विवरण', 'Description'], ['अवस्था', 'Status'], ['सम्झौता रकम', 'Contract amount'], ['जोडिएको बिल / खर्च', 'Linked bills / cost'], ['बिलमा भुक्तानी', 'Invoice paid'], ['बिलमा बाँकी', 'Invoice unpaid'], ['बाँकी पेश्की', 'Outstanding advance']],
            'money' => [6, 7, 8, 9, 10], 'due' => 9, 'paid' => 8,
            'rows' => $in(OfficeRecord::ofModule('agreements'))->orderBy('date')->orderBy('id')->get()->map(function ($r) use ($bills, $vouchers, $advances, $d) {
                $own = collect($bills->get($r->id, []));
                $billed = round($own->sum('total') + (float) ($vouchers->get($r->id) ?? 0), 2);
                $paid = round($own->sum(fn ($i) => min($i->paid, $i->total)), 2);
                $unpaid = round($own->sum(fn ($i) => max(0, $i->total - $i->paid)), 2);

                return [$d($r->date), $r->reference ?: $r->number ?: $r->id, $r->title, $d($r->end_date), (string) $r->body, self::status('agreements', $r->status),
                    (float) $r->amount, $billed, $paid, $unpaid, round(collect($advances->get($r->id, []))->sum(fn ($a) => $a->unsettled()), 2)];
            }),
        ];
    }

    /**
     * Approved pay periods (payrolls from attendance; pending and reversed ones are not pay yet), and the
     * older salary bills made straight from labour entries before payrolls existed.
     */
    protected static function payroll($in, $d)
    {
        $payrolls = $in(Payroll::with(['worker:id,name', 'invoice']))->whereNotIn('status', ['pending', 'reversed'])->whereNotNull('invoice_id')->get()
            ->filter(fn ($p) => $p->is_active)
            ->map(fn ($p) => ['sort' => $p->date->toDateString(), 'row' => [$d($p->date), $p->worker?->name ?? '', $d($p->start_date), $d($p->end_date),
                (float) $p->gross, round((float) $p->gross - (float) $p->net, 2), (float) $p->net, $p->paid, $p->outstanding]]);
        $old = $in(LabourEntry::with(['invoice', 'attendances:id,labour_entry_id,date']))->get()->map(function ($e) use ($d) {
            if ($e->bs_month) {
                [$y, $m] = array_map('intval', explode('-', $e->bs_month));
                [$start, $end] = [$e->bs_month.'-01', $e->bs_month.'-'.str_pad(Bs::daysInMonth($y, $m), 2, '0', STR_PAD_LEFT)];
            } else {
                [$start, $end] = [$d($e->attendances->min('date')), $d($e->attendances->max('date'))];
            }
            $gross = (float) $e->amount;
            $deduction = round((float) ($e->invoice?->pos['withheld'] ?? 0), 2);
            $net = round($gross - $deduction, 2);
            $balance = $e->invoice ? $e->invoice->due : $net;

            return ['sort' => $e->date->toDateString(), 'row' => [$d($e->date), $e->worker, $start, $end, $gross, $deduction, $net, round($net - $balance, 2), $balance]];
        });

        return $payrolls->concat($old)->sortBy('sort')->pluck('row')->values();
    }

    /** One row per programme: approved, actual income and spending in the period, what is paid, unpaid and still committed. */
    protected static function budgets($in)
    {
        $actual = [];
        $in(Invoice::whereIn('type', ['income', 'expense'])->where('pos', 'like', '%budget_id%'))->get()->each(function ($i) use (&$actual) {
            $link = $i->pos['budget'] ?? null;
            if (! isset($link['budget_id'])) {
                return;
            }
            $row = &$actual[$link['budget_id'].':'.$link['program']];
            $row ??= ['income' => 0.0, 'expense' => 0.0, 'paid' => 0.0];
            $net = round($i->total - $i->tax_amount, 2);
            if ($i->type === 'income') {
                $row['income'] += $net;
            } else {
                $row['expense'] += $net;
                $row['paid'] += $i->total > 0 ? round($net * min(1, $i->paid / $i->total), 2) : 0;
            }
        });
        // Agreements under a programme not yet closed: what is promised but not yet billed (the reference's committed).
        $committed = [];
        $billed = null;
        if (Office::uses('agreements')) {
            foreach (OfficeRecord::ofModule('agreements')->where('status', '!=', 'resolved')->get() as $r) {
                if ($program = $r->data['budget_program'] ?? null) {
                    $billed ??= self::agreementBilled();
                    $committed[$program] = ($committed[$program] ?? 0) + max(0, (float) $r->amount - ($billed[$r->id] ?? 0));
                }
            }
        }

        $rows = [];
        foreach (Budget::where('status', '!=', 'incomplete')->orderBy('fiscal_year')->get() as $b) {
            foreach ($b->programs ?? [] as $i => $p) {
                $a = $actual[$b->id.':'.$i] ?? ['income' => 0.0, 'expense' => 0.0, 'paid' => 0.0];
                $amount = (float) ($p['amount'] ?? 0);
                $rows[] = [$b->fiscal_year, $b->title ?: $b->fiscal_year, $b->sectors[$p['sector'] ?? -1]['name'] ?? '', $p['name'] ?? '', $amount,
                    round($a['income'], 2), round($a['expense'], 2), round($amount - $a['expense'], 2), round($a['paid'], 2), round($a['expense'] - $a['paid'], 2),
                    round($committed[$b->id.':'.$i] ?? 0, 2)];
            }
        }

        return [
            'heads' => [['आर्थिक वर्ष', 'Fiscal year'], ['बजेट', 'Budget'], ['क्षेत्र', 'Sector'], ['कार्यक्रम', 'Program'], ['स्वीकृत रकम', 'Approved amount'], ['वास्तविक आम्दानी', 'Actual income'], ['बजेट उपयोग / खर्च', 'Budget utilization / expense'], ['बाँकी बजेट', 'Budget balance'], ['भुक्तानी भएको', 'Paid'], ['बिलमा तिर्न बाँकी', 'Invoice unpaid'], ['बाँकी सम्झौता प्रतिबद्धता', 'Outstanding commitments']],
            'money' => [4, 5, 6, 7, 8, 9, 10],
            'rows' => $rows,
            'note' => ['छानिएको अवधिको जोडिएको कारोबार मात्र वास्तविक रकममा समावेश हुन्छ। बाँकी = स्वीकृत बजेट − सो अवधिको खर्च। सुरु मौज्दात र अनुमानित आम्दानी वास्तविक कारोबार होइनन्।', 'Actuals include only explicitly linked transactions in the selected period. Balance = approved amount minus period expenses. Opening budgets and estimated income are not actual transactions.'],
        ];
    }

    /** A record's status in both languages, from its module's own list. */
    protected static function status($module, $status)
    {
        $labels = match ($module) {
            'minutes' => ['draft' => ['तयारीमा', 'In preparation'], 'recorded' => ['दर्ता भएको', 'Registered'], 'approved' => ['स्वीकृत', 'Approved']],
            default => OfficeRecord::MODULES[$module]['statuses'] ?? [],
        };

        return $labels[$status] ?? (string) $status;
    }

    /** The table reports this office uses and this login may see. */
    public static function available($user)
    {
        return collect(self::REPORTS)->filter(fn ($r) => (! $r[4] || Office::uses($r[4])) && $user->can($r[5].':view'));
    }
}
