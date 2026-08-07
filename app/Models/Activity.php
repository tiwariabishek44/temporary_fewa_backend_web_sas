<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    // Sub-Orgs SP1 Phase B (Task 16): resolves the 'activities' sharing-policy
    // matrix in config('suborgs.sharing_defaults') via ContentSharingGate.
    protected string $subOrgModule = 'activities';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `description`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns. See HasTranslatableJson.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description'];

    /**
     * `activities.title_en` is NOT NULL (title is required).
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    protected $fillable = [
        'activity_category_id', 'title_en', 'title_ne', 'slug',
        'description_en', 'description_ne', 'event_date', 'banner_file_id',
        'is_published', 'is_example', 'sort_order', 'created_by',
        'sub_org_id', 'share_scope', 'share_targets',
    ];

    protected $casts = [
        'event_date' => 'date',
        'is_published' => 'boolean',
        'is_example' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    public function banner(): BelongsTo
    {
        return $this->belongsTo(File::class, 'banner_file_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ActivityPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ActivityMember::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('is_published', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderByRaw('event_date IS NULL, event_date DESC')->orderBy('sort_order')->orderByDesc('id');
    }

    public function displayTitle(): string
    {
        return $this->title_en ?: ($this->title_ne ?: ('Activity #'.$this->id));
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
