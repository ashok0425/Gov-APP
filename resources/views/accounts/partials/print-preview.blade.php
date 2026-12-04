{{--
    A4 print preview, as in the reference: "A4 · 210 × 297 mm", −, zoom %, ＋,
    पाना अटाउने, प्रिन्ट, बन्द, "पाना: N". Open it from the page's JS:
        NCPreview.open(printUrl)           — a record's print page
        NCPreview.open(null, htmlString)   — a page made in JS (a list, a form)
    (public/admin/js/nc-shared.js; it adds this dialog by itself if a page
    has not included it). One per page.
--}}
@once
<dialog id="ncPreview" class="nc-prev nc-i18n" aria-label="A4 preview">
    <div class="ptools"><strong>A4 · 210 × 297 mm</strong><button type="button" data-zoom="-1" aria-label="Zoom out">−</button><span class="zval"></span><button type="button" data-zoom="1" aria-label="Zoom in">＋</button><button type="button" data-fit data-ne="पाना अटाउने" data-en="Fit page">पाना अटाउने</button><button type="button" data-print data-ne="प्रिन्ट" data-en="Print">प्रिन्ट</button><button type="button" data-close data-ne="बन्द" data-en="Close">बन्द</button></div>
    <div class="pinfo"><span data-ne="पाना:" data-en="Pages:">पाना:</span> <span class="pages">1</span></div>
    <div class="pbody"><div class="pscale"><iframe title="Print preview"></iframe></div></div>
</dialog>
@endonce
