<?php

namespace App\Http\Controllers\Api\V1\Members;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Members\MemberDirectoryService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class MemberController extends Controller
{
    public function __construct(private readonly MemberDirectoryService $directory) {}

    public function index(): JsonResponse
    {
        $locale = request()->string('lang', app()->getLocale())->value();
        $includeAllLocales = request()->boolean('include_all_locales', false);
        $pageSize = (int) request()->integer('page_size', 20);
        $cursor = request()->query('cursor');

        $filters = [
            'category_id' => request()->query('category_id'),
            'membership_type_id' => request()->query('membership_type_id'),
            'q' => request()->query('q'),
        ];

        $paginator = $this->directory->list($filters, $locale, $pageSize, $cursor);

        $items = collect($paginator->items())
            ->map(fn (Member $member) => $this->directory->transformMember(
                $member,
                $locale,
                $includeAllLocales
            ))
            ->values()
            ->all();

        return ApiResponse::paginated(
            [
                'items' => $items,
            ],
            $paginator,
            [
                'page_size' => $paginator->perPage(),
                'filters_applied' => array_filter($filters, static fn ($value) => filled($value)),
            ]
        );
    }

    public function show(string $identifier): JsonResponse
    {
        $locale = request()->string('lang', app()->getLocale())->value();
        $includeAllLocales = request()->boolean('include_all_locales', false);

        $member = $this->resolveMember($identifier);

        if (! $member) {
            return ApiResponse::error('NOT_FOUND', __('Member not found.'), [], 404);
        }

        return ApiResponse::success([
            'member' => $this->directory->transformMember($member, $locale, $includeAllLocales),
        ]);
    }

    private function baseQuery()
    {
        return Member::query()
            ->with([
                'user:id,name,is_active',
                'membershipType:id,name_en,name_ne,code_numeric,is_active',
                'membershipType.memberCategories:id,slug,name_en,name_ne,is_active',
                'latestMembershipRequest',
            ])
            ->where('is_active', true)
            // Per-member directory-visibility flag — keeps the single-member API
            // show endpoint consistent with the directory de-list (removal
            // actions flip is_public=false without touching membership/is_active).
            ->where('is_public', true)
            ->whereNull('suspended_at')
            ->whereHas('user', static function ($builder): void {
                $builder->where('is_active', true);
            })
            ->whereHas('membershipType', static function ($builder): void {
                $builder->where('is_active', true);
            });
    }

    private function resolveMember(string $identifier): ?Member
    {
        $query = $this->baseQuery();

        $member = (clone $query)->where('member_code', $identifier)->first();

        if (! $member && ctype_digit($identifier)) {
            $member = $this->baseQuery()
                ->where('id', (int) $identifier)
                ->first();
        }

        if (! $member) {
            return null;
        }

        return $member;
    }
}
