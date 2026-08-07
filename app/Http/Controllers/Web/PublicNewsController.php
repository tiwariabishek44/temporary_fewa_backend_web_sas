<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\NewsCategory;
use App\Services\PublicSite\Newsroom;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicNewsController extends Controller
{
    public function __construct(private readonly Newsroom $newsroom) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = (int) $request->integer('page_size', 9);
        $pageSize = max(6, min($pageSize, 30));
        $cursor = $request->query('cursor');
        $category = $request->query('category');

        $listing = $this->newsroom->listNews(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $category,
            includeAllLocales: false
        );

        return view('public.news.index', [
            // The page subheading interpolates :name — resolve THIS tenant's
            // name (the shared ne string used to hardcode the founding client's).
            'orgName' => Settings::orgName($locale),
            'newsItems' => $listing['items'],
            'categories' => NewsCategory::query()->active()->ordered()->get(),
            'nextCursor' => $listing['next_cursor'],
            'prevCursor' => $listing['prev_cursor'],
            'pageSize' => $listing['page_size'],
            'currentCategory' => $category,
        ]);
    }
}
