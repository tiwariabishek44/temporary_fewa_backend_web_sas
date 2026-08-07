<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Banner extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use HasTranslatableJson;
    use SharesContent;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns (`title`, `alt_text`), with `_en`/`_ne`/`_ko` exposed as STORED
     * generated columns derived from the JSON. See HasTranslatableJson. Neither
     * base is NOT NULL — a banner may be image-only.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'alt_text'];

    // Sub-Orgs SP1 Phase B (Task 19a): resolves the 'app_slider' sharing-
    // policy matrix in config('suborgs.sharing_defaults') via
    // ContentSharingGate. NAMING TRAP: this model's class/table is `Banner`/
    // `banners` (admin screen "App Slider"), but the config/module key is
    // `app_slider` -- NOT `banner` or `banners`. Verified against
    // AppSliderForm.php (the only admin form that authors this model) and
    // config/suborgs.php's `sharing_defaults['app_slider']` entry, which
    // explicitly comments "Banners are gated individually across the
    // codebase (never as one 'banners' key)".
    protected string $subOrgModule = 'app_slider';

    protected $fillable = [
        'title_en',
        'title_ne',
        'alt_text_en',
        'alt_text_ne',
        'image_file_id',
        'click_url',
        'click_count',
        'publish_status',
        'valid_from',
        'valid_to',
        'published_at',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BannerSlotAssignment::class);
    }

    public function slots(): BelongsToMany
    {
        return $this->belongsToMany(BannerSlot::class, 'banner_slot_assignments')
            ->withPivot(['weight', 'order_index', 'is_active'])
            ->withTimestamps();
    }
}
