<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A directional user-to-user block (AC-UGC-3). `blocker` has blocked `blocked`.
 * Enforcement is bidirectional in the chat layer; see App\Services\Chat\BlockService.
 */
class UserBlock extends Model
{
    use HasFactory;

    protected $fillable = [
        'blocker_user_id',
        'blocked_user_id',
    ];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_user_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id');
    }
}
