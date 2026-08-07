<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistrationField extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['label', 'placeholder', 'help_text'];

    /**
     * `label_en` is NOT NULL at the DB level.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['label'];

    public const TYPE_TEXT = 'text';

    public const TYPE_NUMBER = 'number';

    public const TYPE_EMAIL = 'email';

    public const TYPE_PHONE = 'phone';

    public const TYPE_DATE = 'date';

    public const TYPE_SELECT = 'select';

    public const TYPE_RADIO = 'radio';

    public const TYPE_CHECKBOX = 'checkbox';

    public const TYPE_LOCATION = 'location';

    /**
     * A file upload. The stored ANSWER is a files.id (single) or an array of
     * files.id (when options.multiple). Files are uploaded out-of-band (web
     * wizard via FileUploader, mobile via POST /api/v1/files) and the field
     * value references the resulting row by id. Per-type `options`:
     *   - accept:   list<string> of allowed MIME types (e.g. ['image/jpeg','application/pdf'])
     *   - max_kb:   int max size in KB enforced at upload time
     *   - multiple: bool whether several files may be attached
     */
    public const TYPE_FILE = 'file';

    public const LOCATION_LEVEL_PROVINCE = 'province';

    public const LOCATION_LEVEL_DISTRICT = 'district';

    public const LOCATION_LEVEL_LOCAL_LEVEL = 'local_level';

    public const LOCATION_LEVELS = [
        self::LOCATION_LEVEL_PROVINCE,
        self::LOCATION_LEVEL_DISTRICT,
        self::LOCATION_LEVEL_LOCAL_LEVEL,
    ];

    public const FIELD_TYPES = [
        self::TYPE_TEXT,
        self::TYPE_NUMBER,
        self::TYPE_EMAIL,
        self::TYPE_PHONE,
        self::TYPE_DATE,
        self::TYPE_SELECT,
        self::TYPE_RADIO,
        self::TYPE_CHECKBOX,
        self::TYPE_LOCATION,
        self::TYPE_FILE,
    ];

    protected $fillable = [
        'code',
        'field_type',
        'label_en',
        'label_ne',
        'placeholder_en',
        'placeholder_ne',
        'help_text_en',
        'help_text_ne',
        'options',
        'validation_rules',
        'order_index',
        'for_membership_type_ids',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'validation_rules' => 'array',
            'for_membership_type_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function requestFieldValues(): HasMany
    {
        return $this->hasMany(MembershipRequestFieldValue::class);
    }

    public function appliesTo(int $membershipTypeId): bool
    {
        $ids = $this->for_membership_type_ids ?? [];

        return in_array($membershipTypeId, array_map('intval', $ids), true);
    }

    public function scopeForMembershipType($query, int $membershipTypeId)
    {
        return $query->whereJsonContains('for_membership_type_ids', $membershipTypeId);
    }

    public function hasOptions(): bool
    {
        return in_array($this->field_type, [self::TYPE_SELECT, self::TYPE_RADIO, self::TYPE_CHECKBOX], true);
    }

    public function isLocation(): bool
    {
        return $this->field_type === self::TYPE_LOCATION;
    }

    public function isFile(): bool
    {
        return $this->field_type === self::TYPE_FILE;
    }

    /**
     * Whether a `file` field accepts multiple uploads (options.multiple).
     */
    public function allowsMultipleFiles(): bool
    {
        return $this->isFile() && (bool) ($this->options['multiple'] ?? false);
    }

    public function locationLevel(): string
    {
        return $this->options['level'] ?? self::LOCATION_LEVEL_DISTRICT;
    }
}
