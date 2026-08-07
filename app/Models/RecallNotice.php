<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecallNotice extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description', 'reason'];

    /**
     * `recall_notices.title_en` is NOT NULL. (`title_ne` is also NOT NULL at the
     * DB level — enforced there — but the trait only guards the required `en`
     * locale.)
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'medicine_id',
        'title_en', 'title_ne',
        'description_en', 'description_ne',
        'reason_en', 'reason_ne',
        'status', 'audience_scope_at_publish',
        'attachment_file_id',
        'published_at', 'withdrawn_at', 'withdrawn_reason',
        'created_by_admin_id',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecallItem::class)->orderBy('order_index')->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(RecallReport::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(File::class, 'attachment_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isWithdrawn(): bool
    {
        return $this->status === 'withdrawn';
    }
}
