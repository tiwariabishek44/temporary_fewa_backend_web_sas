<?php

namespace App\Services\ProductListings;

use App\Models\ProductCategory;

class ProductListingSeeder
{
    public function seed(): void
    {
        if (ProductCategory::query()->exists()) {
            return; // first-install guard
        }

        foreach ($this->defaultCategories() as $cat) {
            ProductCategory::create($cat);
        }

        ProductListingSettings::setAutoApprove(false);
        ProductListingSettings::setPublicEnabled(true);
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultCategories(): array
    {
        return [
            ['name_en' => 'General',          'name_ne' => 'सामान्य',               'sort_order' => 10, 'is_active' => true],
            ['name_en' => 'Food & Beverage',  'name_ne' => 'खाद्य तथा पेय',         'sort_order' => 20, 'is_active' => true],
            ['name_en' => 'Electronics',      'name_ne' => 'इलेक्ट्रोनिक्स',        'sort_order' => 30, 'is_active' => true],
            ['name_en' => 'Services & Other', 'name_ne' => 'सेवा तथा अन्य',         'sort_order' => 40, 'is_active' => true],
        ];
    }
}
