<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Training extends Model
{
    use HasFactory;
    use HasTranslatableJson;
    use SoftDeletes;

    public const TIER_PUBLIC = 'public';

    public const TIER_REGISTERED = 'registered';

    public const TIER_MEMBER = 'member';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'summary', 'description'];

    /**
     * `trainings.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'training_category_id',
        'title_en',
        'title_ne',
        'slug',
        'summary_en',
        'summary_ne',
        'description_en',
        'description_ne',
        'cover_image_path',
        'access_tier',
        'certificate_template_id',
        'is_published',
        'published_at',
        'order_index',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'order_index' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(TrainingCategory::class, 'training_category_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class)->orderBy('order_index');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class);
    }

    public function certificateTemplate(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedSummary(string $locale): ?string
    {
        return $this->localized('summary', $locale);
    }

    public function localizedDescription(string $locale): ?string
    {
        return $this->localized('description', $locale);
    }
}
