<?php

namespace App\Services\PublicSite;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Support\Cache\TenantCache;
use App\Support\Media\MediaCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;

class MediaGallery
{
    public function listAlbums(string $locale, bool $featuredFirst, int $pageSize = 20, ?string $cursor = null, bool $includeAllLocales = false): array
    {
        $cacheKey = MediaCache::key('media_gallery_index', [
            'locale' => $locale,
            'featured' => $featuredFirst,
            'page' => $pageSize,
            'cursor' => $cursor,
            'include_all' => $includeAllLocales,
            // Sub-Orgs SP1 Phase B (Task 17): stamp the active suborg so a
            // suborg viewer never hits a cache entry populated for the
            // master (or a sibling suborg) context -- same cache-bleed bug
            // class Tasks 14/15 fixed in EventBoard/PressRoom. MediaCache::
            // key()'s own signature is left untouched (it's shared by other,
            // non-suborg-related media caching -- see its grep survey in
            // this task's plan) -- the dimension is added here, at this
            // call site, instead. Null (no active suborg) produces an
            // identical cache VALUE under a new key (one-time cold cache on
            // deploy); no key collision is possible.
            'sub_org' => current_sub_org()?->id,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($locale, $featuredFirst, $pageSize, $cursor, $includeAllLocales): array {
            $query = MediaAlbum::query()
                ->published()
                ->withCount(['activeItems'])
                ->with([
                    'coverFile',
                    'activeItems' => function ($q): void {
                        $q->select('id', 'media_album_id', 'file_id', 'order_index', 'is_active')
                            ->where('is_active', true)
                            ->orderBy('order_index')
                            ->orderBy('id')
                            ->take(1)
                            ->with('file');
                    },
                ]);

            if ($featuredFirst) {
                $query->orderByDesc('is_featured');
            }

            $query->orderBy('order_index')->orderByDesc('published_at')->orderBy('id');

            /** @var CursorPaginator $paginator */
            $paginator = $query->cursorPaginate(
                perPage: $pageSize,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $cursor
            );

            $items = $paginator->getCollection()
                ->map(fn (MediaAlbum $album): array => $this->mapAlbumSummary($album, $locale, $includeAllLocales))
                ->values()
                ->all();

            return [
                'items' => $items,
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'page_size' => $paginator->perPage(),
            ];
        });
    }

    public function albumDetail(MediaAlbum $album, string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = MediaCache::key('media_gallery_album', [
            'id' => $album->id,
            'locale' => $locale,
            'include_all' => $includeAllLocales,
            'updated' => optional($album->updated_at)->timestamp,
            // Sub-Orgs SP1 Phase B (Task 17): same rationale as listAlbums()
            // above -- defense in depth, added at this call site rather
            // than inside the shared MediaCache::key() helper.
            'sub_org' => current_sub_org()?->id,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($album, $locale, $includeAllLocales): array {
            $album->loadMissing([
                'coverFile',
                'activeItems.file',
            ]);

            $items = $album->activeItems
                ->map(fn (MediaItem $item): array => $this->mapItem($item, $locale, $includeAllLocales))
                ->values()
                ->all();

            $data = [
                'id' => $album->id,
                'title' => $album->localizedTitle($locale),
                'description' => $album->localizedDescription($locale),
                'cover_url' => $this->resolveFileUrl($album->coverFile ?: $this->firstActiveFile($album)),
                'thumbnail_url' => $this->resolveThumbnailUrl($album->coverFile ?: $this->firstActiveFile($album)),
                'is_featured' => (bool) $album->is_featured,
                'published_at' => optional($album->published_at)?->toIso8601String(),
                'items' => $items,
            ];

            if ($includeAllLocales) {
                $data['title_all_locales'] = [
                    'en' => $album->title_en,
                    'ne' => $album->title_ne,
                ];
                $data['description_all_locales'] = [
                    'en' => $album->description_en,
                    'ne' => $album->description_ne,
                ];
            }

            return $data;
        });
    }

    private function mapAlbumSummary(MediaAlbum $album, string $locale, bool $includeAllLocales): array
    {
        $coverFile = $album->coverFile ?: $this->firstActiveFile($album);

        $data = [
            'id' => $album->id,
            'title' => $album->localizedTitle($locale),
            'description' => $album->localizedDescription($locale),
            'title_ne' => $album->title_ne,
            'cover_url' => $this->resolveFileUrl($coverFile),
            'thumbnail_url' => $this->resolveThumbnailUrl($coverFile),
            'items_count' => $album->active_items_count ?? $album->activeItems->count(),
            'is_featured' => (bool) $album->is_featured,
            'published_at' => optional($album->published_at)?->toIso8601String(),
        ];

        if (! $includeAllLocales) {
            unset($data['title_ne']);
        } else {
            $data['title_all_locales'] = [
                'en' => $album->title_en,
                'ne' => $album->title_ne,
            ];
            $data['description_all_locales'] = [
                'en' => $album->description_en,
                'ne' => $album->description_ne,
            ];
        }

        return $data;
    }

    private function mapItem(MediaItem $item, string $locale, bool $includeAllLocales): array
    {
        $data = [
            'id' => $item->id,
            'title' => $item->localizedTitle($locale),
            'caption' => $item->localizedCaption($locale),
            'image_url' => $this->resolveFileUrl($item->file),
            'thumbnail_url' => $this->resolveThumbnailUrl($item->file),
            'order_index' => $item->order_index,
        ];

        if ($includeAllLocales) {
            $data['title_all_locales'] = [
                'en' => $item->title_en,
                'ne' => $item->title_ne,
            ];
            $data['caption_all_locales'] = [
                'en' => $item->caption_en,
                'ne' => $item->caption_ne,
            ];
        }

        return $data;
    }

    private function resolveFileUrl(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        return \Storage::disk($file->disk)->url($file->path);
    }

    private function resolveThumbnailUrl(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        $thumbnailPath = Arr::get($file->meta_json, 'thumbnails.square');

        if ($thumbnailPath) {
            return \Storage::disk($file->disk)->url($thumbnailPath);
        }

        return $this->resolveFileUrl($file);
    }

    private function firstActiveFile(MediaAlbum $album): ?File
    {
        /** @var MediaItem|null $item */
        $item = $album->activeItems->first();

        if (! $item) {
            return null;
        }

        return $item->file;
    }
}
