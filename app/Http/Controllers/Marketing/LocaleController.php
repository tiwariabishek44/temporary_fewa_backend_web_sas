<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function set(Request $request, string $centraldomain, string $locale): RedirectResponse
    {
        unset($request, $centraldomain); // central-domain group injects centraldomain positionally

        if (! in_array($locale, ['en', 'ne'], true)) {
            return redirect()->back();
        }

        cookie()->queue(cookie('marketing_locale', $locale, 60 * 24 * 365));

        return redirect()->back();
    }
}
