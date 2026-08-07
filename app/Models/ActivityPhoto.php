<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityPhoto extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): the `caption` field-base is stored as a canonical
     * JSON column, with `caption_en`/`caption_ne`/`caption_ko` exposed as STORED
     * generated columns derived from it. Caption is optional (both nullable), so
     * no NOT NULL base. Suffix writes from the parent Activity editor's gallery
     * repeater (ActivityService::syncPhotos) are routed into the JSON base by
     * HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['caption'];

    protected $fillable = ['activity_id', 'file_id', 'caption_en', 'caption_ne', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function localizedCaption(string $locale): ?string
    {
        return $this->localized('caption', $locale);
    }
}
