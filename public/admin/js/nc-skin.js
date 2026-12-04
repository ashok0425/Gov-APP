/*
 * The Nepal Connect page structure for every admin screen not rebuilt page
 * by page (those carry .ncpos / .ncdash and are left alone). In the
 * reference every register reads the same way, top to bottom:
 *
 *   title, one-line description, today's date (BS / AD)
 *   the figures
 *   a maroon "+ new" bar that opens the entry
 *   a maroon "records" bar that folds the list
 *
 * The screens already have each piece (heading, stat tiles, an Add button,
 * the list); this puts them in that order and shape. Nothing is rebuilt:
 * the bar presses the screen's own Add button, so links, popups and
 * permissions stay exactly as they were.
 */
(function () {
    'use strict';
    var main = document.querySelector('main.content');
    if (!main || document.querySelector('.ncpos, .ncdash, .nc-no-skin')) return;
    var ne = (document.documentElement.lang || '').indexOf('ne') === 0;
    var t = function (n, e) { return ne ? n : e; };

    /* 1. The heading. Card-style screens keep their title in the card's
       header: lift it out as the page title, as the reference has it. */
    var head = main.querySelector('.lg-head');
    var firstCard = Array.prototype.slice.call(main.querySelectorAll('.card')).find(function (c) { return c.querySelector(':scope > .card-header') && !c.closest('.modal'); });
    /* One line on what the screen is for, as each reference page has. */
    var path = location.pathname.replace(/\/+$/, ''), kind = new URLSearchParams(location.search).get('type');
    var hints = {
        'parties:customer': ['ग्राहकको विवरण, कारोबार र लिन बाँकी हिसाब।', 'Customers, their dealings and what they owe.'],
        'parties:supplier': ['आपूर्तिकर्ताको विवरण, कारोबार र तिर्न बाँकी हिसाब।', 'Suppliers, dealings and what is owed to them.'],
        'advances': ['पेश्की र धरौटीको दर्ता, फर्छ्योट र बाँकी।', 'Advances and deposits: given, held, settled and outstanding.'],
        'minutes': ['बैठक, निर्णय र निर्णयअनुसारका कारोबार।', 'Meetings, decisions and what was done under them.'],
        'dues': ['सदस्यको शुल्क, उठाएको र बाँकी रकम।', 'Member fees: charged, collected and outstanding.'],
        'registers': ['बेरुजु र सम्पत्ति / जिन्सीको अभिलेख।', 'Irregularities to recover and assets owned.'],
        'funds': ['आम्दानीको कोषअनुसार बाँडफाँट।', 'Income shared between funds.'],
        'categories': ['आम्दानी र खर्चका वर्ग।', 'Income and expense categories.'],
        'items': ['बिल र भुक्तानीमा छानिने सामान / शीर्षक।', 'Items and headings picked on bills and payments.'],
    };
    var segment = (path.split('/accounts/')[1] || '').split('/')[0];
    var hint = hints[segment + ':' + kind] || hints[segment];
    if (!head && firstCard) {
        var header = firstCard.querySelector(':scope > .card-header');
        var title = header.querySelector('.card-title, h1, h2, h3, h4, h5');
        if (title) {
            head = document.createElement('div');
            head.className = 'lg-head nc-made-head';
            head.innerHTML = '<div><h1></h1><div class="lg-sub"></div></div><div class="lg-actions"></div>';
            head.querySelector('h1').textContent = title.textContent.trim();
            var note = header.querySelector('small, .text-muted');
            head.querySelector('.lg-sub').textContent = hint ? t(hint[0], hint[1]) : (note ? note.textContent.trim() : t('विवरण र अभिलेखको व्यवस्थापन।', 'Records and details at a glance.'));
            // At the top of the page, above the figures, as the reference has it.
            (main.querySelector(':scope > .container-fluid, :scope > div') || main).prepend(head);
        }
    }
    if (!head) return;

    /* Today's date under the title, BS or AD. */
    var sub = head.querySelector('.lg-sub');
    if (sub && !head.querySelector('.nc-intro-date')) {
        var bs = true, box = document.createElement('div'), label = document.createElement('span'), button = document.createElement('button');
        box.className = 'nc-intro-date'; button.type = 'button'; box.append(label, button); sub.after(box);
        var months = ne ? ['बैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज', 'कार्तिक', 'मंसिर', 'पुस', 'माघ', 'फागुन', 'चैत'] : ['Baisakh', 'Jestha', 'Ashadh', 'Shrawan', 'Bhadra', 'Ashwin', 'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra'];
        var digits = function (v) { return ne ? String(v).replace(/[0-9]/g, function (n) { return '०१२३४५६७८९'[n]; }) : String(v); };
        var paint = function () {
            var now = new Date(), parts = new Intl.DateTimeFormat(ne ? 'ne-NP' : 'en-US', {timeZone: 'Asia/Kathmandu', year: 'numeric', month: 'long', day: 'numeric', weekday: 'long'}).formatToParts(now);
            var get = function (k) { var p = parts.find(function (x) { return x.type === k; }); return p ? p.value : ''; };
            var text = [get('year'), get('month'), get('day')].join(' – ');
            if (bs && window.NepaliFunctions) {
                try {
                    var ad = new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Kathmandu'}).format(now), b = NepaliFunctions.AD2BS(ad, 'YYYY-MM-DD', 'YYYY-MM-DD').split('-').map(Number);
                    text = [digits(b[0]), months[b[1] - 1], digits(b[2])].join(' – ');
                } catch (e) { bs = false; }
            }
            label.textContent = t('आज · ', 'Today · ') + text + ' – ' + get('weekday');
            button.textContent = bs ? t('वि.सं.', 'BS') : t('ई.सं.', 'AD');
        };
        button.onclick = function () { bs = !bs; paint(); };
        paint();
    }

    /* 2. The "+ new" bar: the screen's own Add button, as the reference's bar. */
    var candidates = Array.prototype.slice.call(main.querySelectorAll('.lg-head .lg-actions .btn, .card-header .btn, .lg-actions .btn, .btn'));
    var add = candidates.find(function (b) {
        return /fa-plus/.test(b.innerHTML) && !/fa-file-excel|fa-print/.test(b.innerHTML)
            && !b.closest('table, .modal, .lg-stats, .card-body form, .dropdown-menu');
    });
    var anchor = main.querySelector('.lg-stats') || head;
    var bar = null;
    if (add) {
        bar = document.createElement('button');
        bar.type = 'button';
        bar.className = 'nc-begin';
        bar.innerHTML = '<span class="plus" aria-hidden="true">+</span><span class="label"></span><span class="chev" aria-hidden="true">›</span>';
        bar.querySelector('.label').textContent = add.textContent.replace(/^\s*\+?\s*/, '').trim() || t('नयाँ दर्ता', 'New record');
        bar.onclick = function () { add.click(); };
        add.classList.add('nc-moved');
        (anchor.nextElementSibling && anchor.nextElementSibling.classList.contains('nc-intro-date') ? anchor.nextElementSibling : anchor).after(bar);
        anchor = bar;
    }

    /* 3. The records bar: the main list, folded under a maroon bar. As in the
       reference it starts folded (👇) and opens to 👆. Its name is the page's
       own when the page gives one — data-nc-archive-ne / data-nc-archive-en
       on any element of the page ("प्राप्ति अभिलेख", "स्टक आवागमन अभिलेख") —
       else the heading followed by "अभिलेख". */
    var list = Array.prototype.slice.call(main.querySelectorAll('.lg-card, .card')).find(function (c) {
        return c.querySelector('table') && !c.closest('.lg-stats') && !c.closest('.modal') && !c.parentElement.closest('.lg-card, .card');
    });
    if (list && add) {
        var name = (head.querySelector('h1') || {}).textContent || '';
        var named = main.querySelector('[data-nc-archive-ne]');
        var fold = document.createElement('button');
        fold.type = 'button';
        fold.className = 'nc-fold';
        fold.setAttribute('aria-expanded', 'false');
        fold.innerHTML = '<span class="label"></span><span class="arrow" aria-hidden="true">👇</span>';
        fold.querySelector('.label').textContent = named
            ? t(named.getAttribute('data-nc-archive-ne'), named.getAttribute('data-nc-archive-en') || named.getAttribute('data-nc-archive-ne'))
            : name.trim() + ' ' + t('अभिलेख', 'records');
        // Folded on load — unless the list is what the page came for (a search, a filter, a page of results).
        var asked = /[?&](q|search|page|status|from|to|period)=/.test(location.search);
        if (!asked) list.hidden = true; else { fold.setAttribute('aria-expanded', 'true'); fold.querySelector('.arrow').textContent = '👆'; }
        fold.onclick = function () {
            var open = list.hidden;
            list.hidden = !open;
            fold.setAttribute('aria-expanded', String(open));
            fold.querySelector('.arrow').textContent = open ? '👆' : '👇';
        };
        // Figures first, then "+ new", then the records bar: the reference's order.
        if (bar && !list.contains(bar)) list.before(bar);
        list.before(fold);
    }

    /* Card-style screens: the card's own header has done its work once the title is lifted out. */
    if (head.classList.contains('nc-made-head') && firstCard) {
        var header2 = firstCard.querySelector(':scope > .card-header');
        if (header2 && !header2.querySelector('.btn:not(.nc-moved), form, select, input')) header2.classList.add('nc-quiet-header');
    }
})();
