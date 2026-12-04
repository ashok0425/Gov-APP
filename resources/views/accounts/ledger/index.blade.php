@extends('layout.master')
{{--
    खाता सूची (chart of accounts) in the Nepal Connect design: each account
    by its type with its balance today, its own ledger a click away, the
    trial balance, and add / edit in a dialog.
--}}
@php
    $t = fn ($ne, $en) => str_starts_with(app()->getLocale(), 'ne') ? $ne : $en;
    $types = ['asset' => ['सम्पत्ति', 'Asset'], 'liability' => ['दायित्व', 'Liability'], 'equity' => ['पूँजी / कोष', 'Capital / fund'], 'income' => ['आम्दानी', 'Income'], 'expense' => ['खर्च', 'Expense']];
    $drcr = fn ($n) => abs($n) < 0.005 ? '—' : money(abs($n), false).' '.($n > 0 ? $t('डे.', 'Dr') : $t('क्रे.', 'Cr'));
    $all = $groups->flatten();
    $mine = old('_modal');
@endphp
@section('main-content')
@include('accounts.ledger.style')
<div class="ncpos ncbill nclg">
    <section class="pos-intro">
        <div>
            <h1>{{ $t('खाता तथा लेखा', 'Ledger & accounts') }}</h1>
            <p>{{ $t('खाता सूची, प्रत्येक खाताको बही र ट्रायल ब्यालेन्स', 'Chart of accounts, each account\'s ledger and the trial balance') }}</p>
        </div>
        <div class="top-actions">
            <a href="{{ route('accounts.ledger.trial') }}">{{ $t('ट्रायल ब्यालेन्स', 'Trial balance') }}</a>
            @can('ledger:create')
                <button type="button" class="primary" data-open="accountNew">＋ {{ $t('नयाँ खाता', 'New account') }}</button>
            @endcan
        </div>
    </section>

    <div class="wrapb">
        <div class="metrics">
            <div class="metric"><label>{{ $t('जम्मा खाता', 'Accounts') }}</label><strong>{{ $all->count() }}</strong></div>
            <div class="metric"><label>{{ $t('प्रयोगमा', 'In use') }}</label><strong>{{ $all->where('status', true)->count() }}</strong></div>
            <div class="metric"><label>{{ $t('सिस्टम खाता', 'System accounts') }}</label><strong>{{ $all->whereNotNull('system')->count() }}</strong></div>
        </div>

        <section class="bcard">
            <h2 class="sec">{{ $t('खाता सूची', 'Chart of accounts') }}</h2>
            <div class="scroll">
                <table class="led">
                    <thead><tr><th>{{ $t('खाता कोड', 'Account code') }}</th><th>{{ $t('खाताको नाम', 'Account name') }}</th><th>{{ $t('खाताको प्रकार', 'Account type') }}</th><th>{{ $t('सामान्य पक्ष', 'Normal side') }}</th><th class="n">{{ $t('आजसम्मको मौज्दात', 'Balance today') }}</th><th></th></tr></thead>
                    @foreach ($types as $type => [$ne, $en])
                        @continue(! isset($groups[$type]))
                        <tbody>
                            <tr class="group"><th colspan="6">{{ $t($ne, $en) }}</th></tr>
                            @foreach ($groups[$type] as $account)
                                <tr class="{{ $account->status ? '' : 'muted' }}">
                                    <td>{{ $account->code }}</td>
                                    <td><a href="{{ route('accounts.ledger.show', $account) }}">{{ __($account->name) }}</a>
                                        @if ($account->system)<span class="pill">{{ $t('सिस्टम', 'System') }}</span>@endif
                                        @if (! $account->status)<span class="pill red">{{ $t('बन्द', 'Off') }}</span>@endif
                                    </td>
                                    <td>{{ $t($ne, $en) }}</td>
                                    <td>{{ $account->debit_normal ? $t('डेबिट (बायाँ)', 'Debit (left)') : $t('क्रेडिट (दायाँ)', 'Credit (right)') }}</td>
                                    <td class="n">{{ $drcr($balances[$account->id]['closing'] ?? 0) }}</td>
                                    <td class="n">
                                        @can('ledger:edit')
                                            <button type="button" class="rowbtn" data-open="account{{ $account->id }}">{{ $t('सच्याउनुहोस्', 'Edit') }}</button>
                                        @endcan
                                        @if (! $account->system)
                                            @can('ledger:delete')
                                                <a href="{{ route('accounts.ledger.destroy', $account) }}" class="rowbtn delete_btn">{{ $t('हटाउनुहोस्', 'Delete') }}</a>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        </section>
        <p class="notice">{{ $t('दोहोरो लेखा: हरेक सुरक्षित कारोबारमा डेबिट र क्रेडिट बराबर हुन्छ। बिक्री, खरिद, भुक्तानी, फिर्ता र मौज्दात मिलान आफैँ सिस्टम खातामा चढ्छन्; भौचरले अन्य खातामा चढाउँछ।', 'Double entry: every posted entry has equal debits and credits. Sales, purchases, payments, returns and stock adjustments post to the system accounts by themselves; vouchers post to any other account.') }}</p>
    </div>
