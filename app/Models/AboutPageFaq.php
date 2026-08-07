<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AboutPageFaq extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`question`, `answer`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['question', 'answer'];

    /**
     * Both bases were originally NOT NULL (`question_en`/`answer_en`), so the
     * required-locale (`en`) generated column must stay NOT NULL.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['question', 'answer'];

    protected $fillable = [
        'about_page_id',
        'question_en',
        'question_ne',
        'answer_en',
        'answer_ne',
        'order_index',
        'is_active',
        'created_by',
        'updated_by',
    ];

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
