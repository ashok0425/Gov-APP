@php
    // Which entry the page belongs to. The category create and edit screens
    // live under /categories whatever level they work on, so that highlight
    // follows the level rather than the URL: the ?level / ?parent of a
    // create, or the record itself on an edit.
    $menuLevel = null;

    if (Request::is('subcategories', 'subcategories/*')) {
        $menuLevel = 2;
    } elseif (Request::is('child-categories', 'child-categories/*')) {
        $menuLevel = 3;
    } elseif (Request::is('grandchild-categories', 'grandchild-categories/*')) {
        $menuLevel = 4;
    } elseif (Request::is('categories/create')) {
        $menuParent = \App\Models\Category::find(request('parent'));
        $menuLevel = $menuParent
            ? min($menuParent->level() + 1, \App\Models\Category::MAX_DEPTH)
            : max(1, min((int) request('level', 1), \App\Models\Category::MAX_DEPTH));
    } elseif (($menuRecord = request()->route('category')) instanceof \App\Models\Category) {
        $menuLevel = $menuRecord->level();
    } elseif (Request::is('categories', 'categories/*')) {
        $menuLevel = 1;
    }

    // Income and expense share one invoices screen, customers and suppliers
    // one parties screen, so those tabs follow ?type — or the record open.
    $acctInvoice = request()->route('invoice');
    $acctParty = request()->route('party');
    $acctType = $acctInvoice instanceof \App\Models\Invoice ? $acctInvoice->type
        : ($acctParty instanceof \App\Models\Party ? $acctParty->type : request('type'));

    // Categories and items: the ?type of the list, or the record being edited.
    $acctCategory = request()->route('category');
    $acctItem = request()->route('item');
    $acctCatType = $acctCategory instanceof \App\Models\AccountCategory ? $acctCategory->type
        : ($acctItem instanceof \App\Models\AccountItem ? $acctItem->category?->type : (request('type') ?: 'income'));

    // The office whose books are open, and the parts of them it uses.
    $office = \App\Models\Office::current();
    $uses = fn ($module) => (bool) $office?->hasModule($module);

    // A group starts open when the page is one of its entries.
    $open = [
        'accounts' => Request::is('accounts', 'accounts/*', 'offices', 'offices/*'),
        'menu' => $menuLevel !== null || Request::is('organizations', 'organizations/*'),
        'posts' => Request::is('posts', 'posts/*'),
        'media' => Request::is('banners', 'banners/*', 'attachments', 'attachments/*'),
        'general' => Request::is('notices', 'notices/*', 'pages', 'pages/*', 'cms', 'cms/*', 'manage-access', 'manage-access/*'),
    ];
@endphp

