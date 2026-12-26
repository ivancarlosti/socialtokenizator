<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // An explicit switcher choice stored in the session wins.
        $locale = Locales::normalize((string) $request->session()->get(Locales::SESSION_KEY, ''));

        // Otherwise pick the default language for the request hostname,
        // falling back to the global default configured in admin settings.
        if ($locale === null) {
            $locale = Locales::defaultForRequest($request);
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
