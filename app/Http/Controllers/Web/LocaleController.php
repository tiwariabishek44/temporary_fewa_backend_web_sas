<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LocaleController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $supported = Settings::supportedLocales();

        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', $supported)],
        ]);

        $locale = Str::of($validated['locale'])->lower()->value();

        $cookie = cookie('fewaoms_locale', $locale, 60 * 24 * 365);

        app()->setLocale($locale);

        if ($request->expectsJson()) {
            return response()
                ->json([
                    'data' => ['locale' => $locale],
                    'meta' => [],
                    'error' => null,
                ])
                ->withCookie($cookie);
        }

        return back()->withCookie($cookie);
    }
}
