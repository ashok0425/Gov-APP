<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Speaks whichever admin language the session picked from the header menu. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->session()->get('locale');

        if ($locale && array_key_exists($locale, config('app.admin_locales', []))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
