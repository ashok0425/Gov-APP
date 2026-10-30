<?php

namespace App\Http\Controllers\Accounts\Concerns;

use App\Models\Office;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The books answer to one permission group, "accounts:", plus
 * "accounts:settings" for the invoice settings screen — and to the modules
 * the current office has switched on.
 */
trait GuardsAccounts
{
    protected function allow($action)
    {
        if (! Auth::user()->can("accounts:{$action}")) {
            abort(403);
        }
    }

    /** Every module named must be on for the current office. */
    protected function needs(...$modules)
    {
        foreach ($modules as $module) {
            if (! Office::uses($module)) {
                abort(404);
            }
        }
    }

    /** The module a side of the books or a kind of party belongs to. */
    protected function moduleFor($type)
    {
        return [
            'income' => 'income', 'expense' => 'expense',
            'customer' => 'customers', 'supplier' => 'payees',
        ][$type];
    }

    /** An exists rule held to the current office's rows. */
    protected function ours($table)
    {
        return Rule::exists($table, 'id')->where('office_id', Office::currentId());
    }

    /** A type off the URL, held to the values the screen knows. */
    protected function pick($value, array $allowed)
    {
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
