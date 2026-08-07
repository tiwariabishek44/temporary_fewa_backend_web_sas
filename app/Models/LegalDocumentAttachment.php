<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegalDocumentAttachment extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): the `caption` field-base is stored as a canonical
     * JSON column, with `caption_en`/`caption_ne`/`caption_ko` exposed as STORED
     * generated columns derived from it. Caption is optional (both nullable), so
     * no NOT NULL base. Suffix writes from the parent LegalDocument editor's
     * attachment repeater are routed into the JSON base by HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['caption'];

    protected $fillable = [
        'legal_document_id',
        'file_id',
        'caption_en',
        'caption_ne',
        'order_index',
    ];

    protected $casts = [
        'order_index' => 'int',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function localizedCaption(string $locale): ?string
    {
        return $this->localized('caption', $locale);
    }
}
