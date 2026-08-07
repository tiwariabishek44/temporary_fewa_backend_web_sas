<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingMaterial extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    public const TYPE_FILE = 'file';

    public const TYPE_LINK = 'link';

    /**
     * Layer B (dynamic i18n): the `label` field-base is stored as a canonical
     * JSON column, with `label_en`/`label_ne`/`label_ko` exposed as STORED
     * generated columns derived from it. Suffix writes from the parent Training
     * editor's materials repeater are routed into the JSON base by
     * HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label'];

    /**
     * `training_materials.label_en` is NOT NULL (a material must be labelled), so
     * the generated `label_en` column stays NOT NULL and requires an `en` value.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['label'];

    protected $fillable = [
        'training_id',
        'type',
        'label_en',
        'label_ne',
        'file_path',
        'url',
        'order_index',
    ];

    protected $casts = [
        'order_index' => 'integer',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function localizedLabel(string $locale): string
    {
        return $this->localized('label', $locale) ?? '';
    }

    protected static function booted(): void
    {
        static::saving(function (TrainingMaterial $material): void {
            if ($material->type === self::TYPE_FILE) {
                $material->url = null;
            } elseif ($material->type === self::TYPE_LINK) {
                $material->file_path = null;
            }
        });
    }
}
