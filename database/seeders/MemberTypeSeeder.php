<?php

namespace Database\Seeders;

use App\Models\MemberType;
use Illuminate\Database\Seeder;

class MemberTypeSeeder extends Seeder
{
    public function run(): void
    {
        $boardSchema = [
            [
                'slug' => 'name_en',
                'label_en' => 'Full name (English)',
                'label_ne' => 'पूरा नाम (अङ्ग्रेजी)',
                'type' => 'text',
                'required' => true,
                'public_visible' => true,
                'order' => 10,
            ],
            [
                'slug' => 'name_ne',
                'label_en' => 'Full name (Nepali)',
                'label_ne' => 'पूरा नाम (नेपाली)',
                'type' => 'text',
                'required' => false,
                'public_visible' => true,
                'order' => 20,
            ],
            [
                'slug' => 'role_title_en',
                'label_en' => 'Role / Title (English)',
                'label_ne' => 'भूमिका / पद (अङ्ग्रेजी)',
                'type' => 'text',
                'required' => false,
                'public_visible' => true,
                'order' => 30,
            ],
            [
                'slug' => 'role_title_ne',
                'label_en' => 'Role / Title (Nepali)',
                'label_ne' => 'भूमिका / पद (नेपाली)',
                'type' => 'text',
                'required' => false,
                'public_visible' => true,
                'order' => 40,
            ],
            [
                'slug' => 'bio_en',
                'label_en' => 'Bio (English)',
                'label_ne' => 'परिचय (अङ्ग्रेजी)',
                'type' => 'richtext',
                'required' => false,
                'public_visible' => true,
                'order' => 50,
            ],
            [
                'slug' => 'bio_ne',
                'label_en' => 'Bio (Nepali)',
                'label_ne' => 'परिचय (नेपाली)',
                'type' => 'richtext',
                'required' => false,
                'public_visible' => true,
                'order' => 60,
            ],
        ];

        $foundingSchema = [
            [
                'slug' => 'name_en',
                'label_en' => 'Full name (English)',
                'label_ne' => 'पूरा नाम (अङ्ग्रेजी)',
                'type' => 'text',
                'required' => true,
                'public_visible' => true,
                'order' => 10,
            ],
            [
                'slug' => 'name_ne',
                'label_en' => 'Full name (Nepali)',
                'label_ne' => 'पूरा नाम (नेपाली)',
                'type' => 'text',
                'required' => false,
                'public_visible' => true,
                'order' => 20,
            ],
            [
                'slug' => 'bio_en',
                'label_en' => 'Bio (English)',
                'label_ne' => 'परिचय (अङ्ग्रेजी)',
                'type' => 'richtext',
                'required' => false,
                'public_visible' => true,
                'order' => 30,
            ],
            [
                'slug' => 'bio_ne',
                'label_en' => 'Bio (Nepali)',
                'label_ne' => 'परिचय (नेपाली)',
                'type' => 'richtext',
                'required' => false,
                'public_visible' => true,
                'order' => 40,
            ],
        ];

        $types = [
            [
                'slug' => 'board',
                'name_en' => 'Board Members',
                'name_ne' => 'कार्यसमिति सदस्य',
                'mode' => MemberType::MODE_CURATED,
                'is_active' => true,
                'public_visible' => true,
                'order_index' => 10,
                'icon' => 'shield',
                'color_token' => 'brand-primary',
                'field_schema' => $boardSchema,
            ],
            [
                'slug' => 'founding',
                'name_en' => 'Founding Members',
                'name_ne' => 'संस्थापक सदस्य',
                'mode' => MemberType::MODE_CURATED,
                'is_active' => true,
                'public_visible' => true,
                'order_index' => 20,
                'icon' => 'star',
                'color_token' => 'brand-secondary',
                'field_schema' => $foundingSchema,
            ],
        ];

        foreach ($types as $type) {
            MemberType::query()->updateOrCreate(
                ['slug' => $type['slug']],
                [
                    'name_en' => $type['name_en'],
                    'name_ne' => $type['name_ne'],
                    'mode' => $type['mode'],
                    'is_active' => $type['is_active'],
                    'public_visible' => $type['public_visible'],
                    'order_index' => $type['order_index'],
                    'icon' => $type['icon'],
                    'color_token' => $type['color_token'],
                    'field_schema' => $type['field_schema'],
                ],
            );
        }
    }
}
