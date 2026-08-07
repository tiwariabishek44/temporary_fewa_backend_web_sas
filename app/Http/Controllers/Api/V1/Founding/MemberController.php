<?php

namespace App\Http\Controllers\Api\V1\Founding;

use App\Http\Controllers\Controller;
use App\Models\FoundingMember;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class MemberController extends Controller
{
    public function index(): JsonResponse
    {
        $locale = request('lang', app()->getLocale());
        $pageSize = max(1, min(request()->integer('page_size', 24), 50));

        $members = FoundingMember::query()
            ->where('publish_status', 'published')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderByDesc('published_at')
            ->cursorPaginate($pageSize);

        $items = $members->map(function (FoundingMember $member) use ($locale): array {
            return [
                'id' => $member->id,
                'full_name' => $locale === 'ne' && $member->full_name_ne ? $member->full_name_ne : $member->full_name_en,
                'full_name_ne' => $member->full_name_ne,
                'photo_url' => $member->photo_path ? Storage::disk('public')->url($member->photo_path) : null,
                'bio' => $locale === 'ne' && $member->bio_ne ? $member->bio_ne : $member->bio_en,
                'order_index' => $member->order_index,
                'published_at' => optional($member->published_at)->toIso8601String(),
            ];
        });

        return ApiResponse::paginated(
            ['items' => $items],
            $members,
            ['page_size' => $members->perPage()]
        );
    }
}
