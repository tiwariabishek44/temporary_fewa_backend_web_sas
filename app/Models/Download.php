<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Download extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `description`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description'];

    /**
     * Bases whose required-locale (`en`) generated column is NOT NULL at the DB
     * level — `downloads.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    // Sub-Orgs SP1 Phase B (Task 18): resolves the 'downloads' sharing-policy
    // matrix in config('suborgs.sharing_defaults') via ContentSharingGate.
    protected string $subOrgModule = 'downloads';

    protected $fillable = [
        'title_en',
        'title_ne',
        'description_en',
        'description_ne',
        'file_id',
        'publish_status',
        'published_at',
        'download_count',
        'sort_order',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'download_count' => 'integer',
        'sort_order' => 'integer',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('publish_status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function localizedTitle(string $locale): string
    {
        return $this->localized('title', $locale) ?? '';
    }

    public function localizedDescription(string $locale): ?string
    {
        return $this->localized('description', $locale);
    }
}
