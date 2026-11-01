@extends('layout.master')
@section('main-content')
<div class="container-fluid p-0">
    <div class="lg-head">
        <div>
            <h1>{{ __('Expiry report') }}</h1>
            <div class="lg-sub">{{ __('Goods on hand that have expired or expire within :days days', ['days' => $days]) }}</div>
        </div>
        <div class="lg-actions">
            <form method="GET" class="d-flex align-items-center" style="gap:6px">
                <label class="mb-0 small text-muted">{{ __('Days ahead') }}</label>
                <input type="number" name="days" min="1" max="365" value="{{ $days }}" class="form-control form-control-sm" style="width:90px">
                <button class="btn btn-sm btn-outline-primary">{{ __('Show') }}</button>
            </form>
            <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary btn-sm">{{ __('Reports') }}</a>
        </div>
    </div>
    <div class="lg-card">
        <div class="lg-wrap">
            @include('accounts.products.expiry-table', ['batches' => $batches])
        </div>
    </div>
    <div class="lg-notice">{{ __('Batch and expiry come from the purchase bills. Stock goes out first in, first out, so the batches shown are the ones still on the shelf.') }}</div>
</div>
@endsection
