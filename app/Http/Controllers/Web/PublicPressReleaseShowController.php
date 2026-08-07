<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PressRelease;
use App\Services\PublicSite\PressRoom;
use Illuminate\Contracts\View\View;

class PublicPressReleaseShowController extends Controller
{
    public function __construct(private readonly PressRoom $pressRoom) {}

    public function __invoke(PressRelease $pressRelease): View
    {
        abort_unless($pressRelease->publish_status === 'published' && $pressRelease->published_at && $pressRelease->published_at->lte(now()), 404);

        $locale = app()->getLocale();
        $detail = $this->pressRoom->detail($pressRelease, $locale);

        return view('public.press-releases.show', [
            'pressRelease' => $detail,
            'model' => $pressRelease,
        ]);
    }
}
