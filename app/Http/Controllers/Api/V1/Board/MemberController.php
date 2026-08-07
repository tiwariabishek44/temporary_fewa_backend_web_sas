<?php

namespace App\Http\Controllers\Api\V1\Board;

use App\Http\Controllers\Controller;
use App\Models\BoardMember;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class MemberController extends Controller
{
    public function index(): JsonResponse
    {
        $locale = request('lang', app()->getLocale());

        // Public endpoint — clamp the caller-supplied page size to the house
        // range so a hostile/careless `?page_size=` can't request an unbounded page.
        $pageSize = max(5, min((int) request()->integer('page_size', 24), 50));

        $members = BoardMember::query()
            ->where('publish_status', 'published')
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderByDesc('published_at')
            ->cursorPaginate($pageSize);

        $items = $members->map(function (BoardMember $member) use ($locale): array {
            return [
                'id' => $member->id,
                'full_name' => $locale === 'ne' && $member->full_name_ne ? $member->full_name_ne : $member->full_name_en,
                'role_title' => $locale === 'ne' && $member->role_title_ne ? $member->role_title_ne : $member->role_title_en,
                'photo_url' => $member->photo_path ? Storage::disk('public')->url($member->photo_path) : null,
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

    public function show(BoardMember $member): JsonResponse
    {
        // Route-model binding does not enforce the publish/active gate, so
        // filter explicitly and 404 anything not publicly visible.
        if ($member->publish_status !== 'published' || ! $member->is_active) {
            abort(404);
        }

        $locale = request('lang', app()->getLocale());

        return ApiResponse::success([
            'id' => $member->id,
            'full_name' => $locale === 'ne' && $member->full_name_ne ? $member->full_name_ne : $member->full_name_en,
            'role_title' => $locale === 'ne' && $member->role_title_ne ? $member->role_title_ne : $member->role_title_en,
            'photo_url' => $member->photo_path ? Storage::disk('public')->url($member->photo_path) : null,
            'bio' => $locale === 'ne' && $member->bio_ne ? $member->bio_ne : $member->bio_en,
            'term' => $locale === 'ne' && $member->term_ne ? $member->term_ne : $member->term_en,
            'email' => $member->email,
            'phone' => $member->phone,
            'facebook_url' => $member->facebook_url,
            'linkedin_url' => $member->linkedin_url,
            'order_index' => $member->order_index,
            'published_at' => optional($member->published_at)->toIso8601String(),
        ]);
    }
}
