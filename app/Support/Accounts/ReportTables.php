<?php

namespace App\Support\Accounts;

use App\Models\Advance;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\LabourEntry;
use App\Models\Member;
use App\Models\Minute;
use App\Models\Office;
use App\Models\OfficeRecord;
use App\Models\RegisterEntry;
use App\Models\StockProduct;
use App\Models\Voucher;
use Carbon\Carbon;

/**
 * The reports of the Nepal Connect design that are a table: one per card on
 * the reports page that has no statement of its own. Each says its title,
 * group, the module it needs, its columns (with which are amounts), its
 * rows between two dates, and what to note about it.
 */
class ReportTables
{
    /** key => [group, ne, en, note ne, module (null: always), permission group] */
    public const REPORTS = [
        'sales' => ['business', 'बिक्री प्रतिवेदन', 'Sales Report', 'बिक्री तथा प्राप्त रकम', 'income', 'income'],
        'purchases' => ['business', 'खरिद प्रतिवेदन', 'Purchase Report', 'खरिद तथा भुक्तानी', 'expense', 'expense'],
        'stock' => ['business', 'स्टक प्रतिवेदन', 'Stock Report', 'मौज्दात र स्टक गतिविधि', 'inventory', 'stock'],
        'income' => ['transactions', 'आम्दानी प्रतिवेदन', 'Income Report', 'अन्य आम्दानीको विवरण', 'income', 'income'],
        'expense' => ['transactions', 'खर्च प्रतिवेदन', 'Expense Report', 'खर्च शीर्षक र भुक्तानी', 'expense', 'expense'],
        'cash' => ['transactions', 'नगद तथा बैंक', 'Cash & Bank', 'खाता र स्थानान्तरण', 'cash_bank', 'cash'],
        'dues' => ['transactions', 'लिन–तिर्न बाँकी', 'Receivables & Payables', 'बाँकी रकम र पक्षहरू', 'receivables', 'receivables'],
        'members' => ['office', 'सदस्य विवरण', 'Member Report', 'दर्ता, नवीकरण र अवस्था', 'members', 'members'],
        'attendance' => ['office', 'हाजिरी विवरण', 'Attendance Report', 'कर्मचारीअनुसार हाजिरी', 'labour', 'labour'],
        'payroll' => ['office', 'तलब विवरण', 'Payroll Report', 'तलब, भुक्तानी र बाँकी', 'labour', 'labour'],
        'meetings' => ['office', 'बैठक तथा निर्णय', 'Meetings & Decisions', 'बैठक, प्रस्ताव र निर्णय', 'minutes', 'minutes'],
        'letters' => ['office', 'दर्ता–चलानी विवरण', 'Correspondence Report', 'प्राप्त र पठाइएका पत्र', 'letters', 'letters'],
        'agreements' => ['office', 'सम्झौता विवरण', 'Agreement Report', 'सम्झौताको अवधि र अवस्था', 'agreements', 'agreements'],
        'budgets' => ['office', 'योजना तथा बजेट', 'Planning & Budget Report', 'बजेट र बाँडफाँट', 'budgets', 'budgets'],
        'assets' => ['office', 'सम्पत्ति / जिन्सी', 'Assets & Inventory Report', 'सम्पत्ति र हालको अवस्था', 'assets', 'assets'],
        'advances' => ['office', 'पेश्की / धरौटी', 'Advances & Deposits Report', 'रकम, फर्छ्योट र बाँकी', 'advances', 'advances'],
        'audit' => ['office', 'लेखापरीक्षण / बेरुजु', 'Audit & Observations Report', 'बेरुजु, असुली र बाँकी', 'registers', 'registers'],
    ];

