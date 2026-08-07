<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardMember extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['full_name', 'role_title', 'bio', 'term'];

    /**
     * `full_name_en` and `role_title_en` are NOT NULL at the DB level.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['full_name', 'role_title'];

    protected $fillable = [
        'full_name_en',
        'full_name_ne',
        'role_title_en',
        'role_title_ne',
        'photo_path',
        'bio_en',
        'bio_ne',
        'term_en',
        'term_ne',
        'email',
        'phone',
        'facebook_url',
        'linkedin_url',
        'order_index',
        'is_active',
        'publish_status',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'order_index' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }
}
