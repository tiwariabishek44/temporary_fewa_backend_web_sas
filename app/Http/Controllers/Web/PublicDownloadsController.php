<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Download;
use App\Services\PublicSite\DownloadCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicDownloadsController extends Controller
{
    public function __construct(private readonly DownloadCenter $downloadCenter) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = (int) $request->integer('page_size', 12);
        $pageSize = max(6, min($pageSize, 30));
        $cursor = $request->query('cursor');

        $listing = $this->downloadCenter->listDownloads(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
        );

        return view('public.downloads.index', [
            'downloads' => $listing['items'],
            'nextCursor' => $listing['next_cursor'],
            'prevCursor' => $listing['prev_cursor'],
            'pageSize' => $listing['page_size'],
        ]);
    }
}
