<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasAddresses;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasAddresses;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens;

    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * Privilege / account-status columns are deliberately EXCLUDED and must be
     * written via forceFill() by their legitimate owners only:
     *   - is_admin, is_member, is_active   (privilege / activation flags)
     *   - phone_verified_at                (verification state)
     *   - membership_application_status    (membership gate column)
     * A public Livewire property or API field bound to fill()/create()/update()
     * is attacker-controllable, so leaving these fillable was a mass-assignment
     * escalation path (e.g. self-granting is_admin).
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'google_id',
        'avatar_url',
        'profile_banner_path',
        'profile_banner_file_id',
        'profile_photo_path',
        'profile_photo_file_id',
        'push_notifications_chat_enabled',
        'chat_eula_version',
        'chat_eula_accepted_at',
        'chat_banned_at',
        'chat_banned_by_admin_id',
        'chat_ban_reason',
        'password',
        'preferred_locale',
        'phone',
        'pan_number_en',
        'pan_number_ne',
        'last_login_at',
        'onboarded_at',
        'profile_completed_at',
        'registered_at',
        'deletion_requested_at',
        'deletion_reason',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_member' => 'boolean',
            'is_active' => 'boolean',
            'push_notifications_chat_enabled' => 'boolean',
            'chat_eula_version' => 'integer',
            'chat_eula_accepted_at' => 'datetime',
            'chat_banned_at' => 'datetime',
            'last_login_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'profile_completed_at' => 'datetime',
            'registered_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
        ];
    }

    public function membershipRequests(): HasMany
    {
        return $this->hasMany(MembershipRequest::class);
    }

    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function profileBannerFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'profile_banner_file_id');
    }

    public function profileBannerUrl(): ?string
    {
        if ($this->profileBannerFile) {
            return URL::temporarySignedRoute(
                'files.private',
                now()->addMinutes(15),
                [
                    'path' => $this->profileBannerFile->path,
                    'uid' => $this->id,
                ]
            );
        }

        if ($this->profile_banner_path) {
            return asset($this->profile_banner_path);
        }

        return null;
    }

    public function getProfileBannerUrlAttribute(): ?string
    {
        return $this->profileBannerUrl();
    }

    public function profilePhotoFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'profile_photo_file_id');
    }

    /**
     * URL for the user-level profile photo, used for registered users who
     * don't have a Member row yet. Members render their photo from
     * Member::profilePhotoUrl() — these columns only carry the avatar in
     * the non-member path. Returns null when no REAL photo is uploaded (no
     * baked placeholder) so clients render initials from the user's name.
     */
    public function profilePhotoUrl(): ?string
    {
        if ($this->profilePhotoFile) {
            return URL::temporarySignedRoute(
                'files.private',
                now()->addMinutes(15),
                [
                    'path' => $this->profilePhotoFile->path,
                    'uid' => $this->id,
                ]
            );
        }

        return $this->profile_photo_path ? asset($this->profile_photo_path) : null;
    }

    public function businessListing(): HasOne
    {
        return $this->hasOne(BusinessListing::class);
    }

    /**
     * The `ncda_business_directory` counterpart of businessListing().
     *
     * The fork owns its own `ncda_business_listings` table with the same
     * `user_id` shape, and code that needed "this user's listing" had to hand-
     * roll `NcdaBusinessListing::where('user_id', …)` subqueries because this
     * relation did not exist (see the note in
     * App\Livewire\Admin\NcdaBusinessDirectory\Create::render()). Callers must
     * gate on Settings::isModuleEnabled('ncda_business_directory') before
     * touching it — the tables exist for every tenant (plain tenant migrations)
     * but only NCDA has the module.
     */
    public function ncdaBusinessListing(): HasOne
    {
        return $this->hasOne(NcdaBusinessListing::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /**
     * Get the user's current type based on membership status.
     *
     * @return 'registered'|'applicant'|'member'
     */
    public function userType(): string
    {
        if ($this->is_member) {
            return 'member';
        }

        if (in_array($this->membership_application_status, ['pending'], true)) {
            return 'applicant';
        }

        return 'registered';
    }

    /**
     * Whether the user can submit a new membership application.
     * Blocked only if they have an active (non-terminal) request.
     */
    public function canApplyForMembership(): bool
    {
        if ($this->is_member) {
            return false;
        }

        return ! $this->membershipRequests()
            ->whereIn('status', ['draft', 'pending_review', 'needs_more_info', 'awaiting_payment', 'approved'])
            ->exists();
    }

    public function hasPendingApplication(): bool
    {
        return $this->membershipRequests()
            ->whereIn('status', ['draft', 'pending_review', 'needs_more_info', 'awaiting_payment'])
            ->exists();
    }

    /**
     * Whether this user may receive SMS/push notifications. An anonymized
     * (account-removed) user has a null phone, is inactive, and is soft-deleted
     * — any one of those disqualifies them. Notifiers consult this so future
     * code cannot reintroduce delivery to a removed account.
     */
    public function canBeNotified(): bool
    {
        return ! is_null($this->phone) && (bool) $this->is_active && ! $this->trashed();
    }

    /**
     * Whether the user has accepted the CURRENT zero-tolerance chat EULA
     * (AC-UGC-4 — Apple Guideline 1.2 UGC requirement). True only when the
     * stored acceptance version is at least the required current version, so a
     * null acceptance (never accepted) or a stale version (the EULA was bumped
     * since they accepted) both return false and force a re-prompt before chat
     * use. EnsureChatEulaAccepted relies on this for the gate decision.
     */
    public function hasAcceptedChatEula(): bool
    {
        $current = (int) config('chat.eula.current_version', 1);

        return $this->chat_eula_version !== null
            && (int) $this->chat_eula_version >= $current;
    }

    /**
     * The admin who banned this user from chat (AC-UGC-6). Null when not banned.
     */
    public function chatBannedByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'chat_banned_by_admin_id');
    }

    /**
     * Whether this user is banned from the chat (UGC) surface (AC-UGC-6 — Apple
     * Guideline 1.2 moderation SLA tooling). A CHAT-SCOPED ban only: the user may
     * still use the rest of the app, but EnsureNotChatBanned blocks every
     * chat-USE route so they cannot send / read chat (and thus trigger no push).
     */
    public function isChatBanned(): bool
    {
        return $this->chat_banned_at !== null;
    }
}
