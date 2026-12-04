{{--
    "दैनिक कारोबारसँगको जोडाइ" (Daily Transactions integration): the reference shows this fold at the foot
    of every business screen (POS, sales, purchases, returns, stock, items, customers, suppliers) — what
    those screens post into the shared books, with a way to each Daily Transactions page the user may open.
    Put in by layout/master on those pages; repaints with the page language (.nc-i18n).
--}}
@php
    $dlOffice = \App\Models\Office::current();
    $dlUser = Auth::user();
    $dlSees = fn ($module, $group) => $dlOffice && $dlOffice->hasModule($module) && $dlUser?->can("{$group}:view");
    $dlLinks = array_filter([
        $dlSees('other_income', 'income') ? [route('accounts.bills.income'), 'आम्दानी', 'Income'] : null,
        $dlSees('expense', 'expense') ? [route('accounts.bills.expenses'), 'खर्च', 'Expenses'] : null,
        $dlSees('vouchers', 'vouchers') ? [route('accounts.vouchers.index'), 'भौचर', 'Vouchers'] : null,
        $dlSees('cash_bank', 'cash') ? [route('accounts.cash.index'), 'नगद / बैंक', 'Cash & Bank'] : null,
        $dlSees('receivables', 'receivables') && $dlOffice->hasModule('income') ? [route('accounts.receivables.index', ['side' => 'receivable']), 'लिन बाँकी', 'Receivables'] : null,
        $dlSees('receivables', 'receivables') && $dlOffice->hasModule('expense') ? [route('accounts.receivables.index', ['side' => 'payable']), 'तिर्न बाँकी', 'Payables'] : null,
    ]);
@endphp
@if ($dlLinks)
<details class="nc-daily-links nc-i18n" id="ncDailyConnections">
    <summary data-ne="दैनिक कारोबारसँगको जोडाइ" data-en="Daily Transactions integration">दैनिक कारोबारसँगको जोडाइ</summary>
    <p data-ne="जारी बिक्री/खरिद, प्राप्ति/भुक्तानी, फिर्ता क्रेडिट, रकम फिर्ता र नगद/बैंकको हिसाब एउटै दैनिक कारोबार खातामा जोडिएको छ। एउटै स्रोत एकपटक मात्र हिसाबमा चढ्छ।"
       data-en="Issued sales/purchases, collections/payments, return credits, refunds and money accounts use the shared Daily Transactions ledger. One source posts once.">जारी बिक्री/खरिद, प्राप्ति/भुक्तानी, फिर्ता क्रेडिट, रकम फिर्ता र नगद/बैंकको हिसाब एउटै दैनिक कारोबार खातामा जोडिएको छ। एउटै स्रोत एकपटक मात्र हिसाबमा चढ्छ।</p>
    <div class="nc-daily-links-row">
        @foreach ($dlLinks as [$href, $ne, $en])
            <a href="{{ $href }}" data-ne="{{ $ne }} ↗" data-en="{{ $en }} ↗">{{ $ne }} ↗</a>
        @endforeach
    </div>
</details>
@endif
