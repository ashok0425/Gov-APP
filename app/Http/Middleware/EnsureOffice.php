<?php

namespace App\Http\Middleware;

use App\Models\Office;
use Closure;
use Illuminate\Http\Request;

/**
 * The accounts work inside one office. A super admin who has not opened one
 * is sent to pick it; anyone else needs a login tied to an office that is
 * switched on.
 */
class EnsureOffice
{
    public function handle(Request $request, Closure $next)
    {
        $office = Office::current();
        $user = $request->user();

        if (! $office) {
            if ($user->isSuperAdmin()) {
                return redirect()->route('business-types.index')->with([
                    'alert-type' => 'info',
                    'message' => __('Open an office to work in its accounts.'),
                ]);
            }

            abort(403, __('Your login is not linked to an office.'));
        }

        if (! $office->status && ! $user->isSuperAdmin()) {
            abort(403, __('This office is switched off. Contact the service provider.'));
        }

        return $next($request);
    }
}
