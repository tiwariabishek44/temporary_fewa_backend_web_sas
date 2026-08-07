<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Content\StaticPageRepository;
use App\Support\Theme\PageSectionLayout;
use Illuminate\Contracts\View\View;

class PublicAboutController extends Controller
{
    public function __invoke(): View
    {
        $locale = app()->getLocale();
        $page = StaticPageRepository::about($locale);

        abort_unless($page, 404);

        return view('public.about', [
            'page' => $page,
            'sections' => PageSectionLayout::resolve('about'),
        ]);
    }
}
