<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityMember extends Model
{
    use HasFactory;

    protected $fillable = ['activity_id', 'member_id', 'name', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** Linked member's user name, else the free-text name, else empty. */
    public function displayName(): string
    {
        if ($this->member_id && $this->member && $this->member->user) {
            return (string) $this->member->user->name;
        }

        return (string) ($this->name ?? '');
    }
}
