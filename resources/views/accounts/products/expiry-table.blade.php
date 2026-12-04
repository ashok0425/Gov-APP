{{-- Batches on hand with an expiry: product, batch, expiry, quantity, bill. --}}
<table class="lg-table">
    <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th>{{ __('Expiry date') }}</th><th class="num">{{ __('On hand') }}</th><th>{{ __('Purchase bill') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>
    @forelse ($batches as $batch)
        @php $left = today()->diffInDays($batch['expiry_date'], false); @endphp
        <tr>
            <td>{{ $batch['product'] }}</td>
            <td>{{ $batch['batch'] ?: '—' }}</td>
            <td>{{ bs_date($batch['expiry_date']) }}</td>
            <td class="num">{{ $batch['quantity'] + 0 }} {{ $batch['unit'] }}</td>
            <td><a href="{{ route('accounts.invoices.show', $batch['invoice_id']) }}">{{ $batch['number'] }}</a></td>
            <td>
                @if ($left < 0)
                    <span class="lg-pill red">{{ __('Expired') }}</span>
                @else
                    <span class="lg-pill warn">{{ trans_choice('{0} Expires today|{1} :count day left|[2,*] :count days left', (int) $left, ['count' => (int) $left]) }}</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('Nothing expiring') }}</td></tr>
    @endforelse
    </tbody>
</table>
