<?php

namespace App\Models;

use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdBanner extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use SharesContent;

    // Sub-Orgs SP1 Phase B (Task 19c): resolves the 'ad_banner' sharing-
    // policy matrix in config('suborgs.sharing_defaults') via
    // ContentSharingGate. Verified against AdBannerManagerPage.php (the
    // only admin form) and config/suborgs.php's sharing_defaults['ad_banner']
    // entry. AdBannerDismissal/AdBannerEvent (per-device dismissal +
    // impression/click/dismiss tracking rows) intentionally get NO own
    // sub_org_id -- they scope through ad_banner_id, same as
    // EventAttachment/MediaItem.
    protected string $subOrgModule = 'ad_banner';

    public const PAGE_HOME = 'home';

    public const PAGE_MEMBERS = 'members';

    public const PAGE_NEWS = 'news';

    public const PAGE_NOTICE = 'notice';

    public const PAGE_EVENTS = 'events';

    public const PAGES = [
        self::PAGE_HOME,
        self::PAGE_MEMBERS,
        self::PAGE_NEWS,
        self::PAGE_NOTICE,
        self::PAGE_EVENTS,
    ];

    public const OVERLAY_SLUG = 'overlay';

    protected $fillable = [
        'title',
        'image_file_id',
        'redirect_url',
        'show_from',
        'show_until',
        'is_active',
        'target_pages',
        'show_as_overlay',
        'show_on_web',
        'show_on_mobile',
        'click_count',
        'impression_count',
        'dismiss_count',
        'last_clicked_at',
        'last_impression_at',
        'last_dismissed_at',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'show_from' => 'datetime',
        'show_until' => 'datetime',
        'is_active' => 'boolean',
        'target_pages' => 'array',
        'show_as_overlay' => 'boolean',
        'show_on_web' => 'boolean',
        'show_on_mobile' => 'boolean',
        'click_count' => 'integer',
        'impression_count' => 'integer',
        'dismiss_count' => 'integer',
        'last_clicked_at' => 'datetime',
        'last_impression_at' => 'datetime',
        'last_dismissed_at' => 'datetime',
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

    public function dismissals(): HasMany
    {
        return $this->hasMany(AdBannerDismissal::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AdBannerEvent::class);
    }

    public function scopeActiveAt(Builder $query, ?Carbon $when = null): Builder
    {
        $when ??= now();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($when): void {
                $q->whereNull('show_from')->orWhere('show_from', '<=', $when);
            })
            ->where(function (Builder $q) use ($when): void {
                $q->whereNull('show_until')->orWhere('show_until', '>=', $when);
            });
    }

    /**
     * Filter banners targeting a given site page.
     *
     * NOTE: do NOT name this scope `forPage`. Eloquent's query builder already
     * defines forPage($page, $perPage) for offset pagination; a local scope of
     * the same name shadows it, so paginate()'s internal forPage(1, 15) call is
     * intercepted here and rewritten to whereJsonContains(target_pages, '1'),
     * which silently returns zero rows (the WEB-04 "0-0 of N" empty list).
     */
    public function scopeForTargetPage(Builder $query, string $page): Builder
    {
        return $query->whereJsonContains('target_pages', $page);
    }

    public function scopeForOverlay(Builder $query): Builder
    {
        return $query->where('show_as_overlay', true);
    }

    public function isLiveAt(?Carbon $when = null): bool
    {
        $when ??= now();

        if (! $this->is_active) {
            return false;
        }

        if ($this->show_from !== null && $this->show_from->greaterThan($when)) {
            return false;
        }

        if ($this->show_until !== null && $this->show_until->lessThan($when)) {
            return false;
        }

        return true;
    }
}
