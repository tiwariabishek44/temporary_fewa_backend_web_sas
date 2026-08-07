<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Services\PublicSite\NoticeBoard;
use Illuminate\Contracts\View\View;

class PublicNoticeShowController extends Controller
{
    public function __construct(private readonly NoticeBoard $noticeBoard) {}

    public function __invoke(Notice $notice): View
    {
        abort_unless($notice->publish_status === 'published' && $notice->published_at && $notice->published_at->lte(now()), 404);

        $locale = app()->getLocale();
        $detail = $this->noticeBoard->detail($notice, $locale);

        return view('public.notices.show', [
            'notice' => $detail,
            'model' => $notice,
        ]);
    }
}
