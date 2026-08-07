<?php

namespace Database\Seeders;

use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class MediaGallerySeeder extends Seeder
{
    private const SAMPLE_PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAAWgmWQ0AAAAASUVORK5CYII=';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $albums = [
            [
                'title_en' => 'Annual General Meeting 2081',
                'title_ne' => 'वार्षिक साधारणसभा २०८१',
                'description_en' => 'Highlights from the annual gathering featuring partner showcases and keynote sessions.',
                'description_ne' => 'वार्षिक कार्यक्रममा भएका गतिविधि, साझेदार शोकेस र मुख्य भाषणहरू।',
                'is_featured' => true,
                'slug_key' => 'agm-2081',
            ],
            [
                'title_en' => 'Training & Safety Workshop',
                'title_ne' => 'प्रशिक्षण तथा सुरक्षा कार्यशाला',
                'description_en' => 'A look back at the compliance and safety training hosted for members.',
                'description_ne' => 'सदस्यहरूका लागि आयोजित अनुपालन र सुरक्षा प्रशिक्षणका झलकहरू।',
                'is_featured' => false,
                'slug_key' => 'safety-workshop',
            ],
        ];

        foreach ($albums as $index => $albumData) {
            $album = MediaAlbum::query()->firstOrCreate(
                ['title_en' => $albumData['title_en']],
                [
                    'title_ne' => $albumData['title_ne'],
                    'description_en' => $albumData['description_en'],
                    'description_ne' => $albumData['description_ne'],
                    'publish_status' => 'published',
                    'published_at' => now()->subDays(7 - $index),
                    'is_featured' => $albumData['is_featured'],
                    'order_index' => ($index + 1) * 10,
                ]
            );

            $album->forceFill([
                'description_en' => $albumData['description_en'],
                'description_ne' => $albumData['description_ne'],
                'publish_status' => 'published',
                'published_at' => $album->published_at ?? now()->subDays(7 - $index),
                'is_featured' => $albumData['is_featured'],
                'order_index' => ($index + 1) * 10,
            ])->save();

            $coverFile = $this->createPlaceholderFile("placeholders/media-gallery/{$albumData['slug_key']}-cover.jpg");
            $album->forceFill(['cover_file_id' => $coverFile->id])->save();

            for ($i = 1; $i <= 4; $i++) {
                $file = $this->createPlaceholderFile("placeholders/media-gallery/{$albumData['slug_key']}-item-{$i}.jpg");

                $item = MediaItem::query()->firstOrCreate(
                    [
                        'media_album_id' => $album->id,
                        'order_index' => $i * 10,
                    ],
                    [
                        'title_en' => "Highlight {$i}",
                        'title_ne' => "विशेष क्षण {$i}",
                        'caption_en' => "Captured moment {$i} from the event.",
                        'caption_ne' => "कार्यक्रमको अविस्मरणीय क्षण {$i}।",
                        'is_active' => true,
                        'file_id' => $file->id,
                    ]
                );

                $item->forceFill([
                    'title_en' => "Highlight {$i}",
                    'title_ne' => "विशेष क्षण {$i}",
                    'caption_en' => "Captured moment {$i} from the event.",
                    'caption_ne' => "कार्यक्रमको अविस्मरणीय क्षण {$i}।",
                    'is_active' => true,
                    'file_id' => $file->id,
                ])->save();
            }
        }
    }

    private function createPlaceholderFile(string $path): File
    {
        $disk = 'public';

        if (! Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->put($path, base64_decode(self::SAMPLE_PIXEL));
        }

        $size = Storage::disk($disk)->size($path) ?: 0;

        return File::query()->firstOrCreate(
            ['disk' => $disk, 'path' => $path],
            [
                'original_name' => basename($path),
                'mime_type' => 'image/png',
                'size' => $size,
                'scope' => 'public',
                'collection' => 'media-gallery',
                'meta_json' => [
                    'thumbnails' => [
                        'square' => $path,
                    ],
                ],
            ]
        );
    }
}
