{{-- योजना तथा बजेट: the annual budget and the work plan, side by side as in the reference. --}}
<nav class="nc-planning-subtabs" aria-label="योजना तथा बजेट / Planning & Budget">
    @if ($budgetsUrl)
        <a href="{{ $budgetsUrl }}" @class(['selected' => $active === 'budgets']) aria-current="{{ $active === 'budgets' ? 'page' : 'false' }}" data-ne="वार्षिक बजेट" data-en="Annual Budget">वार्षिक बजेट</a>
    @endif
    @if ($plansUrl)
        <a href="{{ $plansUrl }}" @class(['selected' => $active === 'plans']) aria-current="{{ $active === 'plans' ? 'page' : 'false' }}" data-ne="कार्ययोजना" data-en="Work Plan">कार्ययोजना</a>
    @endif
</nav>
<style>
.nc-planning-subtabs{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:6px;background:#fff;border:1px solid #eadde3;border-radius:12px;padding:5px;margin:0 0 16px}
.nc-planning-subtabs a{display:block;text-align:center;padding:9px 6px;border-radius:9px;color:#741128;font-weight:700;text-decoration:none}
.nc-planning-subtabs a.selected,.nc-planning-subtabs a.selected:hover{background:#741128;color:#fff!important}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sel = document.getElementById('language');
    var paint = function () { document.querySelectorAll('.nc-planning-subtabs [data-ne]').forEach(function (a) { a.textContent = sel && sel.value === 'en' ? a.dataset.en : a.dataset.ne; }); };
    if (sel) sel.addEventListener('change', paint);
    paint();
});
</script>
