@php
    /*
     * The menu of the Nepal Connect reference: a dark drawer with the app's
     * name, then the groups — व्यापार व्यवस्थापन, दैनिक कारोबार, कार्यालय
     * व्यवस्थापन, प्रतिवेदन (and, for those who have them, System and Website) —
     * each a button with its name in both languages that opens its entries.
     * One group is open at a time: the one holding this page.
     */
    $ne = str_starts_with(app()->getLocale(), 'ne');
    $l = fn ($n, $e) => $ne ? $n : $e;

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

    $acctParty = request()->route('party');
    $partyType = $acctParty instanceof \App\Models\Party ? $acctParty->type : request('type');
    $onParties = Request::is('accounts/parties*');

    // The office whose books are open, and the parts of them it uses.
    $office = \App\Models\Office::current();
    $user = Auth::user();
    $uses = fn ($module) => (bool) $office?->hasModule($module);
    $sees = fn ($module, $group) => $uses($module) && $user->can("{$group}:view");

    // One entry: [lit, href, icon, ne, en], kept only when $show.
    $groups = [];
    $add = function ($group, $show, $on, $href, $icon, $neLabel, $enLabel) use (&$groups, $l) {
        if ($show) {
            $groups[$group]['items'][] = ['on' => (bool) $on, 'href' => $href, 'icon' => $icon, 'label' => $l($neLabel, $enLabel)];
        }
    };

    if ($office) {
        // व्यापार व्यवस्थापन / Business Operations
        $add('business', $sees('pos', 'pos'), Request::is('accounts/pos*'), route('accounts.pos.index'), 'fas fa-cash-register', 'पीओएस', 'POS');
        $add('business', $sees('income', 'income'), Request::is('accounts/sales*') || ($onInvoices && $acctType === 'income' && $acctKind !== 'other'), route('accounts.bills.sales'), 'fas fa-shopping-cart', 'बिक्री व्यवस्थापन', 'Sales');
        $add('business', $sees('expense', 'expense'), Request::is('accounts/purchases*') || ($onInvoices && $acctType === 'expense' && $acctKind === 'purchase'), route('accounts.bills.purchases'), 'fas fa-shopping-bag', 'खरिद व्यवस्थापन', 'Purchases');
        $add('business', $sees('returns', 'returns'), Request::is('accounts/returns*'), route('accounts.returns.index'), 'fas fa-undo-alt', 'खरिद / बिक्री फिर्ता', 'Returns');
        $add('business', $sees('inventory', 'stock'), Request::is('accounts/stock*'), $sees('inventory', 'stock') ? route('accounts.stock.index') : '', 'fas fa-cube', 'स्टक व्यवस्थापन', 'Stock');
        $add('business', $sees('inventory', 'stock'), Request::is('accounts/products*', 'accounts/units*'), $sees('inventory', 'stock') ? route('accounts.products.index') : '', 'fas fa-tag', 'सामान / वर्ग / एकाइ', 'Items');
        // Products make their own sales and purchase items: no items screens beside them.
        $showItems = $sees('categories', 'items') && ! \App\Models\Office::usesProducts();
        $add('business', $showItems && $uses('income'), $onItems && $itemsType !== 'expense', route('accounts.items.index', ['type' => 'income']), 'fas fa-tags', 'बिक्री सामान', 'Sales items');
        $add('business', $showItems && $uses('expense'), $onItems && $itemsType === 'expense', route('accounts.items.index', ['type' => 'expense']), 'fas fa-boxes', 'खरिद सामान', 'Purchase items');
        $add('business', $sees('customers', 'customers'), $onParties && $partyType !== 'supplier', route('accounts.parties.index', ['type' => 'customer']), 'fas fa-user-friends', 'ग्राहक व्यवस्थापन', 'Customers');
        $add('business', $sees('payees', 'payees'), $onParties && $partyType === 'supplier', route('accounts.parties.index', ['type' => 'supplier']), 'fas fa-truck', 'आपूर्तिकर्ता व्यवस्थापन', 'Suppliers');

        // दैनिक कारोबार / Daily Transactions
        $add('daily', $sees('other_income', 'income'), Request::is('accounts/income*') || ($onInvoices && $acctType === 'income' && $acctKind === 'other'), route('accounts.bills.income'), 'fas fa-wallet', 'आम्दानी', 'Income');
        $add('daily', $sees('expense', 'expense'), Request::is('accounts/expenses*') || ($onInvoices && $acctType === 'expense' && $acctKind !== 'purchase'), route('accounts.bills.expenses'), 'fas fa-money-bill-wave', 'खर्चहरू', 'Expenses');
        $add('daily', $sees('receivables', 'receivables') && $uses('income'), Request::is('accounts/receivables') && request('side') !== 'payable', route('accounts.receivables.index', ['side' => 'receivable']), 'fas fa-sign-in-alt', 'लिन बाँकी', 'Receivables');
        $add('daily', $sees('receivables', 'receivables') && $uses('expense'), Request::is('accounts/receivables') && request('side') === 'payable', route('accounts.receivables.index', ['side' => 'payable']), 'fas fa-sign-out-alt', 'तिर्न बाँकी', 'Payables');
        $add('daily', $sees('cash_bank', 'cash'), Request::is('accounts/cash*'), route('accounts.cash.index'), 'fas fa-university', 'नगद / बैंक', 'Cash & Bank');
        $add('daily', $sees('vouchers', 'vouchers'), Request::is('accounts/vouchers*'), route('accounts.vouchers.index'), 'fas fa-file-invoice', 'भौचर', 'Vouchers');

        // कार्यालय व्यवस्थापन / Office Management
        foreach ([
            'members' => ['members', 'fas fa-id-card', 'सदस्य व्यवस्थापन', 'Members'],
            'member_dues' => ['dues', 'fas fa-hand-holding-usd', 'सदस्य शुल्क', 'Member Dues'],
            'labour' => ['labour', 'fas fa-user-tie', 'कर्मचारी, हाजिरी / तलब', 'Staff & Payroll'],
            // कार्यालय अभिलेख: meetings, letters and agreements, one page with three tabs.
            'office_records' => ['office_records', 'fas fa-book', 'कार्यालय अभिलेख', 'Office Records'],
            // योजना तथा बजेट: the annual budget and the work plan, one entry with two tabs (budgets/tabs).
            'budgets' => ['budgets', 'fas fa-calculator', 'योजना तथा बजेट', 'Planning & Budget'],
            'assets' => ['assets', 'fas fa-cubes', 'सम्पत्ति / जिन्सी', 'Assets & Supplies'],
            'advances' => ['advances', 'fas fa-exchange-alt', 'पेश्की / धरौटी', 'Advances & Deposits'],
            'registers' => ['registers', 'fas fa-clipboard-check', 'लेखापरीक्षण / बेरुजु', 'Audit'],
            'funds' => ['funds', 'fas fa-percentage', 'कोष बाँडफाँट', 'Fund Split'],
            'writing' => ['writing', 'fas fa-pen-nib', 'कागजात लेखन / प्रिन्ट', 'Document Writing / Print'],
        ] as $module => [$path, $icon, $neLabel, $enLabel]) {
            if ($module === 'office_records') {
                $recordsUrl = \App\Support\Accounts\OfficeRecordsHub::firstUrl();
                $add('office', (bool) $recordsUrl, Request::is('accounts/minutes*', 'accounts/letters*', 'accounts/agreements*'), $recordsUrl, $icon, $neLabel, $enLabel);
                continue;
            }
            if ($module === 'budgets') {
                $planningUrl = $sees('budgets', 'budgets') ? route('accounts.budgets.index') : ($sees('plans', 'plans') ? route('accounts.plans.index') : '');
                $add('office', (bool) $planningUrl, Request::is('accounts/budgets*', 'accounts/plans*'), $planningUrl, $icon, $neLabel, $enLabel);
                continue;
            }
            $add('office', $sees($module, $path), Request::is("accounts/{$path}*"), $sees($module, $path) ? route("accounts.{$path}.index") : '', $icon, $neLabel, $enLabel);
        }

        // प्रतिवेदन / Reports
        $add('reports', $sees('reports', 'reports'), Request::is('accounts/reports*'), route('accounts.reports.hub'), 'fas fa-file-alt', 'प्रतिवेदन', 'Reports');
        $add('reports', $sees('ledger', 'ledger'), Request::is('accounts/ledger*'), route('accounts.ledger.index'), 'fas fa-book-open', 'खाता विवरण', 'Ledger & Accounts');
    }

    // सेटिङ / System
    $onBusinesses = Request::is('offices*', 'business-types*');
    // The business and bill settings are the super admin's (set on the client form); the office keeps its tax rates and receiving accounts.
    $add('acct_settings', $office && $user->isSuperAdmin(), Request::is('accounts/settings') || Request::is('accounts/settings/preview'), route('accounts.settings.edit'), 'fas fa-cog', 'संस्था सेटअप', 'Organization Setup');
    $add('acct_settings', $office && $user->can('settings:edit'), Request::is('accounts/settings/taxes*'), route('accounts.taxes.index'), 'fas fa-percent', 'कर दर', 'Tax rates');
    $add('acct_settings', $office && $user->can('settings:edit'), Request::is('accounts/settings/money-accounts*'), route('accounts.money-accounts.index'), 'fas fa-university', 'रकम प्राप्त गर्ने खाता', 'Receiving accounts');
    $add('acct_settings', $office && $sees('audit', 'audit'), Request::is('accounts/audit*'), route('accounts.audit.index'), 'fas fa-history', 'परिवर्तन इतिहास', 'Audit Trail');
    $add('acct_settings', $user->isSuperAdmin(), Request::is('backups*'), route('backups.index'), 'fas fa-database', 'डाटाबेस ब्याकअप', 'Database Backup');

    // वेबसाइट / Website: the public site's menu tree, posts and pages.
    $add('website', $user->can('organization:view'), Request::is('organizations', 'organizations/*'), route('organizations.index'), 'fas fa-building', __('Organization'), 'Organization');
    $add('website', $user->can('category:view'), $menuLevel === 1, route('categories.index'), 'fas fa-sitemap', __('Category'), 'Category');
    if ($user->can('subcategory:view')) {
        $add('website', true, $menuLevel === 2, route('subcategories.index'), 'fas fa-stream', __('Subcategory'), 'Subcategory');
        $add('website', true, $menuLevel === 3, route('childcategories.index'), 'fas fa-code-branch', __('Child Category'), 'Child Category');
        $add('website', true, $menuLevel === 4, route('grandchildcategories.index'), 'fas fa-project-diagram', __('Grandchild Category'), 'Grandchild Category');
    }
    $add('website', $user->canany(['post:view', 'post:create', 'post:edit', 'post:delete']), Request::is('posts') || (Request::is('posts/*') && ! Request::is('posts/create')), route('blogs.index'), 'fas fa-photo-video', __('All Posts'), 'All Posts');
    $add('website', $user->can('post:create'), Request::is('posts/create'), route('blogs.create'), 'fas fa-plus-circle', __('Add Post'), 'Add Post');
    $add('website', $user->can('banners:view'), Request::is('banners', 'banners/*'), route('banners.index', ['type' => 1]), 'fas fa-images', __('Banners'), 'Banners');
    $add('website', $user->can('attachment:view'), Request::is('attachments', 'attachments/*'), route('attachments.index'), 'fas fa-copy', __('Attachment'), 'Attachment');
    $add('website', $user->can('notice:view'), Request::is('notices', 'notices/*'), route('notices.index'), 'fas fa-bell', __('Notification'), 'Notification');
    $add('website', $user->can('page:view'), Request::is('pages', 'pages/*'), route('pages.index'), 'far fa-file-alt', __('Pages'), 'Pages');
    $add('website', $user->can('cms:edit'), Request::is('cms', 'cms/*'), route('cms.edit', 1), 'fas fa-sliders-h', __('Site Settings'), 'Site Settings');
    // The website's own staff (logins with no office) live with the website.
    $add('website', ! $user->office_id && $user->can('user:view'), Request::is('manage-access', 'manage-access/*'), route('access.index'), 'fas fa-users', 'कर्मचारी पहुँच', 'Employee');

    $titles = [
        'business' => ['fas fa-store', 'व्यापार व्यवस्थापन', 'Business Operations'],
        'daily' => ['fas fa-list-alt', 'दैनिक कारोबार', 'Daily Transactions'],
        'office' => ['far fa-building', 'कार्यालय व्यवस्थापन', 'Office Management'],
        'reports' => ['far fa-file-alt', 'प्रतिवेदन', 'Reports'],
        'acct_settings' => ['fas fa-sliders-h', 'लेखा सेटिङ', 'Accounting Settings'],
    ];
    // As in the sketch: the dashboard, the digital system (the website), the
    // accounting system with its groups, then the settings.
    $titles = ['website' => ['fas fa-globe', 'डिजिटल प्रणाली', 'Digital System']] + $titles;
    $accounting = ['business', 'daily', 'office', 'reports', 'acct_settings'];
    $firstAccounting = collect($accounting)->first(fn ($k) => ! empty($groups[$k]['items']) || ($k === 'acct_settings' && $user->isSuperAdmin()));
    // The open group: the one holding this page, else the first.
    $openGroup = $onBusinesses ? 'acct_settings'
        : (collect($groups)->search(fn ($g) => collect($g['items'])->contains('on', true)) ?: array_key_first($groups));
    $officeName = $office?->name;
