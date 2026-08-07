<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Services\PublicSite\Newsroom;
use Illuminate\Contracts\View\View;

class PublicNewsShowController extends Controller
{
    public function __construct(private readonly Newsroom $newsroom) {}

    public function __invoke(News $news): View
    {
        abort_unless($news->publish_status === 'published' && $news->published_at && $news->published_at->lte(now()), 404);

        $locale = app()->getLocale();
        $detail = $this->newsroom->detail($news, $locale);

        return view('public.news.show', [
            'news' => $detail,
            'model' => $news,
        ]);
    }
}
