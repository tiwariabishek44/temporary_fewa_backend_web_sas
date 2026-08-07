<?php

namespace App\Support\Modules;

/**
 * Master/platform list of alert categories used by the theft_fraud_alerts
 * module. Single source of truth — branches do not customise this list, so
 * roll-up analytics across sub-orgs stay coherent.
 *
 * Consumed by:
 *   - AlertsController for validation + the GET /alerts/categories endpoint
 *   - Livewire AlertComposePage for the category dropdown
 *   - Flutter alerts feature for the category chip + filter UI
 *
 * Adding a category here is the whole change.
 */
final class AlertCategoryCatalog
{
    public const KEY_THEFT = 'theft';

    public const KEY_FRAUD_SCAM = 'fraud_scam';

    public const KEY_SUSPICIOUS_PERSON = 'suspicious_person';

    public const KEY_MISSING_PERSON = 'missing_person';

    public const KEY_VEHICLE_THEFT = 'vehicle_theft';

    public const KEY_ROBBERY = 'robbery';

    public const KEY_OTHER = 'other';

    /**
     * @var array<string, array{icon: string, color: string, label_en: string, label_ne: string}>
     */
    private const CATEGORIES = [
        self::KEY_THEFT => [
            'icon' => 'ph-package',
            'color' => '#dc2626',
            'label_en' => 'Theft',
            'label_ne' => 'चोरी',
        ],
        self::KEY_FRAUD_SCAM => [
            'icon' => 'ph-warning-circle',
            'color' => '#ea580c',
            'label_en' => 'Fraud / Scam',
            'label_ne' => 'ठगी',
        ],
        self::KEY_SUSPICIOUS_PERSON => [
            'icon' => 'ph-user-focus',
            'color' => '#b45309',
            'label_en' => 'Suspicious Person',
            'label_ne' => 'शंकास्पद व्यक्ति',
        ],
        self::KEY_MISSING_PERSON => [
            'icon' => 'ph-user-minus',
            'color' => '#7c3aed',
            'label_en' => 'Missing Person / Pet',
            'label_ne' => 'हराएको व्यक्ति / पाल्तू',
        ],
        self::KEY_VEHICLE_THEFT => [
            'icon' => 'ph-car-profile',
            'color' => '#0ea5e9',
            'label_en' => 'Vehicle Theft',
            'label_ne' => 'सवारी चोरी',
        ],
        self::KEY_ROBBERY => [
            'icon' => 'ph-shield-warning',
            'color' => '#991b1b',
            'label_en' => 'Robbery',
            'label_ne' => 'डकैती',
        ],
        self::KEY_OTHER => [
            'icon' => 'ph-info',
            'color' => '#475569',
            'label_en' => 'Other',
            'label_ne' => 'अन्य',
        ],
    ];

    /**
     * @var list<string>
     */
    public const KEYS = [
        self::KEY_THEFT,
        self::KEY_FRAUD_SCAM,
        self::KEY_SUSPICIOUS_PERSON,
        self::KEY_MISSING_PERSON,
        self::KEY_VEHICLE_THEFT,
        self::KEY_ROBBERY,
        self::KEY_OTHER,
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return self::KEYS;
    }

    public static function has(string $key): bool
    {
        return isset(self::CATEGORIES[$key]);
    }

    /**
     * @return array{icon: string, color: string, label_en: string, label_ne: string}|null
     */
    public static function meta(string $key): ?array
    {
        return self::CATEGORIES[$key] ?? null;
    }

    public static function label(string $key, string $locale): string
    {
        $meta = self::CATEGORIES[$key] ?? null;
        if ($meta === null) {
            return $key;
        }

        return $locale === 'ne' ? $meta['label_ne'] : $meta['label_en'];
    }

    /**
     * Bilingual catalog payload for API + admin UI consumption.
     *
     * @return list<array{key: string, icon: string, color: string, label_en: string, label_ne: string}>
     */
    public static function catalog(): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $meta = self::CATEGORIES[$key];
            $out[] = [
                'key' => $key,
                'icon' => $meta['icon'],
                'color' => $meta['color'],
                'label_en' => $meta['label_en'],
                'label_ne' => $meta['label_ne'],
            ];
        }

        return $out;
    }
}
