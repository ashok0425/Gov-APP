{{--
    "Add customer / supplier" without leaving the page. Any element with
    data-party-modal="customer|supplier" opens it. On save the new party is
    announced as a `party:created` event on document (detail: {id, name,
    label, type}); a <select data-party-select="customer|supplier"> on the
    page gets it added and picked automatically. With no such select (a
    list page) the page reloads to show it.
    Include once per page, after the triggers.
--}}
<div class="modal fade" id="partyModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" data-party-title></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" data-party-errors></div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Name') }}</label>
                    <input type="text" class="form-control" data-party="name" maxlength="255">
                </div>
                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Phone') }}</label>
                        <input type="text" class="form-control" data-party="phone" maxlength="30">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('PAN / VAT no.') }}</label>
                        <input type="text" class="form-control" data-party="tax_number" maxlength="50">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('Address') }}</label>
                    <input type="text" class="form-control" data-party="address" maxlength="255">
                </div>
                <div class="row">
                    <div class="col-6 mb-2" data-party-customer-only>
                        <label class="form-label">{{ __('Credit limit') }}</label>
                        <input type="number" step="0.01" min="0" class="form-control" data-party="credit_limit">
                    </div>
                    <div class="col-6 mb-2">
                        <label class="form-label">{{ __('Opening balance') }}</label>
                        <input type="number" step="0.01" class="form-control" data-party="opening_balance">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary" data-party-save>{{ __('Save and use') }}</button>
            </div>
        </div>
    </div>
</div>

@php
    $partyModalTitles = [
        'customer' => __('Add :name', ['name' => \App\Models\Party::label('customer')]),
        'supplier' => __('Add :name', ['name' => \App\Models\Party::label('supplier')]),
    ];
@endphp
@push('scripts')
<script>
(function () {
    var modal = document.getElementById('partyModal');
    var $modal = jQuery(modal);
    var errors = modal.querySelector('[data-party-errors]');
    var labels = @json($partyModalTitles);
    var type = 'customer';
    var field = function (name) { return modal.querySelector('[data-party="' + name + '"]'); };

    jQuery(document).on('click', '[data-party-modal]', function (e) {
        e.preventDefault();
        type = this.getAttribute('data-party-modal');
        modal.querySelector('[data-party-title]').textContent = labels[type];
        errors.classList.add('d-none');
        ['name', 'phone', 'tax_number', 'address', 'credit_limit', 'opening_balance'].forEach(function (name) { field(name).value = ''; });
        modal.querySelector('[data-party-customer-only]').classList.toggle('d-none', type !== 'customer');
        $modal.modal('show');
    });

    $modal.on('shown.bs.modal', function () { field('name').focus(); });
    field('name').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); modal.querySelector('[data-party-save]').click(); }
    });

    modal.querySelector('[data-party-save]').addEventListener('click', function () {
        var button = this;
        var body = new FormData();
        body.append('type', type);
        body.append('status', '1');
        ['name', 'phone', 'tax_number', 'address', 'credit_limit', 'opening_balance'].forEach(function (name) { body.append(name, field(name).value); });

        button.disabled = true;
        fetch(@json(route('accounts.parties.store')), {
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

            var party = result.json;
            var selects = document.querySelectorAll('select[data-party-select="' + party.type + '"]');
            selects.forEach(function (select) {
                select.add(new Option(party.label, party.id, true, true));
                jQuery(select).trigger('change');
            });

            $modal.modal('hide');
            document.dispatchEvent(new CustomEvent('party:created', { detail: party }));
            if (window.toastr) toastr.success(@json(__('Saved')) + ': ' + party.name);
            if (!selects.length) window.location.reload();
        }).catch(function () {
            button.disabled = false;
            errors.textContent = @json(__('Could not save. Check your connection and try again.'));
            errors.classList.remove('d-none');
        });
    });
})();
</script>
@endpush