    /** @return array{heads: array, money: array, rows: array, note: ?string} */
    public static function build($key, ?Carbon $from, ?Carbon $to)
    {
        $in = fn ($q, $column = 'date') => $q->when($from, fn ($q) => $q->whereDate($column, '>=', $from))->when($to, fn ($q) => $q->whereDate($column, '<=', $to));
        $bills = fn ($q) => $in($q)->with('party:id,name')->orderBy('date')->orderBy('id')->get()
            ->map(fn ($b) => [bs_date($b->date), $b->number, $b->party?->name ?? '—', $b->total, $b->paid, $b->due]);
        $billHeads = [['मिति', 'Date'], ['बिल नं.', 'Bill no.'], ['पक्ष', 'Party'], ['कुल', 'Total'], ['प्राप्त / भुक्तानी', 'Received / paid'], ['बाँकी', 'Outstanding']];

        return match ($key) {
            'sales' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'rows' => $bills(Invoice::ofType('income')->whereNull('kind')), 'note' => null],
            'purchases' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'rows' => $bills(Invoice::ofType('expense')->where('kind', 'purchase')), 'note' => null],
            'income' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'rows' => $bills(Invoice::ofType('income')->where('kind', 'other')), 'note' => null],
            'expense' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'rows' => $bills(Invoice::ofType('expense')->whereIn('kind', ['expense', 'salary'])), 'note' => null],
            'stock' => (function () {
                $costs = (new Ledger)->averageCosts();

                return ['heads' => [['कोड', 'Code'], ['सामान', 'Product'], ['एकाइ', 'Unit'], ['हालको स्टक', 'Stock now'], ['बिग्रेको', 'Damaged'], ['लागत दर', 'Cost'], ['अनुमानित लागत', 'Estimated value']], 'money' => [5, 6],
                    'rows' => StockProduct::orderBy('name')->get()->map(fn ($p) => [$p->sku, $p->name, $p->unit, $p->quantity + 0, $p->damaged + 0, round($costs[$p->id] ?? 0, 2), round(max(0, $p->quantity) * ($costs[$p->id] ?? 0), 2)]),
                    'note' => 'यो हालको स्टक हो; मिति अनुसार ऐतिहासिक स्टक होइन। / This is the stock now, not as on a past date.'];
            })(),
            'cash' => ['heads' => [['मिति', 'Date'], ['भौचर', 'Voucher'], ['प्रकार', 'Type'], ['विवरण', 'Description'], ['रकम', 'Amount'], ['अवस्था', 'Status']], 'money' => [4],
                'rows' => $in(Voucher::where('status', '!=', 'draft'))->orderBy('date')->orderBy('id')->get()->map(fn ($v) => [bs_date($v->date), $v->number, __(Voucher::TYPES[$v->type][0] ?? $v->type), $v->narration, $v->amount, $v->status]), 'note' => null],
            'dues' => ['heads' => [['पक्ष', 'Party'], ['बिल', 'Bill'], ['प्रकार', 'Side'], ['मिति', 'Date'], ['म्याद', 'Due date'], ['बाँकी', 'Outstanding']], 'money' => [5],
                'rows' => $in(Invoice::whereColumn('paid', '<', 'total'))->with('party:id,name')->orderBy('date')->get()->map(fn ($i) => [$i->party?->name ?? '—', $i->number, $i->type === 'income' ? 'लिन बाँकी / Receivable' : 'तिर्न बाँकी / Payable', bs_date($i->date), $i->due_date ? bs_date($i->due_date) : '', $i->due]), 'note' => null],
            'members' => ['heads' => [['सदस्यता नं.', 'No.'], ['नाम', 'Name'], ['फोन', 'Phone'], ['दर्ता', 'Registered'], ['मान्य मिति', 'Valid until'], ['अवस्था', 'Status']], 'money' => [],
                'rows' => $in(Member::query(), 'joined_on')->orderBy('membership_no')->get()->map(fn ($m) => [$m->membership_no, $m->name, $m->phone, bs_date($m->joined_on), $m->valid_until ? bs_date($m->valid_until) : '', $m->status]), 'note' => null],
            'attendance' => ['heads' => [['कर्मचारी', 'Staff'], ['महिना', 'Month'], ['दिन', 'Days'], ['रकम', 'Amount']], 'money' => [3],
                'rows' => $in(LabourEntry::query())->orderBy('date')->get()->groupBy(fn ($e) => $e->worker.'|'.$e->bs_month)->map(fn ($g) => [$g->first()->worker, $g->first()->bs_month, round($g->sum('days'), 2), round($g->sum('amount'), 2)])->values(), 'note' => null],
            'payroll' => ['heads' => $billHeads, 'money' => [3, 4, 5], 'rows' => $bills(Invoice::ofType('expense')->where('kind', 'salary')), 'note' => null],
            'meetings' => ['heads' => [['नं.', 'No.'], ['मिति', 'Date'], ['बैठक', 'Meeting'], ['निर्णय', 'Decisions'], ['अवस्था', 'Status']], 'money' => [],
                'rows' => $in(Minute::query())->orderBy('date')->get()->map(fn ($m) => [$m->number, bs_date($m->date), $m->title, $m->summary, $m->status]), 'note' => null],
            'letters', 'agreements' => ['heads' => [['नं.', 'No.'], ['मिति', 'Date'], ['विषय', 'Subject'], ['पक्ष', 'Party'], ['सन्दर्भ', 'Reference'], ['रकम', 'Amount'], ['अवस्था', 'Status']], 'money' => [5],
                'rows' => $in(OfficeRecord::ofModule($key))->orderBy('date')->get()->map(fn ($r) => [$r->number, $r->date ? bs_date($r->date) : '', $r->title, $r->party, $r->reference, $r->amount, $r->status]), 'note' => null],
            'budgets' => ['heads' => [['आर्थिक वर्ष', 'Fiscal year'], ['शीर्षक', 'Title'], ['अनुमानित आम्दानी', 'Estimated income'], ['बाँडफाँट', 'Allocated'], ['कार्यक्रम', 'Programs'], ['अवस्था', 'Status']], 'money' => [2, 3],
                'rows' => Budget::orderBy('fiscal_year')->get()->map(fn ($b) => [$b->fiscal_year, $b->title, $b->available, $b->allocated, count($b->programs ?? []), $b->status]), 'note' => null],
            'assets' => ['heads' => [['कोड', 'Code'], ['नाम', 'Name'], ['प्रकार', 'Type'], ['परिमाण', 'Quantity'], ['लागत', 'Cost'], ['किताबी मूल्य', 'Book value'], ['अवस्था', 'Status']], 'money' => [4, 5],
                'rows' => $in(Asset::with('events'))->orderBy('code')->get()->map(fn ($a) => [$a->code, $a->name, $a->kind, $a->quantity + 0, $a->cost, $a->acquisition() ? $a->bookValue() : 0, $a->status]), 'note' => null],
            'advances' => ['heads' => [['मिति', 'Date'], ['नाम', 'Name'], ['प्रकार', 'Type'], ['रकम', 'Amount'], ['फर्छ्योट', 'Settled'], ['बाँकी', 'Unsettled']], 'money' => [3, 4, 5],
                'rows' => $in(Advance::with('settlements'))->orderBy('date')->get()->map(fn ($a) => [bs_date($a->date), $a->name, $a->kind, $a->amount, round($a->amount - $a->unsettled(), 2), $a->unsettled()]), 'note' => null],
            'audit' => ['heads' => [['प्रकार', 'Type'], ['मिति', 'Date'], ['विषय', 'Subject'], ['जिम्मेवार', 'Responsible'], ['रकम', 'Amount'], ['असुल', 'Collected'], ['अवस्था', 'Status']], 'money' => [4, 5],
                'rows' => $in(RegisterEntry::where('kind', 'irregularity')->with('events'))->orderBy('date')->get()->map(fn ($e) => [$e->record_type, bs_date($e->date), $e->title, $e->responsible, $e->amount, $e->collected(), $e->status]), 'note' => null],
        };
    }

    /** The table reports this office uses and this login may see. */
    public static function available($user)
    {
        return collect(self::REPORTS)->filter(fn ($r) => (! $r[4] || Office::uses($r[4])) && $user->can($r[5].':view'));
    }
}
