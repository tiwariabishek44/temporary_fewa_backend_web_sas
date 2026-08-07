<?php

namespace App\Services\ProductListings;

use App\Models\AppSetting;
use App\Support\Settings\Settings;

final class ProductListingSettings
{
    public const KEY_AUTO_APPROVE = 'product_listings.auto_approve';
    public const KEY_PUBLIC_ENABLED = 'product_listings.public_enabled';

    public static function isAutoApprove(): bool
    {
        return (bool) Settings::get(self::KEY_AUTO_APPROVE, false);
    }

    public static function isPublicEnabled(): bool
    {
        return (bool) Settings::get(self::KEY_PUBLIC_ENABLED, true);
    }

    public static function setAutoApprove(bool $value): void
    {
        self::writeBool(self::KEY_AUTO_APPROVE, $value);
    }

    public static function setPublicEnabled(bool $value): void
    {
        self::writeBool(self::KEY_PUBLIC_ENABLED, $value);
    }

    private static function writeBool(string $key, bool $value): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value_bool' => $value]);
        Settings::flushCache();
    }
}
