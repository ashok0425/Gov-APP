{{--
    The form's "मस्यौदामा राख्नुहोस्" (keep as draft) button, with the fields
    the drafts controller reads. Put it inside the module's <form>:
        @include('accounts.partials.draft-button', ['module' => 'advances'])
    It posts the form (without checking it) to accounts.office-drafts.store,
    which keeps the fields typed so far and comes back to the module's page.
    NCDrafts sets draft_id when a draft is opened, so saving again updates it;
    the module's own store should delete the draft when the record is saved:
        OfficeDraft::mine('advances')->whereKey($request->input('draft_id'))->delete();
    Optional: 'class' for the button.
--}}
<input type="hidden" name="draft_module" value="{{ $module }}">
<input type="hidden" name="draft_id" value="{{ old('draft_id') }}">
<button type="submit" class="{{ $class ?? '' }} nc-i18n" formaction="{{ route('accounts.office-drafts.store') }}" formnovalidate data-draft-save data-ne="मस्यौदामा राख्नुहोस्" data-en="Keep as draft">मस्यौदामा राख्नुहोस्</button>
