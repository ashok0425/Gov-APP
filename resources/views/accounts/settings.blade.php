@extends('layout.master')
@section('main-content')
<div class="card">
    <div class="card-header bg-dark">
        <h5 class="card-title text-white mb-0">{{ __('Settings') }}</h5>
    </div>
    <div class="card-body">
        <ul class="nav nav-tabs mb-4">
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'business' ? 'active' : '' }}" href="{{ route('accounts.settings.edit', ['tab' => 'business']) }}">
                    <i class="fas fa-building"></i> {{ __('Business') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ $tab === 'invoice' ? 'active' : '' }}" href="{{ route('accounts.settings.edit', ['tab' => 'invoice']) }}">
                    <i class="fas fa-file-invoice"></i> {{ __('Invoice') }}
                </a>
            </li>
        </ul>

        <form method="POST" action="{{ route('accounts.settings.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="{{ $tab }}">

            @if ($tab === 'business')
                <h6 class="border-bottom pb-1 mb-3">{{ __('Business details') }}</h6>
                <div class="row">
                    <div class="mb-3 col-md-8">
                        <label class="form-label">{{ __('Business / organisation name') }}</label>
                        <input type="text" name="business_name" maxlength="255" class="form-control" value="{{ old('business_name', $settings->business_name) }}">
                    </div>
                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('PAN / VAT') }}</label>
                        <input type="text" name="tax_number" maxlength="50" class="form-control" value="{{ old('tax_number', $settings->tax_number) }}">
                    </div>
                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Address') }}</label>
                        <input type="text" name="address" maxlength="255" class="form-control" value="{{ old('address', $settings->address) }}">
                    </div>
                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Phone') }}</label>
                        <input type="text" name="phone" maxlength="255" class="form-control" value="{{ old('phone', $settings->phone) }}">
                    </div>
                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Email') }}</label>
                        <input type="email" name="email" maxlength="255" class="form-control" value="{{ old('email', $settings->email) }}">
                    </div>
                    <div class="mb-3 col-md-4">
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

                <h6 class="border-bottom pb-1 mb-3 mt-2">{{ __('Money and tax') }}</h6>
                <div class="row">
                    <div class="mb-3 col-6 col-md-3">
                        <label class="form-label">{{ __('Currency') }}</label>
                        <input type="text" name="currency" maxlength="20" class="form-control" required value="{{ old('currency', $settings->currency) }}">
                    </div>
                    <div class="mb-3 col-6 col-md-3">
                        <label class="form-label">{{ __('Default tax / VAT %') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="default_tax_percent" class="form-control" value="{{ old('default_tax_percent', $settings->default_tax_percent) }}">
                        <small class="text-muted">{{ __('Filled in on new invoices; can be changed on each.') }}</small>
                    </div>
                </div>

                <h6 class="border-bottom pb-1 mb-3 mt-2">{{ __('Names used in this office') }}</h6>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-2"><strong>{{ __('Income side') }}</strong> <small class="text-muted">— {{ __('people who pay you') }}</small></p>
                        <div class="row">
                            <div class="mb-3 col-6">
                                <label class="form-label">{{ __('One') }}</label>
                                <input type="text" name="customer_label" maxlength="30" class="form-control" required list="customerWords" value="{{ old('customer_label', $settings->customer_label) }}">
                            </div>
                            <div class="mb-3 col-6">
                                <label class="form-label">{{ __('Many') }}</label>
                                <input type="text" name="customer_label_plural" maxlength="30" class="form-control" required value="{{ old('customer_label_plural', $settings->customer_label_plural) }}">
                            </div>
                        </div>
                        <small class="text-muted d-block mb-3">{{ __('e.g. Customer, Student, Patient, Member') }}</small>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-2"><strong>{{ __('Expense side') }}</strong> <small class="text-muted">— {{ __('people you pay') }}</small></p>
                        <div class="row">
                            <div class="mb-3 col-6">
                                <label class="form-label">{{ __('One') }}</label>
                                <input type="text" name="supplier_label" maxlength="30" class="form-control" required list="supplierWords" value="{{ old('supplier_label', $settings->supplier_label) }}">
                            </div>
                            <div class="mb-3 col-6">
                                <label class="form-label">{{ __('Many') }}</label>
                                <input type="text" name="supplier_label_plural" maxlength="30" class="form-control" required value="{{ old('supplier_label_plural', $settings->supplier_label_plural) }}">
                            </div>
                        </div>
                        <small class="text-muted d-block mb-3">{{ __('e.g. Payee, Supplier, Vendor — suppliers, staff and landlords each get a role') }}</small>
                    </div>
                    <datalist id="customerWords">
                        <option value="Customer"><option value="Student"><option value="Patient"><option value="Client"><option value="Member"><option value="Guest"><option value="Tenant"><option value="Taxpayer">
                    </datalist>
                    <datalist id="supplierWords">
                        <option value="Payee"><option value="Supplier"><option value="Vendor">
                    </datalist>
                </div>
            @else
                <h6 class="border-bottom pb-1 mb-3">{{ __('Numbering') }}</h6>
                <div class="row">
                    <div class="mb-3 col-6 col-md-3">
                        <label class="form-label">{{ __('Income prefix') }}</label>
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
                    <div class="col-12 mb-3">
                        <small class="text-muted">{{ __('Next numbers look like') }} <strong id="previewIncome"></strong> {{ __('and') }} <strong id="previewExpense"></strong>.</small>
                    </div>
                </div>

                <h6 class="border-bottom pb-1 mb-3 mt-2">{{ __('Printed invoice') }}</h6>
                <div class="row">
                    <div class="mb-3 col-md-12">
                        <label class="form-label">{{ __('Terms & conditions') }}</label>
                        <textarea name="terms" rows="3" class="form-control">{{ old('terms', $settings->terms) }}</textarea>
                    </div>
                    <div class="mb-3 col-md-8">
                        <label class="form-label">{{ __('Footer note') }}</label>
                        <input type="text" name="footer_note" maxlength="255" class="form-control" value="{{ old('footer_note', $settings->footer_note) }}" placeholder="{{ __('e.g. Thank you for your payment!') }}">
                    </div>
                    <div class="mb-3 col-md-4">
                        <label class="form-label">{{ __('Signature lines') }}</label>
                        <select name="show_signature" class="form-control">
                            <option value="1" @selected(old('show_signature', $settings->show_signature) == 1)>{{ __('Show') }}</option>
                            <option value="0" @selected(old('show_signature', $settings->show_signature) == 0)>{{ __('Hide') }}</option>
                        </select>
                    </div>
                </div>
                <p class="text-muted small">{{ __('Business name, address, logo and tax come from the Business tab.') }}</p>
            @endif

            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            {{-- Same form, posted to the preview page in a new tab; nothing is saved. --}}
            <button type="submit" formaction="{{ route('accounts.settings.preview') }}" formtarget="_blank" formnovalidate class="btn btn-secondary">
                <i class="far fa-eye"></i> {{ __('Preview invoice') }}
            </button>
        </form>
    </div>
</div>
@endsection

@if ($tab === 'invoice')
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
@endif
