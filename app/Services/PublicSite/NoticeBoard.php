<?php

namespace App\Services\PublicSite;

use App\Models\File;
use App\Models\Notice;
use App\Support\Cache\TenantCache;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class NoticeBoard
{
    public function listNotices(
        string $locale,
        int $pageSize = 20,
        ?string $cursor = null,
        bool $onlyValid = true,
        bool $includeAllLocales = false
    ): array {
        $version = TenantCache::remember($this->cacheKey('latest_version', []), now()->addMinutes(1), function (): ?int {
            return optional(Notice::query()->latest('updated_at')->value('updated_at'))?->timestamp;
        });

        $cacheKey = $this->cacheKey('notices_index', [
            'locale' => $locale,
            'page_size' => $pageSize,
            'cursor' => $cursor,
            'valid' => $onlyValid,
            'include_all' => $includeAllLocales,
            'version' => $version,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $pageSize,
            $cursor,
            $onlyValid,
            $includeAllLocales
        ): array {
            $query = Notice::query()
                ->published()
                ->with('attachments.file')
                ->orderByDesc('published_at')
                ->orderBy('id');

            if ($onlyValid) {
                $query->currentlyValid();
            }

            /** @var CursorPaginator $paginator */
            $paginator = $query->cursorPaginate(
                perPage: $pageSize,
                cursor: $cursor,
                cursorName: 'cursor'
            );

            $items = $paginator->getCollection()
                ->map(fn (Notice $notice) => $this->mapNoticeSummary($notice, $locale, $includeAllLocales))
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

    public function listLatest(
        string $locale,
        int $limit = 4,
        bool $onlyValid = true,
        bool $includeAllLocales = false
    ): array {
        $version = TenantCache::remember($this->cacheKey('latest_version', []), now()->addMinutes(1), function (): ?int {
            return optional(Notice::query()->latest('updated_at')->value('updated_at'))?->timestamp;
        });

        $cacheKey = $this->cacheKey('notices_latest', [
            'locale' => $locale,
            'limit' => $limit,
            'valid' => $onlyValid,
            'include_all' => $includeAllLocales,
            'version' => $version,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use (
            $locale,
            $limit,
            $onlyValid,
            $includeAllLocales
        ): array {
            $query = Notice::query()
                ->published()
                ->with('attachments.file')
                ->orderByDesc('published_at')
                ->orderBy('id');

            if ($onlyValid) {
                $query->currentlyValid();
            }

            return $query
                ->limit($limit)
                ->get()
                ->map(fn (Notice $notice) => $this->mapNoticeSummary($notice, $locale, $includeAllLocales))
                ->values()
                ->all();
        });
    }

    public function detail(Notice $notice, string $locale, bool $includeAllLocales = false): array
    {
        $cacheKey = $this->cacheKey('notice_detail', [
            'id' => $notice->id,
            'locale' => $locale,
            'include_all' => $includeAllLocales,
            'updated_at' => optional($notice->updated_at)->timestamp,
        ]);

        return TenantCache::remember($cacheKey, now()->addMinutes(5), function () use ($notice, $locale, $includeAllLocales): array {
            $notice->loadMissing('attachments.file');

            $data = [
                'id' => $notice->id,
                'title' => $notice->localizedTitle($locale),
                'body' => $notice->localizedBody($locale),
                'valid_from' => optional($notice->valid_from)?->toIso8601String(),
                'valid_to' => optional($notice->valid_to)?->toIso8601String(),
                'published_at' => optional($notice->published_at)?->toIso8601String(),
                // Sub-Orgs SP1 Phase A (Task 9): lets the mobile client render a
                // master-broadcast badge on a suborg viewer's feed. Additive.
                'is_master' => $notice->sub_org_id === null,
                'channel_mask' => $notice->channel_mask,
                'channels' => $this->channelsArray($notice->channel_mask),
                'attachments' => $notice->attachments
                    ->map(fn ($attachment) => [
                        'id' => $attachment->id,
                        'url' => $this->resolveFileUrl($attachment->file),
                        'caption' => $attachment->localizedCaption($locale),
                        'file_name' => $attachment->file?->original_name,
                        'mime_type' => $attachment->file?->mime_type,
                        // SVG is excluded: it can carry inline script, so it must
                        // render as a download card, never as an inline <img>.
                        'is_image' => str_starts_with((string) ($attachment->file?->mime_type), 'image/')
                            && $attachment->file?->mime_type !== 'image/svg+xml',
                    ])->values()->all(),
            ];

            if ($includeAllLocales) {
                $data['title_all_locales'] = [
                    'en' => $notice->title_en,
                    'ne' => $notice->title_ne,
                ];
                $data['body_all_locales'] = [
                    'en' => $notice->body_en,
                    'ne' => $notice->body_ne,
                ];
            }

            return $data;
        });
    }

    public function dashboardItems(string $locale, int $limit = 3): array
    {
        $payload = $this->listNotices($locale, $limit, null, true, false);

        return array_slice($payload['items'], 0, $limit);
    }

    private function mapNoticeSummary(Notice $notice, string $locale, bool $includeAllLocales): array
    {
        $summary = [
            'id' => $notice->id,
            'title' => $notice->localizedTitle($locale),
            'summary' => $this->trimSummary($notice->localizedBody($locale)),
            'valid_from' => optional($notice->valid_from)?->toIso8601String(),
            'valid_to' => optional($notice->valid_to)?->toIso8601String(),
            'published_at' => optional($notice->published_at)?->toIso8601String(),
            // Sub-Orgs SP1 Phase A (Task 9): lets the mobile client render a
            // master-broadcast badge on a suborg viewer's feed. Additive.
            'is_master' => $notice->sub_org_id === null,
            'channel_mask' => $notice->channel_mask,
            'channels' => $this->channelsArray($notice->channel_mask),
            'channel_labels' => $this->channelLabels($notice->channel_mask, $locale),
        ];

        if ($includeAllLocales) {
            $summary['title_all_locales'] = [
                'en' => $notice->title_en,
                'ne' => $notice->title_ne,
            ];
            $summary['body_all_locales'] = [
                'en' => $notice->body_en,
                'ne' => $notice->body_ne,
            ];
        }

        return $summary;
    }

    private function resolveFileUrl(?File $file): ?string
    {
        if (! $file) {
            return null;
        }

        return \Storage::disk($file->disk)->url($file->path);
    }

    private function trimSummary(?string $body): ?string
    {
        if (! $body) {
            return null;
        }

        $sanitized = trim(strip_tags($body));

        return Str::limit($sanitized, 200);
    }

    private function channelLabels(int $mask, string $locale): string
    {
        $labels = [];

        if ($mask & 1) {
            $labels[] = trans('notices.channels.in_app', locale: $locale);
        }

        if ($mask & 2) {
            $labels[] = trans('notices.channels.push', locale: $locale);
        }

        if ($mask & 4) {
            $labels[] = trans('notices.channels.sms', locale: $locale);
        }

        if ($mask & 8) {
            $labels[] = trans('notices.channels.email', locale: $locale);
        }

        return implode(', ', array_filter($labels));
    }

    /**
     * @return list<string>
     */
    private function channelsArray(int $mask): array
    {
        $channels = ['in_app'];

        if ($mask & 2) {
            $channels[] = 'push';
        }

        if ($mask & 4) {
            $channels[] = 'sms';
        }

        if ($mask & 8) {
            $channels[] = 'email';
        }

        return $channels;
    }

    private function cacheKey(string $prefix, array $parts): string
    {
        // Sub-Orgs SP1 Phase A (Task 8): see Newsroom::cacheKey()'s docblock
        // -- same rationale applies here.
        $parts['sub_org'] = current_sub_org()?->id;

        $payload = Arr::map($parts, fn ($value) => is_bool($value) ? ($value ? '1' : '0') : ($value ?? 'null'));

        return sprintf('noticeboard:%s:%s', $prefix, md5(json_encode($payload)));
    }
}
