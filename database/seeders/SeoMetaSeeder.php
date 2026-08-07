<?php

namespace Database\Seeders;

use App\Models\SeoMeta;
use Illuminate\Database\Seeder;

class SeoMetaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $defaultMetaPages = [
            [
                'route_name' => 'public.home',
                'meta_title_en' => 'Fewa Organization Management System - Official Website',
                'meta_title_ne' => 'फेवा संगठन व्यवस्थापन प्रणाली - आधिकारिक वेबसाइट',
                'meta_description_en' => 'Official website of Fewa Organization Management System. Manage memberships, operations, and community engagement.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीको आधिकारिक वेबसाइट। सदस्यता, संचालन र सामुदायिक सहभागिता व्यवस्थापन गर्नुहोस्।',
                'meta_keywords_en' => 'organization management, membership, nepal, community, operations',
                'meta_keywords_ne' => 'संगठन व्यवस्थापन, सदस्यता, नेपाल, समुदाय, संचालन',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.about',
                'meta_title_en' => 'About Us - Fewa OMS',
                'meta_title_ne' => 'हाम्रो बारेमा - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'Learn about the Fewa OMS, our mission, vision, and leadership team.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणाली, हाम्रो मिशन, भिजन र नेतृत्व टोलीबारे जान्नुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.news',
                'meta_title_en' => 'Latest News - Fewa OMS',
                'meta_title_ne' => 'ताजा समाचार - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'Stay updated with the latest news and announcements from the Fewa OMS.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीबाट नवीनतम समाचार र घोषणाहरूसँग अद्यावधिक रहनुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.notices',
                'meta_title_en' => 'Notices & Announcements - Fewa OMS',
                'meta_title_ne' => 'सूचना र घोषणाहरू - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'View official notices and announcements from the Fewa OMS.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीबाट आधिकारिक सूचना र घोषणाहरू हेर्नुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.members',
                'meta_title_en' => 'Our Members - Fewa OMS',
                'meta_title_ne' => 'हाम्रा सदस्यहरू - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'Browse our directory of member businesses in the Fewa OMS.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीमा सदस्य व्यवसायहरूको निर्देशिका ब्राउज गर्नुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.media',
                'meta_title_en' => 'Media Gallery - Fewa OMS',
                'meta_title_ne' => 'मिडिया ग्यालरी - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'View photos and media from our events and activities.',
                'meta_description_ne' => 'हाम्रा कार्यक्रम र गतिविधिहरूबाट फोटो र मिडिया हेर्नुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.prices',
                'meta_title_en' => 'Price Catalog - Fewa OMS',
                'meta_title_ne' => 'मूल्य सूची - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'Browse the official price catalog published by Fewa OMS.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीद्वारा प्रकाशित आधिकारिक मूल्य सूची ब्राउज गर्नुहोस्।',
                'og_type' => 'website',
            ],
            [
                'route_name' => 'public.contact',
                'meta_title_en' => 'Contact Us - Fewa OMS',
                'meta_title_ne' => 'हामीलाई सम्पर्क गर्नुहोस् - फेवा संगठन व्यवस्थापन प्रणाली',
                'meta_description_en' => 'Get in touch with the Fewa OMS. Find our contact information and send us a message.',
                'meta_description_ne' => 'फेवा संगठन व्यवस्थापन प्रणालीसँग सम्पर्कमा रहनुहोस्। हाम्रो सम्पर्क जानकारी खोज्नुहोस् र हामीलाई सन्देश पठाउनुहोस्।',
                'og_type' => 'website',
            ],
        ];

        foreach ($defaultMetaPages as $metaData) {
            SeoMeta::updateOrCreate(
                ['route_name' => $metaData['route_name']],
                array_merge($metaData, [
                    'metable_type' => '',
                    'metable_id' => 0,
                    'og_title_en' => $metaData['meta_title_en'],
                    'og_title_ne' => $metaData['meta_title_ne'],
                    'og_description_en' => $metaData['meta_description_en'],
                    'og_description_ne' => $metaData['meta_description_ne'],
                    'twitter_title_en' => $metaData['meta_title_en'],
                    'twitter_title_ne' => $metaData['meta_title_ne'],
                    'twitter_description_en' => $metaData['meta_description_en'],
                    'twitter_description_ne' => $metaData['meta_description_ne'],
                ])
            );
        }

        $this->command->info('SEO meta data seeded successfully!');
    }
}
