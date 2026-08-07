<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\PublicSite\EventBoard;
use Illuminate\Contracts\View\View;

class PublicEventShowController extends Controller
{
    public function __construct(private readonly EventBoard $eventBoard) {}

    public function __invoke(Event $event): View
    {
        abort_unless(
            $event->publish_status === 'published'
            && $event->published_at
            && $event->published_at->lte(now())
            && ! $event->is_members_only,
            404
        );

        $locale = app()->getLocale();
        $detail = $this->eventBoard->detail($event, $locale);

        return view('public.events.show', [
            'event' => $detail,
            'model' => $event,
        ]);
    }
}
