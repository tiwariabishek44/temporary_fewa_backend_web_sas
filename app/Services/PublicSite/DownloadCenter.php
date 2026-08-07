<?php

namespace App\Services\PublicSite;

use App\Models\Download;
use App\Models\File;
use App\Support\Cache\TenantCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class DownloadCenter
{
    public function listDownloads(
        string $locale,
        int $pageSize = 20,
        ?string $cursor = null
    ): array {
        // Sub-Orgs SP1 Phase B (Task 23): key the version token by the active
        // suborg. Download::latest('updated_at') is itself suborg-scoped once a
        // suborg is active, so a fixed key would share one invalidation signal
        // across master + every suborg. Null (no active suborg) -> 'master',
        // matching the index/latest cache-key dimension in cacheKey().
        $version = TenantCache::remember('downloads:latest_version:'.(current_sub_org()?->id ?? 'master'), now()->addMinutes(1), function (): ?int {
            return optional(Download::query()->latest('updated_at')->value('updated_at'))?->timestamp;
        });

        $cacheKey = $this->cacheKey('downloads_index', [
            'locale' => $locale,
            'page_size' => $pageSize,
            'cursor' => $cursor,
            'version' => $version,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $pageSize,
            $cursor
        ): array {
            /** @var CursorPaginator $paginator */
            $paginator = Download::query()
                ->published()
                ->with('file')
                ->orderBy('sort_order')
                ->orderByDesc('published_at')
                ->orderBy('id')
                ->cursorPaginate(
                    perPage: $pageSize,
                    cursor: $cursor,
                    cursorName: 'cursor'
                );

            $items = $paginator->getCollection()
                ->map(fn (Download $download) => $this->mapDownload($download, $locale))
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

    public function listLatest(string $locale, int $limit = 4): array
    {
        // Sub-Orgs SP1 Phase B (Task 23): key the version token by the active
        // suborg. Download::latest('updated_at') is itself suborg-scoped once a
        // suborg is active, so a fixed key would share one invalidation signal
        // across master + every suborg. Null (no active suborg) -> 'master',
        // matching the index/latest cache-key dimension in cacheKey().
        $version = TenantCache::remember('downloads:latest_version:'.(current_sub_org()?->id ?? 'master'), now()->addMinutes(1), function (): ?int {
            return optional(Download::query()->latest('updated_at')->value('updated_at'))?->timestamp;
        });

        $cacheKey = $this->cacheKey('downloads_latest', [
            'locale' => $locale,
            'limit' => $limit,
            'version' => $version,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($locale, $limit): array {
            return Download::query()
                ->published()
                ->with('file')
                ->orderBy('sort_order')
                ->orderByDesc('published_at')
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->map(fn (Download $download) => $this->mapDownload($download, $locale))
                ->values()
                ->all();
        });
    }

    private function mapDownload(Download $download, string $locale): array
    {
        return [
            'id' => $download->id,
            'title' => $download->localizedTitle($locale),
            'description' => $download->localizedDescription($locale),
            'file_url' => $this->resolveFileUrl($download->file),
            'file_name' => $download->file?->original_name,
            'file_size' => $download->file?->size,
            'file_type' => $download->file?->mime_type,
            'download_count' => $download->download_count,
            'published_at' => optional($download->published_at)?->toIso8601String(),
        ];
    }

    private function resolveFileUrl(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        return \Storage::disk($file->disk)->url($file->path);
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function cacheKey(string $prefix, array $parts): string
    {
        // Sub-Orgs SP1 Phase B (Task 18): stamp the active suborg so a
        // suborg viewer never hits a cache entry that was populated for the
        // master (or a sibling suborg) context -- mirrors EventBoard's Task
        // 14 fix (itself mirroring Newsroom's Phase A Task 8 fix). Null (no
        // active suborg) produces an identical cache VALUE under a new key
        // (one-time cold cache on deploy); no key collision is possible.
        $parts['sub_org'] = current_sub_org()?->id;

        $payload = Arr::map($parts, fn ($value) => is_bool($value) ? ($value ? '1' : '0') : ($value ?? 'null'));

        return sprintf('downloads:%s:%s', $prefix, md5(json_encode($payload)));
    }
}
