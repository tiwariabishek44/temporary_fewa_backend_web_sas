<?php

namespace App\Models;

use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppSetting extends Model
{
    protected $fillable = [
        'key',
        'value_string',
        'value_int',
        'value_bool',
        'value_json',
        'updated_by',
    ];

    protected $casts = [
        'value_bool' => 'boolean',
        'value_json' => 'array',
    ];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getValueAttribute(): mixed
    {
        if (! is_null($this->value_string)) {
            return $this->value_string;
        }

        if (! is_null($this->value_json)) {
            return $this->value_json;
        }

        if (! is_null($this->value_bool)) {
            return $this->value_bool;
        }

        if (! is_null($this->value_int)) {
            return $this->value_int;
        }

        return null;
    }

    /**
     * Persist a setting ensuring only the intended typed column is populated.
     */
    public static function updateValue(string $key, array $values, ?int $updatedBy = null): self
    {
        $payload = array_merge([
            'value_string' => null,
            'value_int' => null,
            'value_bool' => null,
            'value_json' => null,
        ], $values);

        if (array_key_exists('updated_by', $values)) {
            $payload['updated_by'] = $values['updated_by'];
        } elseif (! is_null($updatedBy)) {
            $payload['updated_by'] = $updatedBy;
        }

        $setting = static::query()->updateOrCreate(
            ['key' => $key],
            $payload
        );

        // Self-flush the tenant-scoped settings cache so a writer can never leave
        // public pages serving a stale value for up to the 300s cache TTL. This is
        // the systemic guard behind the per-call Settings::flushCache() sites — it
        // is idempotent (two Cache::forget() calls) and cannot recurse: flushCache()
        // never reads or writes an AppSetting, so it does not re-enter this method.
        Settings::flushCache();

        return $setting;
    }
}
