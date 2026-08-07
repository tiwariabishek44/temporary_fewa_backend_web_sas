<?php

namespace Database\Seeders;

use App\Models\PressReleaseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PressReleaseCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name_en' => 'Product Launch', 'name_ne' => 'उत्पादन सुरुवात', 'order_index' => 10],
            ['name_en' => 'Partnership', 'name_ne' => 'साझेदारी', 'order_index' => 20],
            ['name_en' => 'Financial', 'name_ne' => 'वित्तीय', 'order_index' => 30],
            ['name_en' => 'Corporate', 'name_ne' => 'कर्पोरेट', 'order_index' => 40],
        ];

        foreach ($categories as $category) {
            PressReleaseCategory::firstOrCreate(
                ['slug' => Str::slug($category['name_en'])],
                [
                    ...$category,
                    'slug' => Str::slug($category['name_en']),
                    'is_active' => true,
                ],
            );
        }
    }
}
