<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalDocument extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'body'];

    /** `title` (title_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'legal_category_id',
        'slug',
        'title_en',
        'title_ne',
        'body_en',
        'body_ne',
        'status',
        'effective_from',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'published_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(LegalCategory::class, 'legal_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LegalDocumentAttachment::class)
            ->orderBy('order_index')
            ->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now);
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedBody(string $locale): ?string
    {
        return $this->localized('body', $locale);
    }
}
