@extends('layout.master')
{{--
    प्रतिवेदन (Reports), as in the Nepal Connect reference: every report as a
    card, grouped (business, transactions, financial, office), with a search.
    Statements open their own pages; the rest open the report table.
--}}
@php
    $uses = fn ($m) => \App\Models\Office::uses($m);
    $user = auth()->user();
    $table = fn ($key) => isset($tables[$key]) ? route('accounts.reports.table', $key) : null;
    $cards = collect([
        ['business', '↗', 'बिक्री प्रतिवेदन', 'Sales Report', 'बिक्री तथा प्राप्त रकम', 'Sales and money received', $table('sales')],
        ['business', '↙', 'खरिद प्रतिवेदन', 'Purchase Report', 'खरिद तथा भुक्तानी', 'Purchases and payments', $table('purchases')],
        ['business', '▣', 'स्टक प्रतिवेदन', 'Stock Report', 'मौज्दात र स्टक गतिविधि', 'Stock on hand and its value', $uses('inventory') ? route('accounts.reports.stock') : null],
        ['business', '⌛', 'म्याद प्रतिवेदन', 'Expiry Report', 'म्याद सकिएका र नजिकका सामान', 'Goods expired or expiring soon', $uses('inventory') ? route('accounts.reports.expiry') : null],
        ['transactions', '↑', 'आम्दानी प्रतिवेदन', 'Income Report', 'अन्य आम्दानीको विवरण', 'Other income', $table('income')],
        ['transactions', '↓', 'खर्च प्रतिवेदन', 'Expense Report', 'खर्च शीर्षक र भुक्तानी', 'Expenses and payments', $table('expense')],
        ['transactions', '▤', 'नगद तथा बैंक', 'Cash & Bank', 'खाता र स्थानान्तरण', 'Accounts and transfers', $table('cash')],
        ['transactions', '⇄', 'लिन–तिर्न बाँकी', 'Receivables & Payables', 'बाँकी रकम र पक्षहरू', 'What is owed, by party', $table('dues')],
        ['transactions', '▦', 'आम्दानी–खर्च सारांश', 'Sales & Expense Summary', 'दिन, हप्ता वा महिनाअनुसार, Excel सहित', 'By day, week or month, with Excel', route('accounts.reports.index')],
        ['financial', '☷', 'खाता विवरण', 'General Ledger', 'खाताअनुसार कारोबार', 'Entries by account', $uses('ledger') && $user->can('ledger:view') ? route('accounts.ledger.index') : null],
        ['financial', '⚖', 'सन्तुलन परीक्षण', 'Trial Balance', 'डेबिट र क्रेडिट', 'Debits and credits', $uses('ledger') && $user->can('ledger:view') ? route('accounts.ledger.trial') : null],
        ['financial', '≡', 'आय–व्यय', 'Income & Expenditure', 'आय र व्यय विवरण', 'Income and expenditure', route('accounts.reports.profit-loss')],
        ['financial', '◫', 'नाफा–नोक्सान', 'Profit & Loss', 'नाफा र नोक्सान', 'Profit and loss', route('accounts.reports.profit-loss')],
        ['financial', '▥', 'वासलात', 'Balance Sheet', 'सम्पत्ति र दायित्व', 'Assets and liabilities', route('accounts.reports.balance-sheet')],
        ['financial', '≈', 'नगद प्रवाह', 'Cash Flow', 'नगदको आवागमन', 'Money in and out', route('accounts.reports.cash-flow')],
        ['office', '☺', 'सदस्य विवरण', 'Member Report', 'दर्ता, नवीकरण र अवस्था', 'Registration, renewal and status', $table('members')],
        ['office', '✓', 'हाजिरी विवरण', 'Attendance Report', 'कर्मचारीअनुसार हाजिरी', 'Attendance by staff', $table('attendance')],
        ['office', '₹', 'तलब विवरण', 'Payroll Report', 'तलब, भुक्तानी र बाँकी', 'Salary, payments and dues', $table('payroll')],
        ['office', '✎', 'बैठक तथा निर्णय', 'Meetings & Decisions', 'बैठक, प्रस्ताव र निर्णय', 'Meetings, proposals and decisions', $table('meetings')],
        ['office', '✉', 'दर्ता–चलानी विवरण', 'Correspondence Report', 'प्राप्त र पठाइएका पत्र', 'Letters received and sent', $table('letters')],
        ['office', '❐', 'सम्झौता विवरण', 'Agreement Report', 'सम्झौताको अवधि र अवस्था', 'Agreements, terms and status', $table('agreements')],
        ['office', '◔', 'योजना तथा बजेट', 'Planning & Budget Report', 'बजेट र बाँडफाँट', 'Budgets and allocation', $table('budgets')],
        ['office', '▧', 'सम्पत्ति / जिन्सी', 'Assets & Inventory Report', 'सम्पत्ति र हालको अवस्था', 'Assets and their state', $table('assets')],
        ['office', '⇆', 'पेश्की / धरौटी', 'Advances & Deposits Report', 'रकम, फर्छ्योट र बाँकी', 'Amounts, settled and unsettled', $table('advances')],
        ['office', '⚑', 'लेखापरीक्षण / बेरुजु', 'Audit & Observations Report', 'बेरुजु, असुली र बाँकी', 'Findings, recoveries and balances', $table('audit')],
    ])->filter(fn ($c) => $c[6])->values();
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncrep .groups{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 12px}
.ncrep .groups button[aria-pressed=true]{background:#741128;color:#fff;border-color:#741128}
.ncrep .cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px}
.ncrep .card-link{margin:0!important;display:flex;gap:12px;align-items:center;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:14px;text-decoration:none;color:#33262d}
.ncrep .card-link:hover{border-color:#741128;box-shadow:0 3px 12px #74112818}
.ncrep .card-link .sym{display:inline-grid;place-items:center;width:42px;height:42px;border-radius:50%;background:#f7eff2;color:#741128;font-size:20px;flex:0 0 42px}
.ncrep .card-link strong{display:block;color:#741128}
.ncrep .card-link small{color:#85727a}
.ncrep .search{width:100%;margin:0 0 12px}
</style>

<div class="ncpos ncbill ncrep" id="ncrep">
    <section class="pos-intro">
        <div>
            <h1 id="pageTitle"></h1>
            <p id="pageHint"></p>
        </div>
        <div class="top-actions">
            <select id="language" aria-label="Language" data-no-search><option value="ne">नेपाली</option><option value="en">English</option></select>
        </div>
    </section>
    <div class="wrapb">
        <input type="search" class="search" id="search" autocomplete="off">
        <div class="groups" id="groups"></div>
        <div class="cards" id="cards"></div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('admin/js/nc-search.js') }}?v=1"></script>
<script>
(function () {
'use strict';
const CARDS = @json($cards);
const $ = id => document.getElementById(id);
let lang = @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en'), group = '';
const t = (n, e) => lang === 'en' ? e : n, esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const GROUPS = {'': ['सबै', 'All'], business: ['व्यापार', 'Business'], transactions: ['कारोबार', 'Transactions'], financial: ['वित्तीय', 'Financial'], office: ['कार्यालय', 'Office']};
document.body.classList.add('ncpos-page');
function render() {
    document.documentElement.lang = lang; $('language').value = lang;
    $('pageTitle').textContent = t('प्रतिवेदन', 'Reports'); $('pageHint').textContent = t('सबै व्यापार, कारोबार र वित्तीय विवरण एकै ठाउँमा', 'Business, transactions and financial reports in one place');
    $('search').placeholder = t('प्रतिवेदन खोज्नुहोस्…', 'Search reports…');
    $('groups').innerHTML = Object.entries(GROUPS).filter(([k]) => !k || CARDS.some(c => c[0] === k)).map(([k, v]) => '<button type="button" data-g="' + k + '" aria-pressed="' + (k === group) + '">' + esc(t(v[0], v[1])) + '</button>').join('');
    const q = $('search').value, list = CARDS.filter(c => (!group || c[0] === group) && window.NCSearch.match(c.slice(1, 6).join(' '), q));
    $('cards').innerHTML = list.map(c => '<a class="card-link" href="' + esc(c[6]) + '"><span class="sym">' + esc(c[1]) + '</span><span><strong>' + esc(t(c[2], c[3])) + '</strong><small>' + esc(t(c[4], c[5])) + '</small></span></a>').join('') || '<p>' + t('प्रतिवेदन भेटिएन', 'No reports found') + '</p>';
}
$('groups').onclick = e => { const b = e.target.closest('[data-g]'); if (b) { group = b.dataset.g; render(); } };
$('search').oninput = render;
$('language').onchange = () => { lang = $('language').value; render(); fetch(@json(url('locale')) + '/' + lang, {credentials: 'same-origin', redirect: 'manual'}); };
render();
})();
</script>
@endpush
