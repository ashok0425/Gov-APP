{{-- Record a payment against $invoice, or — given $party and a null
     $invoice — against a party's oldest open invoices. On an invoice with
     more than one item still due, the office may pay item by item. --}}
@php
    $isIncome = isset($invoice) ? $invoice->type === 'income' : $party->type === 'customer';
    $suggest = isset($invoice) ? $invoice->due : max(0, $party->balance);
    $openLines = isset($invoice) && \App\Models\Office::uses('item_payments')
        ? $invoice->lines->filter(fn ($line) => $line->due > 0)
        : collect();
    $byItem = $openLines->count() > 1;
@endphp
<div class="modal fade" id="paymentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" method="POST" action="{{ route('accounts.payments.store') }}">
            @csrf
            @isset($invoice)
                <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
            @else
                <input type="hidden" name="party_id" value="{{ $party->id }}">
            @endisset
            <div class="modal-header">
                <h5 class="modal-title">{{ $isIncome ? __('Receive payment') : __('Make payment') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3">
                    @isset($invoice)
                        {{ $invoice->number }} — {{ __('Due') }}: <strong>{{ money($invoice->due) }}</strong>
                    @else
                        {{ $party->name }} — {{ __('Balance due') }}: <strong>{{ money($party->balance) }}</strong><br>
                        <small>{{ __('Settles the oldest unpaid invoices first.') }}</small>
                    @endisset
                </p>
                @if ($byItem)
                    <div class="mb-3">
                        <label class="form-label mb-1">{{ __('Pay by item') }} <small class="text-info">({{ __('optional') }})</small></label>
                        <table class="table table-sm mb-1 acc-pay-lines">
                            <thead>
                                <tr><th>{{ __('Item') }}</th><th class="num">{{ __('Due') }}</th><th class="num">{{ __('Pay') }}</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($openLines as $line)
                                    <tr>
                                        <td>{{ $line->description }}</td>
                                        <td class="num">
                                            <a href="#" data-pay-full="{{ number_format($line->due, 2, '.', '') }}" title="{{ __('Pay this item in full') }}">{{ money($line->due, false) }}</a>
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" min="0" max="{{ number_format($line->due, 2, '.', '') }}" name="lines[{{ $line->id }}]"
                                                   class="form-control form-control-sm text-right" value="{{ old('lines.'.$line->id) }}" data-pay-line placeholder="0.00">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @error('lines')<div class="text-danger small">{{ $message }}</div>@enderror
                        <small class="text-muted">{{ __('Leave these empty to pay any amount — it settles the items in order.') }}</small>
                    </div>
                @endif
                <div class="row">
                    <div class="col-6 mb-3">
                        <label class="form-label">{{ __('Amount') }}</label>
                        <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required data-pay-amount
                               value="{{ old('amount', $suggest > 0 ? number_format($suggest, 2, '.', '') : '') }}">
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
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Cancel') }}</button>
                <button class="btn btn-primary">{{ __('Save payment') }}</button>
            </div>
        </form>
    </div>
</div>

{{-- Reopen after a rejected amount — only the box that sent it. --}}
@if ($errors->hasAny(['amount', 'lines']) && (isset($invoice) ? old('invoice_id') == $invoice->id : old('party_id')))
    @push('scripts')
        <script>document.addEventListener('DOMContentLoaded', function () { $('#paymentModal').modal('show'); });</script>
    @endpush
@endif

@if ($byItem)
    @push('scripts')
        <script>
            // With any item given an amount, the payment is what the items
            // add up to; with none, the amount is typed freely.
            document.addEventListener('DOMContentLoaded', function () {
                var box = document.getElementById('paymentModal');
                var amount = box.querySelector('[data-pay-amount]');
                var inputs = box.querySelectorAll('[data-pay-line]');

                function sum() {
                    var total = 0;
                    inputs.forEach(function (input) { total += parseFloat(input.value) || 0; });
                    amount.readOnly = total > 0;
                    if (total > 0) amount.value = total.toFixed(2);
                }

                inputs.forEach(function (input) { input.addEventListener('input', sum); });
                box.querySelectorAll('[data-pay-full]').forEach(function (link) {
                    link.addEventListener('click', function (e) {
                        e.preventDefault();
                        link.closest('tr').querySelector('[data-pay-line]').value = link.dataset.payFull;
                        sum();
                    });
                });
                sum();
            });
        </script>
    @endpush
@endif
