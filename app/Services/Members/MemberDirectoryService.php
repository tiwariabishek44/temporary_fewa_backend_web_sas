<?php

namespace App\Services\Members;

use App\Models\Member;
use App\Models\MemberCategory;
use App\Models\MembershipType;
use App\Support\Cache\TenantCache;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MemberDirectoryService
{
    public function list(array $filters, string $locale, int $pageSize = 20, ?string $cursor = null): CursorPaginator
    {
        $query = Member::query()
            ->with([
                'user:id,name,is_active',
                'membershipType:id,name_en,name_ne,code_numeric,is_active',
                'membershipType.memberCategories:id,slug,name_en,name_ne,is_active',
                'latestMembershipRequest',
            ])
            ->where('is_active', true)
            // Per-member directory-visibility flag (removal actions flip this to
            // false to de-list without touching membership/is_active).
            ->where('is_public', true)
            ->whereNull('suspended_at')
            ->whereHas('user', static function ($builder): void {
                $builder->where('is_active', true);
            })
            ->whereHas('membershipType', static function ($builder): void {
                $builder->where('is_active', true);
            })
            ->orderByDesc('member_code')
            ->orderByDesc('id');

        if (! empty($filters['membership_type_id'])) {
            $query->where('membership_type_id', $filters['membership_type_id']);
        }

        if (! empty($filters['category_id'])) {
            $query->whereHas('categories', static function ($builder) use ($filters): void {
                $builder->where('member_categories.id', $filters['category_id'])
                    ->where('member_categories.is_active', true);
            });
        }

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $query->where(static function ($builder) use ($term): void {
                $builder
                    ->whereHas('user', static function ($sub) use ($term): void {
                        $sub->where('name', 'like', "%{$term}%");
                    })
                    ->orWhere('member_code', 'like', "%{$term}%")
                    ->orWhereHas('latestMembershipRequest', static function ($sub) use ($term): void {
                        $sub->where('name', 'like', "%{$term}%");
                    });
            });
        }

        return $query->cursorPaginate(
            min(max($pageSize, 5), 50),
            ['*'],
            'cursor',
            $cursor
        );
    }

    public function transformMember(Member $member, string $locale, bool $includeAllLocales = false): array
    {
        $member->loadMissing([
            'user:id,name,is_active',
            'membershipType:id,name_en,name_ne,code_numeric,is_active',
            'membershipType.memberCategories:id,slug,name_en,name_ne,is_active',
            'latestMembershipRequest',
        ]);

        $membershipType = $member->membershipType;
        $user = $member->user;
        $latestRequest = $member->latestMembershipRequest;

        $displayName = $user?->name ?? $latestRequest?->name;

        $typePayload = $membershipType
            ? $this->transformMembershipType($membershipType, $locale, $includeAllLocales)
            : null;

        $categoryPayload = $membershipType
            ? $this->resolveCategoriesForType($membershipType, $locale, $includeAllLocales)
            : collect();

        $memberPayload = [
            'id' => $member->id,
            'user_id' => $user?->id,
            'member_code' => $member->member_code,
            'name' => $displayName,
            'profile_photo_url' => $member->profilePhotoUrl(),
            'is_lifetime' => (bool) $member->is_lifetime,
            'membership_type' => $typePayload,
            'category_slugs' => $categoryPayload->pluck('slug')->all(),
        ];

        if ($includeAllLocales && $membershipType) {
            $memberPayload['membership_type_en'] = $membershipType->name_en;
            $memberPayload['membership_type_ne'] = $membershipType->name_ne;
            $memberPayload['categories'] = $categoryPayload->map(fn ($category) => [
                'slug' => $category['slug'],
                'name_en' => $category['name_en'],
                'name_ne' => $category['name_ne'],
            ])->all();
        }

        return $memberPayload;
    }

    public function categories(string $locale): Collection
    {
        $categories = MemberCategory::query()
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('id')
            ->with(['membershipTypes' => static function ($builder): void {
                $builder->where('is_active', true);
            }])
            ->get();

        if ($categories->isEmpty()) {
            return $this->fallbackCategoriesFromMembershipTypes($locale);
        }

        return $categories->map(fn (MemberCategory $category) => [
            'id' => $category->id,
            'slug' => $category->slug,
            'name' => $this->localized($category->name_en, $category->name_ne, $locale),
            'name_en' => $category->name_en,
            'name_ne' => $category->name_ne,
            'membership_type_ids' => $category->membershipTypes->pluck('id')->all(),
        ])->values();
    }

    public function directory(string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = sprintf('api_members_directory_v2_%s_%s', $locale, $includeAllLocales ? 'all' : 'default');

        return TenantCache::remember($cacheKey, now()->addMinutes(10), function () use ($locale, $includeAllLocales): array {
            $categories = $this->categories($locale);

            $members = Member::query()
                ->select(['id', 'user_id', 'membership_type_id', 'member_code', 'is_lifetime', 'is_active', 'is_public', 'suspended_at', 'profile_photo_path', 'profile_photo_file_id'])
                ->with([
                    'user:id,name,is_active',
                    'membershipType:id,name_en,name_ne,code_numeric,is_active',
                    'membershipType.memberCategories:id,slug,name_en,name_ne,is_active',
                    'latestMembershipRequest',
                ])
                ->where('is_active', true)
                // Per-member directory-visibility flag (see list() above).
                ->where('is_public', true)
                ->whereNull('suspended_at')
                ->whereHas('user', static function ($builder): void {
                    $builder->where('is_active', true);
                })
                ->whereHas('membershipType', static function ($builder): void {
                    $builder->where('is_active', true);
                })
                ->orderBy('member_code')
                ->get();

            $membersByType = $members->groupBy('membership_type_id');

            $allTypeIds = $categories->pluck('membership_type_ids')->flatten()->filter()->unique()->values();

            $membershipTypes = MembershipType::query()
                ->whereIn('id', $allTypeIds->all())
                ->where('is_active', true)
                ->orderBy('order_index')
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            $categoryEntries = $categories->map(function (array $category) use ($membershipTypes, $membersByType, $locale, $includeAllLocales): array {
                $typeEntries = collect($category['membership_type_ids'])
                    ->map(function ($typeId) use ($membershipTypes, $membersByType, $locale, $includeAllLocales) {
                        $type = $membershipTypes->get($typeId);

                        if (! $type) {
                            return null;
                        }

                        $members = $membersByType->get($type->id, new EloquentCollection);

                        $entry = [
                            'id' => $type->id,
                            'name' => $this->localized($type->name_en, $type->name_ne, $locale),
                            'code' => $type->code_numeric,
                            'members' => $members->map(fn (Member $member) => $this->transformMember(
                                $member,
                                $locale,
                                $includeAllLocales
                            ))->values()->all(),
                        ];

                        if ($includeAllLocales) {
                            $entry['name_en'] = $type->name_en;
                            $entry['name_ne'] = $type->name_ne;
                        }

                        return $entry;
                    })
                    ->filter(static fn (?array $entry): bool => $entry !== null && ! empty($entry['members']))
                    ->values();

                return [
                    'id' => $category['id'],
                    'slug' => $category['slug'],
                    'name' => $category['name'],
                    'membership_types' => $typeEntries,
                ];
            })->filter(static fn (array $entry): bool => $entry['membership_types']->isNotEmpty())->values();

            return [
                'categories' => $categoryEntries->map(static fn (array $category): array => [
                    'id' => $category['id'],
                    'slug' => $category['slug'],
                    'name' => $category['name'],
                    'membership_types' => $category['membership_types']->all(),
                ])->all(),
                'total_members' => $members->count(),
            ];
        });
    }

    private function localized(?string $english, ?string $nepali, string $locale): ?string
    {
        if ($locale === 'ne' && filled($nepali)) {
            return $nepali;
        }

        return $english;
    }

    private function transformMembershipType(MembershipType $type, string $locale, bool $includeAllLocales = false): array
    {
        $payload = [
            'id' => $type->id,
            'code' => $type->code_numeric,
            'name' => $this->localized($type->name_en, $type->name_ne, $locale),
        ];

        if ($includeAllLocales) {
            $payload['name_en'] = $type->name_en;
            $payload['name_ne'] = $type->name_ne;
        }

        return $payload;
    }

    private function resolveCategoriesForType(MembershipType $type, string $locale, bool $includeAllLocales): Collection
    {
        $categories = $type->memberCategories
            ? $type->memberCategories->where('is_active', true)
            : collect();

        if ($categories->isEmpty()) {
            $fallbackSlug = Str::slug((string) $type->code_numeric ?: (string) $type->id);

            return collect([[
                'slug' => $fallbackSlug,
                'name' => $this->localized($type->name_en, $type->name_ne, $locale),
                'name_en' => $type->name_en,
                'name_ne' => $type->name_ne,
            ]]);
        }

        return $categories->map(fn (MemberCategory $category) => [
            'slug' => $category->slug,
            'name' => $this->localized($category->name_en, $category->name_ne, $locale),
            'name_en' => $category->name_en,
            'name_ne' => $category->name_ne,
        ])->values();
    }

    private function fallbackCategoriesFromMembershipTypes(string $locale): Collection
    {
        $types = MembershipType::query()
            ->where('is_active', true)
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();

        return $types->map(function (MembershipType $type) use ($locale) {
            $slug = Str::slug((string) ($type->code_numeric ?: $type->id));

            return [
                'id' => null,
                'slug' => $slug,
                'name' => $this->localized($type->name_en, $type->name_ne, $locale),
                'name_en' => $type->name_en,
                'name_ne' => $type->name_ne,
                'membership_type_ids' => [$type->id],
            ];
        })->values();
    }
}
