<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MediaAlbum;
use App\Services\PublicSite\MediaGallery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicMediaShowController extends Controller
{
    public function __construct(private readonly MediaGallery $gallery) {}

    public function __invoke(Request $request, MediaAlbum $mediaAlbum, ?string $slug = null): View
    {
        abort_if($mediaAlbum->publish_status !== 'published', 404);

        $locale = app()->getLocale();

        $album = $this->gallery->albumDetail(
            album: $mediaAlbum,
            locale: $locale
        );

        return view('public.media.show', [
            'album' => $album,
        ]);
    }
}
