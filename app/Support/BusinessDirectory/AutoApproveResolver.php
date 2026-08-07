<?php

namespace App\Support\BusinessDirectory;

use App\Models\AppSetting;

/**
 * Resolves whether the tenant has flipped the
 * `business_directory.auto_approve` setting on. When true,
 * member submissions skip the `pending` state and publish
 * immediately as `active` (audit-logged with meta_json.auto = true).
 *
 * The setting lives in `app_settings` keyed `business_directory`
 * with the structure `value_json: {"auto_approve": bool}` (more
 * keys may be added later — this resolver only looks at one).
 */
final class AutoApproveResolver
{
    /**
     * @return bool true when auto-approve is configured, false otherwise (default).
     */
    public static function isEnabled(): bool
    {
        $row = AppSetting::query()->where('key', 'business_directory')->first();

        return (bool) ($row?->value_json['auto_approve'] ?? false);
    }
}
