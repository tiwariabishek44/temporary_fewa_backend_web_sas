<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PublicSite\NoticeBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicNoticesController extends Controller
{
    public function __construct(private readonly NoticeBoard $noticeBoard) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = (int) $request->integer('page_size', 9);
        $pageSize = max(6, min($pageSize, 30));
        $cursor = $request->query('cursor');
        $onlyValid = $request->boolean('valid_only', true);

        $listing = $this->noticeBoard->listNotices(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            onlyValid: $onlyValid,
            includeAllLocales: false
        );

        return view('public.notices.index', [
            'notices' => $listing['items'],
            'nextCursor' => $listing['next_cursor'],
            'prevCursor' => $listing['prev_cursor'],
            'pageSize' => $listing['page_size'],
            'onlyValid' => $onlyValid,
        ]);
    }
}
