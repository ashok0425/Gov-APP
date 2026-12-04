{{--
    The archives' period filter, as in the reference: सबै मिति | आज | हिजो |
    यो हप्ता | गत हप्ता | यो महिना | गत महिना | आफैँ मिति छान्ने (months are
    BS months; weeks start on Sunday). Put it in the archive's filter row:
        @include('accounts.partials.archive-period', ['id' => 'f'])
    gives #fPeriod, #fCustomPeriod, #fFrom, #fTo. Then in the page's JS:
        const period = NCPeriod.bind('f', paintRecords);
        records.filter(r => period.test(r.date))   // r.date: AD 'YYYY-MM-DD'
        period.reset()                              // "clear filters"
--}}
@php $id = $id ?? 'f'; @endphp
<label class="nc-period nc-i18n"><span data-ne="अवधि" data-en="Period">अवधि</span><select id="{{ $id }}Period" data-no-search aria-label="अवधि / Period"><option value="">सबै मिति</option></select></label>
<div class="nc-period-custom nc-i18n" id="{{ $id }}CustomPeriod" hidden>
    <label><span data-ne="मिति देखि" data-en="From">मिति देखि</span><input type="date" id="{{ $id }}From"></label>
    <label><span data-ne="मिति सम्म" data-en="To">मिति सम्म</span><input type="date" id="{{ $id }}To"></label>
</div>
