<?php

namespace App\Http\Controllers\Api\V1\Events;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\EventRegistration;
use App\Services\PublicSite\EventBoard;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function __construct(private readonly EventBoard $eventBoard) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $category = $request->query('category');
        $timeframe = $request->query('timeframe');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->eventBoard->listEvents(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $category,
            timeframe: $timeframe,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            ['items' => $listing['items']],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function categories(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $categories = $this->eventBoard->listCategories($locale);

        return ApiResponse::success(
            ['items' => $categories],
            ['count' => count($categories)]
        );
    }

    public function byCategory(Request $request, EventCategory $eventCategory): JsonResponse
    {
        if (! $eventCategory->is_active) {
            return ApiResponse::error('NOT_FOUND', __('events.api.category_not_found'), status: 404);
        }

        $locale = $request->query('lang', app()->getLocale());
        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $cursor = $request->query('cursor');
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $listing = $this->eventBoard->listEvents(
            locale: $locale,
            pageSize: $pageSize,
            cursor: $cursor,
            categorySlug: $eventCategory->slug,
            includeAllLocales: $includeAllLocales
        );

        return ApiResponse::paginated(
            [
                'category' => [
                    'slug' => $eventCategory->slug,
                    'name' => $eventCategory->localizedName($locale),
                ],
                'items' => $listing['items'],
            ],
            $listing,
            ['page_size' => $listing['page_size']]
        );
    }

    public function upcoming(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $limit = (int) $request->integer('limit', 4);
        $limit = max(1, min($limit, 12));
        $includeAllLocales = $request->boolean('include_all_locales', false);
        $categorySlug = $request->query('category');

        $items = $this->eventBoard->listUpcoming(
            locale: $locale,
            limit: $limit,
            includeAllLocales: $includeAllLocales,
            categorySlug: $categorySlug
        );

        return ApiResponse::success(
            ['items' => $items],
            [
                'limit' => $limit,
                'category' => $categorySlug,
            ]
        );
    }

    public function show(Request $request, string $event): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $includeAllLocales = $request->boolean('include_all_locales', false);

        $record = Event::query()
            ->published()
            ->where(function ($query) use ($event): void {
                $query->where('slug', $event);

                if (is_numeric($event)) {
                    $query->orWhere('id', (int) $event);
                }
            })
            ->first();

        if (! $record) {
            return ApiResponse::error('NOT_FOUND', __('events.api.not_found'), status: 404);
        }

        $detail = $this->eventBoard->detail($record, $locale, $includeAllLocales);

        return ApiResponse::success($detail);
    }

    public function register(Request $request, int $event): JsonResponse
    {
        $eventModel = Event::query()->published()->findOrFail($event);
        $user = $request->user();

        if (! $eventModel->isRegistrationOpen()) {
            return ApiResponse::error('REGISTRATION_CLOSED', __('events.api.registration_closed'), status: 422);
        }

        if ($eventModel->is_members_only && ! $user->is_member) {
            return ApiResponse::error('MEMBERS_ONLY', __('events.api.members_only'), status: 403);
        }

        $existing = EventRegistration::query()
            ->where('event_id', $eventModel->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->status !== 'cancelled') {
            return ApiResponse::error('ALREADY_REGISTERED', __('events.api.already_registered'), status: 422);
        }

        if ($existing && $existing->status === 'cancelled') {
            $existing->forceFill([
                'status' => 'registered',
                'registered_at' => now(),
                'cancelled_at' => null,
                'notes' => $request->input('notes'),
            ])->save();
        } else {
            EventRegistration::query()->create([
                'event_id' => $eventModel->id,
                'user_id' => $user->id,
                'status' => 'registered',
                'registered_at' => now(),
                'notes' => $request->input('notes'),
            ]);
        }

        return ApiResponse::success(['message' => __('events.api.registered')]);
    }

    public function cancelRegistration(Request $request, int $event): JsonResponse
    {
        $eventModel = Event::query()->published()->findOrFail($event);
        $user = $request->user();

        $registration = EventRegistration::query()
            ->where('event_id', $eventModel->id)
            ->where('user_id', $user->id)
            ->where('status', '!=', 'cancelled')
            ->first();

        if (! $registration) {
            return ApiResponse::error('NOT_REGISTERED', __('events.api.not_registered'), status: 422);
        }

        $registration->forceFill([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ])->save();

        return ApiResponse::success(['message' => __('events.api.registration_cancelled')]);
    }

    public function myRegistrations(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $user = $request->user();

        $registrations = EventRegistration::query()
            ->where('user_id', $user->id)
            ->with(['event' => fn ($q) => $q->with('heroMedia')])
            ->orderByDesc('registered_at')
            ->get()
            ->map(function (EventRegistration $registration) use ($locale) {
                $event = $registration->event;

                return [
                    'id' => $registration->id,
                    'event_id' => $event->id,
                    'event_title' => $event->localizedTitle($locale),
                    'event_slug' => $event->slug,
                    'event_starts_at' => optional($event->starts_at)?->toIso8601String(),
                    'event_venue' => $event->localizedVenue($locale),
                    'status' => $registration->status,
                    'registered_at' => optional($registration->registered_at)?->toIso8601String(),
                    'cancelled_at' => optional($registration->cancelled_at)?->toIso8601String(),
                    'notes' => $registration->notes,
                ];
            })
            ->values()
            ->all();

        return ApiResponse::success(
            ['items' => $registrations],
            ['count' => count($registrations)]
        );
    }
}
