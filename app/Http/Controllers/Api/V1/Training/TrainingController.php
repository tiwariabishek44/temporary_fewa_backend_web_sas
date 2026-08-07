<?php

namespace App\Http\Controllers\Api\V1\Training;

use App\Http\Controllers\Controller;
use App\Models\Training;
use App\Services\Training\TrainingAccessService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TrainingController extends Controller
{
    public function __construct(private TrainingAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $user = $request->user('sanctum');

        $tiers = $this->tiersVisibleTo($user);

        $query = Training::query()
            ->where('is_published', true)
            ->whereIn('access_tier', $tiers)
            ->orderBy('order_index')
            ->orderByDesc('published_at');

        if ($categoryId = $request->query('category_id')) {
            $query->where('training_category_id', (int) $categoryId);
        }

        $items = $query->get()
            ->map(fn (Training $t) => $this->serializeListing($t, $locale))
            ->all();

        return ApiResponse::success(
            ['items' => $items],
            ['count' => count($items)]
        );
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $locale = $request->query('lang', app()->getLocale());
        $training = Training::query()->where('slug', $slug)->firstOrFail();

        if (! $this->access->canView($request->user('sanctum'), $training)) {
            return ApiResponse::error('FORBIDDEN', __('messages.unauthorized'), status: 403);
        }

        $training->load('materials');

        return ApiResponse::success([
            'id' => $training->id,
            'slug' => $training->slug,
            'title_en' => $training->title_en,
            'title_ne' => $training->title_ne,
            'summary_en' => $training->summary_en,
            'summary_ne' => $training->summary_ne,
            'description_en' => $training->description_en,
            'description_ne' => $training->description_ne,
            'cover_image_url' => $this->coverUrl($training->cover_image_path),
            'access_tier' => $training->access_tier,
            'has_certificate' => $training->certificate_template_id !== null,
            'materials' => $training->materials->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'label_en' => $m->label_en,
                'label_ne' => $m->label_ne,
                'file_url' => $m->file_path
                    ? Storage::disk('public')->url($m->file_path)
                    : null,
                'url' => $m->url,
            ])->values()->all(),
        ]);
    }

    private function tiersVisibleTo($user): array
    {
        if ($user === null) {
            return [Training::TIER_PUBLIC];
        }

        return $user->member()->exists()
            ? [Training::TIER_PUBLIC, Training::TIER_REGISTERED, Training::TIER_MEMBER]
            : [Training::TIER_PUBLIC, Training::TIER_REGISTERED];
    }

    private function serializeListing(Training $t, string $locale): array
    {
        return [
            'id' => $t->id,
            'slug' => $t->slug,
            'title_en' => $t->title_en,
            'title_ne' => $t->title_ne,
            'summary_en' => $t->summary_en,
            'summary_ne' => $t->summary_ne,
            'access_tier' => $t->access_tier,
            'has_certificate' => $t->certificate_template_id !== null,
            'cover_image_url' => $this->coverUrl($t->cover_image_path),
        ];
    }

    private function coverUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
