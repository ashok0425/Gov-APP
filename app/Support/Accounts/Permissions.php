<?php

namespace App\Support\Accounts;

/**
 * Every permission the books have, one group per part of them, each with
 * only the actions that part has. The office's modules decide which groups
 * an office's logins are offered; these decide what each login may do.
 */
class Permissions
{
    /** group => [label, office module it belongs to (null: always), actions]. */
    public const GROUPS = [
        'accounts' => ['Overview', null, ['view']],
        'income' => ['Sales', 'income', ['view', 'create', 'edit', 'delete', 'approve']],
        'expense' => ['Expense & Purchase', 'expense', ['view', 'create', 'edit', 'delete', 'approve']],
        'customers' => ['Customers', 'customers', ['view', 'create', 'edit', 'delete', 'approve']],
        'payees' => ['Suppliers', 'payees', ['view', 'create', 'edit', 'delete', 'approve']],
        'items' => ['Items & categories', 'categories', ['view', 'create', 'edit', 'delete']],
        'dues' => ['Member dues', 'member_dues', ['view', 'create', 'edit', 'delete']],
        'labour' => ['Staff, attendance & salary', 'labour', ['view', 'create', 'edit', 'delete', 'approve']],
        'advances' => ['Advances & deposits', 'advances', ['view', 'create', 'edit', 'delete', 'approve']],
        'registers' => ['Irregularities & assets', 'registers', ['view', 'create', 'edit', 'delete', 'approve']],
        'stock' => ['Products & inventory', 'inventory', ['view', 'create', 'edit', 'delete', 'approve']],
        'pos' => ['POS / sales bill', 'pos', ['view', 'create']],
        'returns' => ['Sales & purchase returns', 'returns', ['view', 'create', 'edit', 'delete', 'approve']],
        'cash' => ['Cash & bank', 'cash_bank', ['view', 'create', 'delete']],
        'receivables' => ['Receivables & payables', 'receivables', ['view']],
        'vouchers' => ['Vouchers', 'vouchers', ['view', 'create', 'edit', 'delete']],
        'ledger' => ['Ledger & chart of accounts', 'ledger', ['view', 'create', 'edit', 'delete']],
        'audit' => ['Audit trail', 'audit', ['view']],
        'funds' => ['Fund split', 'funds', ['view', 'settings']],
        'minutes' => ['Minute book', 'minutes', ['view', 'create', 'edit', 'delete', 'approve']],
        'letters' => ['Letters register', 'letters', ['view', 'create', 'edit', 'delete', 'approve']],
        'agreements' => ['Documents & agreements', 'agreements', ['view', 'create', 'edit', 'delete', 'approve']],
        'plans' => ['Work plan', 'plans', ['view', 'create', 'edit', 'delete', 'approve']],
        'writing' => ['Document writing / print', 'writing', ['view', 'create', 'edit', 'delete', 'approve']],
        'members' => ['Members & ID cards', 'members', ['view', 'create', 'edit', 'delete', 'settings', 'approve']],
        'budgets' => ['Annual budget', 'budgets', ['view', 'create', 'edit', 'delete', 'approve']],
        'assets' => ['Assets & supplies', 'assets', ['view', 'create', 'edit', 'delete', 'approve']],
        'reports' => ['Reports', 'reports', ['view']],
        'settings' => ['Invoice & business settings', null, ['edit']],
    ];

    /** Every permission name above. */
    public static function names()
    {
        return collect(self::GROUPS)
            ->flatMap(fn ($group, $key) => collect($group[2])->map(fn ($action) => "{$key}:{$action}"))
            ->values();
    }

    /** Parts the books keep by themselves, with no screen to hand out. */
    public const INTERNAL = [];

    /** The groups an office with these modules uses, as the permission grid offers them. */
    public static function groupsFor($office)
    {
        return collect(self::GROUPS)
            ->except(self::INTERNAL)
            ->filter(fn ($group) => $group[1] === null || ! $office || $office->hasModule($group[1]));
    }

    /** The view permissions, for "can see anything in the books at all". */
    public static function viewNames()
    {
        return self::names()->filter(fn ($name) => str_ends_with($name, ':view'))->values();
    }
}
