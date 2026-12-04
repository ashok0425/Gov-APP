{{--
    मस्यौदा: the signed-in user's unfinished forms of a module, as in the
    reference — a fold "मस्यौदा N" with "नाम / विषय खोज्नुहोस्" and
    "＋ नयाँ फाराम"; each draft opened to finish, or deleted.
        @include('accounts.partials.drafts', ['module' => 'advances'])
    and in the page's JS:
        NCDrafts.init({form: document.getElementById('entryForm')});   // or onOpen / onNew / name
    The form's own "मस्यौदामा राख्नुहोस्" button: accounts.partials.draft-button.
    Drafts are App\Models\OfficeDraft rows (OfficeDraft::listFor($module));
    the module is a permission group (Support\Accounts\Permissions).
    Optional: 'drafts' (a list already loaded), 'id' (default draftFold).
--}}
@php
    $drafts = $drafts ?? \App\Models\OfficeDraft::listFor($module);
    $foldId = $id ?? 'draftFold';
@endphp
<details class="nc-drafts nc-i18n" id="{{ $foldId }}" data-module="{{ $module }}">
    <summary><span data-ne="मस्यौदा" data-en="Drafts">मस्यौदा</span><span class="cnt">{{ count($drafts) }}</span></summary>
    <div class="inner">
        <div class="draft-tools"><input type="search" data-drafts-search aria-label="नाम / विषय खोज्नुहोस्" data-ph-ne="नाम / विषय खोज्नुहोस्" data-ph-en="Search name / subject"><button type="button" class="add-btn" data-drafts-new data-ne="＋ नयाँ फाराम" data-en="＋ New form">＋ नयाँ फाराम</button></div>
        <div data-drafts-list></div>
    </div>
    <script type="application/json" data-drafts>@json(array_values(collect($drafts)->all()))</script>
</details>
<form method="POST" data-drafts-delete hidden>@csrf<input type="hidden" name="_method" value="DELETE"></form>
