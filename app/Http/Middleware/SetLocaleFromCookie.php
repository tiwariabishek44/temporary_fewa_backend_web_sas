<?php

namespace App\Http\Middleware;

use App\Support\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SetLocaleFromCookie
{
    public function handle(Request $request, Closure $next)
    {
        app()->setLocale(Settings::defaultLocaleWeb());

        $locale = $request->cookie('fewaoms_locale');

        if ($locale) {
            $locale = Str::of($locale)->lower()->value();
            $supported = Settings::supportedLocales();

            if (in_array($locale, $supported, true)) {
                app()->setLocale($locale);
            }
        }

        return $next($request);
    }
}
