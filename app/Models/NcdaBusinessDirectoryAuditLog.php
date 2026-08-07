<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only admin audit log for NCDA business listing actions
 * (unlist / relist / field changes). Fork of BusinessDirectoryAuditLog.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $actor_admin_id
 * @property int|null $actor_user_id
 * @property string $action
 * @property array<string, mixed>|null $meta_json
 * @property \Illuminate\Support\Carbon $created_at
 */
class NcdaBusinessDirectoryAuditLog extends Model
{
    protected $table = 'ncda_business_directory_audit_logs';

    public const ACTION_SUBMITTED = 'submitted';

    public const ACTION_APPROVED = 'approved';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_UNLISTED = 'unlisted';

    public const ACTION_RELISTED = 'relisted';

    public const ACTION_MEMBER_EDITED = 'member_edited';

    public const ACTION_MEMBER_RESUBMITTED = 'member_resubmitted';

    public const ACTION_CREATED_BY_ADMIN = 'created_by_admin';

    public $timestamps = false;

    protected $fillable = [
        'listing_id',
        'actor_admin_id',
        'actor_user_id',
        'action',
        'meta_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NcdaBusinessListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(NcdaBusinessListing::class, 'listing_id');
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'actor_admin_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
