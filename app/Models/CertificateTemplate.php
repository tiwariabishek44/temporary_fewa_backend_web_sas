<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

class CertificateTemplate extends Model
{
    use HasFactory;

    /** Layout keys understood by the certificate Renderer. */
    public const VALID_LAYOUT_KEYS = [
        'membership-certificate',
        'training-completion',
        'appreciation',
        'award-of-excellence',
        'renewal-confirmation',
    ];

    protected static function booted(): void
    {
        // Defense against orphan layout_keys (same pattern as IdCardTemplate
        // — see reference_idcard_layout_key_defense). Coerce any out-of-set
        // value to the safe default so bad data can never reach the Renderer.
        static::saving(function (CertificateTemplate $template): void {
            if ($template->layout_key && ! in_array($template->layout_key, self::VALID_LAYOUT_KEYS, true)) {
                $fallback = self::VALID_LAYOUT_KEYS[0];

                Log::warning('certificates.template.invalid_layout_key_coerced', [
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
        'is_default',
        'width',
        'height',
        'logo_file_id',
        'background_file_id',
        'seal_file_id',
        'chief_secretary_file_id',
        'president_file_id',
        'header_config',
        'title_config',
        'body_config',
        'footer_config',
        'options_json',
        'created_by',
        'updated_by',
        'source',
        'layout_key',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'header_config' => 'array',
        'title_config' => 'array',
        'body_config' => 'array',
        'footer_config' => 'array',
        'options_json' => 'array',
    ];

    public function fields(): HasMany
    {
        return $this->hasMany(CertificateTemplateField::class, 'template_id')->orderBy('order_index');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(CertificateIssue::class, 'template_id');
    }

    public function logoFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'logo_file_id');
    }

    public function backgroundFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'background_file_id');
    }

    public function sealFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'seal_file_id');
    }

    public function chiefSecretaryFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'chief_secretary_file_id');
    }

    public function presidentFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'president_file_id');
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
