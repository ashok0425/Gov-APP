@php
    // Which entry the page belongs to. The category create and edit screens
    // live under /categories whatever level they work on, so that highlight
    // follows the level rather than the URL.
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

    // Sales, other income, expenses and purchases share one invoices screen;
    // ?type and ?kind — or the record open — say which entry is lit.
    $acctInvoice = request()->route('invoice');
    $acctType = $acctInvoice instanceof \App\Models\Invoice ? $acctInvoice->type : request('type');
    $acctKind = $acctInvoice instanceof \App\Models\Invoice ? $acctInvoice->kind : request('kind');
    $onInvoices = Request::is('accounts/invoices*');

    $acctItem = request()->route('item');
    $itemsType = $acctItem instanceof \App\Models\AccountItem ? $acctItem->category?->type : request('type');
    $onItems = Request::is('accounts/items*', 'accounts/categories*');

    // The office whose books are open, and the parts of them it uses.
    $office = \App\Models\Office::current();
    $user = Auth::user();
    $uses = fn ($module) => (bool) $office?->hasModule($module);
    $sees = fn ($module, $group) => $uses($module) && $user->can("{$group}:view");

    $brand = $office?->name ?? cms('meta_title');
@endphp

<nav id="sidebar" class="sidebar ledger-sidebar">
    <div class="sidebar-content js-simplebar">
        <a class="ledger-brand" href="{{ route('dashboard') }}">
            <span class="ledger-brandmark">
                @if (cms()->logo)
                    <img src="{{ getImage(cms()->logo) }}" alt="">
                @else
                    {{ mb_strtoupper(mb_substr($brand ?: 'A', 0, 1)) }}
                @endif
            </span>
            <span class="ledger-brandtext">
                <strong>{{ $brand }}</strong>
                <small>{{ __('Universal Business Ledger') }}</small>
            </span>
        </a>

        <ul class="sidebar-nav">
            @php ob_start(); @endphp
            <li class="sidebar-header">{{ __('Main menu') }}</li>
            @include('layout.nav-link', ['on' => Request::is('dashboard', 'accounts'), 'href' => route('dashboard'), 'icon' => 'fas fa-th-large', 'label' => __('Dashboard')])

            @if ($office)
                @if ($sees('pos', 'pos'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/pos*'), 'href' => route('accounts.pos.index'), 'icon' => 'fas fa-cash-register', 'label' => __('POS / Sales bill')])
                @endif
                @if ($sees('income', 'income'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/sales*') || ($onInvoices && $acctType === 'income' && $acctKind !== 'other'), 'href' => route('accounts.bills.sales'), 'icon' => 'fas fa-arrow-up', 'label' => __('Sales')])
                @endif
                @if ($sees('expense', 'expense'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/purchases*') || ($onInvoices && $acctType === 'expense' && $acctKind === 'purchase'), 'href' => route('accounts.bills.purchases'), 'icon' => 'fas fa-arrow-down', 'label' => __('Purchases')])
                @endif
                @if ($sees('inventory', 'stock'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/products') || (Request::is('accounts/products/*') && ! Request::is('accounts/products/categories*')), 'href' => route('accounts.products.index'), 'icon' => 'fas fa-box', 'label' => __('Products')])
                    @include('layout.nav-link', ['on' => Request::is('accounts/products/categories*'), 'href' => route('accounts.products.categories'), 'icon' => 'fas fa-tags', 'label' => __('Product categories')])
                    @include('layout.nav-link', ['on' => Request::is('accounts/units*'), 'href' => route('accounts.units.index'), 'icon' => 'fas fa-balance-scale', 'label' => __('Units')])
                    @include('layout.nav-link', ['on' => Request::is('accounts/stock*'), 'href' => route('accounts.stock.index'), 'icon' => 'fas fa-warehouse', 'label' => __('Inventory / Stock')])
                @endif
                @php
                    $acctParty = request()->route('party');
                    $partyType = $acctParty instanceof \App\Models\Party ? $acctParty->type : request('type');
                    $onParties = Request::is('accounts/parties*');
                @endphp
                @if ($sees('customers', 'customers'))
                    @include('layout.nav-link', ['on' => $onParties && $partyType !== 'supplier', 'href' => route('accounts.parties.index', ['type' => 'customer']), 'icon' => 'fas fa-user-friends', 'label' => \App\Models\Party::label('customer', true)])
                @endif
                @if ($sees('payees', 'payees'))
                    @include('layout.nav-link', ['on' => $onParties && $partyType === 'supplier', 'href' => route('accounts.parties.index', ['type' => 'supplier']), 'icon' => 'fas fa-truck', 'label' => \App\Models\Party::label('supplier', true)])
                @endif
                @if ($sees('returns', 'returns'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/returns*'), 'href' => route('accounts.returns.index'), 'icon' => 'fas fa-undo-alt', 'label' => __('Returns')])
                @endif

                <li class="sidebar-header">{{ __('Accounting') }}</li>
                @if ($sees('other_income', 'income'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/income*') || ($onInvoices && $acctType === 'income' && $acctKind === 'other'), 'href' => route('accounts.bills.income'), 'icon' => 'fas fa-plus', 'label' => __('Income')])
                @endif
                @if ($sees('expense', 'expense'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/expenses*') || ($onInvoices && $acctType === 'expense' && $acctKind !== 'purchase'), 'href' => route('accounts.bills.expenses'), 'icon' => 'fas fa-minus', 'label' => __('Expenses')])
                @endif
                @if ($sees('vouchers', 'vouchers'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/vouchers*'), 'href' => route('accounts.vouchers.index'), 'icon' => 'fas fa-file-invoice', 'label' => __('Vouchers')])
                @endif
                @if ($sees('ledger', 'ledger'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/ledger*'), 'href' => route('accounts.ledger.index'), 'icon' => 'fas fa-book-open', 'label' => __('Ledger & accounts')])
                @endif
                @if ($sees('cash_bank', 'cash'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/cash*'), 'href' => route('accounts.cash.index'), 'icon' => 'fas fa-university', 'label' => __('Cash & bank')])
                @endif
                @if ($sees('receivables', 'receivables'))
                    @if ($uses('income'))
                        @include('layout.nav-link', ['on' => Request::is('accounts/receivables') && request('side') !== 'payable', 'href' => route('accounts.receivables.index', ['side' => 'receivable']), 'icon' => 'fas fa-hand-holding-usd', 'label' => __('Receivables')])
                    @endif
                    @if ($uses('expense'))
                        @include('layout.nav-link', ['on' => Request::is('accounts/receivables') && request('side') === 'payable', 'href' => route('accounts.receivables.index', ['side' => 'payable']), 'icon' => 'fas fa-file-invoice-dollar', 'label' => __('Payables')])
                    @endif
                @endif
                @if ($sees('reports', 'reports'))
                    @include('layout.nav-link', ['on' => Request::is('accounts/reports*'), 'href' => route('accounts.reports.hub'), 'icon' => 'fas fa-chart-bar', 'label' => __('Reports')])
                @endif

                {{-- The office registers kept beside the books. --}}
                @php
                    $registers = collect([
                        'members' => ['members', 'fas fa-id-card', 'Members'],
                        'member_dues' => ['dues', 'fas fa-hand-holding-usd', 'Member dues'],
                        'labour' => ['labour', 'fas fa-user-tie', 'Staff & salary'],
                        'advances' => ['advances', 'fas fa-exchange-alt', 'Advances & deposits'],
                        'registers' => ['registers', 'fas fa-clipboard-check', \App\Models\Office::uses('assets') ? 'Irregularities' : 'Irregularities & assets'],
                        'assets' => ['assets', 'fas fa-boxes', 'Assets & supplies'],
                        'funds' => ['funds', 'fas fa-percentage', 'Fund split'],
                        'minutes' => ['minutes', 'fas fa-book', 'Minute book'],
                        'letters' => ['letters', 'fas fa-envelope-open-text', 'Letters register'],
                        'agreements' => ['agreements', 'fas fa-file-signature', 'Documents & agreements'],
                        'budgets' => ['budgets', 'fas fa-coins', 'Annual budget'],
                        'plans' => ['plans', 'fas fa-tasks', 'Work plan'],
                        'writing' => ['writing', 'fas fa-pen-nib', 'Document writing / print'],
                    ])->filter(fn ($entry, $module) => $sees($module, $entry[0]));
                    // Products make their own sales and purchase items: no items screens beside them.
                    $showItems = $sees('categories', 'items') && ! \App\Models\Office::usesProducts();
                @endphp
                @if ($registers->isNotEmpty() || $showItems)
                    <li class="sidebar-header">{{ __('Office registers') }}</li>
                    @if ($showItems && $uses('income'))
                        @include('layout.nav-link', ['on' => $onItems && $itemsType !== 'expense', 'href' => route('accounts.items.index', ['type' => 'income']), 'icon' => 'fas fa-tags', 'label' => __('Sales items')])
                    @endif
                    @if ($showItems && $uses('expense'))
                        @include('layout.nav-link', ['on' => $onItems && $itemsType === 'expense', 'href' => route('accounts.items.index', ['type' => 'expense']), 'icon' => 'fas fa-boxes', 'label' => __('Purchase items')])
                    @endif
                    @foreach ($registers as $module => [$path, $icon, $label])
                        @include('layout.nav-link', ['on' => Request::is("accounts/{$path}*"), 'href' => route("accounts.{$path}.index"), 'icon' => $icon, 'label' => __($label)])
                    @endforeach
                @endif
            @endif

            <li class="sidebar-header">{{ __('System') }}</li>
            @if ($user->isSuperAdmin())
                {{-- Businesses by type: Shop, Government... each opens its list. --}}
                @php
                    $menuTypes = \App\Models\BusinessType::withCount('offices')->ordered()->get();
                    $menuType = (string) request('type', '');
                    $onBusinesses = Request::is('offices*', 'business-types*');
                    $onList = Request::is('offices');
                @endphp
                <li class="sidebar-item">
                    <details class="ledger-group" @if ($onBusinesses) open @endif>
                        <summary class="sidebar-link {{ $onBusinesses ? 'active text-light' : '' }}">
                            <i class="fas fa-building"></i><span>{{ __('Businesses') }}</span><i class="fas fa-chevron-down ledger-caret"></i>
                        </summary>
                        <ul class="ledger-sub">
                            @foreach ($menuTypes as $menuItem)
                                <li><a class="sidebar-link {{ $onList && $menuType === (string) $menuItem->id ? 'active text-light' : '' }}" href="{{ route('offices.index', ['type' => $menuItem->id]) }}">
                                    <i class="{{ $menuItem->iconClass() }}"></i><span>{{ $menuItem->name }}</span><em class="ledger-count">{{ $menuItem->offices_count }}</em>
                                </a></li>
                            @endforeach
                            <li><a class="sidebar-link {{ Request::is('business-types*') ? 'active text-light' : '' }}" href="{{ route('business-types.index') }}">
                                <i class="fas fa-layer-group"></i><span>{{ __('Business types') }}</span>
                            </a></li>
                        </ul>
                    </details>
                </li>
            @endif
            @if ($office && $user->can('settings:edit'))
                @include('layout.nav-link', ['on' => Request::is('accounts/settings*'), 'href' => route('accounts.settings.edit'), 'icon' => 'fas fa-cog', 'label' => __('Organization setup')])
            @endif
            @if ($office && $sees('audit', 'audit'))
                @include('layout.nav-link', ['on' => Request::is('accounts/audit*'), 'href' => route('accounts.audit.index'), 'icon' => 'fas fa-history', 'label' => __('Audit trail')])
            @endif
            @if ($user->isSuperAdmin())
                @include('layout.nav-link', ['on' => Request::is('backups*'), 'href' => route('backups.index'), 'icon' => 'fas fa-database', 'label' => __('Database backup')])
            @endif
            @if (! $user->office_id && $user->can('user:view'))
                @include('layout.nav-link', ['on' => Request::is('manage-access', 'manage-access/*'), 'href' => route('access.index'), 'icon' => 'fas fa-users', 'label' => __('Employee')])
            @endif

            {{-- The public site: its menu tree, posts and pages. --}}
            @canany(['organization:view', 'category:view', 'subcategory:view', 'post:view', 'post:create', 'banners:view', 'attachment:view', 'notice:view', 'page:view', 'cms:edit'])
                <li class="sidebar-header">{{ __('Website') }}</li>
                @can('organization:view')
                    @include('layout.nav-link', ['on' => Request::is('organizations', 'organizations/*'), 'href' => route('organizations.index'), 'icon' => 'fas fa-building', 'label' => __('Organization')])
                @endcan
                @can('category:view')
                    @include('layout.nav-link', ['on' => $menuLevel === 1, 'href' => route('categories.index'), 'icon' => 'fas fa-sitemap', 'label' => __('Category')])
                @endcan
                @can('subcategory:view')
                    @include('layout.nav-link', ['on' => $menuLevel === 2, 'href' => route('subcategories.index'), 'icon' => 'fas fa-stream', 'label' => __('Subcategory')])
                    @include('layout.nav-link', ['on' => $menuLevel === 3, 'href' => route('childcategories.index'), 'icon' => 'fas fa-code-branch', 'label' => __('Child Category')])
                    @include('layout.nav-link', ['on' => $menuLevel === 4, 'href' => route('grandchildcategories.index'), 'icon' => 'fas fa-project-diagram', 'label' => __('Grandchild Category')])
                @endcan
                @canany(['post:view', 'post:create', 'post:edit', 'post:delete'])
                    @include('layout.nav-link', ['on' => Request::is('posts') || (Request::is('posts/*') && ! Request::is('posts/create')), 'href' => route('blogs.index'), 'icon' => 'fas fa-photo-video', 'label' => __('All Posts')])
                @endcanany
                @can('post:create')
                    @include('layout.nav-link', ['on' => Request::is('posts/create'), 'href' => route('blogs.create'), 'icon' => 'fas fa-plus-circle', 'label' => __('Add Post')])
                @endcan
                @can('banners:view')
                    @include('layout.nav-link', ['on' => Request::is('banners', 'banners/*'), 'href' => route('banners.index', ['type' => 1]), 'icon' => 'fas fa-images', 'label' => __('Banners')])
                @endcan
                @can('attachment:view')
                    @include('layout.nav-link', ['on' => Request::is('attachments', 'attachments/*'), 'href' => route('attachments.index'), 'icon' => 'fas fa-copy', 'label' => __('Attachment')])
                @endcan
                @can('notice:view')
                    @include('layout.nav-link', ['on' => Request::is('notices', 'notices/*'), 'href' => route('notices.index'), 'icon' => 'fas fa-bell', 'label' => __('Notification')])
                @endcan
                @can('page:view')
                    @include('layout.nav-link', ['on' => Request::is('pages', 'pages/*'), 'href' => route('pages.index'), 'icon' => 'far fa-file-alt', 'label' => __('Pages')])
                @endcan
                @can('cms:edit')
                    @include('layout.nav-link', ['on' => Request::is('cms', 'cms/*'), 'href' => route('cms.edit', 1), 'icon' => 'fas fa-sliders-h', 'label' => __('Site Settings')])
                @endcan
            @endcanany
            @php
                // A section with nothing this login may open shows no heading.
                echo preg_replace('#<li class="sidebar-header">[^<]*</li>\s*(?=<li class="sidebar-header"|$)#', '', trim(ob_get_clean()));
            @endphp
        </ul>
    </div>
</nav>
