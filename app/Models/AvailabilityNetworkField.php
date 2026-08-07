<?php

namespace App\Models;

use App\Support\Forms\FieldType;
use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilityNetworkField extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Field types offered by the Availability module. Explicit allow-list =
     * FieldType::ALL MINUS `image`: the availability builder has no image
     * uploader/crop pipeline (its public render is a plain @switch that would
     * degrade an `image` field to a dead text box), so `image` must not appear
     * in its type picker or validation. A class const can't call array_diff(),
     * so this is spelled out; keep it in sync with FieldType if a NON-image type
     * is ever added (AvailabilityNetworkFieldTypesTest guards the image exclusion).
     */
    public const TYPES = [
        FieldType::TEXT, FieldType::TEXTAREA, FieldType::NUMBER, FieldType::EMAIL,
        FieldType::PHONE, FieldType::URL, FieldType::DATE, FieldType::SELECT,
        FieldType::RADIO, FieldType::CHECKBOX, FieldType::FILE, FieldType::LOCATION,
    ];

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label', 'placeholder', 'help'];

    /**
     * `label_en` is NOT NULL at the DB level.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['label'];

    /**
     * Explicit allow-list (replaces the former `$guarded = ['id']`): the
     * `HasTranslatableJson` trait merges the JSON bases into `$fillable`, which
     * flips a `$guarded` model into allow-list mode — so every mass-assignable
     * column must be enumerated here.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'network_id',
        'key',
        'type',
        'options_json',
        'validation_json',
        'settings_json',
        'conditional_json',
        'is_required',
        'sort_order',
        'label', 'label_en', 'label_ne', 'label_ko',
        'placeholder', 'placeholder_en', 'placeholder_ne', 'placeholder_ko',
        'help', 'help_en', 'help_ne', 'help_ko',
    ];

    protected $casts = [
        'options_json' => 'array',
        'validation_json' => 'array',
        'settings_json' => 'array',
        'conditional_json' => 'array',
        'is_required' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function network(): BelongsTo
    {
        return $this->belongsTo(AvailabilityNetwork::class, 'network_id');
    }

    public function label(string $locale): string
    {
        return $this->localized('label', $locale) ?? '';
    }
}