@endphp

<nav id="sidebar" class="sidebar ledger-sidebar nc-drawer" aria-label="{{ $l('मुख्य मेनु', 'Main menu') }}">
    <div class="sidebar-content">
        <div class="nc-brand">
            <a href="{{ route('dashboard') }}">
                <img class="nc-logo" src="{{ asset('mobile/img/thumb-icon.png') }}" alt="Nepal Connect">
                <span>
                    <strong>{{ $l('नेपाल कनेक्ट', 'Nepal Connect') }}</strong>
                    <small>{{ $officeName ?: $l('सबैलाई जोड्ने, एउटै डिजिटल प्लेटफर्म', 'One digital platform that connects all') }}</small>
                </span>
            </a>
            <button type="button" class="nc-close" id="ncCloseMenu" aria-label="{{ $l('मेनु बन्द गर्नुहोस्', 'Close menu') }}">×</button>
        </div>

        <div class="nc-sections">
            <a class="nc-navitem nc-home" href="{{ route('dashboard') }}" @if (Request::is('dashboard', 'accounts')) aria-current="page" @endif>
                <i class="fas fa-th-large"></i><span>{{ $l('ड्यासबोर्ड', 'Dashboard') }}</span>
            </a>

            @foreach ($titles as $key => [$icon, $neTitle, $enTitle])
                @continue(empty($groups[$key]['items']) && ! ($key === 'acct_settings' && $user->isSuperAdmin()))
                {{-- The page's group is open, and Business too, as the reference starts. --}}
                @php $open = $openGroup === $key || ($key === 'business' && ! $onBusinesses); @endphp
                @if ($key === $firstAccounting)
                    <div class="nc-system">{{ $l('लेखा प्रणाली', 'Accounting System') }}</div>
                @endif
                <button type="button" class="nc-group" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="ncTabs-{{ $key }}">
                    <span class="ic"><i class="{{ $icon }}"></i></span>
                    <span class="tx"><span>{{ $ne ? $neTitle : $enTitle }}</span><small>{{ $ne ? $enTitle : $neTitle }}</small></span>
                    <span class="chevron">›</span>
                </button>
                <nav class="nc-tabs" id="ncTabs-{{ $key }}" @unless ($open) hidden @endunless>
                    @if ($key === 'acct_settings' && $user->isSuperAdmin())
                        {{-- A submenu: the business types, and adding a client. --}}
                        <details class="nc-sub" @if ($onBusinesses) open @endif>
                            <summary class="nc-navitem">
                                <i class="fas fa-layer-group"></i><span>{{ $l('व्यवसायका प्रकार', 'Business Types') }}</span><span class="chevron">›</span>
                            </summary>
                            <div class="nc-subitems">
                                <a class="nc-navitem" href="{{ route('business-types.index') }}" @if (Request::is('business-types*')) aria-current="page" @endif>
                                    <i class="fas fa-sliders-h"></i><span>{{ $l('प्रकार व्यवस्थापन', 'Manage types') }}</span>
                                </a>
                                <a class="nc-navitem" href="{{ route('offices.create') }}" @if (Request::is('offices/create')) aria-current="page" @endif>
                                    <i class="fas fa-plus-circle"></i><span>{{ $l('क्लाइन्ट थप्नुहोस्', 'Add client') }}</span>
                                </a>
                            </div>
                        </details>
                    @endif
                    @foreach ($groups[$key]['items'] ?? [] as $item)
                        <a class="nc-navitem" href="{{ $item['href'] }}" @if ($item['on']) aria-current="page" @endif>
                            <i class="{{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            @endforeach
        </div>
    </div>
</nav>
