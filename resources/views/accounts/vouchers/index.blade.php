@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Vouchers') }}</h1>
            <div class="lg-sub">{{ __('Entries made straight to the ledger, each with equal debits and credits') }}</div>
        </div>
        @can('vouchers:create')
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#voucherModal"><i class="fas fa-plus"></i> {{ __('New voucher') }}</button>
        @endcan
    </div>

    <div class="lg-grid lg-four mb-3">
        @foreach (\App\Models\Voucher::TYPES as $key => [$label, $prefix, $note])
            <a href="{{ route('accounts.vouchers.index', ['type' => $key, 'period' => $period->preset]) }}" class="lg-module {{ $type === $key ? 'border-primary' : '' }}">
                <span class="lg-mi"><i class="fas fa-file-alt"></i></span>
                <strong>{{ __($label) }}</strong>
                <small>{{ __($note) }}</small>
            </a>
        @endforeach
    </div>

    <div class="lg-card">
        <form method="GET" class="row mx-0 acc-filter">
            @include('accounts.partials.period-fields')
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <div class="col-auto mb-2 align-self-end"><button class="btn btn-outline-primary">{{ __('Filter') }}</button></div>
            @if ($type)<div class="col-auto mb-2 align-self-end"><a href="{{ route('accounts.vouchers.index') }}" class="btn btn-link">{{ __('All types') }}</a></div>@endif
        </form>
        <div class="lg-wrap">
            <table class="lg-table">
                <thead><tr><th>{{ __('Voucher no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Debit') }}</th><th>{{ __('Credit') }}</th><th>{{ __('Narration') }}</th><th class="num">{{ __('Amount') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($vouchers as $voucher)
                    <tr>
                        <td><a href="{{ route('accounts.vouchers.show', $voucher) }}">{{ $voucher->number }}</a></td>
                        <td>{{ bs_date($voucher->date) }}</td>
                        <td><span class="lg-pill blue">{{ $voucher->type_label }}</span></td>
                        <td>{!! $voucher->entries->where('debit', '>', 0)->map(fn ($e) => e(__($e->account?->name)))->implode('<br>') !!}</td>
                        <td>{!! $voucher->entries->where('credit', '>', 0)->map(fn ($e) => e(__($e->account?->name)))->implode('<br>') !!}</td>
                        <td>{{ $voucher->narration }}</td>
                        <td class="num">{{ money($voucher->amount, false) }}</td>
                        <td class="text-right"><span class="lg-pill">{{ __('Posted') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">{{ __('No vouchers in this period') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-2">{{ $vouchers->links() }}</div>
    </div>
    <div class="lg-notice">{{ __('To collect a bill from a customer or pay a supplier\'s bill, use Receivables or Payables, so the bill shows as paid. Vouchers are for everything else: owner\'s capital, loans, bank charges, adjustments.') }}</div>
</div>

@can('vouchers:create')
@php $oldLines = old('lines', [[], []]); @endphp
<x-acc-modal id="voucherModal" :title="__('New voucher')" :action="route('accounts.vouchers.store')" size="modal-lg" :submit="__('Post')">
    <div class="row">
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Voucher type') }}</label>
            <select name="type" class="form-control" data-v="type">
                @foreach (\App\Models\Voucher::TYPES as $key => [$label])
                    <option value="{{ $key }}" @selected(old('type', request('type', 'receipt')) === $key)>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 mb-3">
            <label class="form-label">{{ __('Date') }}</label>
            <x-bs-date name="date" :value="old('date', today())" required />
        </div>
    </div>

    <div class="row" data-v="simple">
        <div class="col-md-4 mb-3">
            <label class="form-label" data-v="moneyLabel">{{ __('Into') }}</label>
            <select name="money_account" class="form-control">
                @foreach ($money as $account)
                    <option value="{{ $account->id }}" @selected(old('money_account') == $account->id)>{{ $account->display_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-5 mb-3">
            <label class="form-label" data-v="otherLabel">{{ __('Account') }}</label>
            <select name="other_account" class="form-control" data-v="other">
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" data-money="{{ in_array($account->system, \App\Models\LedgerAccount::MONEY, true) ? 1 : 0 }}" @selected(old('other_account') == $account->id)>{{ $account->display_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 mb-3">
            <label class="form-label">{{ __('Amount') }}</label>
            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}">
        </div>
    </div>

    <div data-v="journal" class="d-none">
        <table class="table table-sm mb-1">
            <thead><tr><th>{{ __('Account') }}</th><th style="width:140px">{{ __('Debit') }}</th><th style="width:140px">{{ __('Credit') }}</th><th style="width:40px"></th></tr></thead>
            <tbody data-v="lines">
            @foreach ($oldLines as $i => $line)
                <tr>
                    <td><select name="lines[{{ $i }}][account]" class="form-control form-control-sm">
                        <option value=""></option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected(($line['account'] ?? null) == $account->id)>{{ $account->display_name }}</option>
                        @endforeach
                    </select></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" class="form-control form-control-sm" value="{{ $line['debit'] ?? '' }}" data-dr></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" class="form-control form-control-sm" value="{{ $line['credit'] ?? '' }}" data-cr></td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger" data-v-remove><i class="fas fa-times"></i></button></td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th class="text-right">{{ __('Total') }}</th><th data-v="dr">0.00</th><th data-v="cr">0.00</th><th></th></tr></tfoot>
        </table>
        <button type="button" class="btn btn-sm btn-outline-primary" data-v="add"><i class="fas fa-plus"></i> {{ __('Add line') }}</button>
    </div>

    <div class="mt-3">
        <label class="form-label">{{ __('Narration') }}</label>
        <input type="text" name="narration" class="form-control" maxlength="255" value="{{ old('narration') }}">
    </div>
    @include('accounts.partials.minute-field', ['class' => 'mt-3'])
</x-acc-modal>
@endcan
@endsection

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('voucherModal');
    if (!modal) return;
    var f = function (n) { return modal.querySelector('[data-v="' + n + '"]'); };
    var labels = {
        receipt: [@json(__('Received into')), @json(__('Received from (account)'))],
        payment: [@json(__('Paid from')), @json(__('Paid for (account)'))],
        contra: [@json(__('Move from')), @json(__('Move into'))]
    };
    var next = {{ count($oldLines) }};
    function sync() {
        var type = f('type').value;
        var journal = type === 'journal';
        f('simple').classList.toggle('d-none', journal);
        f('journal').classList.toggle('d-none', !journal);
        f('simple').querySelectorAll('select, input').forEach(function (el) { el.disabled = journal; });
        f('journal').querySelectorAll('select, input').forEach(function (el) { el.disabled = !journal; });
        if (!journal) {
            f('moneyLabel').textContent = labels[type][0];
            f('otherLabel').textContent = labels[type][1];
            // Contra: only cash, bank and QR on the other side too.
            Array.prototype.forEach.call(f('other').options, function (o) {
                o.hidden = o.disabled = type === 'contra' && o.dataset.money !== '1';
            });
            if (f('other').selectedOptions[0] && f('other').selectedOptions[0].hidden) {
                var first = Array.prototype.find.call(f('other').options, function (o) { return !o.hidden; });
                if (first) f('other').value = first.value;
                if (window.Searchable) Searchable.refresh(f('other'));
            }
        }
    }
    function totals() {
        var dr = 0, cr = 0;
        f('lines').querySelectorAll('[data-dr]').forEach(function (i) { dr += parseFloat(i.value) || 0; });
        f('lines').querySelectorAll('[data-cr]').forEach(function (i) { cr += parseFloat(i.value) || 0; });
        f('dr').textContent = dr.toFixed(2);
        f('cr').textContent = cr.toFixed(2);
        f('dr').classList.toggle('text-danger', Math.abs(dr - cr) > 0.004);
        f('cr').classList.toggle('text-danger', Math.abs(dr - cr) > 0.004);
    }
    f('type').addEventListener('change', sync);
    f('lines').addEventListener('input', totals);
    f('add').addEventListener('click', function () {
        var row = f('lines').lastElementChild.cloneNode(true);
        if (window.Searchable) Searchable.clean(row);
        row.querySelectorAll('select, input').forEach(function (el) {
            el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + next + ']');
            el.value = '';
        });
        next++;
        f('lines').appendChild(row);
        if (window.Searchable) Searchable(row);
    });
    f('lines').addEventListener('click', function (e) {
        var b = e.target.closest('[data-v-remove]');
        if (b && f('lines').children.length > 2) { b.closest('tr').remove(); totals(); }
    });
    sync();
    totals();
})();
</script>
@endpush
