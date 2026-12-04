/*
 * Wires <x-bs-date> fields to the Nepali date picker
 * (@sajanm/nepali-date-picker, public/vendor/nepali-datepicker).
 * The visible box holds the BS date; the hidden one the AD date the form posts.
 */
(function () {
    var FORMAT = 'YYYY-MM-DD';
    var nepali = (document.documentElement.lang || '').indexOf('ne') === 0;

    function pad(n) {
        return ('0' + n).slice(-2);
    }

    /* "2083/7/5" or "२०८३-०७-०५" → "2083-07-05"; null if it isn't a BS date. */
    function normalise(text) {
        text = NepaliFunctions.ConvertToNumber(String(text)).trim();
        var m = text.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/);
        if (!m) return null;
        var bs = m[1] + '-' + pad(m[2]) + '-' + pad(m[3]);
        try {
            var ad = NepaliFunctions.BS2AD(bs, FORMAT, FORMAT);
            // A day the month doesn't have (Baisakh 33) won't survive the round trip.
            return ad && NepaliFunctions.AD2BS(ad, FORMAT, FORMAT) === bs ? bs : null;
        } catch (e) {
            return null;
        }
    }

    function sync(wrap) {
        var text = wrap.querySelector('.bs-date-input');
        var time = wrap.querySelector('.bs-date-time');
        var hidden = wrap.querySelector('input[type=hidden]');
        var bs = text.value.trim() ? normalise(text.value) : null;
        var ad = bs ? NepaliFunctions.BS2AD(bs, FORMAT, FORMAT) : '';

        text.setCustomValidity(text.value.trim() && !bs ? (nepali ? 'मिति YYYY-MM-DD मा लेख्नुहोस्' : 'Enter a BS date as YYYY-MM-DD') : '');
        if (bs && text.value !== bs) text.value = bs;
        if (ad && time) ad += ' ' + (time.value || '00:00');

        if (hidden.value !== ad) {
            hidden.value = ad;
            hidden.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function init(wrap) {
        if (wrap.dataset.bsReady) return;
        wrap.dataset.bsReady = '1';

        var text = wrap.querySelector('.bs-date-input');
        var options = {
            dateFormat: FORMAT,
            language: nepali ? 'nepali' : 'english',
            miniEnglishDates: true,
            onSelect: function () {
                setTimeout(function () { sync(wrap); });
            },
        };
        if (wrap.dataset.min) options.minDate = NepaliFunctions.ConvertToDateObject(wrap.dataset.min, FORMAT);
        if (wrap.dataset.max) options.maxDate = NepaliFunctions.ConvertToDateObject(wrap.dataset.max, FORMAT);

        text.NepaliDatePicker(options);

        text.addEventListener('change', function () { sync(wrap); });
        text.addEventListener('blur', function () { sync(wrap); });
        var time = wrap.querySelector('.bs-date-time');
        if (time) time.addEventListener('change', function () { sync(wrap); });
    }

    function initAll(root) {
        (root || document).querySelectorAll('[data-bs-date]').forEach(init);
    }

    window.BsDate = { init: initAll, sync: sync };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initAll(); });
    } else {
        initAll();
    }
})();