</div>

@php
    $forms = collect();
    if (auth()->user()->can('ledger:create')) {
        $forms->push(['accountNew', new \App\Models\LedgerAccount(['type' => 'expense']), route('accounts.ledger.store'), 'POST', $t('＋ नयाँ खाता', '＋ New account')]);
    }
    if (auth()->user()->can('ledger:edit')) {
        foreach ($all as $account) {
            $forms->push(['account'.$account->id, $account, route('accounts.ledger.update', $account), 'PUT', $t('खाता सच्याउनुहोस्: ', 'Edit account: ').__($account->name)]);
        }
    }
@endphp
@foreach ($forms as [$id, $account, $action, $method, $title])
    @php $own = $mine === $id; @endphp
    <dialog id="{{ $id }}" class="ncpos-dlg nclg-dlg">
        <form method="POST" action="{{ $action }}">
            @csrf
            @if ($method === 'PUT') @method('PUT') @endif
            <input type="hidden" name="_modal" value="{{ $id }}">
            <h2>{{ $title }}</h2>
            <label for="{{ $id }}-code">{{ $t('खाता कोड', 'Account code') }}{{ $account->exists ? ' *' : '' }}</label>
            <input id="{{ $id }}-code" name="code" maxlength="20" value="{{ $own ? old('code') : $account->code }}" @if ($account->exists) required @else placeholder="{{ $t('खाली छोडे स्वतः बन्छ', 'Left empty, one is given') }}" @endif>
            <label for="{{ $id }}-name">{{ $t('खाताको नाम *', 'Account name *') }}</label>
            <input id="{{ $id }}-name" name="name" maxlength="255" required value="{{ $own ? old('name') : $account->name }}">
            <label for="{{ $id }}-type">{{ $t('खाताको प्रकार', 'Account type') }}</label>
            <select id="{{ $id }}-type" name="type" data-no-search @disabled($account->system)>
                @foreach ($types as $key => [$ne, $en])
                    <option value="{{ $key }}" @selected(($own ? old('type') : $account->type) === $key)>{{ $t($ne, $en) }}</option>
                @endforeach
            </select>
            <label for="{{ $id }}-open">{{ $t('सुरु मौज्दात', 'Opening balance') }}</label>
            <input id="{{ $id }}-open" type="number" step="0.01" name="opening_balance" value="{{ $own ? old('opening_balance') : ($account->opening_balance ?: '') }}">
            <small class="field-hint">{{ $t('खाताको सामान्य पक्षमा; अर्को पक्ष सुरु मौज्दात पूँजीमा जान्छ।', 'On its normal side; the other side goes to opening balance equity.') }}</small>
            @if ($account->exists && ! $account->system)
                <input type="hidden" name="status" value="0">
                <label style="font-weight:400"><input type="checkbox" name="status" value="1" style="width:auto" @checked($account->status)> {{ $t('प्रयोगमा', 'In use') }}</label>
            @endif
            @if ($own && $errors->any())<div class="form-errors">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
            <div class="dialog-actions"><button type="button" data-close>{{ $t('रद्द गर्नुहोस्', 'Cancel') }}</button><button type="submit" class="primary">{{ $t('सुरक्षित गर्नुहोस्', 'Save') }}</button></div>
        </form>
    </dialog>
@endforeach
@endsection

@push('scripts')
<script>
(function () {
    document.body.classList.add('ncpos-page');
    document.querySelectorAll('[data-open]').forEach(b => b.onclick = () => document.getElementById(b.dataset.open)?.showModal());
    document.querySelectorAll('dialog [data-close]').forEach(b => b.onclick = () => b.closest('dialog').close());
    // Back with an error: the dialog it came from, open again.
    const again = @json($mine);
    if (again && document.getElementById(again)) document.getElementById(again).showModal();
})();
</script>
@endpush
