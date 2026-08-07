<?php

namespace App\Models;

use App\Support\Forms\FieldType;
use App\Support\I18n\HasTranslatableJson;
use Database\Factories\FormFieldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One field on a Form. The `key` is the JSON map key under which the field's
 * value is stored in a FormSubmission's `answers`.
 */
class FormField extends Model
{
    /** @use HasFactory<FormFieldFactory> */
    use HasFactory;

    use HasTranslatableJson;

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
        'form_id',
        'key',
        'type',
        'options_json',
        'validation_json',
        'is_required',
        'settings_json',
        'conditional_json',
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

    /** @return BelongsTo<Form, FormField> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function hasOptions(): bool
    {
        return FieldType::hasOptions($this->type);
    }

    public function label(?string $locale = null): string
    {
        return $this->localized('label', $locale) ?? '';
    }
}
