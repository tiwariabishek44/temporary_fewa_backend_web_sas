<?php

namespace App\Support\Activities;

use App\Models\Activity;

class ActivityMedia
{
    /**
     * Returns ordered image descriptors: banner first, then photos.
     *
     * Uses $file->url() (not MediaResolver) because we work with loaded File
     * model instances — the same pattern as LegalDocumentResource and
     * NoticeForm. File::url() calls Storage::disk($this->disk)->url($this->path)
     * and returns the correct public-disk URL for the tenant's domain.
     *
     * @return array<int, array{file_id:int,url:string,caption:?string}>
     */
    public static function images(Activity $activity, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];

        if ($activity->banner) {
            $out[] = ['file_id' => $activity->banner->id, 'url' => $activity->banner->url(), 'caption' => null];
        }

        foreach ($activity->photos as $photo) {
            if (! $photo->file) {
                continue;
            }
            $out[] = [
                'file_id' => $photo->file->id,
                'url'     => $photo->file->url(),
                'caption' => $photo->localizedCaption($locale),
            ];
        }

        return $out;
    }

    /**
     * Returns ordered tag descriptors with resolved display names.
     * Relies on ActivityMember::displayName() which prefers member->user->name
     * over the free-text name field.
     *
     * @return array<int, array{member_id:?int,name:string}>
     */
    public static function tags(Activity $activity, ?string $locale = null): array
    {
        return $activity->members->map(fn ($m) => [
            'member_id' => $m->member_id,
            'name'      => $m->displayName(),
        ])->all();
    }
}
