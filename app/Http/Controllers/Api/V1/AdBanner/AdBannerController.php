<?php

namespace App\Http\Controllers\Api\V1\AdBanner;

use App\Http\Controllers\Controller;
use App\Models\AdBanner;
use App\Models\AdBannerDismissal;
use App\Models\AdBannerEvent;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AdBannerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'page' => ['required', 'string', 'in:'.implode(',', AdBanner::PAGES)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('VALIDATION', 'Invalid query parameters.', $validator->errors()->toArray(), 422);
        }

        $page = (string) $request->query('page');
        $limit = (int) ($request->query('limit') ?? 5);

        $banners = AdBanner::query()
            ->with('image')
            ->activeAt()
            ->forTargetPage($page)
            ->where('show_on_mobile', true)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        return ApiResponse::success([
            'page' => $page,
            'items' => $banners->map(fn (AdBanner $banner) => $this->presentBanner($banner))->all(),
        ], [
            'count' => $banners->count(),
        ]);
    }

    public function overlay(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'device_id' => ['required', 'string', 'max:128'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('VALIDATION', 'device_id is required.', $validator->errors()->toArray(), 422);
        }

        $deviceId = $this->hashDeviceId((string) $request->query('device_id'));

        $dismissedIds = AdBannerDismissal::query()
            ->where('device_id', $deviceId)
            ->pluck('ad_banner_id')
            ->all();

        $banner = AdBanner::query()
            ->with('image')
            ->activeAt()
            ->forOverlay()
            ->where('show_on_mobile', true)
            ->whereNotIn('id', $dismissedIds ?: [0])
            ->orderByDesc('updated_at')
            ->first();

        if (! $banner) {
            return ApiResponse::success([
                'item' => null,
            ]);
        }

        return ApiResponse::success([
            'item' => $this->presentBanner($banner),
        ]);
    }

    public function impression(Request $request, int $id): JsonResponse
    {
        $banner = AdBanner::query()->findOrFail($id);

        $page = $this->extractPage($request);
        $deviceId = $this->extractDeviceId($request);

        DB::transaction(function () use ($banner, $page, $deviceId, $request): void {
            $banner->increment('impression_count');
            $banner->update(['last_impression_at' => now()]);

            AdBannerEvent::query()->create([
                'ad_banner_id' => $banner->id,
                'event_type' => AdBannerEvent::TYPE_IMPRESSION,
                'page' => $page,
                'device_id' => $deviceId,
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'created_at' => now(),
            ]);
        });

        return ApiResponse::success(['recorded' => true]);
    }

    public function click(Request $request, int $id): JsonResponse
    {
        $banner = AdBanner::query()->findOrFail($id);

        $page = $this->extractPage($request);
        $deviceId = $this->extractDeviceId($request);

        DB::transaction(function () use ($banner, $page, $deviceId, $request): void {
            $banner->increment('click_count');
            $banner->update(['last_clicked_at' => now()]);

            AdBannerEvent::query()->create([
                'ad_banner_id' => $banner->id,
                'event_type' => AdBannerEvent::TYPE_CLICK,
                'page' => $page,
                'device_id' => $deviceId,
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'created_at' => now(),
            ]);
        });

        return ApiResponse::success([
            'recorded' => true,
            'redirect_url' => $banner->redirect_url,
        ]);
    }

    public function dismiss(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'device_id' => ['required', 'string', 'max:128'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('VALIDATION', 'device_id is required.', $validator->errors()->toArray(), 422);
        }

        $banner = AdBanner::query()->findOrFail($id);
        $deviceId = $this->hashDeviceId((string) $request->input('device_id'));

        DB::transaction(function () use ($banner, $deviceId, $request): void {
            AdBannerDismissal::query()->updateOrCreate(
                ['ad_banner_id' => $banner->id, 'device_id' => $deviceId],
                ['dismissed_at' => now()]
            );

            $banner->increment('dismiss_count');
            $banner->update(['last_dismissed_at' => now()]);

            AdBannerEvent::query()->create([
                'ad_banner_id' => $banner->id,
                'event_type' => AdBannerEvent::TYPE_DISMISS,
                'page' => AdBanner::OVERLAY_SLUG,
                'device_id' => $deviceId,
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'created_at' => now(),
            ]);
        });

        return ApiResponse::success(['recorded' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBanner(AdBanner $banner): array
    {
        $imageUrl = null;

        if ($banner->image) {
            $imageUrl = Storage::disk($banner->image->disk)->url($banner->image->path);
        }

        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'image_url' => $imageUrl,
            'redirect_url' => $banner->redirect_url,
            'show_from' => optional($banner->show_from)?->toIso8601String(),
            'show_until' => optional($banner->show_until)?->toIso8601String(),
            'target_pages' => $banner->target_pages ?? [],
            'show_as_overlay' => $banner->show_as_overlay,
            'aspect_ratio' => '3:2',
        ];
    }

    private function extractPage(Request $request): ?string
    {
        $page = $request->input('page');

        if (! is_string($page) || $page === '') {
            return null;
        }

        if ($page === AdBanner::OVERLAY_SLUG) {
            return $page;
        }

        return in_array($page, AdBanner::PAGES, true) ? $page : null;
    }

    private function extractDeviceId(Request $request): ?string
    {
        $raw = $request->input('device_id');

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return $this->hashDeviceId($raw);
    }

    private function hashDeviceId(string $raw): string
    {
        $salt = (string) config('app.key');

        return hash('sha256', $raw.'|'.$salt);
    }
}
