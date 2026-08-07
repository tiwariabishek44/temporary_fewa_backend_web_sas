<?php

namespace App\Services\Activities;

use App\Models\Activity;
use App\Models\ActivityMember;
use App\Models\ActivityPhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActivityService
{
    /**
     * Validation rules for the admin form.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title_en' => ['required', 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'event_date' => ['nullable', 'date'],
            'activity_category_id' => ['nullable', 'integer', 'exists:activity_categories,id'],
            'banner_file_id' => ['nullable', 'integer', 'exists:files,id'],
            'is_published' => ['boolean'],
        ];
    }

    /**
     * Persist scalar fields, generate a unique slug when missing, then sync
     * photos and member tags. Does NOT handle file uploads — the Livewire trait
     * does that and passes file_ids in $input.
     *
     * Defense in depth against partial writes on a malformed edit:
     *  1. Member tags are pre-validated BEFORE any DB write — a bad tag throws
     *     before existing rows are touched or scalars overwritten.
     *  2. The save + sync steps run inside a single DB transaction, so any
     *     later failure rolls the whole operation back atomically.
     *
     * @throws \InvalidArgumentException when a member tag has neither member_id nor name
     */
    public function save(array $input, ?Activity $existing = null): Activity
    {
        // Pre-flight: reject malformed member tags before any DB mutation.
        $this->assertMembersValid($input['members'] ?? []);

        return DB::transaction(function () use ($input, $existing) {
            $activity = $existing ?? new Activity;

            // Layer B (dynamic i18n): write the canonical `title`/`description`
            // JSON maps. The `{base}_en`/`_ne`/`_ko` columns are STORED generated
            // (read-only). KO is only present in $input when the language is
            // active; otherwise preserve the existing KO value so toggling KO off
            // never wipes translated content. Callers that never pass KO keys
            // (e.g. ActivityServiceTest) keep the existing (usually null) KO.
            $titleKo = array_key_exists('title_ko', $input)
                ? $input['title_ko']
                : ($existing?->translations('title')['ko'] ?? null);
            $descriptionKo = array_key_exists('description_ko', $input)
                ? $input['description_ko']
                : ($existing?->translations('description')['ko'] ?? null);

            $fillData = [
                'activity_category_id' => $input['activity_category_id'] ?? null,
                'title' => [
                    'en' => $input['title_en'],
                    'ne' => $input['title_ne'] ?? null,
                    'ko' => $titleKo,
                ],
                'description' => [
                    'en' => $input['description_en'] ?? null,
                    'ne' => $input['description_ne'] ?? null,
                    'ko' => $descriptionKo,
                ],
                'event_date' => $input['event_date'] ?? null,
                'banner_file_id' => $input['banner_file_id'] ?? null,
                'is_published' => (bool) ($input['is_published'] ?? false),
            ];

            // Sub-Orgs SP1 Phase B (Task 16): only touch share_scope/share_targets
            // when the caller explicitly supplies them (ActivityForm only does so
            // when the suborgs module is enabled) -- keeps this service byte-
            // identical for every other caller (e.g. ActivityServiceTest calls
            // save() directly with no suborg keys at all, and SharesContent's own
            // Task 5 `creating` default still applies underneath either way).
            if (array_key_exists('share_scope', $input)) {
                $fillData['share_scope'] = $input['share_scope'];
            }
            if (array_key_exists('share_targets', $input)) {
                $fillData['share_targets'] = $input['share_targets'];
            }

            $activity->fill($fillData);

            if (! $activity->slug) {
                $activity->slug = $this->uniqueSlug($input['title_en']);
            }

            $activity->save();

            $this->syncPhotos($activity, $input['photos'] ?? []);
            $this->syncMembers($activity, $input['members'] ?? []);

            return $activity->load(['photos', 'members']);
        });
    }

    /**
     * Pre-flight guard: every member tag must carry a member_id (linked member)
     * or a non-empty trimmed name (free-text guest). Runs before any DB write so
     * a malformed edit never deletes existing rows or overwrites scalars.
     *
     * @throws \InvalidArgumentException
     */
    private function assertMembersValid(array $members): void
    {
        foreach ($members as $m) {
            $memberId = $m['member_id'] ?? null;
            $name = isset($m['name']) ? trim((string) $m['name']) : null;

            if (! $memberId && ($name === null || $name === '')) {
                throw new \InvalidArgumentException('Each tag needs a member_id or a name.');
            }
        }
    }

    /**
     * Generate a URL-safe slug from the English title, appending a numeric
     * suffix (-2, -3, …) to guarantee uniqueness within the activities table.
     */
    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'activity';
        $slug = $base;
        $i = 2;

        while (Activity::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Delete all existing photos for the activity and recreate from $photos.
     * Rows missing a file_id are silently skipped.
     */
    private function syncPhotos(Activity $activity, array $photos): void
    {
        $activity->photos()->delete();

        foreach ($photos as $p) {
            if (empty($p['file_id'])) {
                continue;
            }

            ActivityPhoto::create([
                'activity_id' => $activity->id,
                'file_id' => $p['file_id'],
                'caption_en' => $p['caption_en'] ?? null,
                'caption_ne' => $p['caption_ne'] ?? null,
                'sort_order' => $p['sort_order'] ?? 0,
            ]);
        }
    }

    /**
     * Delete all existing member tags and recreate from $members.
     * Every row must supply either a member_id (linked member) or a non-empty
     * name (free-text guest). The per-row guard below is redundant with the
     * assertMembersValid() pre-flight (kept as belt-and-braces defense in depth);
     * since we run inside save()'s transaction, a throw here also rolls back.
     *
     * @throws \InvalidArgumentException
     */
    private function syncMembers(Activity $activity, array $members): void
    {
        $activity->members()->delete();

        foreach ($members as $m) {
            $memberId = $m['member_id'] ?? null;
            $name = isset($m['name']) ? trim((string) $m['name']) : null;

            if (! $memberId && ($name === null || $name === '')) {
                throw new \InvalidArgumentException('Each tag needs a member_id or a name.');
            }

            ActivityMember::create([
                'activity_id' => $activity->id,
                'member_id' => $memberId ?: null,
                'name' => $memberId ? null : $name,
                'sort_order' => $m['sort_order'] ?? 0,
            ]);
        }
    }
}
