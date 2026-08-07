<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PressReleaseCategory;
use App\Services\PublicSite\PressRoom;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicPressReleasesController extends Controller
{
    public function __construct(private readonly PressRoom $pressRoom) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = (int) $request->integer('page_size', 9);
        $pageSize = max(6, min($pageSize, 30));
        $cursor = $request->query('cursor');
        $category = $request->query('category');

        $listing = $this->pressRoom->listPressReleases(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $category,
            includeAllLocales: false
        );

        return view('public.press-releases.index', [
            'pressReleases' => $listing['items'],
            'categories' => PressReleaseCategory::query()->active()->ordered()->get(),
            'nextCursor' => $listing['next_cursor'],
            'prevCursor' => $listing['prev_cursor'],
            'pageSize' => $listing['page_size'],
            'currentCategory' => $category,
        ]);
    }
}
