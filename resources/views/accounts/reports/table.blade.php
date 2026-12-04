@extends('layout.master')
{{--
    One report from the reports page, as the Nepal Connect reference opens it:
    "बिल खोज्नुहोस् - प्रिन्ट गर्नुहोस्" (or "अवधि छान्नुहोस् - प्रिन्ट गर्नुहोस्" for
    the financial statements) folds the filters — number or name, status,
    period with dates in AD or BS — with "Filtered records: x / y", CSV,
    clear filters and print as filtered. Then the report's notes, for the
    statements the classification setup, and the table.
    The period is the server's (it changes the figures); number/name and
    status filter the rows on the page, as the reference does.
--}}
@php
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $T = fn ($v) => is_array($v) ? ($ne ? $v[0] : $v[1]) : $v;
    $fin = $financial;
    $strong = $fin['strong'] ?? [];
    $custom = $period->preset === 'custom';
    $periods = [
        'all' => ['सबै अवधि', 'All periods'], 'this_week' => ['यो हप्ता', 'This week'], 'last_week' => ['गत हप्ता', 'Last week'],
        'this_month' => ['यो महिना', 'This month'], 'last_month' => ['गत महिना', 'Last month'], 'custom' => ['मिति छान्नुहोस्', 'Choose dates'],
    ];
    $office = \App\Models\Office::find(\App\Models\Office::currentId());
    $config = $fin['config'] ?? null;
