<?php

namespace Database\Seeders;

use App\Models\PriceCategory;
use App\Models\PriceItem;
use Illuminate\Database\Seeder;

class PriceListSeeder extends Seeder
{
    public function run(): void
    {
        // First-install guard — skip if data already exists
        if (PriceItem::exists() || PriceCategory::exists()) {
            return;
        }

        $whisky = PriceCategory::create([
            'name_en'    => 'Whisky',
            'name_ne'    => 'ह्विस्की',
            'is_active'  => true,
            'sort_order' => 1,
        ]);

        $rum = PriceCategory::create([
            'name_en'    => 'Rum',
            'name_ne'    => 'रम',
            'is_active'  => true,
            'sort_order' => 2,
        ]);

        $beer = PriceCategory::create([
            'name_en'    => 'Beer',
            'name_ne'    => 'बियर',
            'is_active'  => true,
            'sort_order' => 3,
        ]);

        PriceItem::create([
            'price_category_id'  => $whisky->id,
            'name_en'            => 'Old Durbar Reserve',
            'name_ne'            => 'ओल्ड दरबार रिजर्भ',
            'brand'              => 'Khukuri',
            'pack_size'          => '750ml',
            'price_stockist'     => 1100.00,
            'price_distributor'  => 1150.00,
            'price_wholesale'    => 1200.00,
            'price_retail'       => 1250.00,
            'price_mrp'          => 1350.00,
            'is_active'          => true,
            'sort_order'         => 1,
        ]);

        PriceItem::create([
            'price_category_id'  => $rum->id,
            'name_en'            => 'Khukuri Rum',
            'name_ne'            => 'खुकुरी रम',
            'brand'              => 'Khukuri',
            'pack_size'          => '750ml',
            'price_stockist'     => 850.00,
            'price_distributor'  => 900.00,
            'price_wholesale'    => 950.00,
            'price_retail'       => 990.00,
            'price_mrp'          => 1050.00,
            'is_active'          => true,
            'sort_order'         => 1,
        ]);

        PriceItem::create([
            'price_category_id'  => $beer->id,
            'name_en'            => 'Gorkha Premium',
            'name_ne'            => 'गोर्खा प्रिमियम',
            'brand'              => 'Gorkha Brewery',
            'pack_size'          => '650ml',
            'price_stockist'     => 230.00,
            'price_distributor'  => 245.00,
            'price_wholesale'    => 260.00,
            'price_retail'       => 280.00,
            'price_mrp'          => 310.00,
            'is_active'          => true,
            'sort_order'         => 1,
        ]);
    }
}
