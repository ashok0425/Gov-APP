{{--
    The client's business details and bill settings, set and confirmed by the
    super admin when the client is added or edited. The name, address, phone
    and email above are used on the bills too. $settings: the office's
    InvoiceSetting (a fresh one with the defaults for a new client).
--}}
<fieldset class="border rounded p-3 mb-3" id="bill-settings">
    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('Business details') }}</legend>
    <small class="text-muted d-block mb-2">{{ __('The name, address, phone and email above are printed on the bills.') }}</small>
    <div class="row">
        <div class="mb-3 col-md-4">
            <label class="form-label">{{ __('Owner\'s name') }}</label>
            <input type="text" name="owner_name" maxlength="255" class="form-control" value="{{ old('owner_name', $settings->owner_name) }}">
        </div>
        <div class="mb-3 col-md-4">
            <label class="form-label">{{ __('PAN / VAT') }}</label>
            <input type="text" name="tax_number" maxlength="50" class="form-control" value="{{ old('tax_number', $settings->tax_number) }}">
        </div>
        <div class="mb-3 col-md-4">
            <label class="form-label">{{ __('Type of business') }}</label>
            <select name="business_type" class="form-control">
                <option value=""></option>
                @foreach (['Grocery / retail shop', 'Wholesale', 'Wholesale & retail', 'Service', 'Office / organisation', 'Other'] as $kind)
                    <option value="{{ $kind }}" @selected(old('business_type', $settings->business_type) === $kind)>{{ __($kind) }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3 col-6 col-md-3">
            <label class="form-label">{{ __('Currency') }}</label>
            <input type="text" name="currency" maxlength="20" class="form-control" required value="{{ old('currency', $settings->currency) }}">
        </div>
        <div class="mb-3 col-6 col-md-3">
            <label class="form-label">{{ __('Default tax / VAT %') }}</label>
            <input type="number" step="0.01" min="0" max="100" name="default_tax_percent" class="form-control" value="{{ old('default_tax_percent', $settings->default_tax_percent) }}">
        </div>
        <div class="mb-3 col-md-6">
            <label class="form-label">{{ __('Logo') }} <small class="text-info">({{ __('empty uses the site logo') }})</small></label>
            <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                <input name="logo" type="file" accept="image/*" class="file-upload-field">
            </div>
            @if ($settings->logo)
                <div class="mt-2">
                    <img src="{{ getImage($settings->logo) }}" alt="" style="height:40px">
                    <label class="ml-2 mb-0 small"><input type="checkbox" name="remove_logo" value="1"> {{ __('Remove') }}</label>
                </div>
            @endif
        </div>
    </div>
</fieldset>

<fieldset class="border rounded p-3 mb-3">
    <legend class="w-auto px-2 mb-0" style="font-size:0.95rem">{{ __('Bill settings') }}</legend>
    <div class="row">
        <div class="mb-3 col-md-4">
            <label class="form-label">{{ __('Bill heading') }}</label>
            <select name="bill_title" class="form-control">
                <option value="">{{ __('INVOICE') }}</option>
                @foreach (['Tax Invoice', 'Cash Memo', 'Bill'] as $title)
                    <option value="{{ $title }}" @selected(old('bill_title', $settings->bill_title) === $title)>{{ __($title) }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3 col-6 col-md-3">
            <label class="form-label">{{ __('Sales prefix') }}</label>
            <input type="text" name="income_prefix" id="incomePrefix" maxlength="20" class="form-control" value="{{ old('income_prefix', $settings->income_prefix) }}">
        </div>
        <div class="mb-3 col-6 col-md-3">
            <label class="form-label">{{ __('Expense prefix') }}</label>
            <input type="text" name="expense_prefix" id="expensePrefix" maxlength="20" class="form-control" value="{{ old('expense_prefix', $settings->expense_prefix) }}">
        </div>
        <div class="mb-3 col-6 col-md-2">
            <label class="form-label">{{ __('Digits') }}</label>
            <input type="number" min="1" max="10" name="number_padding" id="padding" class="form-control" required value="{{ old('number_padding', $settings->number_padding) }}">
        </div>
        <div class="mb-3 col-6 col-md-4">
            <label class="form-label">{{ __('Due in (days)') }}</label>
            <input type="number" min="0" max="365" name="default_due_days" class="form-control" value="{{ old('default_due_days', $settings->default_due_days) }}">
            <small class="text-muted">{{ __('0 days leaves the due date empty.') }}</small>
        </div>
        <div class="mb-3 col-md-4">
            <label class="form-label">{{ __('Signature lines') }}</label>
            <select name="show_signature" class="form-control">
                <option value="1" @selected(old('show_signature', (int) $settings->show_signature) == 1)>{{ __('Show') }}</option>
                <option value="0" @selected(old('show_signature', (int) $settings->show_signature) == 0)>{{ __('Hide') }}</option>
            </select>
        </div>
        <div class="col-md-4 mb-3 d-flex align-items-end">
            <small class="text-muted">{{ __('Next numbers look like') }} <strong id="previewIncome"></strong> {{ __('and') }} <strong id="previewExpense"></strong>.</small>
        </div>
        <div class="mb-3 col-md-12">
            <label class="form-label">{{ __('Terms & conditions') }}</label>
            <textarea name="terms" rows="2" class="form-control">{{ old('terms', $settings->terms) }}</textarea>
        </div>
        <div class="mb-3 col-md-12">
            <label class="form-label">{{ __('Footer note') }}</label>
            <input type="text" name="footer_note" maxlength="255" class="form-control" value="{{ old('footer_note', $settings->footer_note) }}">
        </div>
    </div>
</fieldset>

@push('scripts')
<script>
(function () {
    function update() {
        var pad = parseInt(document.getElementById('padding').value, 10) || 1;
        var n = '1'.padStart(pad, '0');
        document.getElementById('previewIncome').textContent = document.getElementById('incomePrefix').value + n;
        document.getElementById('previewExpense').textContent = document.getElementById('expensePrefix').value + n;
    }
    ['incomePrefix', 'expensePrefix', 'padding'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', update);
    });
    update();
})();
</script>
@endpush
