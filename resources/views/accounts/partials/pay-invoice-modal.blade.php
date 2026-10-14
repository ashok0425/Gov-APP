{{-- One payment box for a whole list. Each "Pay" button carries its
     invoice in data-* attributes; opening the box fills them in. The money
     is added to that same invoice — no new invoice is made. --}}
<div class="modal fade" id="payInvoiceModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="{{ route('accounts.payments.store') }}">
            @csrf
            <input type="hidden" name="invoice_id" value="{{ old('invoice_id') }}" data-field="id">
            <div class="modal-header">
                <h5 class="modal-title">{{ __('Payment for') }} <span data-field="number">{{ old('invoice_number') }}</span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="invoice_number" value="{{ old('invoice_number') }}" data-field="number-input">
                <table class="table table-sm table-borderless mb-3">
                    <tr><td class="text-muted" style="width:40%">{{ __('Name') }}</td><td data-field="party"></td></tr>
                    <tr><td class="text-muted">{{ __('Total') }}</td><td data-field="total"></td></tr>
                    <tr><td class="text-muted">{{ __('Paid so far') }}</td><td data-field="paid"></td></tr>
                    <tr class="font-weight-bold"><td>{{ __('Balance due') }}</td><td data-field="due"></td></tr>
                </table>
                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Amount') }}</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required value="{{ old('amount') }}" data-field="amount">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Date') }}</label>
                        <input type="date" name="date" class="form-control" required value="{{ old('date', today()->toDateString()) }}">
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Method') }}</label>
                        <select name="method" class="form-control">
                            @foreach (\App\Models\Payment::METHODS as $method)
                                <option value="{{ $method }}" @selected(old('method') === $method)>{{ __(ucfirst($method)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Reference') }}</label>
                        <input type="text" name="reference" class="form-control" placeholder="{{ __('Cheque / txn no.') }}" value="{{ old('reference') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">{{ __('Note') }}</label>
                        <input type="text" name="note" class="form-control" value="{{ old('note') }}">
                    </div>
                </div>
                <small class="text-muted d-block mt-2">{{ __('Pay part now and the rest later — every payment is kept in the invoice history.') }}</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button class="btn btn-primary">{{ __('Save payment') }}</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    jQuery(function ($) {
        var modal = $('#payInvoiceModal');

        modal.on('show.bs.modal', function (e) {
            var b = $(e.relatedTarget);
            if (!b.length || b.data('invoice') === undefined) return;
            modal.find('[data-field=id]').val(b.data('invoice'));
            modal.find('[data-field=number]').text(b.data('number'));
            modal.find('[data-field=number-input]').val(b.data('number'));
            modal.find('[data-field=party]').text(b.data('party'));
            modal.find('[data-field=total]').text(b.data('total'));
            modal.find('[data-field=paid]').text(b.data('paid'));
            modal.find('[data-field=due]').text(b.data('due-text'));
            modal.find('[data-field=amount]').val(b.data('due')).attr('max', b.data('due'));
        });

        @if ($errors->has('amount') && old('invoice_id'))
            modal.modal('show');
        @endif
    });
</script>
@endpush
