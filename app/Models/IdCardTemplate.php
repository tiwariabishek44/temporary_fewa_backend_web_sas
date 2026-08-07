<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

class IdCardTemplate extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Defense against orphan layout_keys (corporate-blue style drift):
        // coerce any out-of-config value to the default layout at save time
        // so bad data can never re-enter the table via any path.
        static::saving(function (IdCardTemplate $template): void {
            $validKeys = array_keys(config('id-cards.presets', []));
            if (empty($validKeys)) {
                return;
            }

            if ($template->layout_key && ! in_array($template->layout_key, $validKeys, true)) {
                $fallback = in_array('horizontal-photo-left', $validKeys, true)
                    ? 'horizontal-photo-left'
                    : $validKeys[0];

                Log::warning('idcards.template.invalid_layout_key_coerced', [
                    'template_id' => $template->id,
                    'requested' => $template->layout_key,
                    'coerced_to' => $fallback,
                ]);

                $template->layout_key = $fallback;
            }
        });
    }

    protected $fillable = [
        'name',
        'slug',
        'preset_key',
        'source',
        'layout_key',
        'is_default',
        'width',
        'height',
        'has_back',
        'logo_file_id',
        'president_signature_file_id',
        'secretary_signature_file_id',
        'primary_color',
        'secondary_color',
        'accent_color',
        'back_config',
        'options_json',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'has_back' => 'boolean',
        'back_config' => 'array',
        'options_json' => 'array',
    ];

    public function issues(): HasMany
    {
        return $this->hasMany(IdCardIssue::class, 'template_id');
    }

    public function logoFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'logo_file_id');
    }

    public function presidentSignatureFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'president_signature_file_id');
    }

    public function secretarySignatureFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'secretary_signature_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }
}
