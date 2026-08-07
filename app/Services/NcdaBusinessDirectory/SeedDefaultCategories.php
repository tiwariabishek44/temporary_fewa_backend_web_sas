<?php

namespace App\Services\NcdaBusinessDirectory;

use App\Models\NcdaBusinessCategory;

/**
 * Seeds the default business categories for the NCDA directory. Fork of
 * App\Services\BusinessDirectory\SeedDefaultCategories.
 *
 * Idempotent: matched by `slug` via updateOrCreate, so re-installs and
 * re-fires are safe. Intended to run inside a tenancy() context so the
 * writes land in the tenant DB.
 */
final class SeedDefaultCategories
{
    public function run(): void
    {
        foreach ($this->categories() as $row) {
            NcdaBusinessCategory::query()->updateOrCreate(
                ['slug' => $row['slug']],
                $row,
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function categories(): array
    {
        return [
            ['slug' => 'retail',       'name_en' => 'Retail',       'name_ne' => 'खुद्रा',          'is_active' => true],
            ['slug' => 'suppliers',    'name_en' => 'Suppliers',    'name_ne' => 'आपूर्तिकर्ता',   'is_active' => true],
            ['slug' => 'manufacturer', 'name_en' => 'Manufacturer', 'name_ne' => 'उत्पादक',        'is_active' => true],
        ];
    }
}
