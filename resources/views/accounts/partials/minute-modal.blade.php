{{--
    "Add decision": records a minute-book decision without leaving the page.
    Opened by any [data-minute-modal]; the new decision is added to every
    <select data-minute-select> on the page and picked in the one beside the
    link that opened it. Rendered once, outside any form (see minute-field).
--}}
<div class="modal fade" id="minuteModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-book"></i> {{ __('New decision') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" data-minute-errors></div>
                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Decision no.') }}</label>
                        <input type="text" class="form-control" data-minute="number" maxlength="50" placeholder="{{ __('e.g. 6') }}">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Date') }}</label>
                        {{-- Named for the picker only; it sits outside every form. --}}
                        <x-bs-date name="minute_modal_date" :value="today()" data-minute="date" />
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Subject') }}</label>
                    <input type="text" class="form-control" data-minute="title" maxlength="255">
                </div>
                <div class="mb-2">
                    <label class="form-label">{{ __('Summary') }} <small class="text-info">({{ __('optional') }})</small></label>
                    <textarea rows="3" class="form-control" data-minute="summary"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary" data-minute-save>{{ __('Save and use') }}</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('minuteModal');
    var $modal = jQuery(modal);
    var errors = modal.querySelector('[data-minute-errors]');
    var field = function (name) { return modal.querySelector('[data-minute="' + name + '"]'); };
    var target = null; // the picker beside the link that opened the popup

    jQuery(document).on('click', '[data-minute-modal]', function (e) {
        e.preventDefault();
        var box = this.closest('div');
        target = box ? box.querySelector('[data-minute-select]') : null;
        errors.classList.add('d-none');
        ['number', 'title', 'summary'].forEach(function (name) { field(name).value = ''; });
        $modal.modal('show');
    });

    $modal.on('shown.bs.modal', function () { field('number').focus(); });

    modal.querySelector('[data-minute-save]').addEventListener('click', function () {
        var button = this;
        // A date typed but not yet blurred: settle the picker first.
        var dateBox = field('date').closest('[data-bs-date]');
        if (window.BsDate) window.BsDate.sync(dateBox);

        var body = new FormData();
        body.append('number', field('number').value);
        body.append('date', field('date').value);
        body.append('title', field('title').value);
        body.append('summary', field('summary').value);

        button.disabled = true;
        fetch(@json(route('accounts.minutes.store')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' },
            body: body,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (json) { return { ok: response.ok, json: json }; });
        }).then(function (result) {
            button.disabled = false;
            if (!result.ok) {
                var messages = result.json.errors ? Object.values(result.json.errors).flat() : [result.json.message || 'Error'];
                errors.innerHTML = messages.map(function (m) { return jQuery('<div>').text(m).html(); }).join('<br>');
                errors.classList.remove('d-none');
                return;
            }

            var minute = result.json;
            document.querySelectorAll('select[data-minute-select]').forEach(function (select) {
                // Newest first, as the picker lists them: right after "no decision".
                var option = new Option(minute.label, minute.id, false, select === target);
                select.insertBefore(option, select.options[1] || null);
                if (select === target) jQuery(select).trigger('change');
            });

            $modal.modal('hide');
            if (window.toastr) toastr.success(@json(__('Decision saved')));
        }).catch(function () {
            button.disabled = false;
            errors.textContent = @json(__('Could not save. Check your connection and try again.'));
            errors.classList.remove('d-none');
        });
    });
})();
</script>
