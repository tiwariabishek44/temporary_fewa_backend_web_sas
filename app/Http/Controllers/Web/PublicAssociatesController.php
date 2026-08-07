<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Content\HomePageRepository;
use Illuminate\Contracts\View\View;

class PublicAssociatesController extends Controller
{
    public function __invoke(): View
    {
        $locale = app()->getLocale();

        // All active types (any placement) each with their active associates,
        // ordered type-then-row. Passing null returns every active type so the
        // dedicated /associates page always shows the full directory regardless
        // of where each type is additionally placed sitewide.
        $groups = HomePageRepository::groupedAssociates($locale, null);

        // Keep the page reachable even before any associate exists (the legacy
        // controller 404'd when no published home page existed; that coupling is
        // gone). The view renders an empty state when there are no groups.
        return view('public.associates', [
            'groups' => $groups,
        ]);
    }
}
