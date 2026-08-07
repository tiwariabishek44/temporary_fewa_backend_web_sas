<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $connection = 'central';

    protected $table = 'platform_settings';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];

    /**
     * Defaults consulted when a key has never been written.
     * Centralised so callers can stay terse: `PlatformSetting::get('billing.invoice_due_days')`.
     */
    public const DEFAULTS = [
        'billing.trial_days' => 14,
        'billing.invoice_due_days' => 15,
        'billing.dunning.past_due_after_days' => 7,
        'billing.dunning.suspend_after_days' => 21,
        'signup.public_enabled' => true,
        'signup.verification_ttl_hours' => 24,
        'signup.rate_limit_per_ip_per_day' => 5,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();

        if ($row !== null) {
            $value = $row->value;
            return is_array($value) && array_key_exists('v', $value) ? $value['v'] : $value;
        }

        if ($default !== null) {
            return $default;
        }

        return self::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value, ?int $updatedBy = null): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => is_scalar($value) || $value === null ? ['v' => $value] : $value,
                'updated_by' => $updatedBy,
            ],
        );
    }
}