<nav id="sidebar" class="sidebar" style="overflow-y: visible !important">
    <div class="sidebar-content js-simplebar">
        <a class="sidebar-brand" href="{{ route('dashboard') }}">
            <span class="align-middle">
                <img src="{{ getImage(cms()->logo) }}" alt="" width="40" height="40" />
            </span>
        </a>

        <ul class="sidebar-nav">
            <li class="sidebar-item">
                <a class="sidebar-link {{ Request::is('dashboard', 'dashboard/*') ? 'text-light' : '' }}" href="{{ route('dashboard') }}">
                    <i class="fas fa-th"></i>
                    <span class="align-middle">{{ __('Dashboard') }}</span>
                </a>
            </li>

            {{-- Each group is a toggle over its own list; the [data-toggle]
                 script in the master layout opens and closes it. --}}

            @canAny(['accounts:view', 'accounts:settings'])
            <li class="sidebar-item nav-group">
                <a class="sidebar-link nav-group-toggle {{ $open['accounts'] ? 'is-open' : '' }}" href="javascript:void(0)" data-toggle="nav-accounts">
                    <i class="fas fa-wallet"></i>
                    <span class="align-middle">{{ __('Accounts') }}</span>
                    <i class="fas fa-chevron-down toggle-icon {{ $open['accounts'] ? 'rotate-180' : '' }}"></i>
                </a>
                <ul id="nav-accounts" class="nav-sub {{ $open['accounts'] ? 'd-block' : 'd-none' }}">
                    {{-- A super admin picks the office to work in; its name
                         stands here while one is open. --}}
                    @if (Auth::user()->isSuperAdmin())
                    <li><a class="sidebar-link {{ Request::is('offices*') ? 'text-light' : '' }}" href="{{ route('offices.index') }}">
                        <i class="fas fa-building"></i><span>{{ $office ? $office->name : __('Offices') }}</span></a></li>
                    @endif
                    @if ($office)
                    @can('accounts:view')
                    <li><a class="sidebar-link {{ Request::is('accounts') ? 'text-light' : '' }}" href="{{ route('accounts.dashboard') }}">
                        <i class="fas fa-chart-pie"></i><span>{{ __('Overview') }}</span></a></li>
                    @if ($uses('income'))
                    <li><a class="sidebar-link {{ Request::is('accounts/invoices*') && $acctType !== 'expense' ? 'text-light' : '' }}" href="{{ route('accounts.invoices.index', ['type' => 'income']) }}">
                        <i class="fas fa-arrow-circle-down"></i><span>{{ __('Income') }}</span></a></li>
                    @endif
                    @if ($uses('expense'))
                    <li><a class="sidebar-link {{ Request::is('accounts/invoices*') && $acctType === 'expense' ? 'text-light' : '' }}" href="{{ route('accounts.invoices.index', ['type' => 'expense']) }}">
                        <i class="fas fa-arrow-circle-up"></i><span>{{ __('Expense & Purchase') }}</span></a></li>
                    @endif
                    @if ($uses('income') && $uses('customers'))
                    <li><a class="sidebar-link {{ Request::is('accounts/parties*') && $acctType !== 'supplier' ? 'text-light' : '' }}" href="{{ route('accounts.parties.index', ['type' => 'customer']) }}">
                        <i class="fas fa-user-graduate"></i><span>{{ \App\Models\Party::label('customer', true) }}</span></a></li>
                    @endif
                    @if ($uses('expense') && $uses('payees'))
                    <li><a class="sidebar-link {{ Request::is('accounts/parties*') && $acctType === 'supplier' ? 'text-light' : '' }}" href="{{ route('accounts.parties.index', ['type' => 'supplier']) }}">
                        <i class="fas fa-people-carry"></i><span>{{ \App\Models\Party::label('supplier', true) }}</span></a></li>
                    @endif
                    @if ($uses('categories'))
                    @if ($uses('income'))
                    <li><a class="sidebar-link {{ Request::is('accounts/categories*') && $acctCatType === 'income' ? 'text-light' : '' }}" href="{{ route('accounts.categories.index', ['type' => 'income']) }}">
                        <i class="fas fa-tags"></i><span>{{ __('Income Categories') }}</span></a></li>
                    @endif
                    @if ($uses('expense'))
                    <li><a class="sidebar-link {{ Request::is('accounts/categories*') && $acctCatType === 'expense' ? 'text-light' : '' }}" href="{{ route('accounts.categories.index', ['type' => 'expense']) }}">
                        <i class="fas fa-tag"></i><span>{{ __('Expense Categories') }}</span></a></li>
                    @endif
                    {{-- The list tabs follow the side of the books; creating has an entry of its own. --}}
                    @if ($uses('income'))
                    <li><a class="sidebar-link {{ Request::is('accounts/items*') && ! Request::is('accounts/items/create') && $acctCatType === 'income' ? 'text-light' : '' }}" href="{{ route('accounts.items.index', ['type' => 'income']) }}">
                        <i class="fas fa-boxes"></i><span>{{ __('Income Items') }}</span></a></li>
                    @endif
                    @if ($uses('expense'))
                    <li><a class="sidebar-link {{ Request::is('accounts/items*') && ! Request::is('accounts/items/create') && $acctCatType === 'expense' ? 'text-light' : '' }}" href="{{ route('accounts.items.index', ['type' => 'expense']) }}">
                        <i class="fas fa-box-open"></i><span>{{ __('Expense Items') }}</span></a></li>
                    @endif
                    @can('accounts:create')
                    <li><a class="sidebar-link {{ Request::is('accounts/items/create') ? 'text-light' : '' }}" href="{{ route('accounts.items.create', ['type' => $uses('income') ? 'income' : 'expense']) }}">
                        <i class="fas fa-plus-circle"></i><span>{{ __('Add Item') }}</span></a></li>
                    @endcan
                    @endif
                    {{-- The registers kept beside the cash book. --}}
                    @foreach ([
                        'member_dues' => ['dues', 'fas fa-hand-holding-usd', 'Member dues'],
                        'labour' => ['labour', 'fas fa-hard-hat', 'Labour & payroll'],
                        'advances' => ['advances', 'fas fa-exchange-alt', 'Advances & deposits'],
                        'registers' => ['registers', 'fas fa-clipboard-check', 'Irregularities & assets'],
                        'stock' => ['stock', 'fas fa-cubes', 'Stock'],
                        'funds' => ['funds', 'fas fa-percentage', 'Fund split'],
                        'minutes' => ['minutes', 'fas fa-book', 'Minute book'],
                    ] as $module => [$path, $icon, $label])
                        @if ($uses($module))
                        <li><a class="sidebar-link {{ Request::is("accounts/{$path}*") ? 'text-light' : '' }}" href="{{ route("accounts.{$path}.index") }}">
                            <i class="{{ $icon }}"></i><span>{{ __($label) }}</span></a></li>
                        @endif
                    @endforeach
                    @if ($uses('reports'))
                    <li><a class="sidebar-link {{ Request::is('accounts/reports*') ? 'text-light' : '' }}" href="{{ route('accounts.reports.index') }}">
                        <i class="fas fa-file-excel"></i><span>{{ __('Reports') }}</span></a></li>
                    @endif
                    @endcan
                    @can('accounts:settings')
                    <li><a class="sidebar-link {{ Request::is('accounts/settings*') ? 'text-light' : '' }}" href="{{ route('accounts.settings.edit') }}">
                        <i class="fas fa-cog"></i><span>{{ __('Settings') }}</span></a></li>
                    @endcan
                    @endif
                </ul>
            </li>
            @endcanAny

            {{-- The menu tree has a group of its own; posts are what gets
                 filed into it. --}}
            @canAny(['organization:view', 'category:view', 'subcategory:view'])
            <li class="sidebar-item nav-group">
                <a class="sidebar-link nav-group-toggle {{ $open['menu'] ? 'is-open' : '' }}" href="javascript:void(0)" data-toggle="nav-menu">
                    <i class="fas fa-sitemap"></i>
                    <span class="align-middle">{{ __('Manage Category') }}</span>
                    <i class="fas fa-chevron-down toggle-icon {{ $open['menu'] ? 'rotate-180' : '' }}"></i>
                </a>
                <ul id="nav-menu" class="nav-sub {{ $open['menu'] ? 'd-block' : 'd-none' }}">
                    @can('organization:view')
                    <li><a class="sidebar-link {{ Request::is('organizations', 'organizations/*') ? 'text-light' : '' }}" href="{{ route('organizations.index') }}">
                        <i class="fas fa-building"></i><span>{{ __('Organization') }}</span></a></li>
                    @endcan
                    @can('category:view')
                    <li><a class="sidebar-link {{ $menuLevel === 1 ? 'text-light' : '' }}" href="{{ route('categories.index') }}">
                        <i class="fas fa-shopping-cart"></i><span>{{ __('Category') }}</span></a></li>
                    @endcan
                    @can('subcategory:view')
                    <li><a class="sidebar-link {{ $menuLevel === 2 ? 'text-light' : '' }}" href="{{ route('subcategories.index') }}">
                        <i class="fas fa-sitemap"></i><span>{{ __('Subcategory') }}</span></a></li>
                    <li><a class="sidebar-link {{ $menuLevel === 3 ? 'text-light' : '' }}" href="{{ route('childcategories.index') }}">
                        <i class="fas fa-stream"></i><span>{{ __('Child Category') }}</span></a></li>
                    <li><a class="sidebar-link {{ $menuLevel === 4 ? 'text-light' : '' }}" href="{{ route('grandchildcategories.index') }}">
                        <i class="fas fa-code-branch"></i><span>{{ __('Grandchild Category') }}</span></a></li>
                    @endcan
                </ul>
            </li>
            @endcanAny

            @canAny(['post:view', 'post:create', 'post:edit', 'post:delete'])
            <li class="sidebar-item nav-group">
                <a class="sidebar-link nav-group-toggle {{ $open['posts'] ? 'is-open' : '' }}" href="javascript:void(0)" data-toggle="nav-posts">
                    <i class="fas fa-photo-video"></i>
                    <span class="align-middle">{{ __('Manage Post') }}</span>
                    <i class="fas fa-chevron-down toggle-icon {{ $open['posts'] ? 'rotate-180' : '' }}"></i>
                </a>
                {{-- The posts resource answers at /posts, whatever its route
                     name says, so that is what marks the tab as open. --}}
                <ul id="nav-posts" class="nav-sub {{ $open['posts'] ? 'd-block' : 'd-none' }}">
                    <li><a class="sidebar-link {{ Request::is('posts') || (Request::is('posts/*') && ! Request::is('posts/create')) ? 'text-light' : '' }}" href="{{ route('blogs.index') }}">
                        <i class="fas fa-list"></i><span>{{ __('All Posts') }}</span></a></li>
                    @can('post:create')
                    <li><a class="sidebar-link {{ Request::is('posts/create') ? 'text-light' : '' }}" href="{{ route('blogs.create') }}">
                        <i class="fas fa-plus-circle"></i><span>{{ __('Add Post') }}</span></a></li>
                    @endcan
                </ul>
            </li>
            @endcanAny

            @canAny(['banners:view', 'attachment:view'])
            <li class="sidebar-item nav-group">
                <a class="sidebar-link nav-group-toggle {{ $open['media'] ? 'is-open' : '' }}" href="javascript:void(0)" data-toggle="nav-media">
                    <i class="fas fa-images"></i>
                    <span class="align-middle">{{ __('Media') }}</span>
                    <i class="fas fa-chevron-down toggle-icon {{ $open['media'] ? 'rotate-180' : '' }}"></i>
                </a>
                <ul id="nav-media" class="nav-sub {{ $open['media'] ? 'd-block' : 'd-none' }}">
                    @can('banners:view')
                    <li><a class="sidebar-link {{ Request::is('banners', 'banners/*') ? 'text-light' : '' }}" href="{{ route('banners.index', ['type' => 1]) }}">
                        <i class="fas fa-images"></i><span>{{ __('Banners') }}</span></a></li>
                    @endcan
                    @can('attachment:view')
                    <li><a class="sidebar-link {{ Request::is('attachments', 'attachments/*') ? 'text-light' : '' }}" href="{{ route('attachments.index') }}">
                        <i class="fas fa-copy"></i><span>{{ __('Attachment') }}</span></a></li>
                    @endcan
                </ul>
            </li>
            @endcanAny

            @canAny(['notice:view', 'page:view', 'cms:edit', 'user:view'])
            <li class="sidebar-item nav-group">
                <a class="sidebar-link nav-group-toggle {{ $open['general'] ? 'is-open' : '' }}" href="javascript:void(0)" data-toggle="nav-general">
                    <i class="fas fa-cog"></i>
                    <span class="align-middle">{{ __('General') }}</span>
                    <i class="fas fa-chevron-down toggle-icon {{ $open['general'] ? 'rotate-180' : '' }}"></i>
                </a>
                <ul id="nav-general" class="nav-sub {{ $open['general'] ? 'd-block' : 'd-none' }}">
                    @can('notice:view')
                    <li><a class="sidebar-link {{ Request::is('notices', 'notices/*') ? 'text-light' : '' }}" href="{{ route('notices.index') }}">
                        <i class="fas fa-bell"></i><span>{{ __('Notification') }}</span></a></li>
                    @endcan
                    @can('page:view')
                    <li><a class="sidebar-link {{ Request::is('pages', 'pages/*') ? 'text-light' : '' }}" href="{{ route('pages.index') }}">
                        <i class="far fa-calendar-minus"></i><span>{{ __('Pages') }}</span></a></li>
                    @endcan
                    @can('user:view')
                    <li><a class="sidebar-link {{ Request::is('manage-access', 'manage-access/*') ? 'text-light' : '' }}" href="{{ route('access.index') }}">
                        <i class="fas fa-users"></i><span>{{ __('Employee') }}</span></a></li>
                    @endcan
                    @can('cms:edit')
                    <li><a class="sidebar-link {{ Request::is('cms', 'cms/*') ? 'text-light' : '' }}" href="{{ route('cms.edit', 1) }}">
                        <i class="fas fa-sliders-h"></i><span>{{ __('Site Settings') }}</span></a></li>
                    @endcan
                </ul>
            </li>
            @endcanAny
        </ul>
    </div>
</nav>
