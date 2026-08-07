<?php

namespace App\Models;

use App\Models\Concerns\HasAddresses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Member extends Model
{
    use HasAddresses;
    use HasFactory;

    public const ACCOUNT_SOURCE_SELF_SERVICE = 'self_service';

    public const ACCOUNT_SOURCE_ADMIN_MANUAL = 'admin_manual';

    public const ACCOUNT_SOURCE_ADMIN_IMPORT = 'admin_import';

    /**
     * Identity / status columns are deliberately EXCLUDED and written only via
     * forceFill() by their legitimate owners:
     *   - member_code           (member identity — issued by MemberCodeService)
     *   - is_active, is_public  (activation / directory-visibility flags)
     *   - created_by_admin_id   (audit attribution)
     *   - suspended_at          (suspension state)
     * These are not user-editable facts; leaving them fillable let a crafted
     * request set them via mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'membership_type_id',
        'is_lifetime',
        'profile_photo_path',
        'profile_photo_file_id',
        'account_source',
        'suspension_reason',
        'documents_pending',
        'import_batch_id',
        'province_id',
        'district_id',
        'local_level_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'suspended_at' => 'datetime',
            'is_lifetime' => 'boolean',
            'documents_pending' => 'boolean',
        ];
    }

    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            // Per-member directory-visibility flag. The removal actions flip this
            // to false to de-list someone without touching membership/is_active.
            ->where('is_public', true)
            ->whereHas('membershipType', function (Builder $type): void {
                $type->where('is_active', true)
                    ->where(function (Builder $inner): void {
                        $inner->whereNull('code_numeric')
                            ->orWhereNotIn('code_numeric', ['33', '_DF_']);
                    });
            })
            ->where(function (Builder $has): void {
                $has->whereHas('user', fn (Builder $u) => $u->where('is_active', true))
                    ->orWhereHas('latestMembershipRequest');
            });
    }

    public function profilePhotoFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'profile_photo_file_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function membershipType(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class);
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(MembershipImportBatch::class, 'import_batch_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function currentMembershipTerm(): HasOne
    {
        return $this->hasOne(Membership::class)->latestOfMany('term_start');
    }

    /**
     * The membership term currently IN EFFECT — the latest ACTIVE term.
     *
     * Unlike {@see currentMembershipTerm()} (newest term_start of ANY status),
     * this deliberately restricts to `status = active` so a not-yet-started
     * PENDING renewal — which the D-30 renewal pipeline creates with a
     * term_start of `active term_end + 1 day`, i.e. a NEWER term_start — can
     * never shadow the real, in-effect term. Display paths (mobile dashboard,
     * term detail, profile/ID-card validity) must read this, not
     * currentMembershipTerm, or they show a "doubled" expiry a full cycle late.
     *
     * The lifecycle guarantees at most one active term at a time, so this is
     * well-defined; the `term_start` MAX + `id` MAX tiebreak is only defensive.
     *
     * IMPORTANT: the status filter is passed as the ofMany() constraint CLOSURE
     * so it lands INSIDE the one-of-many aggregate subquery. Writing it as
     * `->where('status','active')->latestOfMany('term_start')` would be WRONG:
     * that where only constrains the OUTER query, so the subquery would pick
     * MAX(term_start) across ALL statuses (the pending renewal) and the outer
     * status filter would then match no row — returning NULL for exactly the
     * members this relation exists to serve.
     */
    public function activeMembershipTerm(): HasOne
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['term_start' => 'max'],
            fn (Builder $query): Builder => $query->where('status', 'active')
        );
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Invoice::class, 'member_id', 'invoice_id');
    }

    public function documents(): HasManyThrough
    {
        return $this->hasManyThrough(MemberDocument::class, Membership::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function latestMembershipRequest(): HasOne
    {
        return $this->hasOne(MembershipRequest::class, 'user_id', 'user_id')->latestOfMany('submitted_at');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function localLevel(): BelongsTo
    {
        return $this->belongsTo(LocalLevel::class);
    }

    public function hasMissingDocuments(): bool
    {
        if ($this->documents_pending) {
            return true;
        }

        $membershipType = $this->membershipType;
        $latestRequest = $this->latestMembershipRequest;

        if (! $membershipType) {
            return false;
        }

        if (! $latestRequest) {
            return true;
        }

        $requiredDocumentTypeIds = DocumentType::query()
            ->forMembershipType($membershipType->id)
            ->where('is_active', true)
            ->pluck('id')
            ->unique();

        if ($requiredDocumentTypeIds->isEmpty()) {
            return false;
        }

        $approvedDocumentTypeIds = $latestRequest->documents
            ->where('status', 'approved')
            ->pluck('document_type_id')
            ->unique();

        return $requiredDocumentTypeIds->diff($approvedDocumentTypeIds)->isNotEmpty();
    }

    /**
     * URL of the member's REAL uploaded profile photo, or null when none is
     * set. Returns null (rather than baking a placeholder) so API clients and
     * the public initials components render initials from the member's name.
     */
    public function profilePhotoUrl(): ?string
    {
        if ($this->profilePhotoFile) {
            return URL::temporarySignedRoute(
                'files.private',
                now()->addMinutes(15),
                [
                    'path' => $this->profilePhotoFile->path,
                    'uid' => $this->user_id,
                ]
            );
        }

        return $this->profile_photo_path ? asset($this->profile_photo_path) : null;
    }

    public function getProfilePhotoUrlAttribute(): ?string
    {
        return $this->profilePhotoUrl();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<MemberCategory>
     */
    public function categories()
    {
        return $this->belongsToMany(
            MemberCategory::class,
            'member_category_membership_type',
            'membership_type_id',
            'member_category_id',
            'membership_type_id',
            'id'
        )->withTimestamps();
    }

    public function pharmacyDdaInfo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\PharmacyDdaInfo::class);
    }

    /**
     * @return Collection<int, MemberCategory>
     */
    public function resolvedCategories(): Collection
    {
        if (! $this->relationLoaded('membershipType')) {
            $this->load('membershipType.memberCategories');
        }

        return $this->membershipType?->memberCategories ?? collect();
    }
}
