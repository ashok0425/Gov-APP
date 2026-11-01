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
        'income' => ['Sales', 'income', ['view', 'create', 'edit', 'delete']],
        'expense' => ['Expense & Purchase', 'expense', ['view', 'create', 'edit', 'delete']],
        'customers' => ['Customers', 'customers', ['view', 'create', 'edit', 'delete']],
        'payees' => ['Payees', 'payees', ['view', 'create', 'edit', 'delete']],
        'items' => ['Items & categories', 'categories', ['view', 'create', 'edit', 'delete']],
        'dues' => ['Member dues', 'member_dues', ['view', 'create', 'edit', 'delete']],
        'labour' => ['Staff, attendance & salary', 'labour', ['view', 'create', 'edit', 'delete']],
        'advances' => ['Advances & deposits', 'advances', ['view', 'create', 'edit', 'delete']],
        'registers' => ['Irregularities & assets', 'registers', ['view', 'create', 'edit', 'delete']],
        'stock' => ['Stock', 'stock', ['view', 'create', 'edit', 'delete']],
        'funds' => ['Fund split', 'funds', ['view', 'settings']],
        'minutes' => ['Minute book', 'minutes', ['view', 'create', 'edit', 'delete']],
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

    /**
     * Parts the books keep by themselves, with no screen to hand out: stock
     * follows purchases and sales of the items kept in it, and shows on the
     * items lists.
     */
    public const INTERNAL = ['stock'];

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
