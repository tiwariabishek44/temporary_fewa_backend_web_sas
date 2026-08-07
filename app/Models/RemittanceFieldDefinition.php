<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RemittanceFieldDefinition extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-base stored as a canonical JSON
     * column, exposed as `_en`/`_ne`/`_ko` STORED generated columns. The nested
     * `options[].label_en/label_ne` (inside the `options` JSON column) are a
     * separate structure and intentionally untouched here.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label'];

    /** `label` (label_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['label'];

    /** Field scopes: the page-header singleton vs. repeating provider entries. */
    public const SCOPES = ['page', 'entry'];

    public const TYPES = ['text', 'textarea', 'number', 'date', 'select', 'multiselect', 'boolean', 'image', 'url', 'color'];

    protected $fillable = ['key', 'scope', 'label_en', 'label_ne', 'type', 'options', 'allowed_calendars', 'required', 'is_default', 'sort_order'];

    protected $casts = [
        'options' => 'array',
        'allowed_calendars' => 'array',
        'required' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];
}