@endphp
@section('main-content')
<link href="{{ asset('admin/css/pos.css') }}?v=4" rel="stylesheet" />
<link href="{{ asset('admin/css/bills.css') }}?v=3" rel="stylesheet" />
<style>
.ncrept table{width:100%;border-collapse:collapse;font-size:14px;background:#fff}
.ncrept th,.ncrept td{border-bottom:1px solid #eadde3;padding:7px 9px;text-align:left;vertical-align:top}
.ncrept th{color:#581e2b;background:#f7eff2}
.ncrept .n{text-align:right;white-space:nowrap}
.ncrept tr.strong td{font-weight:700;background:#fbf6f8}
.ncrept tfoot td{font-weight:700;background:#fbf6f8}
.ncrept .scroll{overflow:auto}
.ncrept .nc-bill-tools{margin:0 0 14px;border:1px solid #dec8cd;border-radius:12px;background:#fff9fa;overflow:hidden}
.ncrept .nc-bill-tools>summary{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 17px;background:linear-gradient(110deg,#641920,#87262e);color:#fff;font-size:16px;font-weight:750}
.ncrept .nc-bill-tools>summary::-webkit-details-marker{display:none}
.ncrept .nc-bill-tools>summary::after{content:'⌄';font-size:24px;transition:transform .2s}
.ncrept .nc-bill-tools[open]>summary::after{transform:rotate(180deg)}
.ncrept .nc-bill-tools-body{padding:14px}
.ncrept .list-totals{padding:0 0 10px;font-size:13px;color:#641920}
.ncrept .bill-filter-panel{padding:14px;background:#fcf8f9;border:1px solid #eadce0;border-radius:11px}
.ncrept .bill-filter-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.ncrept .bill-filter-grid>div:first-child{grid-column:1/-1}
.ncrept .bill-filter-grid label{display:block;font-size:14px;font-weight:650;margin-bottom:6px;color:#4d2630}
.ncrept .bill-filter-grid input,.ncrept .bill-filter-grid select{width:100%;min-width:0;font-size:15px;min-height:44px;padding:9px 12px;border:1.5px solid #dec8cd;border-radius:8px;background:#fff;color:#29191e}
.ncrept .filter-dates{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:14px}
.ncrept .filter-dates[hidden],.ncrept [hidden]{display:none!important}
.ncrept .rdate{display:flex;gap:6px}.ncrept .rdate .dp-mode{min-height:44px;border:1.5px solid #dec8cd;border-radius:8px;background:#fff;color:#641920;font-weight:700;padding:0 10px}
.ncrept .filter-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:14px;padding-top:10px;border-top:1px solid #e9dfe3}
.ncrept .filter-toolbar button{font-size:14px;min-height:40px;border-radius:8px;padding:8px 13px;cursor:pointer}
.ncrept .filter-toolbar .primary{background:#641920;color:#fff;border:1px solid #641920}
.ncrept .filter-toolbar .link{border:0;background:none;color:#641920;padding:7px 0}
.ncrept .bad{color:#a12636;font-size:13px;margin:10px 0 0}
.ncrept .note{background:#fff8e8;border:1px solid #f0dfb5;border-radius:9px;padding:9px 12px;color:#5d4a1d;font-size:13px;margin:0 0 12px}
.ncrept .empty{color:#85727a;text-align:center;padding:18px}
.ncrept .config{margin:0 0 14px;border:1px solid #e9d7de;border-radius:12px;background:#fff;padding:0 14px}
.ncrept .config>summary{cursor:pointer;color:#81243e;font-weight:750;padding:13px 0}
.ncrept .config h3{font-size:15px;color:#641920;margin:16px 0 4px}
.ncrept .config select,.ncrept .config input[type=number]{border:1px solid #dec8cd;border-radius:7px;padding:5px 7px;background:#fff;max-width:100%}
.ncrept .config select{min-width:130px;width:auto!important;appearance:auto}.ncrept .config input[type=checkbox]{width:18px;height:18px}
.ncrept .config .parts{display:flex;gap:5px}.ncrept .config .parts input{width:100px}
.ncrept .config .action{background:#641920;color:#fff;border:1px solid #641920;border-radius:8px;padding:9px 14px;margin:12px 0 14px;font-weight:700}
.ncrept .muted{color:#85727a;font-size:13px}
@media(max-width:650px){.ncrept .bill-filter-grid{grid-template-columns:1fr}.ncrept .filter-dates{grid-template-columns:1fr}.ncrept .filter-toolbar{display:grid;grid-template-columns:1fr 1fr}}
@media print{#sidebar,.navbar,.ncrept .nc-bill-tools,.ncrept .config,.pos-intro .top-actions{display:none!important}}
</style>
<div class="ncpos ncbill ncrept" id="ncrept">
    <section class="pos-intro">
        <div>
            <h1>{{ $T($title) }}</h1>
            <p>{{ $T($subtitle) }} · {{ $period->label() }}</p>
        </div>
        <div class="top-actions"><a href="{{ route('accounts.reports.hub') }}"><button type="button">{{ $ne ? '← प्रतिवेदन सूची' : '← Reports' }}</button></a></div>
    </section>
    <div class="wrapb">
        <details class="nc-bill-tools" id="tools" @if ($error || request()->has('period')) open @endif>
            <summary>{{ $fin ? ($ne ? 'अवधि छान्नुहोस् - प्रिन्ट गर्नुहोस्' : 'Choose period - Print') : ($ne ? 'बिल खोज्नुहोस् - प्रिन्ट गर्नुहोस्' : 'Search records - Print') }}</summary>
            <div class="nc-bill-tools-body">
                <div class="list-totals" id="listTotals"></div>
                <form method="GET" class="bill-filter-panel" id="periodForm">
                    <div class="bill-filter-grid">
                        @unless ($fin)
                            <div><label for="keyword">{{ $ne ? 'नम्बर वा नाम' : 'Number or name' }}</label><input type="search" id="keyword" autocomplete="off" placeholder="{{ $ne ? 'नम्बर, पक्ष वा विवरण खोज्नुहोस्' : 'Search number, party or details' }}"></div>
                        @endunless
                        @if ($statusFilter)
                            <div><label for="status">{{ $ne ? 'अवस्था' : 'Status' }}</label>
                                <select id="status" data-no-search>
                                    <option value="">{{ $ne ? 'सबै' : 'All' }}</option>
                                    <option value="due">{{ $ne ? 'बाँकी भएको' : 'Outstanding' }}</option>
                                    <option value="paid">{{ $ne ? 'चुक्ता' : 'Paid' }}</option>
                                    @if ($partial)<option value="partial">{{ $ne ? 'आंशिक' : 'Partial' }}</option>@endif
                                </select></div>
                        @endif
                        <div><label for="period">{{ $ne ? 'अवधि' : 'Period' }}</label>
                            <select name="period" id="period" data-no-search>
                                @foreach ($periods as $value => $label)
                                    <option value="{{ $value }}" @selected($period->preset === $value)>{{ $T($label) }}</option>
                                @endforeach
                            </select></div>
                        <div class="filter-dates" id="dates" @unless ($custom) hidden @endunless>
                            <div><label>{{ $ne ? 'देखि' : 'From' }}</label>
                                <div class="rdate" data-date="from"><input type="date" class="dp-ad" aria-label="From"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-०१" aria-label="From (BS)"><button type="button" class="dp-mode">AD</button><input type="hidden" name="from" class="dp-value" value="{{ $custom ? request('from') : '' }}"></div></div>
                            <div><label>{{ $ne ? 'सम्म' : 'To' }}</label>
                                <div class="rdate" data-date="to"><input type="date" class="dp-ad" aria-label="To"><input type="text" class="dp-bs" hidden autocomplete="off" placeholder="२०८३-०८-१७" aria-label="To (BS)"><button type="button" class="dp-mode">AD</button><input type="hidden" name="to" class="dp-value" value="{{ $custom ? request('to') : '' }}"></div></div>
                        </div>
                    </div>
                    <p class="bad" id="filterError" role="alert" @unless ($error) hidden @endunless>{{ $error ? ($ne ? 'मिति दायरा मिलेन।' : 'Invalid date range.') : '' }}</p>
                    <div class="filter-toolbar">
                        <button type="button" class="primary" id="csv">{{ $ne ? 'CSV निकाल्नुहोस्' : 'Export CSV' }}</button>
                        <button type="button" class="link" id="clear">{{ $ne ? 'फिल्टर हटाउनुहोस्' : 'Clear filters' }}</button>
                        <button type="button" class="primary" id="print">{{ $ne ? 'फिल्टरअनुसार प्रिन्ट' : 'Print filtered' }}</button>
                    </div>
                </form>
            </div>
        </details>

        @foreach ($notes as $note)<p class="note">{{ $T($note) }}</p>@endforeach

        @if ($config)
            <details class="config" id="classify" @if ($errors->has('accounts') || $errors->has('flows') || $fin['blocked']) open @endif>
                <summary>{{ $ne ? 'खाता र नगदप्रवाहको वर्गीकरण मिलाउनुहोस्' : 'Configure account and cash-flow classifications' }}</summary>
                <p class="note">{{ $ne ? 'यो प्रतिवेदनको वर्गीकरण मात्र हो; पुरानो हिसाब बदलिँदैन। मौज्दात नमिलेमा मूल खाता/कारोबार सच्याउनुपर्छ। नगदसरहमा समावेश हुने खाता जिम्मेवार व्यक्तिले पुष्टि गर्नुहोस्।' : 'These are report classifications only; journals stay unchanged. Fix original accounts/journals for balance differences. Confirm which accounts qualify as cash equivalents.' }}</p>
                @foreach (['accounts', 'flows'] as $field)@error($field)<p class="bad">{{ $message }}</p>@enderror @endforeach
                <form method="POST" action="{{ route('accounts.reports.classify') }}">
                    @csrf
                    <input type="hidden" name="from" value="{{ $period->from?->toDateString() }}">
                    <input type="hidden" name="to" value="{{ ($period->to ?? today())->toDateString() }}">
                    <div class="scroll"><table>
                        <thead><tr><th>{{ $ne ? 'खाता' : 'Account' }}</th><th>{{ $ne ? 'वर्ग' : 'Class' }}</th><th>{{ $ne ? 'नगदप्रवाहको वर्ग' : 'Cash-flow category' }}</th><th>{{ $ne ? 'नगद / नगदसरहमा समावेश' : 'Cash / equivalent' }}</th></tr></thead>
                        <tbody>
                        @foreach ($config['accounts'] as $a)
                            <tr>
                                <td>{{ $a->code }} · {{ __($a->name) }}</td>
                                <td><select name="accounts[{{ $a->id }}][group]" aria-label="{{ $a->code }} {{ $ne ? 'खाता वर्ग' : 'account class' }}" data-no-search @disabled(! $config['can'])>
                                    @foreach (['asset' => ['सम्पत्ति', 'Asset'], 'liability' => ['दायित्व', 'Liability'], 'equity' => ['पूँजी / कोष', 'Capital / funds'], 'income' => ['आम्दानी', 'Income'], 'expense' => ['खर्च', 'Expense']] as $v => $label)
                                        <option value="{{ $v }}" @selected($a->report_group === $v)>{{ $T($label) }}</option>
                                    @endforeach
                                </select></td>
                                <td><select name="accounts[{{ $a->id }}][flow]" aria-label="{{ $a->code }} {{ $ne ? 'नगदप्रवाह वर्ग' : 'cash-flow category' }}" data-no-search @disabled(! $config['can'])>
                                    <option value="">{{ $ne ? 'स्वतः / जाँच्न बाँकी' : 'Automatic / pending' }}@unless ($a->cash_flow_class) ({{ $T(\App\Models\LedgerAccount::CASH_FLOW_CLASSES[$config['flowOf']($a)]) }})@endunless</option>
                                    @foreach (\App\Models\LedgerAccount::CASH_FLOW_CLASSES as $v => $label)
                                        <option value="{{ $v }}" @selected($a->cash_flow_class === $v)>{{ $T($label) }}</option>
                                    @endforeach
                                </select></td>
                                <td><input type="hidden" name="accounts[{{ $a->id }}][cash]" value="0"><input type="checkbox" name="accounts[{{ $a->id }}][cash]" value="1" aria-label="{{ $a->code }} {{ $ne ? 'नगदसरह' : 'cash equivalent' }}" @checked($a->is_cash_equivalent) @disabled(! $config['can'])></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <h3>{{ $ne ? 'कारोबारअनुसार नगदप्रवाह — आवश्यक भए मात्र' : 'Cash-flow overrides by transaction — only when needed' }}</h3>
                    <p class="muted">{{ $ne ? 'मिश्रित कारोबारमा विभाजन छान्नुहोस्। आएको रकम + र गएको रकम − राख्नुहोस्; तीन भागको जम्मा खुद नगद परिवर्तनसँग मिल्नुपर्छ।' : 'For mixed transactions choose Split. Enter inflows positive and outflows negative; the three parts must equal the net cash change.' }}</p>
                    <div class="scroll"><table>
                        <thead><tr><th>{{ $ne ? 'मिति / कारोबार' : 'Date / transaction' }}</th><th class="n">{{ $ne ? 'खुद नगद परिवर्तन' : 'Net cash change' }}</th><th>{{ $ne ? 'वर्ग' : 'Category' }}</th><th>{{ $ne ? 'विभाजन: सञ्चालन / लगानी / वित्तीय' : 'Split: operating / investing / financing' }}</th></tr></thead>
                        <tbody>
                        @forelse ($config['transactions'] as $t)
                            @php $chosen = $t['rule']?->category ?? ''; $k = $t['ref']; @endphp
                            <tr data-flow>
                                <td>{{ bs_date($t['date']) }} · {{ $t['label'] }}@if ($t['category'] === 'unclassified' || $t['stale'])<br><small class="bad">{{ $t['stale'] ? ($ne ? 'कारोबार बदलिएको छ; फेरि छान्नुहोस्' : 'The transaction changed; choose again') : ($ne ? 'वर्गीकरण बाँकी' : 'Unclassified') }}</small>@endif</td>
                                <td class="n">{{ money($t['net'], false) }}</td>
                                <td><select name="flows[{{ $k }}][category]" aria-label="{{ $t['label'] }}" data-no-search @disabled(! $config['can'])>
                                    <option value="">{{ $ne ? 'स्वतः' : 'Automatic' }} ({{ $T(\App\Models\LedgerAccount::CASH_FLOW_CLASSES[$t['automatic']] ?? $t['automatic']) }})</option>
                                    @foreach (['operating' => ['सञ्चालन', 'Operating'], 'investing' => ['लगानी', 'Investing'], 'financing' => ['वित्तीय व्यवस्था', 'Financing'], 'split' => ['विभाजन', 'Split']] as $v => $label)
                                        <option value="{{ $v }}" @selected($chosen === $v)>{{ $T($label) }}</option>
                                    @endforeach
                                </select></td>
                                <td><div class="parts" @if ($chosen !== 'split') hidden @endif>
                                    @foreach (['operating' => ['सञ्चालन', 'Operating'], 'investing' => ['लगानी', 'Investing'], 'financing' => ['वित्तीय', 'Financing']] as $v => $label)
                                        <input type="number" step="0.01" name="flows[{{ $k }}][parts][{{ $v }}]" value="{{ $t['rule']?->parts[$v] ?? 0 }}" placeholder="{{ $T($label) }}" aria-label="{{ $t['label'] }} {{ $T($label) }}" @disabled(! $config['can'])>
                                    @endforeach
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="muted">{{ $ne ? 'यो अवधिमा नगद कारोबार छैन।' : 'No cash transactions in this period.' }}</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    @if ($config['can'])
                        <button type="submit" class="action">{{ $ne ? 'वर्गीकरण सुरक्षित गरी प्रतिवेदन मिलाउनुहोस्' : 'Save classifications and refresh report' }}</button>
                    @else
                        <p class="muted">{{ $ne ? 'प्रतिवेदन वर्गीकरण मिलाउने अनुमति छैन।' : 'Report configuration permission is required.' }}</p>
                    @endif
                </form>
            </details>
        @endif

        @if ($error)
        @elseif ($rows->isEmpty())
            <p class="empty bcard" id="emptyNote">{{ $ne ? 'अभिलेख भेटिएन।' : 'No records found.' }}</p>
        @else
            <p class="empty bcard" id="emptyNote" hidden>{{ $ne ? 'अभिलेख भेटिएन।' : 'No records found.' }}</p>
            <div class="scroll bcard" style="padding:0" id="tableWrap">
                <table id="reportTable" class="report-table">
                    <thead><tr>@foreach ($heads as $i => $h)<th class="{{ in_array($i, $money, true) ? 'n' : '' }}">{{ $T($h) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($rows as $r => $row)
                            <tr @class(['strong' => in_array($r, $strong, true)]) @if ($due !== null) data-due="{{ (float) $row[$due] }}" @endif @if ($paid !== null) data-paid="{{ (float) $row[$paid] }}" @endif>
                                @foreach ($row as $i => $cell)<td class="{{ in_array($i, $money, true) ? 'n' : '' }}" @if (in_array($i, $money, true) && ! $fin) data-v="{{ (float) $cell }}" @endif>{{ in_array($i, $money, true) && $cell !== '' ? money($cell, false) : $T($cell) }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($money && ! $fin)
                        <tfoot><tr>@foreach ($heads as $i => $h)<td class="{{ in_array($i, $money, true) ? 'n' : '' }}" data-total="{{ in_array($i, $money, true) ? $i : '' }}">{{ $i === 0 ? ($ne ? 'जम्मा' : 'Total') : '' }}</td>@endforeach</tr></tfoot>
                    @endif
                </table>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
'use strict';
const $ = id => document.getElementById(id);
const NE = @json($ne), BLOCKED = @json((bool) ($fin['blocked'] ?? false)), t = (n, e) => NE ? n : e;
const META = {title: @json($T($title)), office: @json($office?->name ?? ''), period: @json($period->label()), file: @json($key)};
document.body.classList.add('ncpos-page');
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const fmt = n => Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

/* ---------- Dates: AD or BS, always sent as AD ---------- */
function bsOf(ad) { try { return ad && window.NepaliFunctions ? NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') : ''; } catch (e) { return ''; } }
function adOf(bs) { try { const v = NepaliFunctions.ConvertToNumber(String(bs)).trim(), m = v.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/); if (!m) return ''; const b = m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2), ad = NepaliFunctions.BS2AD(b, 'YYYY-MM-DD', 'YYYY-MM-DD'); return ad && NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD') === b ? ad : ''; } catch (e) { return ''; } }
const form = $('periodForm');
const submitDates = () => { const f = form.querySelector('[name=from]').value, z = form.querySelector('[name=to]').value; if (f && z && f > z) { $('filterError').hidden = false; $('filterError').textContent = t('मिति दायरा मिलेन।', 'Invalid date range.'); return; } if (f || z) form.submit(); };
document.querySelectorAll('#ncrept [data-date]').forEach(box => {
    const ad = box.querySelector('.dp-ad'), bs = box.querySelector('.dp-bs'), mode = box.querySelector('.dp-mode'), value = box.querySelector('.dp-value');
    let m = 'AD';
    const setMode = x => { m = x; ad.hidden = x !== 'AD'; bs.hidden = x !== 'BS'; mode.textContent = x; };
    ad.value = value.value; bs.value = bsOf(value.value);
    ad.onchange = () => { value.value = ad.value; bs.value = bsOf(ad.value); submitDates(); };
    const fromBs = () => { const v = adOf(bs.value); if (v || !bs.value.trim()) { value.value = v; ad.value = v; submitDates(); } };
    bs.onchange = fromBs;
    if (window.jQuery && jQuery.fn.NepaliDatePicker) { try { jQuery(bs).NepaliDatePicker({dateFormat: 'YYYY-MM-DD', language: NE ? 'nepali' : 'english', onSelect: () => setTimeout(fromBs)}); } catch (e) {} }
    mode.onclick = () => setMode(m === 'AD' && window.NepaliFunctions ? 'BS' : 'AD');
    setMode(NE && window.NepaliFunctions ? 'BS' : 'AD');
});
$('period').onchange = () => {
    const custom = $('period').value === 'custom';
    $('dates').hidden = !custom;
    if (!custom) { form.querySelectorAll('.dp-value').forEach(i => i.value = ''); form.submit(); }
};
form.onsubmit = () => { form.querySelectorAll('.dp-value').forEach(i => { if (!i.value) i.disabled = true; }); };

/* ---------- Number / name and status: on the page ---------- */
const table = $('reportTable'), rows = table ? [...table.tBodies[0].rows] : [];
function visible() { return rows.filter(r => !r.hidden); }
function refresh() {
    const q = ($('keyword')?.value || '').trim().toLowerCase(), s = $('status')?.value || '';
    rows.forEach(r => {
        let ok = !q || r.textContent.toLowerCase().includes(q);
        const due = r.dataset.due === undefined ? null : Number(r.dataset.due), paid = r.dataset.paid === undefined ? null : Number(r.dataset.paid);
        if (s === 'due' && (due === null || due <= 0)) ok = false;
        if (s === 'paid' && (due === null || due > 0)) ok = false;
        if (s === 'partial' && (due === null || due <= 0 || paid === null || paid <= 0)) ok = false;
        r.hidden = !ok;
    });
    const shown = visible();
    $('listTotals').textContent = t('फिल्टर अनुसार अभिलेख: ', 'Filtered records: ') + shown.length + ' / ' + rows.length;
    if (table) {
        table.querySelectorAll('tfoot [data-total]').forEach(td => { if (td.dataset.total !== '') td.textContent = fmt(shown.reduce((n, r) => n + Number(r.cells[td.dataset.total].dataset.v || 0), 0)); });
        $('tableWrap').hidden = !shown.length; $('emptyNote').hidden = !!shown.length;
    }
}
$('keyword') && ($('keyword').oninput = refresh);
$('status') && ($('status').onchange = refresh);
$('clear').onclick = () => {
    if ($('keyword')) $('keyword').value = '';
    if ($('status')) $('status').value = '';
    if ($('period').value !== 'all' || new URLSearchParams(location.search).has('period')) { location.href = location.pathname + '?period=all'; return; }
    refresh();
};
function blocked(what) {
    if (!BLOCKED) return false;
    $('filterError').hidden = false;
    $('filterError').textContent = what === 'csv'
        ? t('पहिले देखाइएको हिसाब/वर्गीकरण मिलाउनुहोस्। त्यसपछि CSV निकाल्न मिल्छ।', 'Resolve the displayed accounting/classification issues before exporting.')
        : t('पहिले देखाइएको हिसाब/वर्गीकरण मिलाउनुहोस्। त्यसपछि प्रिन्ट गर्न मिल्छ।', 'Resolve the displayed accounting/classification issues before printing.');
    return true;
}
const cells = tr => [...tr.cells].map(td => td.textContent.trim());
$('csv').onclick = () => {
    if (blocked('csv') || !table) return;
    const out = [cells(table.tHead.rows[0]), ...visible().map(cells)];
    const c = v => '"' + String(/^[=+@\-\t\r]/.test(v) && !/^-?[\d,]+(\.\d+)?$/.test(v) ? "'" + v : v).replace(/"/g, '""') + '"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + out.map(r => r.map(c).join(',')).join('\r\n')], {type: 'text/csv;charset=utf-8'})); a.download = META.file + '-report.csv'; a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};
$('print').onclick = () => {
    if (blocked('print')) return;
    const win = window.open('', '_blank');
    if (!win) { alert(t('प्रिन्टका लागि पपअप अनुमति दिनुहोस्।', 'Allow popups to print.')); return; }
    const shown = visible();
    const body = table ? '<table class="report-table"><thead><tr>' + cells(table.tHead.rows[0]).map(h => '<th>' + esc(h) + '</th>').join('') + '</tr></thead><tbody>'
        + shown.map(r => '<tr' + (r.classList.contains('strong') ? ' style="font-weight:700"' : '') + '>' + cells(r).map(v => '<td>' + esc(v) + '</td>').join('') + '</tr>').join('') + '</tbody></table>' : '<p>' + t('अभिलेख भेटिएन।', 'No records found.') + '</p>';
    const notes = [...document.querySelectorAll('#ncrept .wrapb > .note')].map(p => '<p>' + esc(p.textContent) + '</p>').join('');
    win.document.write('<!doctype html><html><head><meta charset="utf-8"><title>' + esc(META.title) + '</title><style>*{box-sizing:border-box}html,body{margin:0;padding:0;color:#222;font-family:Arial,sans-serif;font-size:10px}body{padding:8px}h2{font-size:14px;color:#842039;margin:0 0 5px}p{font-size:9px;margin:3px 0 6px}table.report-table{width:100%;border-collapse:collapse;font-size:9px;margin:5px 0}table.report-table th,table.report-table td{border:1px solid #ccc;padding:3px 4px;text-align:left;line-height:1.2;vertical-align:top;overflow-wrap:anywhere}table.report-table th{background:#f5e8ec}table.report-table tr{break-inside:avoid}table.report-table thead{display:table-header-group}button{margin-top:10px}@page{size:A4 portrait;margin:8mm}@media print{button{display:none!important}}</style></head><body>'
        + '<h2>' + esc(META.title) + '</h2><p>' + esc(META.office) + '</p><p>' + esc(t('अभिलेख: ', 'Records: ') + shown.length) + '</p><p>' + esc(t('अवधि: ', 'Period: ') + META.period) + '</p>' + notes + body
        + '<button onclick="window.print()">Print / Save PDF</button></body></html>');
    win.document.close();
};

/* ---------- Classification: the split boxes only for a split ---------- */
document.querySelectorAll('#classify [data-flow] select').forEach(sel => {
    sel.onchange = () => { sel.closest('tr').querySelector('.parts').hidden = sel.value !== 'split'; };
});
refresh();
})();
</script>
@endpush
