<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One imported app manifest. Exactly one row is `is_active`.
 *
 * @property string $app_version
 * @property string $manifest_version
 * @property array $payload
 * @property bool $is_active
 */
class SduiManifestImport extends Model
{
    protected $connection = 'central';

    protected $table = 'sdui_manifests';

    protected $fillable = [
        'app_version',
        'manifest_version',
        'payload',
        'is_active',
        'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->latest('id')->first();
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(SuperadminUser::class, 'imported_by');
    }
}
