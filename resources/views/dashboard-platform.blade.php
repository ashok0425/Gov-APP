{{--
    The super admin's view of the whole service, when no office is open — the
    Nepal Connect platform dashboard design. Every figure is counted from the
    records (AuthController::platform); a chart with nothing to show says so
    instead of guessing.
--}}
@php
    $data = [
        'offices' => $offices, 'activeOffices' => $activeOffices, 'inactiveOffices' => $inactiveOffices, 'newOffices' => $newOffices,
        'employees' => $employees, 'activeEmployees' => $activeEmployees, 'officeAdmins' => $officeAdmins,
        'subscribed' => $subscribed, 'expiringSoon' => $expiringSoon, 'expired' => $expired, 'unsubscribed' => $unsubscribed,
        'incomeMonth' => $incomeMonth, 'incomeTotal' => $incomeTotal, 'entries' => $entries,
        'serviceCounts' => $serviceCounts, 'digitalUsers' => $digitalUsers, 'posts' => $posts, 'publishedPosts' => $publishedPosts,
        'growth' => $growth, 'types' => $types, 'revenueByService' => $revenueByService, 'warnDays' => \App\Models\Office::EXPIRY_WARNING_DAYS,
        'expiring' => $expiringList->map(fn ($o) => [
            'name' => $o->name, 'phone' => $o->phone, 'expires' => bs_date($o->expires_on), 'expired' => $o->expires_on && $o->expires_on->lt(today()),
            'renew' => route('offices.edit', $o).'#subscription',
        ])->values(),
        'officesList' => $allOffices,
        'links' => [
            'all' => route('offices.index'), 'active' => route('offices.index', ['state' => 'active']), 'inactive' => route('offices.index', ['state' => 'inactive']),
            'subscribed' => route('offices.index', ['state' => 'subscribed']), 'soon' => route('offices.index', ['state' => 'soon']), 'expired' => route('offices.index', ['state' => 'expired']),
            'employees' => route('access.index'), 'add' => route('offices.create'), 'posts' => \Illuminate\Support\Facades\Route::has('blogs.index') ? route('blogs.index') : null,
        ],
        'csrf' => csrf_token(),
        'lang' => str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en',
        'localeUrl' => url('locale'),
    ];
