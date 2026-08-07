<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AboutPageValue extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    protected $fillable = [
        'about_page_id',
        'value_en',
        'value_ne',
        'order_index',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * Layer B (dynamic i18n): `value` is stored as a canonical JSON column and
     * exposed as `value_en`/`value_ne`/`value_ko` STORED generated columns.
     */
    protected array $translatable = ['value'];

    /** `value_en` is NOT NULL at the DB level. */
    protected array $translatableNotNull = ['value'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(AboutPage::class, 'about_page_id');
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
