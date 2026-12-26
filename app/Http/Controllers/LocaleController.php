<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function switch(Request $request, string $locale)
    {
        $normalized = Locales::normalize($locale);
        if ($normalized !== null) {
            $request->session()->put(Locales::SESSION_KEY, $normalized);
        }

        return redirect()->back()->withInput($request->except('_token'));
    }

    /**
     * Clear the session language override so the domain/global default applies.
     */
    public function reset(Request $request)
    {
        $request->session()->forget(Locales::SESSION_KEY);

        return redirect()->back()->withInput($request->except('_token'));
    }
}
