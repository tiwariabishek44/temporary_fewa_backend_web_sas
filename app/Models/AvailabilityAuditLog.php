<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AvailabilityAuditLog extends Model
{
    public const ACTION_SUBMIT = 'submit';

    public const ACTION_EDIT = 'edit';

    public const ACTION_APPROVE = 'approve';

    public const ACTION_REJECT = 'reject';

    public const ACTION_UNPUBLISH = 'unpublish';

    public const ACTION_SCRUBBED = 'scrubbed';

    public const ACTOR_MEMBER = 'member';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_SYSTEM = 'system';

    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
    ];
}
