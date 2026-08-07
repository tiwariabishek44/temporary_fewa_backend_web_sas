<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateTemplateField extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    public const TYPE_TEXT_LINE = 'text_line';

    public const TYPE_PARAGRAPH = 'paragraph';

    public const TYPE_DATE = 'date';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns. Both bases
     * are nullable (the PDF renderer falls back label_ne → label_en → key), so
     * there is no NOT NULL guard.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label', 'placeholder'];

    protected $fillable = [
        'template_id',
        'key',
        'label_en',
        'label_ne',
        'placeholder_en',
        'placeholder_ne',
        'type',
        'is_required',
        'position_json',
        'order_index',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'position_json' => 'array',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }
}
