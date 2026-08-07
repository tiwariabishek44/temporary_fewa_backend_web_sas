<?php

namespace App\Services\PublicSite;

use App\Models\Member;
use App\Models\MembershipType;
use App\Services\MemberTypes\MemberTypePublicService;
use App\Support\Cache\TenantCache;
use App\Support\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MembersDirectory
{
    private const PER_PAGE = 20;

    /**
     * @var list<string>
     */
    private const STYLE_TOKENS = [
        'brand-primary',
        'brand-secondary',
        'brand-accent',
        'brand-neutral',
    ];

    public function __construct(private readonly MemberTypePublicService $memberTypes) {}

    /**
     * Public, ordered CURATED member-type sections (board, founding, and any new
     * curated types), each with its published entries. Replaces the former
     * hardcoded board + founding highlights on the public members page.
     *
     * Delegates to MemberTypePublicService (which caches via MemberTypeCache).
     *
     * @return array<int, array{
     *     id:int,
     *     slug:string,
     *     name:string,
     *     icon:?string,
     *     color_token:?string,
     *     order_index:int,
     *     fields:array<int, array{slug:string, label:string, type:string}>,
     *     entries:array<int, array<string, mixed>>
     * }>
     */
    public function curatedSections(string $locale): array
    {
        return $this->memberTypes->curatedSections($locale);
    }

    /**
     * @return array<int, array{
     *     type_id:int,
     *     type_name:string,
     *     members:Collection<int, array{
     *         id:int,
     *         name:string,
     *         photo_url:string,
     *         has_custom_photo:bool
     *     }>,
     *     style_token:string
     * }>
     */
    public function membershipGlance(string $locale, int $limitPerType = 3): array
    {
        return $this->membershipGroups($locale, $limitPerType, false);
    }

    /**
     * Registered-member groups for the public members page directory.
     *
     * The former board + founding highlights are now provided dynamically via
     * curatedSections() (configurable member types); only the membership groups
     * remain here so the registered-members display is untouched.
     *
     * @return array{
     *     membership_groups:array<int, array{
     *         type_id:int,
     *         type_name:string,
     *         members:Collection<int, array{
     *             id:int,
     *             name:string,
     *             photo_url:string,
     *             has_custom_photo:bool
     *         }>,
     *         style_token:string
     *     }>
     * }
     */
    public function fullDirectory(string $locale): array
    {
        return [
            'membership_groups' => $this->membershipGroups($locale, null, true),
        ];
    }

    /**
     * @return array<int, array{
     *     type_id:int,
     *     type_name:string,
     *     members:Collection<int, array{
     *         id:int,
     *         name:string,
     *         photo_url:string,
     *         has_custom_photo:bool
     *     }>,
     *     style_token:string
     * }>
     */
    private function membershipGroups(string $locale, ?int $limitPerType, bool $includeEmpty): array
    {
        $cacheKey = sprintf(
            'public_members_directory_v4_%s_%s_%s',
            $locale,
            $limitPerType ?? 'all',
            $includeEmpty ? 'with_empty' : 'skip_empty'
        );

        return TenantCache::remember($cacheKey, now()->addMinutes(10), function () use ($locale, $limitPerType, $includeEmpty): array {
            $defaultPlaceholder = Settings::get('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

            return MembershipType::query()
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('code_numeric')
                        ->orWhereNotIn('code_numeric', ['33', '_DF_']);
                })
                ->ordered()
                ->with(['members' => function ($query) use ($limitPerType): void {
                    // Mirror Member::publiclyListed() — this eager-load builds its
                    // own query rather than going through the scope, so the
                    // is_public directory-visibility filter must be repeated here
                    // (removal actions flip is_public=false to de-list a member).
                    $query->where('is_active', true)
                        ->where('is_public', true)
                        ->with([
                            'user' => function ($q): void {
                                $q->select('id', 'name', 'is_active')
                                    ->where('is_active', true);
                            },
                            'latestMembershipRequest' => function ($q): void {
                                $q->select(
                                    'membership_requests.id',
                                    'membership_requests.user_id',
                                    'membership_requests.name',
                                    'membership_requests.submitted_at'
                                );
                            },
                            'profilePhotoFile',
                        ])
                        ->orderByDesc('created_at');

                    if (! is_null($limitPerType)) {
                        $query->take($limitPerType);
                    }
                }])
                ->get()
                ->map(function (MembershipType $type) use ($locale, $defaultPlaceholder, $limitPerType): array {
                    $label = $locale === 'ne' && $type->name_ne
                        ? $type->name_ne
                        : $type->name_en;

                    $members = $type->members
                        ->filter(fn (Member $member): bool => $member->user !== null || $member->latestMembershipRequest !== null)
                        ->sortBy(fn (Member $member): string => Str::lower($member->user?->name ?? $member->latestMembershipRequest?->name ?? ''))
                        ->map(function (Member $member) use ($defaultPlaceholder): array {
                            $latestRequest = $member->latestMembershipRequest;
                            $photoPath = $member->profile_photo_path;

                            return [
                                'id' => $member->id,
                                'name' => $member->user?->name ?? $latestRequest?->name,
                                'photo_url' => $member->profilePhotoUrl(),
                                'has_custom_photo' => (bool) ($member->profile_photo_file_id
                                    || ($photoPath && $photoPath !== $defaultPlaceholder)),
                            ];
                        })
                        ->values();

                    $styleToken = $this->styleTokenForType($type);
                    $totalMembers = $members->count();
                    $totalPages = $limitPerType === null
                        ? max(1, (int) ceil(($totalMembers ?: 1) / self::PER_PAGE))
                        : 1;

                    return [
                        'type_id' => $type->id,
                        'type_name' => $label,
                        'members' => $members,
                        'style_token' => $styleToken,
                        'per_page' => self::PER_PAGE,
                        'member_count' => $totalMembers,
                        'total_pages' => $totalPages,
                        'page_name' => 'page_'.$type->id,
                    ];
                })
                ->filter(function (array $group) use ($includeEmpty): bool {
                    if ($includeEmpty) {
                        return true;
                    }

                    return $group['members']->isNotEmpty();
                })
                ->values()
                ->all();
        });
    }

    private function styleTokenForType(MembershipType $type): string
    {
        $paletteCount = count(self::STYLE_TOKENS);

        if ($paletteCount === 0) {
            return 'brand-primary';
        }

        $indexSource = $type->order_index ?? $type->id;

        if (! is_int($indexSource)) {
            $indexSource = $type->id;
        }

        $normalizedIndex = $indexSource % $paletteCount;

        return self::STYLE_TOKENS[$normalizedIndex < 0 ? $normalizedIndex + $paletteCount : $normalizedIndex];
    }
}
