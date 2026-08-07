<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only moderation trail for an alert. Created at every state
 * transition (submit / approve / hide / restore / resolve / false-alarm /
 * edit / archive) so admins can answer "who did what when".
 *
 * @property int $id
 * @property int $alert_id
 * @property int|null $actor_admin_user_id
 * @property int|null $actor_user_id
 * @property string $action
 * @property string|null $note
 * @property \Illuminate\Support\Carbon $created_at
 */
class AlertAuditLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public const ACTION_SUBMITTED = 'submitted';

    public const ACTION_APPROVED = 'approved';

    public const ACTION_HIDDEN = 'hidden';

    public const ACTION_RESTORED = 'restored';

    public const ACTION_MARKED_RESOLVED = 'marked_resolved';

    public const ACTION_MARKED_FALSE_ALARM = 'marked_false_alarm';

    public const ACTION_EDITED = 'edited';

    public const ACTION_ARCHIVED = 'archived';

    protected $table = 'alert_audit_log';

    protected $fillable = [
        'alert_id',
        'actor_admin_user_id',
        'actor_user_id',
        'action',
        'note',
    ];

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    public function actorAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'actor_admin_user_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
