<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\EventCategory;
use App\Services\PublicSite\EventBoard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicEventsController extends Controller
{
    public function __construct(private readonly EventBoard $eventBoard) {}

    public function __invoke(Request $request): View
    {
        $locale = app()->getLocale();
        $pageSize = max(6, min($request->integer('page_size', 9), 30));
        $cursor = $request->query('cursor');
        $category = $request->query('category');
        $timeframe = $request->query('timeframe');

        $listing = $this->eventBoard->listEvents(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $category,
            timeframe: $timeframe,
        );

        $categories = EventCategory::query()->active()->ordered()->get();

        return view('public.events.index', [
            'events' => $listing['items'],
            'categories' => $categories,
            'nextCursor' => $listing['next_cursor'],
            'prevCursor' => $listing['prev_cursor'],
            'pageSize' => $listing['page_size'],
            'currentCategory' => $category,
            'currentTimeframe' => $timeframe,
        ]);
    }
}
