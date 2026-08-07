<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only audit trail for every moderation transition in the medicine
 * catalog — brand submissions, company claims, medicine claims (§6.4).
 *
 * One table, discriminated by (subject_type, subject_id), so the admin
 * Submissions/Claims queues render a single unified history without a union.
 *
 * actor_type/actor_id rather than two FK columns, because the actor may be a
 * member (`users`) or an admin (`admin_users`) and no single FK covers both —
 * same reasoning, same shape as `availability_audit_logs`.
 *
 * @property string $subject_type
 * @property int $subject_id
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string $action
 * @property array<string, mixed>|null $meta
 */
class MedicineCatalogAuditLog extends Model
{
    public const SUBJECT_MEDICINE = 'medicine';

    public const SUBJECT_COMPANY_CLAIM = 'company_claim';

    public const SUBJECT_MEDICINE_CLAIM = 'medicine_claim';

    public const ACTOR_MEMBER = 'member';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_SYSTEM = 'system';

    public const ACTION_SUBMITTED = 'submitted';

    public const ACTION_EDITED = 'edited';

    public const ACTION_APPROVED = 'approved';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_REVOKED = 'revoked';

    public const ACTION_PUBLISHED = 'published';

    public const ACTION_UNCLAIMED = 'unclaimed';

    /** Admin linked a company to a business directly, bypassing the queue (§6.3). */
    public const ACTION_LINKED = 'linked';

    protected $fillable = ['subject_type', 'subject_id', 'actor_type', 'actor_id', 'action', 'meta'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * Write one transition row. Called by CompanyClaimService / MedicineClaimService
     * (and, Wave 2, MedicineSubmissionService). created_at/updated_at come from the
     * model's standard timestamps, matching the migration's timestamps() columns.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public static function record(
        string $subjectType,
        int $subjectId,
        string $action,
        string $actorType,
        ?int $actorId = null,
        ?array $meta = null,
    ): self {
        return self::create([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => $action,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'meta' => $meta,
        ]);
    }

    public function scopeForSubject(Builder $query, string $type, int $id): Builder
    {
        return $query->where('subject_type', $type)->where('subject_id', $id);
    }
}
