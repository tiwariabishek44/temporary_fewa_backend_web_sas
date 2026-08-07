<?php

namespace App\Services\MemberTypes;

use App\Models\File;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Support\Cache\MemberTypeCache;
use App\Support\Media\MediaResolver;

/**
 * Read-side service for the public member-types API.
 *
 * All reads are tenant-scoped + cached through MemberTypeCache (version-counter
 * busting; the MemberType / MemberTypeEntry models flush on save/delete).
 */
class MemberTypePublicService
{
    /**
     * Public, ordered member-type list mapped to the API shape.
     *
     * @return array<int, array<string, mixed>>
     */
    public function publicTypes(string $locale): array
    {
        return MemberTypeCache::rememberPublic($locale, function () use ($locale): array {
            return MemberType::query()
                ->public()
                ->ordered()
                ->withCount(['entries as published_entries_count' => function ($query): void {
                    $query->published();
                }])
                ->get()
                ->map(fn (MemberType $type): array => [
                    'id' => $type->id,
                    'slug' => $type->slug,
                    'name' => $this->localizedName($type, $locale),
                    'mode' => $type->mode,
                    'icon' => $type->icon,
                    'color_token' => $type->color_token,
                    'order_index' => $type->order_index,
                    'registration_open' => (bool) $type->registration_open,
                    'member_count' => $type->mode === MemberType::MODE_CURATED
                        ? (int) ($type->published_entries_count ?? 0)
                        : null,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * Public, ordered CURATED member-type sections for the public members page.
     *
     * Each section bundles the type metadata, its public-visible field
     * descriptors (slug + localized label, in schema order — the view needs the
     * labels to render each entry's values), and its published entries. Types
     * with no published entries are skipped (the directory has nothing to show).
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
        return MemberTypeCache::rememberPublic('sections_'.$locale, function () use ($locale): array {
            return MemberType::query()
                ->public()
                ->curated()
                ->ordered()
                ->get()
                ->map(function (MemberType $type) use ($locale): ?array {
                    $entries = $this->entriesFor($type->slug, $locale);

                    if ($entries === []) {
                        return null;
                    }

                    return [
                        'id' => $type->id,
                        'slug' => $type->slug,
                        'name' => $this->localizedName($type, $locale),
                        'icon' => $type->icon,
                        'color_token' => $type->color_token,
                        'order_index' => $type->order_index,
                        'fields' => $this->publicFieldDescriptors($type, $locale),
                        'entries' => $entries,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        });
    }

    /**
     * Home aggregate: ordered curated, public member-type sections each with
     * their published entries nested — built for the mobile home screen so the
     * board → founding → others feed loads in a single call (no per-slug N+1).
     *
     * Each entry carries a derived `name` and `role` (resolved per-locale from
     * the conventional name_/role_title_ slugs) plus the full public `values`
     * map and the A3 avatar rule (`photo_url` null → client initials). Types
     * with no published entries are skipped.
     *
     * @return array<int, array{
     *     id:int,
     *     slug:string,
     *     name:string,
     *     name_en:?string,
     *     name_ne:?string,
     *     icon:?string,
     *     color_token:?string,
     *     order_index:int,
     *     entries:array<int, array<string, mixed>>
     * }>
     */
    public function homeSections(string $locale): array
    {
        return MemberTypeCache::rememberPublic('home_'.$locale, function () use ($locale): array {
            return MemberType::query()
                ->public()
                ->curated()
                ->ordered()
                ->get()
                ->map(function (MemberType $type) use ($locale): ?array {
                    $entries = $this->homeEntriesFor($type, $locale);

                    if ($entries === []) {
                        return null;
                    }

                    return [
                        'id' => $type->id,
                        'slug' => $type->slug,
                        'name' => $this->localizedName($type, $locale),
                        'name_en' => $type->name_en,
                        'name_ne' => $type->name_ne,
                        'icon' => $type->icon,
                        'color_token' => $type->color_token,
                        'order_index' => $type->order_index,
                        'entries' => $entries,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        });
    }

    /**
     * Published entries for a curated type shaped for the home feed: each adds a
     * derived `name` + `role` (per-locale from the conventional name_/role_title_
     * slugs) on top of the standard entry shape (id, values, photo_url,
     * order_index).
     *
     * @return array<int, array<string, mixed>>
     */
    private function homeEntriesFor(MemberType $type, string $locale): array
    {
        return collect($this->entriesFor($type->slug, $locale))
            ->map(function (array $entry) use ($locale): array {
                $values = $entry['values'] ?? [];

                return array_merge($entry, [
                    'name' => $this->localizedValue($values, 'name', $locale),
                    'role' => $this->localizedValue($values, 'role_title', $locale),
                ]);
            })
            ->all();
    }

    /**
     * Resolve a conventional bilingual field (e.g. `name` → name_en/name_ne)
     * from an entry's public `values` map, preferring the requested locale and
     * falling back to the EN value, then any non-empty sibling.
     *
     * @param  array<string, mixed>  $values
     */
    private function localizedValue(array $values, string $base, string $locale): ?string
    {
        $ne = $values[$base.'_ne'] ?? null;
        $en = $values[$base.'_en'] ?? null;

        $primary = $locale === 'ne' ? $ne : $en;
        $fallback = $locale === 'ne' ? $en : $ne;

        $resolved = $this->firstNonEmpty($primary, $fallback, $values[$base] ?? null);

        return $resolved !== null ? (string) $resolved : null;
    }

    private function firstNonEmpty(mixed ...$candidates): mixed
    {
        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Published entries for a CURATED, public member type — mapped to the API
     * shape with only `public_visible` schema fields exposed.
     *
     * Returns an empty array for a non-curated or non-public type (the
     * controller treats a 404 separately via findPublicCuratedType()).
     *
     * @return array<int, array<string, mixed>>
     */
    public function entriesFor(string $slug, string $locale): array
    {
        $type = $this->findPublicCuratedType($slug);

        if (! $type) {
            return [];
        }

        return MemberTypeCache::rememberEntries($slug, $locale, function () use ($type, $locale): array {
            $publicFieldSlugs = collect($type->field_schema ?? [])
                ->filter(fn (array $field): bool => (bool) ($field['public_visible'] ?? false))
                ->pluck('slug')
                ->all();

            return $type->entries()
                ->published()
                ->orderBy('order_index')
                ->orderBy('id')
                ->get()
                ->map(fn (MemberTypeEntry $entry): array => [
                    'id' => $entry->id,
                    'values' => $this->publicValues($entry, $publicFieldSlugs, $locale),
                    'photo_url' => $this->photoUrl($entry),
                    'order_index' => $entry->order_index,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * Resolve a public, active member type by slug regardless of mode.
     */
    public function findPublicType(string $slug): ?MemberType
    {
        return MemberType::query()->public()->where('slug', $slug)->first();
    }

    /**
     * Resolve a public, active CURATED member type by slug.
     */
    public function findPublicCuratedType(string $slug): ?MemberType
    {
        return MemberType::query()->public()->curated()->where('slug', $slug)->first();
    }

    /**
     * Resolve a public, active REGISTRATION member type (with a membership type) by slug.
     */
    public function findPublicRegistrationType(string $slug): ?MemberType
    {
        return MemberType::query()
            ->public()
            ->registration()
            ->whereNotNull('membership_type_id')
            ->where('slug', $slug)
            ->first();
    }

    private function localizedName(MemberType $type, string $locale): string
    {
        return $locale === 'ne' && $type->name_ne
            ? $type->name_ne
            : $type->name_en;
    }

    /**
     * Public-visible field descriptors (slug + localized label + type), in
     * schema order. The public members view renders entry values against these
     * labels.
     *
     * @return array<int, array{slug:string, label:string, type:string}>
     */
    private function publicFieldDescriptors(MemberType $type, string $locale): array
    {
        return collect($type->field_schema ?? [])
            ->filter(fn (array $field): bool => (bool) ($field['public_visible'] ?? false))
            ->map(fn (array $field): array => [
                'slug' => (string) ($field['slug'] ?? ''),
                'label' => $locale === 'ne' && ! empty($field['label_ne'])
                    ? (string) $field['label_ne']
                    : (string) ($field['label_en'] ?? ''),
                'type' => (string) ($field['type'] ?? 'text'),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $publicFieldSlugs
     * @return array<string, mixed>
     */
    private function publicValues(MemberTypeEntry $entry, array $publicFieldSlugs, string $locale): array
    {
        $values = [];

        foreach ($publicFieldSlugs as $slug) {
            $values[$slug] = $entry->valueFor($slug, $locale);
        }

        return $values;
    }

    private function photoUrl(MemberTypeEntry $entry): ?string
    {
        // Admin uploads land on the public disk and are stored as photo_path —
        // the common case. MediaResolver gracefully resolves a public-disk path
        // (or an already-absolute asset path) to a URL.
        if ($entry->photo_path) {
            return MediaResolver::url($entry->photo_path);
        }

        // Fallback: a File record referenced by photo_file_id (resolves on its
        // own disk). Returns null when the file row is gone.
        if ($entry->photo_file_id) {
            $file = File::find($entry->photo_file_id);

            return $file?->url();
        }

        return null;
    }
}
