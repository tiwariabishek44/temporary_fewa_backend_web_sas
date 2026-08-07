<?php

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('home_page_banners')) {
            return;
        }

        $banners = DB::table('home_page_banners')->get();

        if ($banners->isEmpty()) {
            return;
        }

        $slot = BannerSlot::query()->firstOrCreate(
            ['code' => 'web_home_top'],
            [
                'name_en' => 'Home Top',
                'name_ne' => 'होम माथि',
                'max_items' => 3,
                'is_active' => true,
            ],
        );

        foreach ($banners as $legacy) {
            $fileId = null;

            if (! empty($legacy->image_path)) {
                $file = File::query()->firstOrCreate(
                    ['path' => $legacy->image_path],
                    [
                        'disk' => 'public',
                        'original_name' => basename($legacy->image_path),
                        'mime_type' => $this->guessMimeType($legacy->image_path),
                        'size' => 0,
                        'scope' => 'public',
                        'collection' => 'banner',
                    ],
                );

                $fileId = $file->id;
            }

            $banner = Banner::query()->create([
                'title_en' => $legacy->title_en,
                'title_ne' => $legacy->title_ne,
                'alt_text_en' => $legacy->image_alt_en,
                'alt_text_ne' => $legacy->image_alt_ne,
                'image_file_id' => $fileId,
                'click_url' => $legacy->click_url,
                'publish_status' => $legacy->is_active ? 'published' : 'draft',
                'published_at' => $legacy->is_active ? now() : null,
                'valid_from' => null,
                'valid_to' => null,
                'created_by' => $legacy->created_by,
                'updated_by' => $legacy->updated_by,
            ]);

            BannerSlotAssignment::query()->create([
                'banner_id' => $banner->id,
                'banner_slot_id' => $slot->id,
                'weight' => $legacy->weight ?? 100,
                'order_index' => $legacy->order_index ?? 100,
                'is_active' => (bool) $legacy->is_active,
            ]);
        }
    }

    public function down(): void
    {
        $bannerIds = Banner::query()
            ->whereDoesntHave('assignments', function ($query): void {
                $query->whereHas('slot', fn ($slotQuery) => $slotQuery->where('code', '!=', 'web_home_top'));
            })
            ->pluck('id');

        if ($bannerIds->isEmpty()) {
            return;
        }

        BannerSlotAssignment::query()->whereIn('banner_id', $bannerIds)->delete();
        Banner::query()->whereIn('id', $bannerIds)->delete();
    }

    private function guessMimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
};
