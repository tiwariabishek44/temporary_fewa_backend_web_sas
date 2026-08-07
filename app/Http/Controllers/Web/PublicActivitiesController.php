<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Support\Activities\ActivityMedia;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicActivitiesController extends Controller
{
    public function index(Request $request): View
    {
        $query = Activity::query()
            ->published()
            ->with(['banner', 'photos.file', 'members.member.user', 'category'])
            // Spec §6: only activities in ACTIVE categories appear. Null-category
            // activities still show (no category to deactivate).
            ->where(fn ($q) => $q->whereNull('activity_category_id')
                ->orWhereHas('category', fn ($c) => $c->where('is_active', true)))
            ->ordered();

        $activeCategory = $request->query('category');
        if ($activeCategory) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $activeCategory));
        }

        $activities = $query->cursorPaginate(12)->withQueryString();

        $categories = ActivityCategory::query()->active()->ordered()->get();

        return view('public.activities.index', [
            'activities'     => $activities,
            'categories'     => $categories,
            'activeCategory' => $activeCategory,
        ]);
    }

    public function show(string $slug): View
    {
        $activity = Activity::query()
            ->published()
            ->with(['banner', 'photos.file', 'members.member.user', 'category'])
            // Spec §6: an activity in a deactivated category must 404; null-category
            // published activities remain accessible.
            ->where(fn ($q) => $q->whereNull('activity_category_id')
                ->orWhereHas('category', fn ($c) => $c->where('is_active', true)))
            ->where('slug', $slug)
            ->firstOrFail();

        $images = ActivityMedia::images($activity);
        $tags   = ActivityMedia::tags($activity);

        return view('public.activities.show', [
            'activity' => $activity,
            'images'   => $images,
            'tags'     => $tags,
        ]);
    }
}
