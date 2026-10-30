{{-- Opens #payInvoiceModal for $invoice. Only for bills with money still due. --}}
@if ($invoice->due > 0)
    @can($invoice->type.':create')
        <button type="button" class="btn btn-success {{ $class ?? '' }}" title="{{ $invoice->type === 'income' ? __('Receive payment') : __('Make payment') }}"
                data-toggle="modal" data-target="#payInvoiceModal"
                data-invoice="{{ $invoice->id }}"
                data-number="{{ $invoice->number }}"
                data-party="{{ $invoice->party?->name ?? __('Walk-in') }}"
                data-total="{{ money($invoice->total) }}"
                data-paid="{{ money($invoice->paid) }}"
                data-due="{{ number_format($invoice->due, 2, '.', '') }}"
                data-due-text="{{ money($invoice->due) }}">
            <i class="fas fa-money-bill-wave"></i>@isset($label) {{ $label }}@endisset
        </button>
    @endcan
@endif
