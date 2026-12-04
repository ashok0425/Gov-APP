<?php

use App\Http\Controllers\SummernoteController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
// Admin sign-in. The public face of the site lives at "/" — see the group below.
Route::get('/login', [\App\Http\Controllers\AuthController::class, 'index'])->name('login');
Route::post('/login', [\App\Http\Controllers\AuthController::class, 'store']);
// The admin's language. Open to guests too, so the sign-in page can switch.
Route::get('/locale/{locale}', function ($locale) {
    if (array_key_exists($locale, config('app.admin_locales'))) {
        session(['locale' => $locale]);
    }

    return back();
})->name('locale.switch');
//admin guard middleware
Route::middleware(['auth', 'subscription'])->group(function () {

    // Admin profile
    Route::get('/dashboard', [\App\Http\Controllers\AuthController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [\App\Http\Controllers\AuthController::class, 'profile'])->name('profile');
    Route::post('/profile/update', [\App\Http\Controllers\AuthController::class, 'update'])->name('profile.update');
    Route::post('/password/update', [\App\Http\Controllers\AuthController::class, 'changePassword'])->name('password');
    Route::get('/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name('logout');

    // Organizations and the menu tree check their own granular permissions
    // (organization:*, category:*, subcategory:*) inside the controllers.
    Route::get('organizations/reorder', [\App\Http\Controllers\OrganizationController::class, 'reorderPage'])->name('organizations.reorder.page');
    Route::post('organizations/reorder', [\App\Http\Controllers\OrganizationController::class, 'reorder'])->name('organizations.reorder');
    Route::resource('organizations', \App\Http\Controllers\OrganizationController::class)->except(['show']);
    Route::get('categories/reorder', [\App\Http\Controllers\CategoryController::class, 'reorderPage'])->name('categories.reorder.page');
    Route::post('categories/reorder', [\App\Http\Controllers\CategoryController::class, 'reorder'])->name('categories.reorder');

    Route::get('subcategories', [\App\Http\Controllers\CategoryController::class, 'subcategories'])->name('subcategories.index');
    Route::get('child-categories', [\App\Http\Controllers\CategoryController::class, 'childCategories'])->name('childcategories.index');
    Route::get('grandchild-categories', [\App\Http\Controllers\CategoryController::class, 'grandchildCategories'])->name('grandchildcategories.index');
    Route::resource('categories', \App\Http\Controllers\CategoryController::class);

    Route::resource('posts', \App\Http\Controllers\BlogController::class)->names('blogs');
    Route::resource('banners', \App\Http\Controllers\BannerController::class);
    Route::resource('attachments', \App\Http\Controllers\AttachmentController::class);

    Route::resource('notices', \App\Http\Controllers\NoticeController::class);
    // Pages and site settings check page:* and cms:edit inside the controllers.
    Route::resource('pages', \App\Http\Controllers\PageController::class);
    Route::resource('cms', \App\Http\Controllers\CmsController::class);
    Route::get('users/index', [\App\Http\Controllers\ManageAccessController::class,'users'])->middleware('can:do anything')->name('users');


    // The offices that use the service, each with books of its own. Super
    // admins only; the controller checks.
    Route::post('offices/leave', [\App\Http\Controllers\OfficeController::class, 'leave'])->name('offices.leave');
    Route::post('offices/{office}/open', [\App\Http\Controllers\OfficeController::class, 'open'])->name('offices.open');
    Route::get('offices/{office}/users', [\App\Http\Controllers\OfficeController::class, 'users'])->name('offices.users');
    Route::put('offices/{office}/admin', [\App\Http\Controllers\OfficeController::class, 'saveAdmin'])->name('offices.admin');
    Route::post('offices/{office}/subscriptions', [\App\Http\Controllers\OfficeController::class, 'storeSubscription'])->name('offices.subscriptions.store');
    Route::put('offices/{office}/subscriptions/{subscription}', [\App\Http\Controllers\OfficeController::class, 'updateSubscription'])->name('offices.subscriptions.update');
    Route::delete('offices/{office}/subscriptions/{subscription}', [\App\Http\Controllers\OfficeController::class, 'destroySubscription'])->name('offices.subscriptions.destroy');
    Route::post('offices/{office}/users', [\App\Http\Controllers\OfficeController::class, 'storeUser'])->name('offices.users.store');
    Route::put('offices/{office}/users/{user}', [\App\Http\Controllers\OfficeController::class, 'updateUser'])->name('offices.users.update');
    Route::delete('offices/{office}/users/{user}', [\App\Http\Controllers\OfficeController::class, 'destroyUser'])->name('offices.users.destroy');
    Route::resource('offices', \App\Http\Controllers\OfficeController::class)->except(['show']);
    // Kinds of business (Shop, Government...): each with its modules; businesses are added inside one.
    Route::resource('business-types', \App\Http\Controllers\BusinessTypeController::class)->except(['show']);

    // Database backups, for the super admin.
    Route::get('backups', [\App\Http\Controllers\BackupController::class, 'index'])->name('backups.index');
    Route::post('backups', [\App\Http\Controllers\BackupController::class, 'store'])->name('backups.store');
    Route::get('backups/{name}', [\App\Http\Controllers\BackupController::class, 'download'])->name('backups.download');
    Route::delete('backups/{name}', [\App\Http\Controllers\BackupController::class, 'destroy'])->name('backups.destroy');

    // The books: income, expenses, customers and suppliers, reports — of
    // one office. Each controller checks accounts:* and its module itself.
    Route::prefix('accounts')->name('accounts.')->middleware('office')->group(function () {
        Route::get('/', [\App\Http\Controllers\Accounts\DashboardController::class, 'index'])->name('dashboard');
        Route::resource('categories', \App\Http\Controllers\Accounts\CategoryController::class)->except(['show']);
        Route::post('items/quick', [\App\Http\Controllers\Accounts\ItemController::class, 'quick'])->name('items.quick');
        Route::resource('items', \App\Http\Controllers\Accounts\ItemController::class)->except(['show']);
        Route::get('parties/export', [\App\Http\Controllers\Accounts\PartyController::class, 'export'])->name('parties.export');
        Route::post('parties/corrections/{correction}/approve', [\App\Http\Controllers\Accounts\PartyController::class, 'approveCorrection'])->name('parties.corrections.approve');
        Route::post('parties/corrections/{correction}/reject', [\App\Http\Controllers\Accounts\PartyController::class, 'rejectCorrection'])->name('parties.corrections.reject');
        Route::resource('parties', \App\Http\Controllers\Accounts\PartyController::class);
        // The office registers of the Nepal Connect design: letters, documents & agreements, work plan, document writing.
        // (The work plan has its own page, built on the approved budget: PlanController below.)
        foreach (array_diff(array_keys(\App\Models\OfficeRecord::MODULES), ['plans']) as $module) {
            Route::get($module, [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'page'])->defaults('module', $module)->name("{$module}.index");
        }
        Route::post('letterhead', [\App\Http\Controllers\Accounts\LetterheadController::class, 'update'])->name('letterhead.update');
        Route::post('office-records/{module}', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'store'])->name('office-records.store');
        Route::put('office-records/record/{record}', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'update'])->name('office-records.update');
        Route::post('office-records/record/{record}/status', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'status'])->name('office-records.status');
        Route::delete('office-records/record/{record}', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'destroy'])->name('office-records.destroy');
        Route::get('office-records/record/{record}/print', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'print'])->name('office-records.print');
        Route::post('office-records/record/{record}/act/{action}', [\App\Http\Controllers\Accounts\OfficeRecordController::class, 'act'])->name('office-records.act');
        // मस्यौदा: an Office Records form (meeting, letter, agreement) kept unfinished by its writer.
        Route::post('office-drafts', [\App\Http\Controllers\Accounts\OfficeDraftController::class, 'store'])->name('office-drafts.store');
        Route::delete('office-drafts/{draft}', [\App\Http\Controllers\Accounts\OfficeDraftController::class, 'destroy'])->name('office-drafts.destroy');
        // स्वीकृति अनुरोध: an office action filed for review, approved (it runs) or rejected (App\Support\Accounts\Approvals).
        Route::post('approval-requests/{approvalRequest}/decide', [\App\Http\Controllers\Accounts\ApprovalRequestController::class, 'decide'])->name('approval-requests.decide');
        // Members & ID cards, the annual budget, assets & supplies (Nepal Connect design).
        Route::post('members/card', [\App\Http\Controllers\Accounts\MemberController::class, 'card'])->name('members.card');
        Route::resource('members', \App\Http\Controllers\Accounts\MemberController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('budgets/{budget}/approve', [\App\Http\Controllers\Accounts\BudgetController::class, 'approve'])->name('budgets.approve');
        Route::post('budgets/{budget}/revise', [\App\Http\Controllers\Accounts\BudgetController::class, 'revise'])->name('budgets.revise');
        // कार्ययोजना: one work plan per program of an approved budget.
        Route::get('plans', [\App\Http\Controllers\Accounts\PlanController::class, 'index'])->name('plans.index');
        Route::post('plans/{budget}/{program}', [\App\Http\Controllers\Accounts\PlanController::class, 'store'])->whereNumber('program')->name('plans.store');
        Route::get('budgets/{budget}/print', [\App\Http\Controllers\Accounts\BudgetController::class, 'print'])->name('budgets.print');
        Route::resource('budgets', \App\Http\Controllers\Accounts\BudgetController::class)->only(['index', 'store', 'destroy']);
        Route::post('assets/{asset}/{action}', [\App\Http\Controllers\Accounts\AssetController::class, 'act'])->whereIn('action', array_keys(\App\Models\AssetEvent::ACTIONS))->name('assets.act');
        Route::resource('assets', \App\Http\Controllers\Accounts\AssetController::class)->only(['index', 'store', 'destroy']);
        // Sales and Purchases, one page each (Nepal Connect design); corrections need the owner's approval.
        Route::get('sales', [\App\Http\Controllers\Accounts\BillController::class, 'page'])->defaults('side', 'sales')->name('bills.sales');
        Route::get('purchases', [\App\Http\Controllers\Accounts\BillController::class, 'page'])->defaults('side', 'purchases')->name('bills.purchases');
        Route::get('income', [\App\Http\Controllers\Accounts\BillController::class, 'page'])->defaults('side', 'income')->name('bills.income');
        Route::get('expenses', [\App\Http\Controllers\Accounts\BillController::class, 'page'])->defaults('side', 'expenses')->name('bills.expenses');
        Route::post('bills/{side}', [\App\Http\Controllers\Accounts\BillController::class, 'store'])->whereIn('side', ['sales', 'purchases', 'income', 'expenses'])->name('bills.store');
        Route::post('bills/{side}/signatures', [\App\Http\Controllers\Accounts\BillController::class, 'signatures'])->whereIn('side', ['sales', 'purchases'])->name('bills.signatures');
        Route::post('bills/{side}/drafts', [\App\Http\Controllers\Accounts\BillController::class, 'saveDraft'])->whereIn('side', ['sales', 'purchases', 'income', 'expenses'])->name('bills.drafts.store');
        Route::post('bill-drafts/{draft}/cancel', [\App\Http\Controllers\Accounts\BillController::class, 'cancelDraft'])->name('bill-drafts.cancel');
        Route::post('bills/{invoice}/cheque', [\App\Http\Controllers\Accounts\BillController::class, 'cheque'])->whereNumber('invoice')->name('bills.cheque');
        Route::post('bills/{invoice}/correct', [\App\Http\Controllers\Accounts\BillController::class, 'correct'])->whereNumber('invoice')->name('bills.correct');
        Route::post('bills/{invoice}/update', [\App\Http\Controllers\Accounts\BillController::class, 'update'])->whereNumber('invoice')->name('bills.update');
        Route::post('bills/{invoice}/issue', [\App\Http\Controllers\Accounts\BillController::class, 'issue'])->whereNumber('invoice')->name('bills.issue');
        Route::post('bills/{invoice}/pay', [\App\Http\Controllers\Accounts\BillController::class, 'pay'])->whereNumber('invoice')->name('bills.pay');
        Route::post('bills/{invoice}/discard', [\App\Http\Controllers\Accounts\BillController::class, 'discard'])->whereNumber('invoice')->name('bills.discard');
        Route::get('bills/{side}/items', [\App\Http\Controllers\Accounts\BillController::class, 'items'])->whereIn('side', ['sales', 'purchases', 'income', 'expenses'])->name('bills.items');
        Route::post('bill-corrections/{correction}/approve', [\App\Http\Controllers\Accounts\BillController::class, 'approve'])->name('bill-corrections.approve');
        Route::post('bill-corrections/{correction}/reject', [\App\Http\Controllers\Accounts\BillController::class, 'reject'])->name('bill-corrections.reject');
        Route::get('invoices/export', [\App\Http\Controllers\Accounts\InvoiceController::class, 'export'])->name('invoices.export');
        // Posted from the new/edit form (PUT when editing) — nothing is saved.
        Route::match(['post', 'put'], 'invoices/preview', [\App\Http\Controllers\Accounts\InvoiceController::class, 'preview'])->name('invoices.preview');
        Route::get('invoices/{invoice}/print', [\App\Http\Controllers\Accounts\InvoiceController::class, 'print'])->name('invoices.print');
        Route::resource('invoices', \App\Http\Controllers\Accounts\InvoiceController::class);
        Route::post('payments', [\App\Http\Controllers\Accounts\PaymentController::class, 'store'])->name('payments.store');
        Route::delete('payments/{payment}', [\App\Http\Controllers\Accounts\PaymentController::class, 'destroy'])->name('payments.destroy');
        Route::get('reports', [\App\Http\Controllers\Accounts\ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [\App\Http\Controllers\Accounts\ReportController::class, 'export'])->name('reports.export');
        Route::get('settings', [\App\Http\Controllers\Accounts\SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [\App\Http\Controllers\Accounts\SettingController::class, 'update'])->name('settings.update');
        // Posted from the settings form (PUT) — shows a sample invoice, saves nothing.
        Route::match(['post', 'put'], 'settings/preview', [\App\Http\Controllers\Accounts\SettingController::class, 'preview'])->name('settings.preview');
        Route::resource('settings/taxes', \App\Http\Controllers\Accounts\TaxRateController::class)
            ->only(['index', 'store', 'update', 'destroy'])->parameters(['taxes' => 'tax'])->names('taxes');
        Route::resource('settings/money-accounts', \App\Http\Controllers\Accounts\MoneyAccountController::class)
            ->only(['index', 'store', 'update', 'destroy'])->parameters(['money-accounts' => 'account'])->names('money-accounts');

        // The registers an office can switch on beside its cash book.
        Route::post('minutes/{minute}/evidence', [\App\Http\Controllers\Accounts\MinuteController::class, 'evidence'])->name('minutes.evidence');
        Route::post('minutes/{minute}/approve', [\App\Http\Controllers\Accounts\MinuteController::class, 'approve'])->name('minutes.approve');
        Route::get('minutes/{minute}/print', [\App\Http\Controllers\Accounts\MinuteController::class, 'print'])->name('minutes.print');
        Route::resource('minutes', \App\Http\Controllers\Accounts\MinuteController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('dues', [\App\Http\Controllers\Accounts\DueController::class, 'index'])->name('dues.index');
        Route::post('dues', [\App\Http\Controllers\Accounts\DueController::class, 'store'])->name('dues.store');
        Route::post('dues/{party}/receive', [\App\Http\Controllers\Accounts\DueController::class, 'receive'])->name('dues.receive');
        Route::put('dues/bill/{invoice}', [\App\Http\Controllers\Accounts\DueController::class, 'update'])->name('dues.update');
        Route::delete('dues/bill/{invoice}', [\App\Http\Controllers\Accounts\DueController::class, 'destroy'])->name('dues.destroy');
        Route::get('labour', [\App\Http\Controllers\Accounts\LabourController::class, 'index'])->name('labour.index');
        Route::post('labour/attendance', [\App\Http\Controllers\Accounts\LabourController::class, 'mark'])->name('labour.mark');
        Route::get('labour/workers', [\App\Http\Controllers\Accounts\LabourController::class, 'workers'])->name('labour.workers');
        Route::post('labour/workers', [\App\Http\Controllers\Accounts\LabourController::class, 'storeWorker'])->name('labour.workers.store');
        Route::put('labour/workers/{worker}', [\App\Http\Controllers\Accounts\LabourController::class, 'updateWorker'])->name('labour.workers.update');
        Route::delete('labour/workers/{worker}', [\App\Http\Controllers\Accounts\LabourController::class, 'destroyWorker'])->name('labour.workers.destroy');
        Route::post('labour/workers/{worker}/pay', [\App\Http\Controllers\Accounts\LabourController::class, 'pay'])->name('labour.pay');
        // A staff record's history and payslips; its actions (attendance, payroll, reversal) and the live payroll panel.
        Route::get('labour/workers/{worker}', [\App\Http\Controllers\Accounts\LabourController::class, 'show'])->name('labour.workers.show');
        Route::post('labour/workers/{worker}/act', [\App\Http\Controllers\Accounts\LabourController::class, 'act'])->name('labour.act');
        Route::post('labour/workers/{worker}/preview', [\App\Http\Controllers\Accounts\LabourController::class, 'preview'])->name('labour.preview');
        Route::get('labour/payroll', [\App\Http\Controllers\Accounts\LabourController::class, 'payroll'])->name('labour.payroll');
        Route::get('labour/voucher', [\App\Http\Controllers\Accounts\LabourController::class, 'voucher'])->name('labour.voucher');
        Route::get('labour/leave', [\App\Http\Controllers\Accounts\LabourController::class, 'leaves'])->name('labour.leaves');
        Route::post('labour/leave', [\App\Http\Controllers\Accounts\LabourController::class, 'storeLeave'])->name('labour.leaves.store');
        Route::delete('labour/leave/{leave}', [\App\Http\Controllers\Accounts\LabourController::class, 'destroyLeave'])->name('labour.leaves.destroy');
        Route::post('advances/{advance}/settle', [\App\Http\Controllers\Accounts\AdvanceController::class, 'settle'])->name('advances.settle');
        Route::post('advances/{advance}/evidence', [\App\Http\Controllers\Accounts\AdvanceController::class, 'evidence'])->name('advances.evidence');
        Route::post('advances/{advance}/post', [\App\Http\Controllers\Accounts\AdvanceController::class, 'post'])->name('advances.post');
        Route::resource('advances', \App\Http\Controllers\Accounts\AdvanceController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('registers/{entry}/clear', [\App\Http\Controllers\Accounts\RegisterController::class, 'clear'])->name('registers.clear');
        Route::post('registers/{entry}/events', [\App\Http\Controllers\Accounts\RegisterController::class, 'event'])->name('registers.events');
        Route::post('registers/{entry}/assess', [\App\Http\Controllers\Accounts\RegisterController::class, 'assess'])->name('registers.assess');
        Route::resource('registers', \App\Http\Controllers\Accounts\RegisterController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['registers' => 'entry']);
        Route::post('stock/adjust', [\App\Http\Controllers\Accounts\StockController::class, 'requestAdjustment'])->name('stock.adjust');
        Route::post('stock/adjustments/{adjustment}/approve', [\App\Http\Controllers\Accounts\StockController::class, 'approve'])->name('stock.adjustments.approve');
        Route::post('stock/adjustments/{adjustment}/reject', [\App\Http\Controllers\Accounts\StockController::class, 'reject'])->name('stock.adjustments.reject');
        Route::post('stock/{product}/move', [\App\Http\Controllers\Accounts\StockController::class, 'move'])->name('stock.move');
        Route::resource('stock', \App\Http\Controllers\Accounts\StockController::class)->only(['index', 'store', 'update'])->parameters(['stock' => 'product']);
        // A shop's books.
        Route::get('pos', [\App\Http\Controllers\Accounts\PosController::class, 'index'])->name('pos.index');
        Route::post('pos', [\App\Http\Controllers\Accounts\PosController::class, 'store'])->name('pos.store');
        Route::get('pos/sales', [\App\Http\Controllers\Accounts\PosController::class, 'sales'])->name('pos.sales');
        Route::post('pos/holds', [\App\Http\Controllers\Accounts\PosController::class, 'hold'])->name('pos.holds.store');
        Route::delete('pos/holds/{hold}', [\App\Http\Controllers\Accounts\PosController::class, 'release'])->name('pos.holds.destroy');
        Route::get('products/categories', [\App\Http\Controllers\Accounts\ProductController::class, 'categories'])->name('products.categories');
        Route::post('products/categories', [\App\Http\Controllers\Accounts\ProductController::class, 'storeCategory'])->name('products.categories.store');
        Route::put('products/categories', [\App\Http\Controllers\Accounts\ProductController::class, 'renameCategory'])->name('products.categories.update');
        Route::delete('products/categories', [\App\Http\Controllers\Accounts\ProductController::class, 'destroyCategory'])->name('products.categories.destroy');
        Route::resource('units', \App\Http\Controllers\Accounts\UnitController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('products', \App\Http\Controllers\Accounts\ProductController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('returns/{type}/{number}/refund', [\App\Http\Controllers\Accounts\ReturnController::class, 'refund'])->whereIn('type', ['sales', 'purchase'])->name('returns.refund');
        Route::post('return-requests', [\App\Http\Controllers\Accounts\ReturnController::class, 'storeRequest'])->name('returns.requests.store');
        Route::post('return-requests/{returnRequest}/decide', [\App\Http\Controllers\Accounts\ReturnController::class, 'decideRequest'])->name('returns.requests.decide');
        Route::resource('returns', \App\Http\Controllers\Accounts\ReturnController::class)->only(['index', 'store', 'destroy'])->parameters(['returns' => 'productReturn']);
        Route::post('vouchers/{voucher}/reverse', [\App\Http\Controllers\Accounts\VoucherController::class, 'reverse'])->name('vouchers.reverse');
        Route::resource('vouchers', \App\Http\Controllers\Accounts\VoucherController::class)->only(['index', 'store', 'show', 'destroy']);
        Route::get('ledger/trial-balance', [\App\Http\Controllers\Accounts\LedgerController::class, 'trial'])->name('ledger.trial');
        Route::resource('ledger', \App\Http\Controllers\Accounts\LedgerController::class)->only(['index', 'store', 'show', 'update', 'destroy'])->parameters(['ledger' => 'account']);
        Route::get('cash', [\App\Http\Controllers\Accounts\CashController::class, 'index'])->name('cash.index');
        Route::post('cash/transfer', [\App\Http\Controllers\Accounts\CashController::class, 'transfer'])->name('cash.transfer');
        Route::post('cash/transfers/{voucher}/reverse', [\App\Http\Controllers\Accounts\CashController::class, 'reverse'])->name('cash.reverse');
        Route::delete('cash/transfers/{voucher}', [\App\Http\Controllers\Accounts\CashController::class, 'destroyDraft'])->name('cash.drafts.destroy');
        Route::get('cash/count-figures', [\App\Http\Controllers\Accounts\CashController::class, 'countFigures'])->name('cash.count-figures');
        Route::post('cash/count', [\App\Http\Controllers\Accounts\CashController::class, 'count'])->name('cash.count');
        Route::post('cash/reconcile', [\App\Http\Controllers\Accounts\CashController::class, 'reconcile'])->name('cash.reconcile');
        Route::get('receivables', [\App\Http\Controllers\Accounts\ReceivableController::class, 'index'])->name('receivables.index');
        Route::post('receivables', [\App\Http\Controllers\Accounts\ReceivableController::class, 'store'])->name('receivables.store');
        Route::post('receivables/payments/{payment}/reverse', [\App\Http\Controllers\Accounts\ReceivableController::class, 'reverse'])->name('receivables.reverse');
        Route::delete('receivables/drafts/{draft}', [\App\Http\Controllers\Accounts\ReceivableController::class, 'destroyDraft'])->name('receivables.drafts.destroy');
        Route::get('reports/center', [\App\Http\Controllers\Accounts\ReportController::class, 'hub'])->name('reports.hub');
        Route::get('reports/view/{key}', [\App\Http\Controllers\Accounts\ReportController::class, 'table'])->name('reports.table');
        Route::get('reports/profit-loss', [\App\Http\Controllers\Accounts\ReportController::class, 'profitLoss'])->name('reports.profit-loss');
        Route::get('reports/balance-sheet', [\App\Http\Controllers\Accounts\ReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
        Route::get('reports/cash-flow', [\App\Http\Controllers\Accounts\ReportController::class, 'cashFlow'])->name('reports.cash-flow');
        Route::get('reports/trial-balance', [\App\Http\Controllers\Accounts\ReportController::class, 'trialBalance'])->name('reports.trial-balance');
        Route::get('reports/income-expenditure', [\App\Http\Controllers\Accounts\ReportController::class, 'incomeExpenditure'])->name('reports.income-expenditure');
        Route::post('reports/classify', [\App\Http\Controllers\Accounts\ReportController::class, 'classify'])->name('reports.classify');
        Route::get('reports/stock', [\App\Http\Controllers\Accounts\ReportController::class, 'stock'])->name('reports.stock');
        Route::get('reports/expiry', [\App\Http\Controllers\Accounts\ReportController::class, 'expiry'])->name('reports.expiry');
        Route::get('audit', [\App\Http\Controllers\Accounts\AuditController::class, 'index'])->name('audit.index');
        Route::get('funds', [\App\Http\Controllers\Accounts\FundController::class, 'index'])->name('funds.index');
        Route::put('funds', [\App\Http\Controllers\Accounts\FundController::class, 'update'])->name('funds.update');
    });

    Route::group(['prefix' => 'manage-access'], function () {
        Route::get('/', [App\Http\Controllers\ManageAccessController::class, 'index'])->name('access.index');
        Route::get('/create', [App\Http\Controllers\ManageAccessController::class, 'create'])->name('access.create');
        Route::post('/store', [App\Http\Controllers\ManageAccessController::class, 'store'])->name('access.store');
        Route::get('{id}/edit', [App\Http\Controllers\ManageAccessController::class, 'edit'])->name('access.edit');
        Route::post('{id}/update', [App\Http\Controllers\ManageAccessController::class, 'update'])->name('access.update');
        Route::delete('{id}/delete', [App\Http\Controllers\ManageAccessController::class, 'destroy'])->name('access.destroy');
    });

});

Route::get('storages', function () {
    Artisan::call('migrate');
    return 'Storage link created';
});

Route::post('/summernote/upload', [SummernoteController::class, 'upload'])->name('summernote.upload');

// CMS pages are public on every host — app stores and the admin panel's
// "View" buttons link to them — so they sit outside the frontend-host guard.
Route::get('/page/{slug}', [\App\Http\Controllers\MobileAppController::class, 'page'])->name('m.page');
Route::redirect('/terms', '/page/term-condition');
Route::redirect('/term-condition', '/page/term-condition');
Route::redirect('/privacy-policy', '/page/privacy-policy');
Route::redirect('/privacy', '/page/privacy-policy');

// Public mobile web app — the browser version of the Nagarpalika Flutter app.
// Registered last so it never shadows an admin route. "/palika" rather than
// "/palikas", which the admin palika resource already owns.
// In production these answer only on config('app.frontend_host'); see
// App\Http\Middleware\EnsureFrontendHost.
Route::name('m.')->middleware('frontend.host')->group(function () {
    Route::get('/', [\App\Http\Controllers\MobileAppController::class, 'home'])->name('home');
    Route::get('/notifications', [\App\Http\Controllers\MobileAppController::class, 'notifications'])->name('notifications');
    Route::get('/search', [\App\Http\Controllers\MobileAppController::class, 'search'])->name('search');
    Route::get('/palika', [\App\Http\Controllers\MobileAppController::class, 'palikas'])->name('palikas');
    Route::get('/hello', [\App\Http\Controllers\MobileAppController::class, 'hello'])->name('hello');
    Route::get('/settings', [\App\Http\Controllers\MobileAppController::class, 'settings'])->name('settings');
    Route::get('/palika/{id}', [\App\Http\Controllers\MobileAppController::class, 'palika'])->name('palika');
    Route::get('/blog/{id}', [\App\Http\Controllers\MobileAppController::class, 'blog'])->name('blog');
    Route::get('/notice/{id}', [\App\Http\Controllers\MobileAppController::class, 'notice'])->name('notice');

    // The menu belongs to the app, not to a palika. One route serves every
    // level — a category id says on its own how deep in the tree it sits.
    // "/menu" rather than "/categories": the admin categories resource already
    // owns that URI, and a same-method same-URI route registered later here
    // would replace it instead of sitting beside it.
    Route::get('/menu', [\App\Http\Controllers\MobileAppController::class, 'categories'])->name('categories');
    Route::get('/org/{id}', [\App\Http\Controllers\MobileAppController::class, 'organization'])->name('organization');
    Route::get('/category/{category}', [\App\Http\Controllers\MobileAppController::class, 'category'])->name('category');

    // Links shared while the app still spoke of wards, or scoped the menu to a
    // palika, keep working.
    Route::redirect('/my-ward', '/palika');
    Route::get('/ward/{id}', fn ($id) => redirect()->route('m.palika', $id));
    Route::get('/ward/{id}/categories', fn () => redirect()->route('m.categories'));
    Route::get('/ward/{id}/category/{category}', fn ($id, $category) => redirect()->route('m.category', $category));
    Route::get('/palika/{id}/categories', fn () => redirect()->route('m.categories'));
    Route::get('/palika/{id}/category/{category}', fn ($id, $category) => redirect()->route('m.category', $category));
    Route::get('/palika/{id}/category/{category}/{subcategory}', fn ($id, $category, $subcategory) => redirect()->route('m.category', $subcategory));
});
