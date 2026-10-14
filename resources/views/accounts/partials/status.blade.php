@if ($invoice->is_overdue)
    <span class="badge bg-danger">{{ __('Overdue') }}</span>
@elseif ($invoice->status === 'paid')
    <span class="badge bg-success">{{ __('Paid') }}</span>
@elseif ($invoice->status === 'partial')
    <span class="badge bg-warning text-dark">{{ __('Partial') }}</span>
@else
    <span class="badge bg-secondary">{{ __('Unpaid') }}</span>
@endif
