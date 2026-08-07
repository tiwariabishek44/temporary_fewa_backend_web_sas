<?php

namespace App\Services\Alerts;

use App\Support\Settings\Settings;

/**
 * Read-only facade in front of the alerts.* settings keys. Centralises
 * key names + defaults so controllers and services never reach into the
 * Settings facade with literal strings.
 *
 * Master keys live in app_settings; per-sub-org overrides will be added
 * once the per-sub-org settings table exists. Until then these are global
 * defaults applied to every branch.
 */
final class AlertSettings
{
    public const MODE_PRE_MODERATED = 'pre_moderated';

    public const MODE_POST_MODERATED = 'post_moderated';

    public static function enabled(): bool
    {
        return Settings::getBool('alerts.enabled', true) ?? true;
    }

    public static function allowNationwide(): bool
    {
        return Settings::getBool('alerts.allow_nationwide_reach', true) ?? true;
    }

    public static function archiveAfterDays(): int
    {
        return Settings::getInt('alerts.archive_after_days', 30) ?? 30;
    }

    public static function maxPhotos(): int
    {
        return Settings::getInt('alerts.max_photos_per_alert', 4) ?? 4;
    }

    public static function titleMaxLength(): int
    {
        return Settings::getInt('alerts.title_max_length', 120) ?? 120;
    }

    public static function bodyMaxLength(): int
    {
        return Settings::getInt('alerts.body_max_length', 1000) ?? 1000;
    }

    public static function moderationMode(): string
    {
        $mode = (string) Settings::get('alerts.default_moderation_mode', self::MODE_PRE_MODERATED);

        return $mode === self::MODE_POST_MODERATED ? self::MODE_POST_MODERATED : self::MODE_PRE_MODERATED;
    }

    public static function isPreModerated(): bool
    {
        return self::moderationMode() === self::MODE_PRE_MODERATED;
    }

    public static function vibrationMs(): int
    {
        $ms = Settings::getInt('alerts.default_vibration_ms', 2400) ?? 2400;

        return max(1000, min(5000, $ms));
    }
}
