<?php

namespace App\Support\Medicines;

use App\Support\Settings\Settings;

/**
 * Which business directory (or directories) the CURRENT tenant actually runs.
 *
 * Trade-role categories must be seeded into the directory the tenant uses — the
 * NCDA FORK for NCDA, the generic tables for anyone else — and nowhere else.
 *
 * Keyed on MODULE ENABLEMENT, deliberately not on table existence: every tenant
 * DB has BOTH `business_categories` and `ncda_business_categories` (the migrations
 * create both everywhere), so "does the table exist?" would answer "yes" for both
 * and we would plant four pharmaceutical trade roles in a directory the tenant
 * does not even have switched on.
 */
final class TradeRoleDirectories
{
    /**
     * Business-source key → the module that owns that directory.
     *
     * @var array<string, string>
     */
    public const SOURCE_MODULES = [
        'ncda_business_listings' => 'ncda_business_directory',
        'business_listings' => 'business_directory',
    ];

    /**
     * The business-source keys whose directory module is enabled for the current
     * tenant. Usually exactly one. Empty when the tenant runs no directory at all
     * — in which case there is nowhere to put a trade role, and nothing to do.
     *
     * @return array<int, string>
     */
    public static function activeSources(): array
    {
        $active = [];

        foreach (self::SOURCE_MODULES as $source => $module) {
            if (Settings::isModuleEnabled($module)) {
                $active[] = $source;
            }
        }

        return $active;
    }
}
