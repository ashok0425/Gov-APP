/*
 * Every dropdown gets a search box (select2). Runs once the page has loaded,
 * so dropdowns a page sets up itself (the bill lines, the category pickers)
 * keep their own settings: anything already turned into select2 is left alone.
 *
 * select2 reports a pick through jQuery only, which addEventListener never
 * hears; so a pick is passed on as a real change event too (except where an
 * inline onchange="" already ran through jQuery).
 *
 *   window.Searchable(root)   — set up the dropdowns inside root (new rows)
 *   window.Searchable.refresh(select) — after code changed a select's value
 *                                       or options, show it on the box
 */
(function () {
    if (!window.jQuery || !jQuery.fn.select2) return;

    function setUp(root) {
        jQuery(root || document).find('select').each(function () {
            var el = this;
            var $el = jQuery(el);
            if ($el.hasClass('select2-hidden-accessible') || el.closest('template') || el.hasAttribute('data-no-search')) return;

            var modal = el.closest('.modal');
            var inline = !modal && el.closest('.lg-toolbar, form.d-flex, .d-flex.acc-filter');
            $el.select2({
                width: inline ? 'resolve' : '100%',
                dropdownParent: modal ? jQuery(modal) : jQuery(document.body),
                minimumResultsForSearch: 0,
                tags: el.hasAttribute('data-tags')
            });
            if (el.classList.contains('form-control-sm')) $el.next('.select2-container').addClass('select2-sm');

            if (!el.hasAttribute('onchange')) {
                $el.on('select2:select select2:clear', function () {
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                });
            }
        });
    }

    setUp.refresh = function (select) {
        if (select && jQuery(select).hasClass('select2-hidden-accessible')) jQuery(select).trigger('change.select2');
    };

    // A cloned row carries the box of the row it came from: drop it first.
    setUp.clean = function (root) {
        jQuery(root).find('.select2-container').remove();
        jQuery(root).find('select').removeClass('select2-hidden-accessible')
            .removeAttr('data-select2-id aria-hidden tabindex')
            .find('option').removeAttr('data-select2-id');
    };

    window.Searchable = setUp;
    jQuery(window).on('load', function () { setUp(); });
})();
