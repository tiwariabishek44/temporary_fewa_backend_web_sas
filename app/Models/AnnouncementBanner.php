<?php

namespace App\Models;

use App\Support\SubOrgs\BelongsToSubOrg;
use App\Support\SubOrgs\SharesContent;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncementBanner extends Model
{
    use BelongsToSubOrg;
    use HasFactory;
    use SharesContent;

    // Sub-Orgs SP1 Phase B (Task 19b): resolves the 'announcement_banner'
    // sharing-policy matrix in config('suborgs.sharing_defaults') via
    // ContentSharingGate. Verified against AnnouncementBannerManager.php
    // (the only admin form) and config/suborgs.php's
    // sharing_defaults['announcement_banner'] entry.
    protected string $subOrgModule = 'announcement_banner';

    protected $fillable = [
        'title',
        'image_file_id',
        'pdf_file_id',
        'link_url',
        'is_active',
        'display_order',
        'starts_at',
        'ends_at',
        'created_by',
        'updated_by',
        'sub_org_id',
        'share_scope',
        'share_targets',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    // ── Relations ────────────────────────────────────────────────────────

    public function image(): BelongsTo
    {
        return $this->belongsTo(File::class, 'image_file_id');
    }

    public function pdf(): BelongsTo
    {
        return $this->belongsTo(File::class, 'pdf_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    // ── Scopes ────────────────────────────────────────────────────────────

    /**
     * "Live" announcements: is_active AND now within [starts_at, ends_at].
     * Null bounds are open-ended (no start/end restriction).
     */
    public function scopeLive(Builder $query, ?Carbon $when = null): Builder
    {
        $when ??= now();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($when): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $when);
            })
            ->where(function (Builder $q) use ($when): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $when);
            });
    }
}
