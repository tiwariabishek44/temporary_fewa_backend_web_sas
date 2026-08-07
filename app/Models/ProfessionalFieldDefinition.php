<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfessionalFieldDefinition extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-base stored as a canonical JSON
     * column, exposed as `_en`/`_ne`/`_ko` STORED generated columns. The nested
     * `options[].label_en/label_ne` (select choices, inside the `options` JSON
     * column) are a separate structure and intentionally untouched here.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label'];

    /** `label` (label_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['label'];

    protected $fillable = [
        'professional_category_id', 'key', 'label_en', 'label_ne',
        'type', 'options', 'allowed_calendars', 'required', 'public_visible', 'position',
    ];

    protected $casts = [
        'options' => 'array',
        'allowed_calendars' => 'array',
        'required' => 'boolean',
        'public_visible' => 'boolean',
        'position' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProfessionalCategory::class, 'professional_category_id');
    }
}
