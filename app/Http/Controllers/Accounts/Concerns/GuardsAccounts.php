<?php

namespace App\Http\Controllers\Accounts\Concerns;

use Illuminate\Support\Facades\Auth;

/**
 * The books answer to one permission group, "accounts:", plus
 * "accounts:settings" for the invoice settings screen.
 */
trait GuardsAccounts
{
    protected function allow($action)
    {
        if (! Auth::user()->can("accounts:{$action}")) {
            abort(403);
        }
    }

    /** A type off the URL, held to the values the screen knows. */
    protected function pick($value, array $allowed)
    {
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
