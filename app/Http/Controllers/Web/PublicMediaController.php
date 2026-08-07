<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PublicSite\MediaGallery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicMediaController extends Controller
{
    public function __construct(private readonly MediaGallery $gallery) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = (int) $request->integer('page_size', 12);
        $pageSize = max(6, min($pageSize, 30));
        $cursor = $request->query('cursor');

        $listing = $this->gallery->listAlbums(
            locale: $locale,
            featuredFirst: $request->boolean('featured_first', true),
            pageSize: $pageSize,
            cursor: $cursor
        );

        return view('public.media.index', [
            'albums' => $listing['items'],
            'pagination' => [
                'next' => $listing['next_cursor'],
                'prev' => $listing['prev_cursor'],
                'page_size' => $listing['page_size'],
            ],
        ]);
    }
}
