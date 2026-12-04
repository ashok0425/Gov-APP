@extends('layout.master')
@php
    $user = Auth::user();
    $uses = fn ($module) => (bool) $office?->hasModule($module);

    // The website's posts, for a login that may post: only its own unless it runs everything.
    if ($showPosts) {
        $mine = function ($query) use ($user) {
            if (! $user->can('do:anything')) {
                $query->where('business_id', $user->business_id);
                if (! $user->is_owner) {
                    $query->where('user_id', $user->id);
                }
            }
        };
        $postCount = \App\Models\Blog::when(true, $mine)->count();
        $postDraft = \App\Models\Blog::when(true, $mine)->where('status', 0)->count();
        $postLive = \App\Models\Blog::when(true, $mine)->where('status', 1)->count();
        $recentPosts = \App\Models\Blog::when(true, $mine)->latest()->limit(5)->get();
    }

    $hour = now()->hour;
    $greeting = $hour < 12 ? __('Good Morning') : ($hour < 17 ? __('Good Afternoon') : __('Good Evening'));
@endphp
@section('main-content')
@if ($platform)
    {{-- The super admin with no office open: the Nepal Connect platform dashboard. --}}
    @include('dashboard-platform', $platform)
@else
{{-- nc-no-skin: the dashboard has its own layout; nc-skin.js adds no "+ new" or records bar here. --}}
<div class="container-fluid p-0 nc-no-skin">
    <div class="lg-head">
        <div>
            <h1>{{ $accounts ? __('Business dashboard') : __('Dashboard') }}</h1>
            <div class="lg-sub">{{ $accounts ? __('Today\'s business, stock and money at a glance') : __('Welcome Back!') }}</div>
        </div>
        @if ($accounts)
            <div class="lg-actions">
                @if ($uses('reports') && $user->can('reports:view'))
                    <a href="{{ route('accounts.reports.hub') }}" class="btn btn-outline-secondary">{{ __('View reports') }}</a>
                @endif
                @if ($uses('pos') && $user->can('pos:view'))
                    <a href="{{ route('accounts.pos.index') }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('New sale') }}</a>
                @elseif ($uses('income') && $user->can('income:create'))
                    <a href="{{ route('accounts.invoices.create', ['type' => 'income']) }}" class="btn btn-primary"><i class="fas fa-plus"></i> {{ __('New sale') }}</a>
                @endif
            </div>
        @endif
    </div>

    {{-- Who is signed in, and the office's package beside it: one row, no gap. --}}
    <div @class(['dash-intro mb-3', 'solo' => ! $office])>
        {{-- Who is signed in: name, role and the office being worked in. --}}
        @php
            $role = $user->isSuperAdmin() ? __('Super admin') : ($user->is_office_admin ? __('Office admin') : __('Employee'));
            $where = \App\Models\Office::current()?->name;
        @endphp
        <div class="dash-user lg-card">
            @if ($user->profile_photo_path)
                <img src="{{ getImage($user->profile_photo_path) }}" alt="" class="dash-user-photo">
            @else
                <span class="dash-user-photo">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            @endif
            <div>
                <div class="dash-user-greet">{{ $greeting }},</div>
                <div class="dash-user-name">{{ $user->name }}</div>
                <small class="text-muted">{{ $role }}@if ($where) · {{ $where }}@endif</small>
            </div>
        </div>
        @if ($office)
            @include('offices.package-card', ['office' => $office, 'class' => 'mb-0'])
        @endif
    </div>

    @if ($accounts)
        @php extract($accounts); @endphp
        <div class="lg-stats">
            <div class="lg-card">
                <div class="lg-stat-label">{{ __('Today\'s sales') }}</div>
                <div class="lg-stat-value">{{ money($todaySales) }}</div>
                <small class="lg-pos">↑ {{ __('Today\'s business') }}</small>
            </div>
            <div class="lg-card">
                <div class="lg-stat-label">{{ __('Today\'s purchases') }}</div>
                <div class="lg-stat-value">{{ money($todayPurchase) }}</div>
                <small class="text-muted">{{ __('Bought from suppliers') }}</small>
            </div>
            <div class="lg-card">
                <div class="lg-stat-label">{{ __('Today\'s gross profit') }}</div>
                <div class="lg-stat-value {{ $todayGross < 0 ? 'lg-neg' : 'lg-pos' }}">{{ money($todayGross) }}</div>
                <small class="text-muted">{{ __('Before running costs') }}</small>
            </div>
            <a class="lg-card" href="{{ $uses('receivables') && $user->can('receivables:view') ? route('accounts.receivables.index', ['side' => 'receivable']) : '#' }}">
                <div class="lg-stat-label">{{ __('Credit to collect') }}</div>
                <div class="lg-stat-value">{{ money($outstanding['receivable']) }}</div>
                <small class="lg-neg">{{ __('Owed by customers') }}</small>
            </a>
        </div>

        <div class="lg-grid {{ $stockAlerts->isNotEmpty() ? 'lg-two' : '' }} mb-3">
            <div class="lg-card mb-0">
                <h3 class="lg-title">{{ __('Recent transactions') }}</h3>
                <div class="lg-wrap">
                    <table class="lg-table">
                        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Transaction') }}</th><th>{{ __('Party') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Status') }}</th></tr></thead>
                        <tbody>
                        @forelse ($recent->take(6) as $invoice)
                            <tr>
                                <td>{{ bs_date($invoice->date) }}</td>
                                <td><a href="{{ route('accounts.invoices.show', $invoice) }}">{{ \App\Models\Invoice::kindLabel($invoice->type, $invoice->kind) }} #{{ $invoice->number }}</a></td>
                                <td>{{ $invoice->party?->name ?? ($invoice->type === 'income' ? __('Cash customer') : __('Walk-in')) }}</td>
                                <td class="num">{{ money($invoice->total, false) }}</td>
                                <td>
                                    @if ($invoice->status === 'paid')
                                        <span class="lg-pill">{{ __('Paid') }}</span>
                                    @else
                                        <span class="lg-pill warn">{{ $invoice->type === 'income' ? __('To collect') : __('To pay') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">{{ __('Nothing yet') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($stockAlerts->isNotEmpty())
            <div class="lg-card mb-0">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h3 class="lg-title mb-0">{{ __('Stock alerts') }}</h3>
                    @if ($expiringCount)
                        <a href="{{ route('accounts.reports.expiry') }}" class="lg-pill warn">{{ trans_choice(':count expiring|:count expiring', $expiringCount, ['count' => $expiringCount]) }}</a>
                    @endif
                </div>
                <div style="display:grid;gap:15px">
                    @foreach ($stockAlerts as $product)
                        @php
                            $status = \App\Support\Accounts\Stock::status($product);
                            $fill = $product->min_stock > 0 ? min(100, $product->quantity / ($product->min_stock * 3) * 100) : ($product->quantity > 0 ? 100 : 0);
                        @endphp
                        <div>
                            <div class="d-flex justify-content-between"><b>{{ $product->name }}</b>@include('accounts.products.status', ['status' => $status])</div>
                            <div class="lg-bar"><span style="width:{{ max(0, round($fill)) }}%"></span></div>
                            <small class="text-muted">{{ __('On hand') }} {{ $product->quantity + 0 }} {{ $product->unit }} · {{ __('Minimum') }} {{ $product->min_stock + 0 }}</small>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        @include('accounts.dashboard-body')
    @endif

    @if ($showPosts)
        <h3 class="h5 mt-4 mb-3">{{ __('Website posts') }}</h3>
        <div class="lg-stats {{ $user->can('do:anything') ? 'three' : '' }}">
            <a href="{{ route('blogs.index') }}" class="lg-card">
                <div class="lg-stat-label">{{ __('Total Posts') }}</div>
                <div class="lg-stat-value">{{ $postCount }}</div>
            </a>
            <a href="{{ route('blogs.index', ['status' => 1]) }}" class="lg-card">
                <div class="lg-stat-label">{{ __('Publish Posts') }}</div>
                <div class="lg-stat-value">{{ $postLive }}</div>
            </a>
            <a href="{{ route('blogs.index', ['status' => 0]) }}" class="lg-card">
                <div class="lg-stat-label">{{ __('Draft Posts') }}</div>
                <div class="lg-stat-value">{{ $postDraft }}</div>
            </a>
            @unless ($user->can('do:anything'))
                @can('post:create')
                <a href="{{ route('blogs.create') }}" class="lg-card">
                    <div class="lg-stat-label">{{ __('Add Post') }}</div>
                    <div class="lg-stat-value"><i class="fas fa-plus-circle"></i></div>
                </a>
                @endcan
            @endunless
        </div>
        <div class="lg-card">
            <h3 class="lg-title">{{ __('Recent Post') }}</h3>
            <div class="lg-wrap">
                <table class="lg-table">
                    <thead><tr><th>#</th><th>{{ __('Title') }}</th><th>{{ __('Status') }}</th><th>{{ __('Thumbnail') }}</th></tr></thead>
                    <tbody>
                    @forelse ($recentPosts as $blog)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $blog->title }}</td>
                            <td>@if ($blog->status)<span class="lg-pill">{{ __('Published') }}</span>@else<span class="lg-pill grey">{{ __('Draft') }}</span>@endif</td>
                            <td><img src="{{ getImage($blog->thumbnail) }}" alt="" width="30" height="30" class="rounded-circle"></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No posts yet') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endif
@endsection
