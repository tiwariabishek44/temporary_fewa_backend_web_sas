<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Custom-field definition for the NCDA business directory (fork of
 * BusinessListingFieldDefinition).
 *
 * Single-tenant: all definitions apply tenant-wide. Apply form renders
 * the full set ordered by sort_order.
 */
class NcdaBusinessListingFieldDefinition extends Model
{
    use HasTranslatableJson;

    protected $table = 'ncda_business_listing_field_definitions';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label'];

    /** `label` (label_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['label'];

    public const TYPE_TEXT = 'text';

    public const TYPE_NUMBER = 'number';

    public const TYPE_EMAIL = 'email';

    public const TYPE_SELECT = 'select';

    public const TYPE_IMAGE = 'image';

    public const TYPE_URL = 'url';

    public const TYPE_TEXTAREA = 'textarea';

    public const TYPE_PHONE = 'phone';

    /** @var list<string> */
    public const ALL_TYPES = [
        self::TYPE_TEXT,
        self::TYPE_EMAIL,
        self::TYPE_NUMBER,
        self::TYPE_SELECT,
        self::TYPE_IMAGE,
        self::TYPE_URL,
        self::TYPE_TEXTAREA,
        self::TYPE_PHONE,
    ];

    /**
     * @deprecated Use ALL_TYPES. Kept for backward compatibility.
     *
     * @var list<string>
     */
    public const TYPES = self::ALL_TYPES;

    protected $fillable = [
        'key',
        'label_en',
        'label_ne',
        'type',
        'is_required',
        'is_public',
        'options_json',
        'sort_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_public' => 'boolean',
            'options_json' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    /**
     * Resolve all field definitions ordered by sort_order ascending.
     *
     * @return Collection<int, NcdaBusinessListingFieldDefinition>
     */
    public static function resolveAll(): Collection
    {
        return self::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