@endphp
<style>
    main.content:has(.ncdash){background:#f6f3f4}
    .ncdash{color:#24252a;font:15px system-ui,'Noto Sans Devanagari',sans-serif;margin:-1.5rem -1.5rem 0}
    @media(min-width:992px){.ncdash{margin:-2.5rem -2.5rem 0}}
    @media(max-width:767.98px){.ncdash{margin:-14px -12px 0}}
    .ncdash .dhead{background:#50091c;color:#fff;padding:19px 24px;display:flex;align-items:center;justify-content:space-between;gap:10px;box-shadow:0 3px 14px #50091c22}
    .ncdash .dhead strong{letter-spacing:.5px}
    .ncdash .dhead small{display:block;color:#ead7dd}
    .ncdash .dhead button{background:transparent;border:1px solid #c9a7b2;color:#fff;border-radius:4px;padding:7px 12px;cursor:pointer}
    .ncdash main{max-width:1400px;margin:auto;padding:16px}
    .ncdash h2{font-size:18px;margin:0 0 12px;color:#24252a;font-weight:700}
    .ncdash p{color:#73747b;margin:6px 0 14px;font-size:13px}
    .ncdash .grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
    .ncdash .card,.ncdash section{background:#fff;border-radius:14px;padding:16px;border:1px solid #eee6e9;box-shadow:0 4px 18px #50091c08}
    .ncdash .card{display:block;min-width:0;text-align:left;color:inherit;text-decoration:none;border-top:3px solid #a45b70}
    .ncdash a.card:hover{border-color:#50091c;text-decoration:none;color:inherit}
    .ncdash .card span{display:block;color:#68707d;font-size:13px}
    .ncdash .card b{display:block;font-size:32px;margin:8px 0;line-height:1.1}
    .ncdash .card small{color:#777;font-size:12px}
    .ncdash .green{color:#22805d}.ncdash .red{color:#650b24}.ncdash .amber{color:#a66a13}
    .ncdash section{margin-top:16px}
    .ncdash .split{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .ncdash .split .grid{grid-template-columns:1fr 1fr}
    .ncdash .action{display:inline-block;background:#50091c;color:#fff;border:0;border-radius:4px;padding:9px 13px;text-decoration:none;cursor:pointer}
    .ncdash .action:hover{color:#fff;text-decoration:none;filter:brightness(1.15)}
    .ncdash .bar{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
    .ncdash table{width:100%;border-collapse:collapse;font-size:13px}
    .ncdash th,.ncdash td{text-align:left;padding:11px 7px;border-bottom:1px solid #eee}
    .ncdash th{background:#f8f8fa;color:#68707d}
    .ncdash .pill{background:#e5f3eb;color:#237454;padding:4px 7px;border-radius:12px;font-size:11px}
    .ncdash .pill.off{background:#f1eaec;color:#73747b}
    .ncdash .muted{color:#777}
    .ncdash input[type=text]{width:100%;padding:9px;border:1px solid #ccc;border-radius:4px;margin:12px 0}
    .ncdash .note{font-size:12px;color:#777;margin-top:15px}
    .ncdash .visuals{display:grid;grid-template-columns:1fr 1.4fr;gap:14px}
    .ncdash .visuals section{min-width:0}
    .ncdash .chartbody{display:flex;align-items:center;gap:20px;flex-wrap:wrap}
    .ncdash .ring{width:145px;height:145px;flex:none}
    .ncdash .legend{flex:1;min-width:145px}
    .ncdash .legend div{display:flex;align-items:center;gap:8px;margin:12px 0;font-size:13px}
    .ncdash .legend b{margin-left:auto}
    .ncdash .dot{width:10px;height:10px;border-radius:3px;display:inline-block}
    .ncdash .track{height:9px;background:#f0e9ec;border-radius:9px;overflow:hidden;margin:7px 0 15px}
    .ncdash .track i{display:block;height:100%;border-radius:9px}
    .ncdash .chartsvg{width:100%;height:auto;display:block}
    .ncdash .chartnote{font-size:12px;color:#777}
    .ncdash .todaybar{display:flex;align-items:center;gap:5px;margin:0 0 12px;color:#50091c}
    .ncdash .todaylabel,.ncdash .todaytoggle{border:1px solid #d9cbd0;border-radius:6px;padding:5px 7px;font-size:12px;line-height:1.5;white-space:nowrap;min-height:30px}
    .ncdash .todaylabel{background:#fbf4f6;font-weight:650;min-width:0;display:flex;align-items:center}
    .ncdash .todaytoggle{background:#fff;color:inherit;cursor:pointer;flex:0 0 46px;text-align:center}
    .ncdash .charthead{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:22px}
    .ncdash .charthead h2{margin:0}
    .ncdash .linkbtn{border:0;background:none;color:#50091c;text-align:left;padding:0;font-weight:bold;cursor:pointer}
    @media(max-width:1100px){.ncdash .grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media(max-width:760px){.ncdash .visuals,.ncdash .split{grid-template-columns:1fr;gap:0}.ncdash .ring{width:120px;height:120px}.ncdash .card b{font-size:25px}}
    @media(max-width:700px){.ncdash main{padding:10px}.ncdash .grid{gap:8px}.ncdash .card,.ncdash section{padding:12px}.ncdash .dhead{padding:12px}}
</style>

<div class="ncdash">
    <div class="dhead">
        <div><strong>NEPAL CONNECT</strong><small id="dRole">Super Admin</small></div>
        <button type="button" id="dLang"></button>
    </div>
    <main id="dApp"></main>
</div>

@push('scripts')
<script>
(function () {
'use strict';
const D = @json($data);
let np = D.lang === 'ne';
try { const saved = localStorage.getItem('nc-dashboard-language'); if (saved === 'en' || saved === 'ne') np = saved === 'ne'; } catch (e) {}
const t = (a, b) => np ? b : a;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const num = n => new Intl.NumberFormat(np ? 'ne-NP' : 'en-IN').format(n);
const money = n => 'रु. ' + new Intl.NumberFormat(np ? 'ne-NP' : 'en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(n || 0);
const card = (a, b, v, sub = '', cl = '', href = null) => (href ? '<a class="card" href="' + esc(href) + '">' : '<div class="card">') + '<span>' + t(a, b) + '</span><b class="' + cl + '">' + v + '</b><small>' + sub + '</small>' + (href ? '</a>' : '</div>');
const nothing = () => '<p>' + t('Nothing recorded yet.', 'अहिलेसम्म केही दर्ता भएको छैन।') + '</p>';

function ring(vals, labels, colors) {
    const total = vals.reduce((a, b) => a + b, 0);
    let offset = 0;
    return '<div class="chartbody"><svg class="ring" viewBox="0 0 120 120"><circle cx="60" cy="60" r="43" fill="none" stroke="#eee7ea" stroke-width="15"/>'
        + vals.map((v, i) => { const len = total ? v / total * 270.18 : 0; const out = '<circle cx="60" cy="60" r="43" fill="none" stroke="' + colors[i] + '" stroke-width="15" stroke-dasharray="' + len + ' ' + (270.18 - len) + '" stroke-dashoffset="' + (-offset) + '" transform="rotate(-90 60 60)"/>'; offset += len; return out; }).join('')
        + '<text x="60" y="65" text-anchor="middle" font-size="22" font-weight="bold" fill="#50091c">' + (total ? num(total) : '—') + '</text></svg><div class="legend">'
        + labels.map((l, i) => '<div><span class="dot" style="background:' + colors[i] + '"></span>' + l + '<b>' + num(vals[i]) + '</b></div>').join('') + '</div></div>';
}
function bars(vals, labels, colors, fmt = num) {
    const max = Math.max(1, ...vals);
    return labels.map((l, i) => '<div class="bar"><span>' + esc(l) + '</span><b>' + fmt(vals[i]) + '</b></div><div class="track"><i style="width:' + (vals[i] / max * 100) + '%;background:' + colors[i % colors.length] + '"></i></div>').join('');
}
function trend() {
    const a = D.growth.map(g => g.offices), b = D.growth.map(g => g.users), max = Math.max(1, ...a, ...b), step = 320 / Math.max(1, D.growth.length - 1);
    if (!a.some(Boolean) && !b.some(Boolean)) return nothing();
    const y = n => 150 - n / max * 125;
    return '<svg class="chartsvg" viewBox="0 0 400 190">' + [25, 60, 95, 130].map(v => '<path d="M35 ' + v + 'H385" stroke="#eee4e8"/>').join('')
        + [a, b].map((v, i) => '<polyline points="' + v.map((n, j) => (40 + j * step) + ',' + y(n)).join(' ') + '" fill="none" stroke="' + (i ? '#29966a' : '#800e28') + '" stroke-width="3" stroke-linejoin="round"/>'
            + v.map((n, j) => '<circle cx="' + (40 + j * step) + '" cy="' + y(n) + '" r="3.5" fill="' + (i ? '#29966a' : '#800e28') + '"><title>' + n + '</title></circle>').join('')).join('')
        + D.growth.map((g, j) => '<text x="' + (40 + j * step) + '" y="174" font-size="10" text-anchor="middle" fill="#777">' + esc(g.label.split(' ')[0]) + '</text>').join('')
        + '</svg><div class="chartnote">● ' + t('Organizations added', 'नयाँ संस्था') + ' &nbsp; <span style="color:#29966a">● ' + t('Users added', 'नयाँ प्रयोगकर्ता') + '</span> · ' + t('last six months (BS)', 'पछिल्ला ६ महिना (वि.सं.)') + '</div>';
}
function charts() {
    const c = ['#800e28', '#29966a', '#6383ba', '#c9a9b5'], s = D.serviceCounts, typeNames = Object.keys(D.types), r = D.revenueByService;
    return '<p>' + t('Counted from the records; nothing is estimated.', 'अभिलेखबाट गणना गरिएको; केही अनुमान गरिएको छैन।') + '</p><div class="visuals">'
        + '<section><h2>' + t('Service mix', 'सेवाको वितरण') + '</h2>' + ring([s.digital, s.accounting, s.both, s.none], [t('Digital System Only', 'डिजिटल प्रणाली मात्र'), t('Accounting System Only', 'लेखा प्रणाली मात्र'), t('Both Systems', 'दुवै प्रणाली'), t('None', 'कुनै छैन')], c) + '</section>'
        + '<section><h2>' + t('Monthly growth', 'मासिक वृद्धि') + '</h2>' + trend() + '</section>'
        + '<section><h2>' + t('Content status', 'सामग्रीको अवस्था') + '</h2>' + ring([D.publishedPosts, D.posts - D.publishedPosts], [t('Published', 'प्रकाशित'), t('Other', 'अन्य')], ['#29966a', '#c9a9b5']) + '</section>'
        + '<section><h2>' + t('Subscription indicators', 'सदस्यताको अवस्था') + '</h2>' + bars([D.subscribed, D.expiringSoon, D.expired, D.unsubscribed], [t('Active', 'सक्रिय'), t('Expiring soon', 'म्याद सकिन लागेका'), t('Expired', 'म्याद सकिएका'), t('No subscription', 'सदस्यता नभएका')], ['#29966a', '#d49b35', '#a83245', '#9b8d92']) + '</section>'
        + '<section><h2>' + t('Organization categories', 'संस्थाको प्रकार') + '</h2>' + (typeNames.length ? bars(typeNames.map(k => D.types[k]), typeNames, c) : nothing()) + '</section>'
        + '<section><h2>' + t('Service revenue', 'सेवागत आम्दानी') + '</h2>' + (r.digital + r.accounting + r.both + r.none > 0 ? bars([r.digital, r.accounting, r.both], [t('Digital System', 'डिजिटल प्रणाली'), t('Accounting System', 'लेखा प्रणाली'), t('Both Systems', 'दुवै प्रणाली')], c, money) : nothing()) + '</section>'
        + '</div>';
}
function serviceLabel(s) { return {both: t('Both Systems', 'दुवै प्रणाली'), digital: t('Digital System', 'डिजिटल प्रणाली'), accounting: t('Accounting System', 'लेखा प्रणाली'), none: t('None', 'कुनै छैन')}[s]; }

/* Today, in BS or AD. */
let dateBS = true;
function updateToday() {
    const label = document.getElementById('todaylabel'), btn = document.getElementById('todaytoggle');
    if (!label) return;
    const now = new Date(), locale = np ? 'ne-NP' : 'en-US';
    const parts = new Intl.DateTimeFormat(locale, {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(now), get = k => parts.find(x => x.type === k)?.value || '';
    let text = [get('year'), get('month'), get('day'), get('weekday')].join(' – ');
    if (dateBS && window.NepaliFunctions) {
        try {
            const ad = new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu'}).format(now), [y, m, d] = NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD').split('-').map(Number);
            const months = t(['Baisakh', 'Jestha', 'Asar', 'Shrawan', 'Bhadra', 'Ashoj', 'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra'], ['वैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज', 'कात्तिक', 'मंसिर', 'पुस', 'माघ', 'फागुन', 'चैत']);
            const n = v => new Intl.NumberFormat(locale, {useGrouping: false}).format(v);
            text = [n(y), months[m - 1], n(d), get('weekday')].join(' – ');
        } catch (e) { dateBS = false; }
    }
    label.textContent = t('Today', 'आज') + ' · ' + text;
    btn.textContent = dateBS ? t('BS', 'वि.सं.') : t('AD', 'ई.सं.');
}

function render() {
    document.documentElement.lang = np ? 'ne' : 'en';
    document.getElementById('dLang').textContent = np ? 'English' : 'नेपाली';
    const L = D.links, s = D.serviceCounts, r = D.revenueByService;
    document.getElementById('dApp').innerHTML = '<div class="todaybar"><span class="todaylabel" id="todaylabel"></span><button class="todaytoggle" id="todaytoggle" type="button"></button></div>'
        + '<div class="grid">' + card('Total organizations', 'जम्मा संस्था', num(D.offices), t(':n new this month', 'यो महिना :n नयाँ').replace(':n', num(D.newOffices)), '', L.all)
        + card('Active organizations', 'सक्रिय संस्था', num(D.activeOffices), '', 'green', L.active)
        + card('Inactive organizations', 'निष्क्रिय संस्था', num(D.inactiveOffices), '', D.inactiveOffices ? 'red' : '', L.inactive)
        + card('Employees', 'कर्मचारी', num(D.employees), t(':n office admins', ':n कार्यालय एडमिन').replace(':n', num(D.officeAdmins)), '', L.employees) + '</div>'
        + '<div class="charthead"><h2>' + t('Visual analytics', 'ग्राफिकल विश्लेषण') + '</h2></div>' + charts()
        + '<section><h2>' + t('Service distribution', 'सेवाअनुसार संस्था') + '</h2><div class="grid">' + card('Digital System Only', 'डिजिटल प्रणाली मात्र', num(s.digital)) + card('Accounting System Only', 'लेखा प्रणाली मात्र', num(s.accounting)) + card('Both Systems', 'दुवै प्रणाली', num(s.both)) + card('No System Assigned', 'प्रणाली नतोकिएका', num(s.none)) + '</div><p>' + t('Each organization is counted once, by the modules it has switched on.', 'प्रत्येक संस्था एकपटक मात्र, खुला गरिएका मोड्युलअनुसार गणना हुन्छ।') + '</p></section>'
        + '<div class="split"><section><h2>' + t('Institutional Digital System', 'संस्थागत डिजिटल प्रणाली') + '</h2><p>' + t('Organization profile, notices, activities, progress reports, photo and video galleries, and public documents.', 'संस्थाको परिचय, सूचना, गतिविधि, प्रगति प्रतिवेदन, फोटो तथा भिडियो ग्यालरी र सार्वजनिक कागजात।') + '</p><div class="grid">'
        + card('Digital system organizations', 'डिजिटल प्रणाली लिएका संस्था', num(s.digital + s.both)) + card('Digital portal users', 'डिजिटल पोर्टल प्रयोगकर्ता', num(D.digitalUsers)) + card('Total website posts', 'जम्मा पोस्ट', num(D.posts), '', '', L.posts) + card('Published posts', 'प्रकाशित पोस्ट', num(D.publishedPosts), '', 'green', L.posts) + '</div></section>'
        + '<section><h2>' + t('Accounting Management System', 'लेखा व्यवस्थापन प्रणाली') + '</h2><div class="grid">'
        + card('Active subscriptions', 'सक्रिय सदस्यता', num(D.subscribed), '', 'green', L.subscribed) + card('Expiring soon', 'म्याद सकिन लागेका', num(D.expiringSoon), t('Within :n days', ':n दिनभित्र').replace(':n', num(D.warnDays)), 'amber', L.soon)
        + card('Expired', 'म्याद सकिएका', num(D.expired), '', D.expired ? 'red' : '', L.expired) + card('No subscription', 'सदस्यता नभएका', num(D.unsubscribed), '', '', L.all) + '</div></section></div>'
        + '<section><h2>' + t('Platform revenue', 'नेपाल कनेक्टको आम्दानी') + '</h2><div class="grid">' + card('This month', 'यो महिना', money(D.incomeMonth)) + card('Total subscription income', 'कुल सदस्यता आम्दानी', money(D.incomeTotal))
        + card('Digital System Revenue', 'डिजिटल प्रणाली आम्दानी', money(r.digital), r.both ? t('+ :m from both systems', '+ दुवै प्रणालीबाट :m').replace(':m', money(r.both)) : '') + card('Accounting revenue', 'लेखा प्रणाली आम्दानी', money(r.accounting)) + '</div></section>'
        + '<section><h2>' + t('Expiring and expired', 'म्याद सकिन लागेका तथा सकिएका') + '</h2><table><thead><tr><th>' + t('Organization', 'संस्था') + '</th><th>' + t('Expires', 'म्याद') + '</th><th></th></tr></thead><tbody>'
        + (D.expiring.map(o => '<tr><td><b>' + esc(o.name) + '</b>' + (o.phone ? '<br><small class="muted">' + esc(o.phone) + '</small>' : '') + '</td><td class="' + (o.expired ? 'red' : 'amber') + '">' + esc(o.expires) + '</td><td style="text-align:right"><a class="action" href="' + esc(o.renew) + '">' + t('Renew', 'नवीकरण') + '</a></td></tr>').join('')
            || '<tr><td colspan="3" class="muted" style="text-align:center">' + t('Nothing expiring soon', 'म्याद सकिन लागेको छैन') + '</td></tr>') + '</tbody></table></section>'
        + '<section><div class="bar"><h2>' + t('Newest organizations', 'नयाँ दर्ता भएका संस्था') + '</h2><a class="action" href="' + esc(L.add) + '">+ ' + t('Add organization', 'संस्था थप्नुहोस्') + '</a></div>'
        + '<input id="dSearch" type="text" placeholder="' + esc(t('Search organization', 'संस्था खोज्नुहोस्')) + '"><table><thead><tr><th>' + t('Organization', 'संस्था') + '</th><th>' + t('Services', 'सेवा') + '</th><th>' + t('Logins', 'लगइन') + '</th><th>' + t('Status', 'अवस्था') + '</th></tr></thead><tbody id="dList"></tbody></table></section>'
        + '<div class="note">' + t(':n entries in all books · open an organization to see its own dashboard.', 'सबै खातामा :n कारोबार · संस्थाको आफ्नै ड्यासबोर्ड हेर्न संस्था खोल्नुहोस्।').replace(':n', num(D.entries)) + '</div>';
    document.getElementById('todaytoggle').onclick = () => { dateBS = !dateBS; updateToday(); };
    document.getElementById('dSearch').oninput = draw;
    updateToday(); draw();
}
function draw() {
    const q = (document.getElementById('dSearch').value || '').toLowerCase();
    const rows = D.officesList.filter(o => !q || o.name.toLowerCase().includes(q)).slice(0, q ? 50 : 8);
    document.getElementById('dList').innerHTML = rows.map(o => '<tr><td><form method="POST" action="' + esc(o.open) + '" style="display:inline"><input type="hidden" name="_token" value="' + esc(D.csrf) + '"><button class="linkbtn" title="' + esc(t('Open its accounts', 'यसको खाता खोल्नुहोस्')) + '">' + esc(o.name) + '</button></form><br><small class="muted">' + esc(o.date || '') + (o.type ? ' · ' + esc(o.type) : '') + ' · <a href="' + esc(o.edit) + '">' + t('Services', 'सेवा व्यवस्थापन') + '</a></small></td><td>' + serviceLabel(o.service) + '</td><td>' + num(o.users) + '</td><td><span class="pill ' + (o.status ? '' : 'off') + '">' + (o.status ? t('Active', 'सक्रिय') : t('Inactive', 'निष्क्रिय')) + '</span></td></tr>').join('')
        || '<tr><td colspan="4" class="muted" style="text-align:center">' + t('No organizations found', 'संस्था भेटिएन') + '</td></tr>';
}
document.getElementById('dLang').onclick = () => {
    np = !np;
    try { localStorage.setItem('nc-dashboard-language', np ? 'ne' : 'en'); } catch (e) {}
    fetch(D.localeUrl + '/' + (np ? 'ne' : 'en'), {credentials: 'same-origin', redirect: 'manual'});
    render();
};
render();
setInterval(updateToday, 30000);
})();
</script>
@endpush
