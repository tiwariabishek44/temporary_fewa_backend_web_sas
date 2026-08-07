<?php

namespace App\Services\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds ONE demo network on module install (no demo submissions — those need real
 * approved businesses). First-install guarded: does nothing if any network exists,
 * so a deleted demo is never resurrected on re-toggle. Mirrors RemittanceSeeder.
 */
class AvailabilitySeeder
{
    public function seed(): void
    {
        if (AvailabilityNetwork::withTrashed()->exists()) {
            return;
        }

        $source = Schema::hasTable('ncda_business_listings')
            ? 'ncda_business_listings'
            : 'business_listings';

        $network = AvailabilityNetwork::create([
            'slug' => AvailabilityNetwork::uniqueSlug('Rabies Vaccine Availability Network'),
            'title_en' => 'Rabies Vaccine Availability Network',
            'title_ne' => 'रेबिज खोप उपलब्धता सञ्जाल',
            'description_en' => 'Find which listed providers currently stock the rabies vaccine, by district.',
            'status' => 'draft',
            'business_source' => $source,
            'settings' => ['mode' => 'counts', 'show_not_available' => true],
        ]);

        $fields = [
            ['key' => 'batch_no', 'type' => 'text', 'label_en' => 'Batch number', 'label_ne' => 'ब्याच नम्बर', 'sort_order' => 10],
            ['key' => 'stock_note', 'type' => 'textarea', 'label_en' => 'Stock note', 'label_ne' => 'स्टक टिप्पणी', 'sort_order' => 20],
        ];

        foreach ($fields as $f) {
            AvailabilityNetworkField::create([
                'network_id' => $network->id,
                'key' => $f['key'],
                'type' => $f['type'],
                'label_en' => $f['label_en'],
                'label_ne' => $f['label_ne'],
                'is_required' => false,
                'sort_order' => $f['sort_order'],
            ]);
        }
    }
}
