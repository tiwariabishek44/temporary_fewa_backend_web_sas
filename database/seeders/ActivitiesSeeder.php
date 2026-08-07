<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ActivityCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * First-install-guarded seeder for the Activities module.
 *
 * Creates 2 example ActivityCategory rows + 3 is_example Activity rows so a
 * fresh tenant sees placeholder content rather than an empty page. Re-running
 * is safe — exits immediately when any Activity already exists.
 */
class ActivitiesSeeder extends Seeder
{
    public function run(): void
    {
        // Guard: no-op if activities OR categories already exist (idempotent across re-seeds).
        if (Activity::query()->exists() || ActivityCategory::query()->exists()) {
            return;
        }

        // Example categories
        $community = ActivityCategory::query()->create([
            'name_en' => 'Community Programs',
            'name_ne' => 'सामुदायिक कार्यक्रम',
            'slug' => 'community-programs',
            'description_en' => 'Activities focused on community development and outreach.',
            'description_ne' => 'समुदाय विकास र आउटरिचमा केन्द्रित गतिविधिहरू।',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $training = ActivityCategory::query()->create([
            'name_en' => 'Training & Workshops',
            'name_ne' => 'तालिम र कार्यशालाहरू',
            'slug' => 'training-workshops',
            'description_en' => 'Professional development training sessions and workshops.',
            'description_ne' => 'व्यावसायिक विकास तालिम सत्र र कार्यशालाहरू।',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        // Example activities (is_example=true so they can be filtered/removed later)
        Activity::query()->create([
            'activity_category_id' => $community->id,
            'title_en' => 'Annual Community Health Camp',
            'title_ne' => 'वार्षिक सामुदायिक स्वास्थ्य शिविर',
            'slug' => 'annual-community-health-camp',
            'description_en' => 'A free health camp providing basic medical check-ups and awareness sessions for community members.',
            'description_ne' => 'सामुदायिक सदस्यहरूलाई आधारभूत चिकित्सा जाँच र जागरुकता सत्र प्रदान गर्ने निःशुल्क स्वास्थ्य शिविर।',
            'event_date' => now()->subMonths(2)->format('Y-m-d'),
            'banner_file_id' => null,
            'is_published' => true,
            'is_example' => true,
            'sort_order' => 1,
        ]);

        Activity::query()->create([
            'activity_category_id' => $training->id,
            'title_en' => 'Leadership Development Workshop',
            'title_ne' => 'नेतृत्व विकास कार्यशाला',
            'slug' => 'leadership-development-workshop',
            'description_en' => 'An interactive workshop aimed at building leadership and management skills among members.',
            'description_ne' => 'सदस्यहरूमा नेतृत्व र व्यवस्थापन सीप निर्माण गर्न लक्षित एक अन्तरक्रियात्मक कार्यशाला।',
            'event_date' => now()->subMonth()->format('Y-m-d'),
            'banner_file_id' => null,
            'is_published' => true,
            'is_example' => true,
            'sort_order' => 2,
        ]);

        Activity::query()->create([
            'activity_category_id' => $community->id,
            'title_en' => 'Environmental Awareness Drive',
            'title_ne' => 'वातावरण जागरुकता अभियान',
            'slug' => 'environmental-awareness-drive',
            'description_en' => 'A community-led initiative to promote environmental sustainability and responsible waste management.',
            'description_ne' => 'वातावरणीय दिगोपन र जिम्मेवार फोहोर व्यवस्थापनलाई प्रवर्द्धन गर्न समुदाय नेतृत्वको पहल।',
            'event_date' => now()->addWeeks(2)->format('Y-m-d'),
            'banner_file_id' => null,
            'is_published' => true,
            'is_example' => true,
            'sort_order' => 3,
        ]);
    }
}
