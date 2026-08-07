<?php

namespace App\Services\BusinessDirectory;

use App\Models\BusinessListingFieldDefinition;

/**
 * Seeds the 9 default custom-field definitions for the business directory.
 *
 * Excludes banner_image / profile_image (those are first-class listing
 * columns, not EAV fields).
 *
 * RETIRED (2026-07-14): `details_en` and `address_line` are no longer seeded.
 * A business address is now captured STRUCTURALLY through the required
 * province / district / local_level cascade (first-class FK columns), so a
 * parallel free-text address field produced two competing addresses per
 * listing and made the location filters unreliable. The free-text `details`
 * blob went with it — the listing carries a category plus the typed contact /
 * social fields below, which is what the directory actually renders.
 *
 * Tenants already carrying the two retired definitions are cleaned up by the
 * tenant migration `2026_07_14_120000_drop_business_directory_address_and_details_fields`
 * (a seeder alone never fires for an already-installed tenant).
 *
 * Idempotent: running it twice yields the same set (matched by `key`).
 * Intended to run on a tenant connection — i.e. inside a tenancy()
 * context so the writes land in the tenant DB.
 */
final class SeedDefaultFieldDefinitions
{
    public function run(): void
    {
        foreach ($this->definitions() as $row) {
            BusinessListingFieldDefinition::query()->updateOrCreate(
                ['key' => $row['key']],
                $row,
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        $t = BusinessListingFieldDefinition::class;

        return [
            ['key' => 'owner_name',      'type' => $t::TYPE_TEXT,     'label_en' => 'Owner Name',          'label_ne' => 'मालिकको नाम',           'is_required' => true,  'is_public' => true, 'sort_order' => 10],
            ['key' => 'phone_secondary', 'type' => $t::TYPE_PHONE,    'label_en' => 'Secondary Phone',     'label_ne' => 'दोस्रो फोन',             'is_required' => false, 'is_public' => true, 'sort_order' => 20],
            ['key' => 'email',           'type' => $t::TYPE_EMAIL,    'label_en' => 'Email',               'label_ne' => 'इमेल',                  'is_required' => false, 'is_public' => true, 'sort_order' => 30],
            // NOTE: banner_image / profile_image are intentionally NOT seeded as EAV
            // field definitions. Banner and profile are first-class listing columns
            // (`banner_path` / `profile_image_path`) handled by ListingService; the
            // old EAV duplicates were wrong and would render a second, dead image
            // input on the form.
            //
            // NOTE: `details_en` (sort 60) and `address_line` (sort 80) used to sit
            // here. Both are retired — see the class docblock. Do not re-add them:
            // the address is the province/district/local_level cascade.
            ['key' => 'website',         'type' => $t::TYPE_URL,      'label_en' => 'Website',             'label_ne' => 'वेबसाइट',                'is_required' => false, 'is_public' => true, 'sort_order' => 90],
            ['key' => 'facebook',        'type' => $t::TYPE_URL,      'label_en' => 'Facebook',            'label_ne' => 'फेसबुक',                'is_required' => false, 'is_public' => true, 'sort_order' => 100],
            ['key' => 'instagram',       'type' => $t::TYPE_URL,      'label_en' => 'Instagram',           'label_ne' => 'इन्स्टाग्राम',         'is_required' => false, 'is_public' => true, 'sort_order' => 110],
            ['key' => 'youtube',         'type' => $t::TYPE_URL,      'label_en' => 'YouTube',             'label_ne' => 'युट्युब',               'is_required' => false, 'is_public' => true, 'sort_order' => 120],
            ['key' => 'tiktok',          'type' => $t::TYPE_URL,      'label_en' => 'TikTok',              'label_ne' => 'टिकटक',                  'is_required' => false, 'is_public' => true, 'sort_order' => 130],
            ['key' => 'linkedin',        'type' => $t::TYPE_URL,      'label_en' => 'LinkedIn',            'label_ne' => 'लिंक्डइन',              'is_required' => false, 'is_public' => true, 'sort_order' => 140],
        ];
    }
}
