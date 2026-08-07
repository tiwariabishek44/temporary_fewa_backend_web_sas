<?php

namespace App\Support\Sectors;

/**
 * Curated catalog of Phosphor icon names usable as sector icons.
 * Stored value is the raw Phosphor name (without `ph-` prefix).
 */
final class SectorIcons
{
    /** @return list<string> */
    public static function catalog(): array
    {
        return [
            'buildings', 'building-office', 'factory', 'storefront',
            'users-three', 'user-circle', 'user-list', 'graduation-cap',
            'briefcase', 'hand-coins', 'bank', 'scales',
            'heart', 'hands-praying', 'gift', 'plant',
            'globe', 'map-pin', 'compass', 'airplane-tilt',
            'car-simple', 'truck', 'motorcycle', 'wrench',
            'cooking-pot', 'coffee', 'fork-knife', 'beer-stein',
            'mountains', 'palm-tree', 'tree', 'leaf',
            'megaphone', 'broadcast', 'sparkle', 'star',
        ];
    }

    public static function default(): string
    {
        return 'buildings';
    }
}
