<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Once an office's subscription has ended, its logins can do nothing but
 * sign out until the super admin renews it. An office with no subscription
 * on record yet is left alone, and the super admin is never stopped.
 */
class EnsureSubscription
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $office = $user && ! $user->isSuperAdmin() ? $user->homeOffice() : null;

        if ($office && $office->subscriptionState() === 'expired' && ! $request->routeIs('logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('Subscription expired on :date', ['date' => bs_date($office->expires_on)])], 402);
            }

            return response()->view('subscription-expired', ['office' => $office], 402);
        }

        return $next($request);
    }
}
